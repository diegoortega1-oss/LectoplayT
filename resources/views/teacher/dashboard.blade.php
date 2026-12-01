@extends('teacher.layout')
@section('title', 'Inicio')
@section('content')
<h1>Hola, {{ $docente->nombre }}</h1><p class="intro">Aquí tienes un resumen de tus estudiantes asignados.</p>
<section class="panel" style="margin-bottom:20px"><div class="row"><div><strong>Alertas académicas activas: {{ $alertasDashboard->count() }}</strong><br><span class="muted">Prioridad alta: {{ $alertasDashboard->where('prioridad', 'ALTA')->count() }}</span></div><a class="link" href="{{ route('docente.alertas') }}">Ver alertas →</a></div></section>
<div class="cards">
    <div class="card">Estudiantes asignados<b>{{ $estudiantes->count() }}</b></div>
    <div class="card">Diagnóstico finalizado<b>{{ $estudiantes->whereNotNull('diagnostico_id')->count() }}</b></div>
    <div class="card">Diagnóstico pendiente<b>{{ $estudiantes->whereNull('diagnostico_id')->count() }}</b></div>
    <div class="card">Con actividades finalizadas<b>{{ $estudiantes->where('actividades_completadas', '>', 0)->count() }}</b></div>
</div>
<div class="grid"><section class="panel"><h2>Niveles actuales</h2>
    @foreach ($niveles as $nivel)
        @php($cantidad = $estudiantes->where('nivel_actual_id', $nivel->id_nivel)->count())
        <div class="row"><span>{{ $nivel->nombre }}</span><strong>{{ $cantidad }}</strong></div><div class="bar"><span style="width: {{ $estudiantes->count() ? 100 * $cantidad / $estudiantes->count() : 0 }}%"></span></div>
    @endforeach
    @php($sinNivel = $estudiantes->whereNull('nivel_actual_id')->count())
    @if($sinNivel)<div class="row"><span>Sin nivel asignado</span><strong>{{ $sinNivel }}</strong></div><div class="bar"><span style="width: {{ 100 * $sinNivel / $estudiantes->count() }}%"></span></div>@endif
</section><section class="panel"><div class="row"><h2>Mis estudiantes</h2><a class="link" href="{{ route('docente.estudiantes.index') }}">Ver todos →</a></div>
    <div class="table-wrap"><table><thead><tr><th>Estudiante</th><th>Nivel actual</th><th>Diagnóstico</th><th></th></tr></thead><tbody>
    @forelse($estudiantes->take(5) as $estudiante)<tr><td>{{ $estudiante->nombre }} {{ $estudiante->apellido }}</td><td>{{ $estudiante->nivelActual?->nombre ?? 'Sin nivel' }}</td><td><span class="badge">{{ $estudiante->diagnostico_id ? 'Finalizado' : 'No finalizado' }}</span></td><td><a href="{{ route('docente.estudiantes.show', $estudiante->id_estudiante) }}">Ver ficha</a></td></tr>@empty<tr><td colspan="4">No tienes estudiantes asignados.</td></tr>@endforelse
    </tbody></table></div></section></div>
@endsection
