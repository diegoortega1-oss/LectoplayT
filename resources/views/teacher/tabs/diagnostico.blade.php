<section class="panel"><h2>Diagnóstico inicial</h2>
@if(!$datos['evaluacion'])<p class="empty">No hay un diagnóstico finalizado disponible para este estudiante.</p>@else
@php($evaluacion = $datos['evaluacion']) @php($total = $datos['total'])
<div class="details">
<div class="detail">Cuestionario<strong>{{ $evaluacion->nombre ?? 'No disponible' }}</strong></div>
<div class="detail">Inicio<strong>{{ \App\Services\TeacherStudentProgressService::fecha($evaluacion->fecha) }}</strong></div>
<div class="detail">Finalización<strong>{{ \App\Services\TeacherStudentProgressService::fecha($evaluacion->fecha_fin) }}</strong></div>
<div class="detail">Tiempo transcurrido<strong>{{ \App\Services\TeacherStudentProgressService::duracion($evaluacion->fecha, $evaluacion->fecha_fin) }}</strong></div>
<div class="detail">Puntaje registrado<strong>{{ $evaluacion->puntaje !== null ? number_format((float)$evaluacion->puntaje, 2, ',', ' ').' %' : 'No disponible' }}</strong></div>
<div class="detail">Nota equivalente sobre 20<strong>{{ $evaluacion->puntaje !== null ? number_format((float)$evaluacion->puntaje / 5, 2, ',', ' ') : 'No disponible' }}</strong></div>
<div class="detail">Nivel inicial<strong>{{ $nivelInicial ?? 'Sin nivel' }}</strong></div>
<div class="detail">Preguntas / correctas / incorrectas / sin respuesta válida<strong>{{ $total['total'] }} / {{ $total['correctas'] }} / {{ $total['incorrectas'] }} / {{ $total['omisiones'] }}</strong></div>
</div>
<p class="note">Los conteos usan las preguntas actualmente asociadas al cuestionario y las respuestas registradas; no existe una copia histórica del cuestionario que permita confirmar que no haya cambiado. Preguntas sin dimensión: {{ $datos['sinDimension'] }}.</p>
@if($datos['inconsistente'])<p class="note">Información limitada: hay respuestas ausentes, duplicadas o fuera del cuestionario, o los conteos no coinciden con el puntaje guardado. Respuestas duplicadas por pregunta: {{ $datos['duplicadas'] }}; fuera del cuestionario: {{ $datos['fuera'] }}. El puntaje registrado se conserva.</p>@endif
@if(!$datos['denominadorConfiable'])<p class="note">No se puede determinar un denominador histórico confiable; los porcentajes por dimensión no están disponibles.</p>@endif
<h2 class="section-gap">Desempeño por dimensión</h2>
@foreach($datos['dimensiones'] as $dimension)<div class="section-gap"><div class="row"><strong>{{ $dimension['nombre'] }}</strong><span>{{ $dimension['total'] && $datos['denominadorConfiable'] ? number_format(100 * $dimension['correctas'] / $dimension['total'], 2, ',', ' ').' %' : 'Sin datos disponibles' }}</span></div>
@if($dimension['total'] && $datos['denominadorConfiable'])<div class="bar"><span style="width: {{ 100 * $dimension['correctas'] / $dimension['total'] }}%"></span></div><small>{{ $dimension['total'] }} preguntas · {{ $dimension['correctas'] }} correctas · {{ $dimension['incorrectas'] }} incorrectas · {{ $dimension['omisiones'] }} sin respuesta válida</small>@endif</div>@endforeach
@endif</section>
