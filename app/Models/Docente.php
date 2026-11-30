<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Docente extends Model
{
    protected $table = 'docente';

    protected $primaryKey = 'id_docente';

    protected $fillable = [
        'id_usuario',
        'nombre',
        'apellido',
    ];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }

    public function estudiantes(): BelongsToMany
    {
        return $this->belongsToMany(Estudiante::class, 'docente_estudiante', 'id_docente', 'id_estudiante')
            ->withPivot('estado', 'fecha_asignacion')->withTimestamps();
    }

    public function estudiantesActivos(): BelongsToMany
    {
        return $this->estudiantes()->wherePivot('estado', 'ACTIVA');
    }
}
