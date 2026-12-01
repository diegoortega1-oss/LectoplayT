@extends('teacher.layout')
@section('title', 'Detalle de actividad')
@section('content')
<style>.activity-tabs{display:flex;gap:8px;overflow:auto;border-bottom:1px solid #e2dcea;margin:22px 0}.activity-tabs a{padding:12px;white-space:nowrap}.activity-tabs a.active{border-bottom:3px solid #6846a8;color:#6846a8;font-weight:700}.question{border-top:1px solid #ece9f1;padding:18px 0}.correct{background:#e7f5ed;padding:6px;border-radius:6px}.reading{white-space:pre-wrap;overflow-wrap:anywhere;line-height:1.8}</style>
<a class="link" href="{{ route('docente.actividades.index') }}">← Volver al catálogo</a><h1>{{ $actividad->titulo }}</h1><p class="intro">{{ $actividad->nivel ?? 'Nivel no disponible' }} · {{ $actividad->deleted_at ? 'Retirada · contexto histórico' : ($actividad->estado === 'ACTIVA' ? 'Activa' : 'Inactiva') }} · {{ $actividad->preguntas }} preguntas</p>
<nav class="activity-tabs" aria-label="Apartados de actividad">@foreach(['contenido'=>'Contenido','preguntas'=>'Preguntas','desempeno'=>'Desempeño'] as $clave=>$titulo)<a class="{{ $tab === $clave ? 'active' : '' }}" @if($tab === $clave) aria-current="page" @endif href="{{ route('docente.actividades.show', array_merge(['actividad'=>$actividad->id_actividad],request()->except(['tab','page']),['tab'=>$clave])) }}">{{ $titulo }}</a>@endforeach</nav>
@include('teacher.activities.'.$tab)
@endsection
