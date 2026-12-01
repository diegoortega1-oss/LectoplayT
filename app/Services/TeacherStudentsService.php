<?php

namespace App\Services;

use App\Models\Docente;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

class TeacherStudentsService
{
    public function docente(Usuario $usuario): Docente
    {
        return $usuario->docente()->firstOrFail();
    }

    /** All student data is rooted in the authenticated teacher's active assignments. */
    public function estudiantes(Docente $docente): BelongsToMany
    {
        $diagnostico = DB::table('evaluacion')
            ->whereColumn('evaluacion.estudiante_id', 'estudiante.id_estudiante')
            ->where('evaluacion.tipo', 'DIAGNOSTICA')->where('evaluacion.estado', 'FINALIZADA')
            ->whereNotNull('evaluacion.cuestionario_id')->whereNotNull('evaluacion.fecha_fin')
            ->orderByDesc('evaluacion.fecha_fin')->orderByDesc('evaluacion.id_evaluacion');

        $primeros = DB::table('actividad_intento as intento')
            ->whereColumn('intento.estudiante_id', 'estudiante.id_estudiante')
            ->where('intento.estado', 'FINALIZADO')
            ->whereRaw("intento.id_intento = (SELECT primero.id_intento FROM actividad_intento primero WHERE primero.estudiante_id = intento.estudiante_id AND primero.actividad_id = intento.actividad_id AND primero.estado = 'FINALIZADO' ORDER BY CASE WHEN primero.fecha_fin IS NULL THEN 0 ELSE 1 END, primero.fecha_fin, primero.id_intento LIMIT 1)");

        return $docente->estudiantesActivos()
            ->select('estudiante.id_estudiante', 'estudiante.id_usuario', 'estudiante.nombre', 'estudiante.apellido', 'estudiante.nivel_actual_id')
            ->with(['usuario:id_usuario,estado,rol', 'nivelActual:id_nivel,nombre'])
            ->selectSub((clone $diagnostico)->select('evaluacion.id_evaluacion')->limit(1), 'diagnostico_id')
            ->selectSub((clone $diagnostico)->select('evaluacion.nivel_id')->limit(1), 'nivel_inicial_id')
            ->selectSub((clone $primeros)->selectRaw('COUNT(*)'), 'actividades_completadas')
            ->selectSub((clone $primeros)->selectRaw('AVG(intento.puntaje)'), 'rendimiento');
    }
}
