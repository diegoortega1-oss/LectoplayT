<?php

namespace App\Services;

use App\Models\Docente;
use App\Models\Nivel;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TeacherGroupProgressService
{
    public function __construct(private TeacherStudentsService $students) {}

    public function consultar(Docente $docente, string $tab, array $params): array
    {
        $opciones = $this->students->estudiantes($docente)->orderBy('estudiante.apellido')->orderBy('estudiante.nombre')->get();
        $grupo = $opciones->filter(fn ($s) => (empty($params['nivel']) || (int) $s->nivel_actual_id === (int) $params['nivel']) && (empty($params['estudiante']) || (int) $s->id_estudiante === (int) $params['estudiante']))->values();
        $niveles = Nivel::query()->orderBy('rango_min')->orderBy('id_nivel')->get(['id_nivel', 'nombre']);
        $ids = $grupo->pluck('id_estudiante');
        $datos = compact('grupo', 'opciones', 'niveles');
        return $datos + match ($tab) {
            'resumen' => $this->resumen($grupo, $niveles, $params),
            'comprension' => $this->comprension($grupo, $params),
            'evolucion' => $this->evolucion($ids, $params),
            'participacion' => $this->participacion($grupo, $params),
        };
    }

    private function fecha($query, string $columna, array $params): void
    {
        if (! empty($params['desde'])) $query->whereDate($columna, '>=', $params['desde']);
        if (! empty($params['hasta'])) $query->whereDate($columna, '<=', $params['hasta']);
    }

    private function primeros(Collection $ids): mixed
    {
        return DB::table('actividad_intento as i')->whereIn('i.estudiante_id', $ids)->where('i.estado', 'FINALIZADO')
            ->whereRaw("i.id_intento = (SELECT primero.id_intento FROM actividad_intento primero WHERE primero.estudiante_id = i.estudiante_id AND primero.actividad_id = i.actividad_id AND primero.estado = 'FINALIZADO' ORDER BY CASE WHEN primero.fecha_fin IS NULL THEN 0 ELSE 1 END, primero.fecha_fin, primero.id_intento LIMIT 1)");
    }

    private function eventos(Collection $ids, array $params): array
    {
        $primeros = $this->primeros($ids);
        $sinFecha = (clone $primeros)->whereNull('i.fecha_fin')->count();
        if (! empty($params['desde']) || ! empty($params['hasta'])) $this->fecha($primeros, 'i.fecha_fin', $params);
        $primeros = $primeros->get(['i.estudiante_id', 'i.actividad_id', 'i.puntaje', 'i.fecha_fin']);
        $finalizados = DB::table('actividad_intento as i')->whereIn('i.estudiante_id', $ids)->where('i.estado', 'FINALIZADO');
        $this->fecha($finalizados, 'i.fecha_fin', $params);
        $procesos = DB::table('actividad_intento as i')->whereIn('i.estudiante_id', $ids)->where('i.estado', 'EN_PROCESO');
        $this->fecha($procesos, 'i.fecha_inicio', $params);
        $finalizados = $finalizados->selectRaw('i.estudiante_id, COUNT(*) as total, COUNT(DISTINCT i.actividad_id) as actividades')->groupBy('i.estudiante_id')->get()->keyBy('estudiante_id');
        return ['primeros' => $primeros, 'sinFecha' => $sinFecha, 'finalizados' => $finalizados, 'procesos' => $procesos->count()];
    }

    private function filas(Collection $grupo, array $eventos): Collection
    {
        $puntajes = $eventos['primeros']->whereNotNull('puntaje')->groupBy('estudiante_id');
        return $grupo->map(function ($s) use ($eventos, $puntajes) {
            $final = $eventos['finalizados']->get($s->id_estudiante);
            $s->grupo_intentos = $final->total ?? 0;
            $s->grupo_actividades = $final->actividades ?? 0;
            $s->grupo_rendimiento = $puntajes->has($s->id_estudiante) ? $puntajes->get($s->id_estudiante)->avg('puntaje') : null;
            return $s;
        });
    }

    private function paginar(Collection $items, array $params): LengthAwarePaginator
    {
        if (! empty($params['buscar'])) {
            $buscar = mb_strtolower($params['buscar']);
            $items = $items->filter(fn ($s) => str_contains(mb_strtolower($s->nombre.' '.$s->apellido), $buscar));
        }
        $orden = $params['orden'] ?? 'nombre';
        $items = match ($orden) {
            'actividades' => $items->sortByDesc('grupo_actividades'),
            'rendimiento' => $items->sortByDesc(fn ($s) => $s->grupo_rendimiento ?? -1),
            default => $items->sortBy(fn ($s) => mb_strtolower($s->apellido.' '.$s->nombre)),
        };
        $page = LengthAwarePaginator::resolveCurrentPage();
        return new LengthAwarePaginator($items->forPage($page, 10)->values(), $items->count(), 10, $page, ['path' => LengthAwarePaginator::resolveCurrentPath(), 'query' => request()->query()]);
    }

    private function resumen(Collection $grupo, Collection $niveles, array $params): array
    {
        $eventos = $this->eventos($grupo->pluck('id_estudiante'), $params);
        $filas = $this->filas($grupo, $eventos);
        $orden = $niveles->pluck('id_nivel')->values()->flip();
        $comparables = $filas->filter(fn ($s) => $s->diagnostico_id !== null && $orden->has($s->nivel_inicial_id) && $orden->has($s->nivel_actual_id));
        $distribucion = $niveles->map(fn ($n) => ['nombre' => $n->nombre, 'actual' => $filas->where('nivel_actual_id', $n->id_nivel)->count(), 'inicialComparado' => $comparables->where('nivel_inicial_id', $n->id_nivel)->count(), 'actualComparado' => $comparables->where('nivel_actual_id', $n->id_nivel)->count()]);
        $cambios = ['superior' => 0, 'igual' => 0, 'inferior' => 0];
        foreach ($comparables as $s) {
            $diferencia = $orden[$s->nivel_actual_id] - $orden[$s->nivel_inicial_id];
            $cambios[$diferencia > 0 ? 'superior' : ($diferencia < 0 ? 'inferior' : 'igual')]++;
        }
        return ['filas' => $this->paginar($filas, $params), 'eventos' => $eventos, 'rendimientos' => $filas->whereNotNull('grupo_rendimiento'), 'conActividad' => $filas->where('grupo_actividades', '>', 0)->count(), 'totalActividades' => $filas->sum('grupo_actividades'), 'distribucion' => $distribucion, 'sinNivel' => $filas->whereNull('nivel_actual_id')->count(), 'comparables' => $comparables->count(), 'excluidosComparacion' => $filas->count() - $comparables->count(), 'cambios' => $cambios];
    }

    private function comprension(Collection $grupo, array $params): array
    {
        $evaluaciones = DB::table('evaluacion')->whereIn('id_evaluacion', $grupo->pluck('diagnostico_id')->filter());
        $this->fecha($evaluaciones, 'fecha_fin', $params);
        $evaluaciones = $evaluaciones->get(['id_evaluacion', 'estudiante_id', 'cuestionario_id', 'puntaje'])->keyBy('estudiante_id');
        $preguntas = DB::table('pregunta')->whereIn('cuestionario_id', $evaluaciones->pluck('cuestionario_id')->unique())->get(['id_pregunta', 'cuestionario_id', 'dimension'])->groupBy('cuestionario_id');
        $respuestas = DB::table('respuesta')->whereIn('evaluacion_id', $evaluaciones->pluck('id_evaluacion'))->get(['evaluacion_id', 'pregunta_id', 'es_correcta'])->groupBy('evaluacion_id');
        $excluidos = 0;
        $filas = $grupo->map(function ($s) use ($evaluaciones, $preguntas, $respuestas, &$excluidos) {
            $dimensiones = ['LITERAL' => null, 'INFERENCIAL' => null, 'CRITICA' => null];
            $s->dimensiones = $dimensiones;
            $evaluacion = $evaluaciones->get($s->id_estudiante);
            $s->puntaje_diagnostico = $evaluacion->puntaje ?? null;
            if (! $evaluacion) return $s;
            $qs = $preguntas->get($evaluacion->cuestionario_id, collect());
            $rs = $respuestas->get($evaluacion->id_evaluacion, collect());
            if ($qs->isEmpty() || $rs->whereNotIn('pregunta_id', $qs->pluck('id_pregunta'))->isNotEmpty()) { $excluidos++; return $s; }
            $porPregunta = $rs->groupBy('pregunta_id');
            foreach (array_keys($dimensiones) as $dim) {
                $preguntasDimension = $qs->where('dimension', $dim);
                if ($preguntasDimension->isEmpty()) continue;
                $correctas = $preguntasDimension->filter(function ($q) use ($porPregunta) {
                    $r = $porPregunta->get($q->id_pregunta, collect());
                    return $r->count() === 1 && $r->first()->es_correcta !== null && (int) $r->first()->es_correcta === 1;
                })->count();
                $dimensiones[$dim] = 100 * $correctas / $preguntasDimension->count();
            }
            $s->dimensiones = $dimensiones;
            return $s;
        });
        $dimensiones = [];
        foreach (['LITERAL' => 'Literal', 'INFERENCIAL' => 'Inferencial', 'CRITICA' => 'Crítica'] as $clave => $nombre) {
            $valores = $filas->map(fn ($s) => $s->dimensiones[$clave])->filter(fn ($v) => $v !== null);
            $dimensiones[] = ['nombre' => $nombre, 'promedio' => $valores->isEmpty() ? null : $valores->avg(), 'cantidad' => $valores->count()];
        }
        return ['filas' => $this->paginar($filas, $params), 'dimensiones' => $dimensiones, 'diagnosticosPeriodo' => $evaluaciones->count(), 'diagnosticosActuales' => $grupo->whereNotNull('diagnostico_id')->count(), 'excluidosHistoricos' => $excluidos];
    }

    private function evolucion(Collection $ids, array $params): array
    {
        $query = $this->primeros($ids);
        $sinFecha = (clone $query)->whereNull('i.fecha_fin')->count();
        $sinPuntaje = (clone $query)->whereNull('i.puntaje')->count();
        $query->whereNotNull('i.fecha_fin')->whereNotNull('i.puntaje');
        $this->fecha($query, 'i.fecha_fin', $params);
        $puntos = $query->get(['i.estudiante_id', 'i.puntaje', 'i.fecha_fin']);
        $semanas = $puntos->groupBy(fn ($p) => Carbon::parse($p->fecha_fin, config('app.timezone'))->startOfWeek(Carbon::MONDAY)->format('Y-m-d'))->sortKeys()->map(function ($items, $semana) {
            $medias = $items->groupBy('estudiante_id')->map(fn ($estudiante) => $estudiante->avg('puntaje'));
            return ['inicio' => $semana, 'fin' => Carbon::parse($semana)->addDays(6)->format('Y-m-d'), 'promedio' => $medias->avg(), 'participantes' => $medias->count(), 'resultados' => $items->count()];
        })->values();
        return compact('semanas', 'sinFecha', 'sinPuntaje');
    }

    private function participacion(Collection $grupo, array $params): array
    {
        $ids = $grupo->pluck('id_estudiante');
        $eventos = $this->eventos($ids, $params);
        $filas = $this->filas($grupo, $eventos);
        $base = DB::table('adaptacion_nivel as d')->whereIn('d.estudiante_id', $ids);
        $this->fecha($base, 'd.fecha', $params);
        $stats = (clone $base)->selectRaw("COUNT(*) as total, COUNT(DISTINCT d.estudiante_id) as estudiantes, COALESCE(SUM(CASE WHEN d.decision = 'SUBIR' THEN 1 ELSE 0 END), 0) as subir, COALESCE(SUM(CASE WHEN d.decision = 'BAJAR' THEN 1 ELSE 0 END), 0) as bajar, COALESCE(SUM(CASE WHEN d.decision = 'MANTENER' THEN 1 ELSE 0 END), 0) as mantener")->first();
        $recientes = (clone $base)->join('estudiante as e', 'e.id_estudiante', '=', 'd.estudiante_id')
            ->leftJoin('nivel as na', 'na.id_nivel', '=', 'd.nivel_anterior_id')->leftJoin('nivel as nr', 'nr.id_nivel', '=', 'd.nivel_resultante_id')
            ->orderByDesc('d.fecha')->orderByDesc('d.id_adaptacion')->limit(20)->get(['d.estudiante_id', 'd.fecha', 'd.decision', 'd.promedio', 'e.nombre', 'e.apellido', 'na.nombre as anterior', 'nr.nombre as resultante']);
        return compact('eventos', 'filas', 'stats', 'recientes');
    }
}
