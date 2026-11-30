@extends('teacher.layout')
@section('title', 'Mis estudiantes')
@section('content')
<h1>Mis estudiantes</h1><p class="intro">Consulta el avance de tus estudiantes asignados.</p>
<section class="panel"><form class="filters" method="GET" action="{{ route('docente.estudiantes.index') }}">
    <input name="buscar" value="{{ request('buscar') }}" placeholder="Nombre o apellido" aria-label="Buscar por nombre o apellido">
    <select name="nivel" aria-label="Nivel actual"><option value="">Todos los niveles</option>@foreach($niveles as $nivel)<option value="{{ $nivel->id_nivel }}" @selected((string) request('nivel') === (string) $nivel->id_nivel)>{{ $nivel->nombre }}</option>@endforeach</select>
    <select name="diagnostico" aria-label="Estado del diagnóstico"><option value="">Todos los diagnósticos</option><option value="finalizado" @selected(request('diagnostico') === 'finalizado')>Finalizado</option><option value="pendiente" @selected(request('diagnostico') === 'pendiente')>No finalizado</option></select>
    <button class="primary">Buscar</button><a class="link" href="{{ route('docente.estudiantes.index') }}">Limpiar</a>
</form><div class="table-wrap"><table><thead><tr><th>Estudiante</th><th>Cuenta</th><th>Diagnóstico</th><th>Nivel inicial</th><th>Nivel actual</th><th>Actividades</th><th>Rendimiento promedio</th><th></th></tr></thead><tbody>
@forelse($estudiantes as $estudiante)<tr><td>{{ $estudiante->nombre }} {{ $estudiante->apellido }}</td><td>{{ $estudiante->usuario ? ($estudiante->usuario->estado ? 'Activa' : 'Inactiva') : 'Sin información' }}</td><td><span class="badge">{{ $estudiante->diagnostico_id ? 'Finalizado' : 'No finalizado' }}</span></td><td>{{ $nivelesPorId->get($estudiante->nivel_inicial_id)?->nombre ?? 'Sin nivel' }}</td><td>{{ $estudiante->nivelActual?->nombre ?? 'Sin nivel' }}</td><td>{{ $estudiante->actividades_completadas }}</td><td>{{ $estudiante->rendimiento !== null ? number_format((float) $estudiante->rendimiento, 2, ',', ' ').' %' : 'Sin resultados' }}</td><td><a href="{{ route('docente.estudiantes.show', $estudiante->id_estudiante) }}">Ver ficha</a></td></tr>@empty<tr><td colspan="8">No se encontraron estudiantes para los filtros seleccionados.</td></tr>@endforelse
</tbody></table></div><div class="pagination">{{ $estudiantes->links() }}</div></section>
@endsection
