@extends('teacher.layout')
@section('title', 'Ficha del estudiante')
@section('content')
<style>
.tabs{display:flex;gap:6px;overflow-x:auto;border-bottom:1px solid #e2dcea;margin:24px 0}.tabs a{padding:12px 15px;white-space:nowrap;color:#6d667d}.tabs a.active{color:#6846a8;border-bottom:3px solid #6846a8;font-weight:700}.section-gap{margin-top:20px}.chart{display:flex;gap:12px;overflow-x:auto;padding:12px 0}.chart-scale{height:180px;display:flex;flex-direction:column;justify-content:space-between;font-size:12px;color:#777}.chart-item{width:100px;flex:none;text-align:center;font-size:12px;overflow-wrap:anywhere}.chart-column{height:180px;display:flex;align-items:flex-end;background:#f4f1fa;border-radius:8px;margin:8px auto;width:44px}.chart-column span{width:100%;background:#8061bb;border-radius:8px 8px 0 0;min-height:3px}.note{background:#f8f5ff;border-radius:10px;padding:14px;color:#5c5270}.decision{border-top:1px solid #ece9f1;padding:16px 0}.decision summary{cursor:pointer;color:#6846a8;font-weight:650}
</style>
<a class="link" href="{{ route('docente.estudiantes.index') }}">← Volver a mis estudiantes</a>
<h1>{{ $estudiante->nombre }} {{ $estudiante->apellido }}</h1><p class="intro">Ficha académica · ID {{ $estudiante->id_estudiante }}</p>
<div class="details"><div class="detail">Cuenta<strong>{{ $estudiante->usuario ? ($estudiante->usuario->estado ? 'Activa' : 'Inactiva') : 'Sin información' }}</strong></div><div class="detail">Nivel inicial<strong>{{ $nivelInicial ?? 'Sin nivel' }}</strong></div><div class="detail">Nivel actual<strong>{{ $estudiante->nivelActual?->nombre ?? 'Sin nivel' }}</strong></div></div>
<nav class="tabs" aria-label="Apartados de la ficha">@foreach(['resumen'=>'Resumen', 'diagnostico'=>'Diagnóstico', 'actividades'=>'Actividades', 'evolucion'=>'Evolución', 'adaptaciones'=>'Adaptaciones'] as $clave => $etiqueta)<a class="{{ $tab === $clave ? 'active' : '' }}" @if($tab === $clave) aria-current="page" @endif href="{{ route('docente.estudiantes.show', ['estudiante' => $estudiante->id_estudiante, 'tab' => $clave]) }}">{{ $etiqueta }}</a>@endforeach</nav>
@include('teacher.tabs.'.$tab)
@endsection
