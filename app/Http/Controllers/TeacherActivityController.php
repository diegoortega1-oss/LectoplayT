<?php

namespace App\Http\Controllers;

use App\Models\Nivel;
use App\Services\TeacherActivityCatalogService;
use App\Services\TeacherStudentsService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TeacherActivityController extends Controller
{
    public function __construct(private TeacherStudentsService $students, private TeacherActivityCatalogService $catalog) {}

    public function index(Request $request): View
    {
        $docente = $this->students->docente($request->user());
        $params = $request->validate(['buscar' => ['nullable', 'string', 'max:150'], 'nivel' => ['nullable', 'integer', Rule::exists('nivel', 'id_nivel')], 'estado' => ['nullable', Rule::in(['ACTIVA', 'INACTIVA'])], 'page' => ['nullable', 'integer', 'min:1']]);
        $datos = $this->catalog->catalogo($docente, $params);
        $niveles = Nivel::orderBy('rango_min')->orderBy('id_nivel')->get(['id_nivel', 'nombre']);
        return view('teacher.activities.index', compact('docente', 'datos', 'niveles'));
    }

    public function show(Request $request, string $actividad): View
    {
        $docente = $this->students->docente($request->user());
        $params = $request->validate(['tab' => ['sometimes', 'required', Rule::in(['contenido', 'preguntas', 'desempeno'])], 'estudiante' => ['nullable', 'integer', 'min:1'], 'buscar' => ['nullable', 'string', 'max:150'], 'orden' => ['nullable', Rule::in(['nombre', 'primer', 'ultimo'])], 'estado_resultado' => ['nullable', Rule::in(['finalizado', 'en_proceso'])], 'page' => ['nullable', 'integer', 'min:1']]);
        $tab = $params['tab'] ?? 'contenido';
        $actividad = $this->catalog->resolver($docente, $actividad, $params['estudiante'] ?? null);
        $datos = $this->catalog->detalle($docente, $actividad, $tab, $params);
        return view('teacher.activities.show', compact('docente', 'actividad', 'tab', 'datos'));
    }
}
