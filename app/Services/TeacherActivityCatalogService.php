<?php

namespace App\Services;

use App\Models\Docente;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class TeacherActivityCatalogService
{
    private function asignados(Docente $docente)
    {
        return DB::table('docente_estudiante as de')->where('de.id_docente', $docente->id_docente)->where('de.estado', 'ACTIVA')->select('de.id_estudiante');
    }

    private function visibles(Docente $docente)
    {
        return DB::table('actividad as a')->whereNull('a.deleted_at')->where(function ($q) use ($docente) {
            $q->where('a.estado', 'ACTIVA')->orWhere(function ($q) use ($docente) {
                $q->where('a.estado', 'INACTIVA')->whereExists(function ($q) use ($docente) {
                    $q->selectRaw('1')->from('actividad_intento as i')->whereColumn('i.actividad_id', 'a.id_actividad')->whereIn('i.estudiante_id', $this->asignados($docente));
                });
            });
        });
    }

    public function catalogo(Docente $docente, array $params): array
    {
        $base = $this->visibles($docente);
        $totales = (clone $base)->selectRaw("SUM(CASE WHEN a.estado = 'ACTIVA' THEN 1 ELSE 0 END) as activas, SUM(CASE WHEN a.estado = 'INACTIVA' THEN 1 ELSE 0 END) as inactivas")->first();
        $porNivel = (clone $base)->where('a.estado', 'ACTIVA')->selectRaw('a.nivel_id, COUNT(*) as total')->groupBy('a.nivel_id')->pluck('total', 'nivel_id');
        $query = (clone $base)->leftJoin('nivel as n', 'n.id_nivel', '=', 'a.nivel_id')
            ->select('a.id_actividad', 'a.titulo', 'a.estado', 'a.nivel_id', 'n.nombre as nivel')
            ->selectRaw('SUBSTR(a.contenido, 1, 220) as fragmento')
            ->selectSub(DB::table('pregunta as p')->whereColumn('p.actividad_id', 'a.id_actividad')->selectRaw('COUNT(*)'), 'preguntas')
            ->selectSub(DB::table('actividad_intento as i')->whereColumn('i.actividad_id', 'a.id_actividad')->whereIn('i.estudiante_id', $this->asignados($docente))->where('i.estado', 'FINALIZADO')->selectRaw('COUNT(DISTINCT i.estudiante_id)'), 'participantes');
        if (! empty($params['buscar'])) $query->where('a.titulo', 'like', '%'.$params['buscar'].'%');
        if (! empty($params['nivel'])) $query->where('a.nivel_id', $params['nivel']);
        if (! empty($params['estado'])) $query->where('a.estado', $params['estado']);
        return ['totales' => $totales, 'porNivel' => $porNivel, 'actividades' => $query->orderBy('a.titulo')->orderBy('a.id_actividad')->paginate(10)->withQueryString()];
    }

    public function resolver(Docente $docente, string $id, mixed $estudiante): object
    {
        $query = $this->visibles($docente)->where('a.id_actividad', $id);
        $actividad = $query->first(['a.id_actividad', 'a.titulo', 'a.estado', 'a.contenido', 'a.nivel_id', 'a.deleted_at']);
        if (! $actividad && $estudiante !== null) {
            $actividad = DB::table('actividad as a')->where('a.id_actividad', $id)->whereNotNull('a.deleted_at')->whereIn('a.estado', ['ACTIVA', 'INACTIVA'])
                ->whereExists(function ($q) use ($docente, $estudiante) {
                    $q->selectRaw('1')->from('actividad_intento as i')->whereColumn('i.actividad_id', 'a.id_actividad')->where('i.estudiante_id', $estudiante)->whereIn('i.estudiante_id', $this->asignados($docente));
                })->first(['a.id_actividad', 'a.titulo', 'a.estado', 'a.contenido', 'a.nivel_id', 'a.deleted_at']);
        }
        abort_unless($actividad, 404);
        $actividad->nivel = DB::table('nivel')->where('id_nivel', $actividad->nivel_id)->value('nombre');
        $actividad->preguntas = DB::table('pregunta')->where('actividad_id', $actividad->id_actividad)->count();
        return $actividad;
    }

    public function detalle(Docente $docente, object $actividad, string $tab, array $params): array
    {
        if ($tab === 'contenido') {
            $dimensiones = DB::table('pregunta')->where('actividad_id', $actividad->id_actividad)->selectRaw('dimension, COUNT(*) as total')->groupBy('dimension')->get();
            return ['dimensiones' => $dimensiones];
        }
        if ($tab === 'preguntas') {
            return ['preguntas' => DB::table('pregunta')->where('actividad_id', $actividad->id_actividad)->orderByRaw('CASE WHEN orden IS NULL THEN 1 ELSE 0 END')->orderBy('orden')->orderBy('id_pregunta')->get(['id_pregunta', 'orden', 'enunciado', 'dimension', 'alternativa_a', 'alternativa_b', 'alternativa_c', 'alternativa_d', 'respuesta_correcta'])];
        }
        return $this->desempeno($docente, $actividad, $params);
    }

    private function desempeno(Docente $docente, object $actividad, array $params): array
    {
        $intentos = DB::table('actividad_intento as i')->join('estudiante as e', 'e.id_estudiante', '=', 'i.estudiante_id')->leftJoin('nivel as n', 'n.id_nivel', '=', 'e.nivel_actual_id')
            ->where('i.actividad_id', $actividad->id_actividad)->whereIn('i.estudiante_id', $this->asignados($docente))
            ->orderByRaw('CASE WHEN i.fecha_fin IS NULL THEN 0 ELSE 1 END')->orderBy('i.fecha_fin')->orderBy('i.id_intento')
            ->get(['i.id_intento', 'i.estudiante_id', 'i.estado', 'i.puntaje', 'i.fecha_inicio', 'i.fecha_fin', 'e.nombre', 'e.apellido', 'n.nombre as nivel']);
        $filas = $intentos->groupBy('estudiante_id')->map(function ($grupo) {
            $terminados = $grupo->where('estado', 'FINALIZADO')->values();
            return (object) ['estudiante_id'=>$grupo->first()->estudiante_id, 'nombre'=>$grupo->first()->nombre, 'apellido'=>$grupo->first()->apellido, 'nivel'=>$grupo->first()->nivel, 'primero'=>$terminados->first(), 'ultimo'=>$terminados->last(), 'finalizados'=>$terminados->count(), 'procesos'=>$grupo->where('estado','EN_PROCESO')->count()];
        })->values();
        $primeros = $filas->whereNotNull('primero')->pluck('primero');
        $puntajes = $primeros->whereNotNull('puntaje')->pluck('puntaje');
        $tiempos = $primeros->map(function ($i) {
            if (! $i->fecha_inicio || ! $i->fecha_fin || $i->fecha_inicio < '1000-01-01' || $i->fecha_fin < '1000-01-01' || $i->fecha_fin < $i->fecha_inicio) return null;
            return Carbon::parse($i->fecha_inicio)->diffInSeconds(Carbon::parse($i->fecha_fin));
        })->filter(fn ($s) => $s !== null);
        $promedioSegundos = $tiempos->isEmpty() ? null : (int) $tiempos->avg();
        $duracionPromedio = $promedioSegundos === null ? null : sprintf('%d h %02d min %02d s', intdiv($promedioSegundos, 3600), intdiv($promedioSegundos % 3600, 60), $promedioSegundos % 60);
        $niveles = DB::table('nivel')->orderBy('rango_min')->orderBy('id_nivel')->get(['id_nivel', 'nombre', 'rango_min', 'rango_max']);
        $rangos = $niveles->map(fn ($n) => ['nombre'=>$n->nombre, 'min'=>(float)$n->rango_min, 'max'=>(float)$n->rango_max, 'total'=>0])->all();
        $inconsistente = false; $sinRango = 0;
        foreach ($rangos as $i=>$r) {
            if ($r['min'] > $r['max']) $inconsistente = true;
            if (isset($rangos[$i + 1]) && $r['max'] + 0.01 < $rangos[$i + 1]['min']) $inconsistente = true;
            foreach (array_slice($rangos, $i + 1) as $otro) if ($r['max'] >= $otro['min']) $inconsistente = true;
        }
        foreach ($puntajes as $p) {
            $indice = null;
            foreach ($rangos as $i=>$r) if ((float)$p >= $r['min'] && (float)$p <= $r['max']) { $indice = $i; break; }
            if ($indice === null) $sinRango++; else $rangos[$indice]['total']++;
        }
        $totalFilas = $filas;
        if (! empty($params['buscar'])) $filas = $filas->filter(fn ($f) => str_contains(mb_strtolower($f->nombre.' '.$f->apellido), mb_strtolower($params['buscar'])));
        if (($params['estado_resultado'] ?? null) === 'finalizado') $filas = $filas->filter(fn ($f) => $f->finalizados > 0);
        if (($params['estado_resultado'] ?? null) === 'en_proceso') $filas = $filas->filter(fn ($f) => $f->procesos > 0 && $f->finalizados === 0);
        $filas = match ($params['orden'] ?? 'nombre') {
            'primer' => $filas->sortByDesc(fn ($f) => $f->primero?->puntaje ?? -1),
            'ultimo' => $filas->sortByDesc(fn ($f) => $f->ultimo?->puntaje ?? -1),
            default => $filas->sortBy(fn ($f) => mb_strtolower($f->apellido.' '.$f->nombre)),
        };
        $page = LengthAwarePaginator::resolveCurrentPage();
        $filas = new LengthAwarePaginator($filas->forPage($page, 10)->values(), $filas->count(), 10, $page, ['path'=>LengthAwarePaginator::resolveCurrentPath(), 'query'=>request()->query()]);
        return compact('filas', 'totalFilas', 'puntajes', 'tiempos', 'duracionPromedio', 'rangos', 'inconsistente', 'sinRango');
    }
}
