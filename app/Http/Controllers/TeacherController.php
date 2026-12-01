<?php

namespace App\Http\Controllers;

use App\Models\Nivel;
use App\Services\TeacherStudentsService;
use App\Services\TeacherStudentProgressService;
use App\Services\TeacherGroupProgressService;
use App\Services\TeacherAcademicAlertService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TeacherController extends Controller
{
    public function __construct(private TeacherStudentsService $service) {}

    public function dashboard(Request $request, TeacherAcademicAlertService $alerts): View
    {
        $docente = $this->service->docente($request->user());
        $estudiantes = $this->service->estudiantes($docente)->orderBy('estudiante.apellido')->orderBy('estudiante.nombre')->get();
        $niveles = Nivel::query()->orderBy('rango_min')->get(['id_nivel', 'nombre']);
        $alertasDashboard = $alerts->generar($docente, $estudiantes)['alertas'];

        return view('teacher.dashboard', compact('docente', 'estudiantes', 'niveles', 'alertasDashboard'));
    }

    public function index(Request $request): View
    {
        $docente = $this->service->docente($request->user());
        $query = $this->service->estudiantes($docente);
        if ($busqueda = trim((string) $request->query('buscar', ''))) {
            $query->where(function ($q) use ($busqueda) {
                $q->where('estudiante.nombre', 'like', '%'.$busqueda.'%')->orWhere('estudiante.apellido', 'like', '%'.$busqueda.'%');
            });
        }
        if ($request->filled('nivel')) {
            $query->where('estudiante.nivel_actual_id', $request->query('nivel'));
        }
        $diagnostico = fn ($q) => $q->where('evaluacion.tipo', 'DIAGNOSTICA')->where('evaluacion.estado', 'FINALIZADA')->whereNotNull('evaluacion.cuestionario_id')->whereNotNull('evaluacion.fecha_fin');
        if ($request->query('diagnostico') === 'finalizado') {
            $query->whereHas('evaluaciones', $diagnostico);
        } elseif ($request->query('diagnostico') === 'pendiente') {
            $query->whereDoesntHave('evaluaciones', $diagnostico);
        }
        $estudiantes = $query->orderBy('estudiante.apellido')->orderBy('estudiante.nombre')->paginate(10)->withQueryString();
        $niveles = Nivel::query()->orderBy('rango_min')->get(['id_nivel', 'nombre']);
        $nivelesPorId = $niveles->keyBy('id_nivel');

        return view('teacher.index', compact('docente', 'estudiantes', 'niveles', 'nivelesPorId'));
    }

    public function show(Request $request, string $estudiante, TeacherStudentProgressService $progress): View
    {
        $docente = $this->service->docente($request->user());
        $estudiante = $this->service->estudiantes($docente)->where('estudiante.id_estudiante', $estudiante)->firstOrFail();
        $nivelInicial = Nivel::query()->whereKey($estudiante->nivel_inicial_id)->value('nombre');
        $params = $request->validate([
            'tab' => ['sometimes', 'required', Rule::in(['resumen', 'diagnostico', 'actividades', 'evolucion', 'adaptaciones'])],
            'titulo' => ['nullable', 'string', 'max:150'],
            'nivel_actividad' => ['nullable', 'integer', Rule::exists('nivel', 'id_nivel')],
            'estado' => ['nullable', Rule::in(['FINALIZADO', 'EN_PROCESO'])],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('desde'), ['after_or_equal:desde'])],
        ]);
        $tab = $params['tab'] ?? 'resumen';
        $datos = match ($tab) {
            'resumen' => $progress->resumen($estudiante),
            'diagnostico' => $progress->diagnostico($estudiante),
            'actividades' => $progress->actividades($estudiante, $params),
            'evolucion' => $progress->evolucion($estudiante),
            'adaptaciones' => $progress->adaptaciones($estudiante),
        };

        return view('teacher.show', compact('docente', 'estudiante', 'nivelInicial', 'tab', 'datos'));
    }

    public function seguimiento(Request $request, TeacherGroupProgressService $group): View
    {
        $docente = $this->service->docente($request->user());
        $params = $request->validate([
            'tab' => ['sometimes', 'required', Rule::in(['resumen', 'comprension', 'evolucion', 'participacion'])],
            'nivel' => ['nullable', 'integer', Rule::exists('nivel', 'id_nivel')],
            'estudiante' => ['nullable', 'integer', 'min:1'],
            'buscar' => ['nullable', 'string', 'max:150'],
            'orden' => ['nullable', Rule::in(['nombre', 'actividades', 'rendimiento'])],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('desde'), ['after_or_equal:desde'])],
        ]);
        $tab = $params['tab'] ?? 'resumen';
        $datos = $group->consultar($docente, $tab, $params);
        return view('teacher.group.show', compact('docente', 'tab', 'datos', 'params'));
    }

    public function alertas(Request $request, TeacherAcademicAlertService $service): View
    {
        $docente = $this->service->docente($request->user());
        $params = $request->validate([
            'buscar' => ['nullable', 'string', 'max:150'],
            'tipo' => ['nullable', Rule::in(array_keys(TeacherAcademicAlertService::TIPOS))],
            'prioridad' => ['nullable', Rule::in(['ALTA', 'MEDIA'])],
            'nivel' => ['nullable', 'integer', Rule::exists('nivel', 'id_nivel')],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $resultado = $service->generar($docente);
        $todas = $resultado['alertas'];
        $filtradas = $todas->filter(function ($a) use ($params) {
            $s = $a['s'];
            return (empty($params['buscar']) || str_contains(mb_strtolower($s->nombre.' '.$s->apellido), mb_strtolower($params['buscar'])))
                && (empty($params['tipo']) || $a['tipo'] === $params['tipo'])
                && (empty($params['prioridad']) || $a['prioridad'] === $params['prioridad'])
                && (empty($params['nivel']) || (string) $s->nivel_actual_id === (string) $params['nivel']);
        })->values();
        $page = LengthAwarePaginator::resolveCurrentPage();
        $alertas = new LengthAwarePaginator($filtradas->forPage($page, 10), $filtradas->count(), 10, $page, ['path' => LengthAwarePaginator::resolveCurrentPath(), 'query' => $request->query()]);
        $niveles = Nivel::query()->orderBy('rango_min')->get(['id_nivel', 'nombre']);
        return view('teacher.alertas', compact('docente', 'resultado', 'todas', 'alertas', 'niveles'));
    }
}
