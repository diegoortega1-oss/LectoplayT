<?php

namespace App\Services;

use App\Models\Estudiante;
use App\Models\Nivel;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** Consultas de solo lectura para un estudiante ya resuelto en el ámbito autorizado. */
class TeacherStudentProgressService
{
    private function diagnosticoActual(Estudiante $estudiante): mixed
    {
        return DB::table('evaluacion')->leftJoin('cuestionario_diagnostico', 'cuestionario_diagnostico.id_cuestionario', '=', 'evaluacion.cuestionario_id')
            ->where('evaluacion.id_evaluacion', $estudiante->diagnostico_id)
            ->where('evaluacion.estudiante_id', $estudiante->id_estudiante)
            ->first(['evaluacion.id_evaluacion', 'evaluacion.cuestionario_id', 'evaluacion.fecha', 'evaluacion.fecha_fin', 'evaluacion.puntaje', 'cuestionario_diagnostico.nombre']);
    }

    public static function fecha(?string $fecha): string
    {
        return $fecha ? Carbon::parse($fecha)->format('d/m/Y H:i') : 'No disponible';
    }

    public static function duracion(?string $inicio, ?string $fin): string
    {
        if (! $inicio || ! $fin || Carbon::parse($fin)->lt(Carbon::parse($inicio))) return 'No disponible';
        $segundos = (int) Carbon::parse($inicio)->diffInSeconds(Carbon::parse($fin));
        return sprintf('%d h %02d min %02d s', intdiv($segundos, 3600), intdiv($segundos % 3600, 60), $segundos % 60);
    }

    public function resumen(Estudiante $estudiante): array
    {
        $intentos = DB::table('actividad_intento')
            ->where('actividad_intento.estudiante_id', $estudiante->id_estudiante)
            ->where('actividad_intento.estado', 'FINALIZADO');
        $ultimo = (clone $intentos)->join('actividad', 'actividad.id_actividad', '=', 'actividad_intento.actividad_id')
            ->orderByRaw('CASE WHEN actividad_intento.fecha_fin IS NULL THEN 1 ELSE 0 END')->orderByDesc('actividad_intento.fecha_fin')->orderByDesc('actividad_intento.id_intento')
            ->first(['actividad.titulo', 'actividad_intento.fecha_fin']);
        return [
            'diagnostico' => $this->diagnosticoActual($estudiante),
            'totalIntentos' => $intentos->count(),
            'ultimo' => $ultimo,
            'puntos' => DB::table('gamificacion')->where('estudiante_id', $estudiante->id_estudiante)->value('puntos'),
            'ultimaAdaptacion' => DB::table('adaptacion_nivel')->where('estudiante_id', $estudiante->id_estudiante)->orderByDesc('fecha')->orderByDesc('id_adaptacion')->first(['decision', 'fecha']),
        ];
    }

    public function diagnostico(Estudiante $estudiante): array
    {
        $evaluacion = $this->diagnosticoActual($estudiante);
        if (! $evaluacion) return ['evaluacion' => null];
        $preguntas = DB::table('pregunta')->where('cuestionario_id', $evaluacion->cuestionario_id)->get(['id_pregunta', 'dimension']);
        $respuestas = DB::table('respuesta')->where('evaluacion_id', $evaluacion->id_evaluacion)->get(['pregunta_id', 'es_correcta']);
        $porPregunta = $respuestas->groupBy('pregunta_id');
        $ids = $preguntas->pluck('id_pregunta');
        $fuera = $respuestas->whereNotIn('pregunta_id', $ids)->count();
        $duplicadas = $porPregunta->filter(fn ($grupo) => $grupo->count() > 1)->count();
        $conteo = function ($grupo) use ($porPregunta) {
            $correctas = $incorrectas = $omisiones = 0;
            foreach ($grupo as $pregunta) {
                $respuestasPregunta = $porPregunta->get($pregunta->id_pregunta, collect());
                if ($respuestasPregunta->count() !== 1 || $respuestasPregunta->first()->es_correcta === null) { $omisiones++; continue; }
                if ((int) $respuestasPregunta->first()->es_correcta === 1) $correctas++; else $incorrectas++;
            }
            return ['total' => $grupo->count(), 'correctas' => $correctas, 'incorrectas' => $incorrectas, 'omisiones' => $omisiones];
        };
        $total = $conteo($preguntas);
        $dimensiones = [];
        foreach (['LITERAL' => 'Comprensión literal', 'INFERENCIAL' => 'Comprensión inferencial', 'CRITICA' => 'Comprensión crítica'] as $clave => $nombre) {
            $dimensiones[] = ['nombre' => $nombre] + $conteo($preguntas->where('dimension', $clave));
        }
        $calculado = $total['total'] ? 100 * $total['correctas'] / $total['total'] : null;
        $inconsistente = $duplicadas || $fuera || $total['omisiones'] || ($calculado !== null && $evaluacion->puntaje !== null && abs($calculado - (float) $evaluacion->puntaje) > 0.02);
        return compact('evaluacion', 'total', 'dimensiones', 'inconsistente', 'duplicadas', 'fuera') + ['sinDimension' => $preguntas->whereNull('dimension')->count(), 'denominadorConfiable' => $preguntas->isNotEmpty() && $fuera === 0];
    }

    public function actividades(Estudiante $estudiante, array $params): array
    {
        $query = DB::table('actividad_intento as i')->join('actividad as a', 'a.id_actividad', '=', 'i.actividad_id')->leftJoin('nivel as n', 'n.id_nivel', '=', 'a.nivel_id')
            ->where('i.estudiante_id', $estudiante->id_estudiante)
            ->select('i.id_intento', 'i.estado', 'i.puntaje', 'i.fecha_inicio', 'i.fecha_fin', 'i.puntos_obtenidos', 'a.id_actividad', 'a.estado as actividad_estado', 'a.titulo', 'n.nombre as nivel')
            ->selectRaw('(SELECT COUNT(*) FROM actividad_intento anterior WHERE anterior.estudiante_id = i.estudiante_id AND anterior.actividad_id = i.actividad_id AND (anterior.fecha_inicio < i.fecha_inicio OR (anterior.fecha_inicio = i.fecha_inicio AND anterior.id_intento <= i.id_intento))) AS numero');
        if (! empty($params['titulo'])) $query->where('a.titulo', 'like', '%'.$params['titulo'].'%');
        if (! empty($params['nivel_actividad'])) $query->where('a.nivel_id', $params['nivel_actividad']);
        if (! empty($params['estado'])) $query->where('i.estado', $params['estado']);
        if (! empty($params['desde'])) $query->whereDate('i.fecha_inicio', '>=', $params['desde']);
        if (! empty($params['hasta'])) $query->whereDate('i.fecha_inicio', '<=', $params['hasta']);
        return ['intentos' => $query->orderByDesc('i.fecha_inicio')->orderByDesc('i.id_intento')->paginate(10)->withQueryString(), 'niveles' => Nivel::orderBy('rango_min')->get(['id_nivel', 'nombre'])];
    }

    public function evolucion(Estudiante $estudiante): array
    {
        $serie = DB::table('actividad_intento as i')->join('actividad as a', 'a.id_actividad', '=', 'i.actividad_id')->leftJoin('nivel as n', 'n.id_nivel', '=', 'a.nivel_id')
            ->where('i.estudiante_id', $estudiante->id_estudiante)->where('i.estado', 'FINALIZADO')
            ->whereRaw("i.id_intento = (SELECT primero.id_intento FROM actividad_intento primero WHERE primero.estudiante_id = i.estudiante_id AND primero.actividad_id = i.actividad_id AND primero.estado = 'FINALIZADO' ORDER BY CASE WHEN primero.fecha_fin IS NULL THEN 0 ELSE 1 END, primero.fecha_fin, primero.id_intento LIMIT 1)")
            ->orderByRaw('CASE WHEN i.fecha_fin IS NULL THEN 0 ELSE 1 END')->orderBy('i.fecha_fin')->orderBy('i.id_intento')
            ->get(['i.actividad_id', 'i.puntaje', 'i.fecha_fin', 'a.titulo', 'n.nombre as nivel']);
        $disponibles = $serie->whereNotNull('puntaje')->values();
        return ['serie' => $serie, 'disponibles' => $disponibles];
    }

    public function adaptaciones(Estudiante $estudiante): array
    {
        $decisiones = DB::table('adaptacion_nivel as d')->leftJoin('nivel as anterior', 'anterior.id_nivel', '=', 'd.nivel_anterior_id')->leftJoin('nivel as resultante', 'resultante.id_nivel', '=', 'd.nivel_resultante_id')
            ->where('d.estudiante_id', $estudiante->id_estudiante)->orderBy('d.fecha')->orderBy('d.id_adaptacion')
            ->get(['d.id_adaptacion', 'd.fecha', 'd.decision', 'd.promedio', 'anterior.nombre as anterior', 'resultante.nombre as resultante']);
        $detalles = DB::table('adaptacion_nivel_actividad as detalle')->leftJoin('actividad as a', 'a.id_actividad', '=', 'detalle.actividad_id')
            ->where('detalle.estudiante_id', $estudiante->id_estudiante)->whereIn('detalle.adaptacion_id', $decisiones->pluck('id_adaptacion'))
            ->orderBy('detalle.actividad_id')->get(['detalle.adaptacion_id', 'detalle.intento_id', 'detalle.puntaje', 'a.titulo'])->groupBy('adaptacion_id');
        return compact('decisiones', 'detalles');
    }
}
