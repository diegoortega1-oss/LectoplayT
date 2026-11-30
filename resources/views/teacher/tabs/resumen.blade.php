@php($diag = $datos['diagnostico'])
<div class="cards"><div class="card">Actividades distintas<b>{{ $estudiante->actividades_completadas }}</b></div><div class="card">Intentos finalizados<b>{{ $datos['totalIntentos'] }}</b></div><div class="card">Rendimiento promedio<b>{{ $estudiante->rendimiento !== null ? number_format((float)$estudiante->rendimiento, 2, ',', ' ').' %' : 'Sin resultados' }}</b></div><div class="card">Puntos acumulados<b>{{ $datos['puntos'] ?? 'Sin registro' }}</b></div></div>
<section class="panel"><h2>Resumen académico</h2><div class="details">
<div class="detail">Diagnóstico inicial<strong>{{ $diag ? 'Finalizado' : 'No finalizado' }}</strong></div>
<div class="detail">Puntaje diagnóstico<strong>{{ $diag && $diag->puntaje !== null ? number_format((float)$diag->puntaje, 2, ',', ' ').' %' : 'Sin información' }}</strong></div>
<div class="detail">Finalización del diagnóstico<strong>{{ \App\Services\TeacherStudentProgressService::fecha($diag->fecha_fin ?? null) }}</strong></div>
<div class="detail">Última actividad finalizada<strong>{{ $datos['ultimo']->titulo ?? 'Sin actividad finalizada' }}</strong></div>
<div class="detail">Fecha de última actividad<strong>{{ \App\Services\TeacherStudentProgressService::fecha($datos['ultimo']->fecha_fin ?? null) }}</strong></div>
<div class="detail">Última decisión adaptativa<strong>{{ $datos['ultimaAdaptacion']->decision ?? 'Sin decisiones' }}</strong></div>
</div></section>
