<?php

namespace App\Services;

use App\Models\Docente;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TeacherAcademicAlertService
{
    public const TIPOS = [
        'AL01' => 'Diagnóstico pendiente', 'AL02' => 'Sin actividades completadas',
        'AL03' => 'Bajo rendimiento reciente', 'AL04' => 'Descenso de nivel',
        'AL05' => 'Inactividad académica',
    ];

    public function __construct(private TeacherStudentsService $students) {}

    public function generar(Docente $docente, ?Collection $asignados = null): array
    {
        $asignados ??= $this->students->estudiantes($docente)->get();
        $operativos = $asignados->filter(fn ($s) => $s->usuario && $s->usuario->estado && $s->usuario->rol === 'ESTUDIANTE');
        $ids = $operativos->pluck('id_estudiante');
        $ahora = Carbon::now(config('app.timezone'));
        $limite = $ahora->copy()->format('Y-m-d H:i:s');
        $diagnosticos = DB::table('evaluacion as e')->whereIn('e.id_evaluacion', $operativos->pluck('diagnostico_id')->filter())->get(['e.id_evaluacion', 'e.fecha_fin'])->keyBy('id_evaluacion');
        $primeros = DB::table('actividad_intento as i')->join('actividad as a', 'a.id_actividad', '=', 'i.actividad_id')
            ->whereIn('i.estudiante_id', $ids)->where('i.estado', 'FINALIZADO')
            ->whereRaw("i.id_intento = (SELECT p.id_intento FROM actividad_intento p WHERE p.estudiante_id = i.estudiante_id AND p.actividad_id = i.actividad_id AND p.estado = 'FINALIZADO' ORDER BY CASE WHEN p.fecha_fin IS NULL THEN 0 ELSE 1 END, p.fecha_fin, p.id_intento LIMIT 1)")
            ->whereNotNull('i.puntaje')->whereNotNull('i.fecha_fin')->where('i.fecha_fin', '>=', '1000-01-01 00:00:00')->where('i.fecha_fin', '<=', $limite)
            ->where(fn ($q) => $q->whereNull('i.fecha_inicio')->orWhere(fn ($inicio) => $inicio->where('i.fecha_inicio', '>=', '1000-01-01 00:00:00')->whereColumn('i.fecha_fin', '>=', 'i.fecha_inicio')))
            ->orderByDesc('i.fecha_fin')->orderByDesc('i.id_intento')
            ->get(['i.estudiante_id', 'i.puntaje', 'i.fecha_fin', 'a.titulo'])->groupBy('estudiante_id');
        $ultimas = DB::table('actividad_intento as i')->whereIn('i.estudiante_id', $ids)->where('i.estado', 'FINALIZADO')
            ->whereNotNull('i.fecha_fin')->where('i.fecha_fin', '>=', '1000-01-01 00:00:00')->where('i.fecha_fin', '<=', $limite)
            ->where(fn ($q) => $q->whereNull('i.fecha_inicio')->orWhere(fn ($inicio) => $inicio->where('i.fecha_inicio', '>=', '1000-01-01 00:00:00')->whereColumn('i.fecha_fin', '>=', 'i.fecha_inicio')))
            ->selectRaw('i.estudiante_id, MAX(i.fecha_fin) as fecha_fin')->groupBy('i.estudiante_id')->get()->keyBy('estudiante_id');
        $adaptaciones = DB::table('adaptacion_nivel as d')->leftJoin('nivel as anterior', 'anterior.id_nivel', '=', 'd.nivel_anterior_id')->leftJoin('nivel as resultante', 'resultante.id_nivel', '=', 'd.nivel_resultante_id')
            ->whereIn('d.estudiante_id', $ids)->whereRaw('d.id_adaptacion = (SELECT ultima.id_adaptacion FROM adaptacion_nivel ultima WHERE ultima.estudiante_id = d.estudiante_id ORDER BY ultima.fecha DESC, ultima.id_adaptacion DESC LIMIT 1)')
            ->get(['d.estudiante_id', 'd.decision', 'd.fecha', 'd.promedio', 'anterior.nombre as anterior', 'resultante.nombre as resultante'])->keyBy('estudiante_id');
        $alertas = collect();
        $agregar = function ($s, string $tipo, string $prioridad, string $tab, array $detalles, string $orientacion) use ($alertas) {
            $alertas->push(compact('s', 'tipo', 'prioridad', 'tab', 'detalles', 'orientacion'));
        };
        foreach ($operativos as $s) {
            if ($s->diagnostico_id === null) {
                $agregar($s, 'AL01', 'MEDIA', 'diagnostico', ['Diagnóstico inicial no finalizado o sin evaluación válida.'], 'Acompañar al estudiante para completar el diagnóstico inicial.');
            } elseif ((int) $s->actividades_completadas === 0) {
                $fecha = $diagnosticos->get($s->diagnostico_id)?->fecha_fin;
                $agregar($s, 'AL02', 'MEDIA', 'actividades', ['Diagnóstico finalizado: '.TeacherStudentProgressService::fecha($fecha), 'Actividades finalizadas: 0'], 'Conversar sobre cómo iniciar o completar actividades de reforzamiento.');
            }
            $recientes = $primeros->get($s->id_estudiante, collect())->take((int) config('lectoplay_alerts.actividades_recientes'));
            if ($recientes->count() === (int) config('lectoplay_alerts.actividades_recientes') && $recientes->avg('puntaje') < (float) config('lectoplay_alerts.umbral_rendimiento')) {
                $detalles = ['Promedio reciente: '.number_format($recientes->avg('puntaje'), 2, ',', ' ').' %'];
                foreach ($recientes as $r) $detalles[] = $r->titulo.': '.number_format((float) $r->puntaje, 2, ',', ' ').' %';
                $agregar($s, 'AL03', 'ALTA', 'evolucion', $detalles, 'Revisar las actividades y conversar sobre las dificultades de comprensión observadas.');
            }
            $adaptacion = $adaptaciones->get($s->id_estudiante);
            if ($adaptacion && $adaptacion->decision === 'BAJAR') {
                $agregar($s, 'AL04', 'ALTA', 'adaptaciones', ['Última decisión registrada: descenso de '.($adaptacion->anterior ?? 'sin dato').' a '.($adaptacion->resultante ?? 'sin dato'), 'Fecha de decisión: '.TeacherStudentProgressService::fecha($adaptacion->fecha), 'Promedio registrado: '.($adaptacion->promedio === null ? 'Sin dato' : number_format((float) $adaptacion->promedio, 2, ',', ' ').' %')], 'Revisar las actividades consideradas en la última decisión registrada.');
            }
            $ultima = $ultimas->get($s->id_estudiante)?->fecha_fin;
            if ($ultima) {
                $fecha = Carbon::parse($ultima, config('app.timezone'));
                $dias = (int) $fecha->diffInDays($ahora);
                if ($dias >= (int) config('lectoplay_alerts.dias_inactividad')) $agregar($s, 'AL05', 'MEDIA', 'actividades', ['Última actividad finalizada: '.TeacherStudentProgressService::fecha($ultima), 'Días completos transcurridos: '.$dias], 'Consultar si hay dificultades para participar en las actividades.');
            }
        }
        $alertas = $alertas->sortBy(fn ($a) => ($a['prioridad'] === 'ALTA' ? '0' : '1').'|'.$a['tipo'].'|'.mb_strtolower($a['s']->apellido.'|'.$a['s']->nombre).'|'.str_pad((string) $a['s']->id_estudiante, 20, '0', STR_PAD_LEFT))->values();
        return ['alertas' => $alertas, 'asignados' => $asignados->count(), 'operativos' => $operativos->count()];
    }
}
