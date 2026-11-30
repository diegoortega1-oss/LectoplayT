<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use Tests\TestCase;

class TeacherModuleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Fail before any schema operation unless the effective connection is isolated.
        if (! app()->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
            || DB::connection()->getPdo()->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
            throw new \RuntimeException('Las pruebas docentes requieren SQLite en memoria.');
        }
        Schema::create('usuario', function (Blueprint $t) { $t->id('id_usuario'); $t->string('usuario'); $t->string('password_hash'); $t->string('rol'); $t->boolean('estado'); $t->softDeletes(); $t->timestamps(); });
        Schema::create('docente', function (Blueprint $t) { $t->id('id_docente'); $t->unsignedBigInteger('id_usuario'); $t->string('nombre'); $t->string('apellido'); $t->timestamps(); });
        Schema::create('nivel', function (Blueprint $t) { $t->id('id_nivel'); $t->string('nombre'); $t->integer('rango_min'); $t->timestamps(); });
        Schema::create('estudiante', function (Blueprint $t) { $t->id('id_estudiante'); $t->unsignedBigInteger('id_usuario'); $t->string('nombre'); $t->string('apellido'); $t->unsignedBigInteger('nivel_actual_id')->nullable(); $t->timestamps(); });
        Schema::create('docente_estudiante', function (Blueprint $t) { $t->unsignedBigInteger('id_docente'); $t->unsignedBigInteger('id_estudiante'); $t->string('estado'); $t->dateTime('fecha_asignacion')->nullable(); $t->timestamps(); $t->primary(['id_docente', 'id_estudiante']); });
        Schema::create('evaluacion', function (Blueprint $t) { $t->id('id_evaluacion'); $t->unsignedBigInteger('estudiante_id'); $t->unsignedBigInteger('cuestionario_id')->nullable(); $t->string('tipo'); $t->string('estado')->nullable(); $t->dateTime('fecha')->nullable(); $t->dateTime('fecha_fin')->nullable(); $t->decimal('puntaje')->nullable(); $t->unsignedBigInteger('nivel_id')->nullable(); $t->timestamps(); });
        Schema::create('actividad_intento', function (Blueprint $t) { $t->id('id_intento'); $t->unsignedBigInteger('estudiante_id'); $t->unsignedBigInteger('actividad_id'); $t->string('estado'); $t->decimal('puntaje')->nullable(); $t->dateTime('fecha_inicio')->nullable(); $t->dateTime('fecha_fin')->nullable(); $t->integer('puntos_obtenidos')->nullable(); $t->timestamps(); });
        Schema::create('actividad', function (Blueprint $t) { $t->id('id_actividad'); $t->unsignedBigInteger('nivel_id'); $t->string('titulo'); $t->string('estado')->default('ACTIVA'); $t->softDeletes(); });
        Schema::create('cuestionario_diagnostico', function (Blueprint $t) { $t->id('id_cuestionario'); $t->string('nombre'); });
        Schema::create('pregunta', function (Blueprint $t) { $t->id('id_pregunta'); $t->unsignedBigInteger('cuestionario_id'); $t->string('dimension')->nullable(); });
        Schema::create('respuesta', function (Blueprint $t) { $t->id('id_respuesta'); $t->unsignedBigInteger('evaluacion_id'); $t->unsignedBigInteger('pregunta_id'); $t->boolean('es_correcta')->nullable(); });
        Schema::create('gamificacion', function (Blueprint $t) { $t->id('id_gamificacion'); $t->unsignedBigInteger('estudiante_id'); $t->integer('puntos'); });
        Schema::create('adaptacion_nivel', function (Blueprint $t) { $t->id('id_adaptacion'); $t->unsignedBigInteger('estudiante_id'); $t->unsignedBigInteger('nivel_anterior_id'); $t->unsignedBigInteger('nivel_resultante_id'); $t->string('decision'); $t->decimal('promedio'); $t->dateTime('fecha'); });
        Schema::create('adaptacion_nivel_actividad', function (Blueprint $t) { $t->unsignedBigInteger('adaptacion_id'); $t->unsignedBigInteger('estudiante_id'); $t->unsignedBigInteger('actividad_id'); $t->unsignedBigInteger('intento_id'); $t->decimal('puntaje'); });
        DB::table('nivel')->insert([['id_nivel' => 1, 'nombre' => 'Básico', 'rango_min' => 0], ['id_nivel' => 2, 'nombre' => 'Intermedio', 'rango_min' => 50]]);
        DB::table('actividad')->insert([['id_actividad' => 1, 'nivel_id' => 1, 'titulo' => 'Lectura uno'], ['id_actividad' => 2, 'nivel_id' => 2, 'titulo' => 'Lectura dos'], ['id_actividad' => 3, 'nivel_id' => 1, 'titulo' => 'Lectura tres']]);
        DB::table('cuestionario_diagnostico')->insert(['id_cuestionario' => 1, 'nombre' => 'Cuestionario inicial']);
    }

    private function user(string $role, bool $active = true): Usuario
    {
        static $number = 0;
        return Usuario::create(['usuario' => 'test'.++$number, 'password_hash' => 'password', 'rol' => $role, 'estado' => $active]);
    }

    private function teacher(): Usuario
    {
        $user = $this->user('DOCENTE');
        DB::table('docente')->insert(['id_docente' => 1, 'id_usuario' => $user->id_usuario, 'nombre' => 'Ana', 'apellido' => 'Docente']);
        return $user;
    }

    private function student(string $name, string $assignment, ?int $level = null): int
    {
        $user = $this->user('ESTUDIANTE');
        $id = DB::table('estudiante')->insertGetId(['id_usuario' => $user->id_usuario, 'nombre' => $name, 'apellido' => 'Prueba', 'nivel_actual_id' => $level]);
        if ($assignment !== '') DB::table('docente_estudiante')->insert(['id_docente' => 1, 'id_estudiante' => $id, 'estado' => $assignment]);
        return $id;
    }

    public function test_access_requires_active_teacher_with_profile(): void
    {
        $this->get('/docente')->assertRedirect('/login');
        foreach (['ESTUDIANTE', 'ADMINISTRADOR'] as $role) {
            $this->actingAs($this->user($role))->get('/docente/estudiantes')->assertForbidden();
        }
        $this->actingAs($this->user('DOCENTE', false))->get('/docente')->assertRedirect('/login');
        $this->actingAs($this->user('DOCENTE'))->get('/docente')->assertNotFound();
        $this->actingAs($this->teacher())->get('/docente')->assertOk()->assertSee('No tienes estudiantes asignados');
    }

    public function test_summary_selects_latest_finished_activity_when_both_tables_have_status(): void
    {
        $teacher = $this->teacher();
        $student = $this->student('Prueba', 'ACTIVA');
        DB::table('actividad')->where('id_actividad', 1)->update(['estado' => 'ACTIVA']);
        DB::table('actividad_intento')->insert([
            ['estudiante_id' => $student, 'actividad_id' => 1, 'estado' => 'FINALIZADO', 'puntaje' => 75, 'fecha_inicio' => '2026-01-01 10:00:00', 'fecha_fin' => '2026-01-01 10:10:00'],
            ['estudiante_id' => $student, 'actividad_id' => 2, 'estado' => 'EN_PROCESO', 'puntaje' => null, 'fecha_inicio' => '2026-01-02 10:00:00', 'fecha_fin' => null],
        ]);

        $this->actingAs($teacher)->get("/docente/estudiantes/$student?tab=resumen")
            ->assertOk()
            ->assertSeeInOrder(['Intentos finalizados', '1'])
            ->assertSeeInOrder(['Última actividad finalizada', 'Lectura uno']);
    }

    public function test_scope_indicators_filters_and_first_attempt_average(): void
    {
        $teacher = $this->teacher();
        $a = $this->student('Alma', 'ACTIVA', 2);
        $b = $this->student('Bruno', 'ACTIVA');
        $inactive = $this->student('Inactivo', 'INACTIVA', 1);
        $other = $this->student('Ajeno', '', 1);
        DB::table('evaluacion')->insert(['estudiante_id' => $a, 'cuestionario_id' => 1, 'tipo' => 'DIAGNOSTICA', 'estado' => 'FINALIZADA', 'fecha_fin' => '2026-01-01 10:00:00', 'nivel_id' => 1]);
        DB::table('actividad_intento')->insert([
            ['estudiante_id' => $a, 'actividad_id' => 1, 'estado' => 'FINALIZADO', 'puntaje' => 100, 'fecha_fin' => '2026-01-02'],
            ['estudiante_id' => $a, 'actividad_id' => 1, 'estado' => 'FINALIZADO', 'puntaje' => 0, 'fecha_fin' => null],
            ['estudiante_id' => $a, 'actividad_id' => 2, 'estado' => 'FINALIZADO', 'puntaje' => 50, 'fecha_fin' => '2026-01-03'],
            ['estudiante_id' => $b, 'actividad_id' => 3, 'estado' => 'EN_PROCESO', 'puntaje' => null, 'fecha_fin' => null],
        ]);
        $this->actingAs($teacher)->get('/docente')->assertOk()->assertSeeInOrder(['Estudiantes asignados', '2', 'Diagnóstico finalizado', '1', 'Diagnóstico pendiente', '1', 'Con actividades finalizadas', '1'])->assertSee('Alma')->assertSee('Bruno')->assertDontSee('Inactivo')->assertDontSee('Ajeno');
        $this->get('/docente/estudiantes')->assertOk()->assertSee('25,00 %')->assertSee('Sin resultados')->assertDontSee('Inactivo')->assertDontSee('Ajeno');
        $this->get('/docente/estudiantes?buscar=Alma&nivel=2&diagnostico=finalizado')->assertOk()->assertSee('Alma')->assertDontSee('Bruno');
        $this->get('/docente/estudiantes?diagnostico=pendiente')->assertOk()->assertSee('Bruno')->assertDontSee('Alma');
        $this->get('/docente/estudiantes/'.$a)->assertOk()->assertSee('Básico')->assertSee('Intermedio');
        $this->get('/docente/estudiantes/'.$inactive)->assertNotFound();
        $this->get('/docente/estudiantes/'.$other)->assertNotFound();
    }

    public function test_zero_score_pagination_and_read_only_requests(): void
    {
        $teacher = $this->teacher();
        $student = $this->student('Cero', 'ACTIVA', 1);
        DB::table('actividad_intento')->insert(['estudiante_id' => $student, 'actividad_id' => 1, 'estado' => 'FINALIZADO', 'puntaje' => 0, 'fecha_fin' => null]);
        for ($i = 0; $i < 11; $i++) {
            $this->student('Lista'.$i, 'ACTIVA', 1);
        }
        $writes = [];
        DB::listen(function ($query) use (&$writes) {
            if (! preg_match('/^\s*select\b/i', $query->sql)) $writes[] = $query->sql;
        });
        $this->actingAs($teacher)->get('/docente/estudiantes?buscar=Cero')->assertOk()->assertSee('0,00 %');
        $this->get('/docente/estudiantes?buscar=Lista&nivel=1')->assertOk()->assertSee('page=2', false)->assertSee('buscar=Lista', false);
        $this->get('/docente/estudiantes?buscar=Lista&nivel=1&page=2')->assertOk()->assertSee('Lista');
        $this->get('/docente/estudiantes/'.$student)->assertOk();
        $this->get('/docente')->assertOk();
        $this->assertSame([], $writes);
    }

    public function test_advanced_tabs_authorization_and_empty_states(): void
    {
        $teacher = $this->teacher();
        $own = $this->student('Propio', 'ACTIVA', 2);
        $inactive = $this->student('Inactivo', 'INACTIVA');
        $other = $this->student('Ajeno', '');
        $this->actingAs($teacher);
        foreach (['resumen', 'diagnostico', 'actividades', 'evolucion', 'adaptaciones'] as $tab) {
            $this->get("/docente/estudiantes/$own?tab=$tab")->assertOk();
            $this->get("/docente/estudiantes/$inactive?tab=$tab")->assertNotFound();
            $this->get("/docente/estudiantes/$other?tab=$tab")->assertNotFound();
        }
        $this->get("/docente/estudiantes/$own?tab=diagnostico")->assertSee('No hay un diagnóstico finalizado');
        $this->get("/docente/estudiantes/$own?tab=evolucion")->assertSee('Aún no hay actividades finalizadas');
        $this->get("/docente/estudiantes/$own?tab=adaptaciones")->assertSee('Todavía no hay decisiones adaptativas');
        $this->getJson("/docente/estudiantes/$own?tab=invalido")->assertUnprocessable();
        $this->getJson("/docente/estudiantes/$own?tab=actividades&desde=incorrecto")->assertUnprocessable();
        $this->getJson("/docente/estudiantes/$own?tab=actividades&estado=otro")->assertUnprocessable();
        $this->getJson("/docente/estudiantes/$own?tab=actividades&nivel_actividad=999")->assertUnprocessable();
    }

    public function test_diagnostic_dimensions_history_evolution_and_adaptations_are_read_only(): void
    {
        $teacher = $this->teacher();
        $id = $this->student('Lucía', 'ACTIVA', 2);
        $evaluation = DB::table('evaluacion')->insertGetId(['estudiante_id'=>$id, 'cuestionario_id'=>1, 'tipo'=>'DIAGNOSTICA', 'estado'=>'FINALIZADA', 'fecha'=>'2026-01-01 09:00:00', 'fecha_fin'=>'2026-01-01 09:30:00', 'nivel_id'=>1, 'puntaje'=>50]);
        DB::table('pregunta')->insert([['id_pregunta'=>1,'cuestionario_id'=>1,'dimension'=>'LITERAL'], ['id_pregunta'=>2,'cuestionario_id'=>1,'dimension'=>'LITERAL'], ['id_pregunta'=>3,'cuestionario_id'=>1,'dimension'=>'INFERENCIAL'], ['id_pregunta'=>4,'cuestionario_id'=>1,'dimension'=>null]]);
        DB::table('respuesta')->insert([['evaluacion_id'=>$evaluation,'pregunta_id'=>1,'es_correcta'=>1], ['evaluacion_id'=>$evaluation,'pregunta_id'=>2,'es_correcta'=>0], ['evaluacion_id'=>$evaluation,'pregunta_id'=>3,'es_correcta'=>1]]);
        DB::table('gamificacion')->insert(['estudiante_id'=>$id,'puntos'=>0]);
        DB::table('actividad_intento')->insert([
            ['id_intento'=>1,'estudiante_id'=>$id,'actividad_id'=>1,'estado'=>'FINALIZADO','puntaje'=>0,'fecha_inicio'=>'2026-01-01 10:00:00','fecha_fin'=>'2026-01-01 10:10:00','puntos_obtenidos'=>0],
            ['id_intento'=>2,'estudiante_id'=>$id,'actividad_id'=>1,'estado'=>'FINALIZADO','puntaje'=>100,'fecha_inicio'=>'2026-01-02 10:00:00','fecha_fin'=>'2026-01-02 10:05:00','puntos_obtenidos'=>null],
            ['id_intento'=>3,'estudiante_id'=>$id,'actividad_id'=>2,'estado'=>'FINALIZADO','puntaje'=>60,'fecha_inicio'=>'2026-01-03 10:00:00','fecha_fin'=>'2026-01-03 10:20:00','puntos_obtenidos'=>5],
            ['id_intento'=>4,'estudiante_id'=>$id,'actividad_id'=>3,'estado'=>'EN_PROCESO','puntaje'=>null,'fecha_inicio'=>'2026-01-04 10:00:00','fecha_fin'=>null,'puntos_obtenidos'=>null],
        ]);
        foreach (['SUBIR', 'BAJAR', 'MANTENER'] as $index => $decision) DB::table('adaptacion_nivel')->insert(['id_adaptacion'=>$index+1,'estudiante_id'=>$id,'nivel_anterior_id'=>1,'nivel_resultante_id'=>2,'decision'=>$decision,'promedio'=>30,'fecha'=>'2026-01-05 10:00:00']);
        DB::table('adaptacion_nivel_actividad')->insert(['adaptacion_id'=>1,'estudiante_id'=>$id,'actividad_id'=>1,'intento_id'=>1,'puntaje'=>0]);
        $writes = [];
        DB::listen(function ($query) use (&$writes) { if (! preg_match('/^\s*select\b/i', $query->sql)) $writes[] = $query->sql; });
        $this->actingAs($teacher)->get("/docente/estudiantes/$id?tab=resumen")->assertOk()->assertSee('30,00 %')->assertSee('Lectura dos')->assertSee('MANTENER');
        $this->get("/docente/estudiantes/$id?tab=diagnostico")->assertOk()->assertSee('Cuestionario inicial')->assertSee('Básico')->assertSee('Intermedio')->assertSee('50,00 %')->assertSee('10,00')->assertSee('2 preguntas · 1 correctas · 1 incorrectas')->assertSee('Preguntas sin dimensión: 1')->assertSee('Información limitada')->assertSee('0 h 30 min 00 s');
        $this->get("/docente/estudiantes/$id?tab=actividades&titulo=uno&estado=FINALIZADO&desde=2026-01-02&hasta=2026-01-02")->assertOk()->assertSee('Lectura uno')->assertDontSee('Lectura dos')->assertSee('0 h 05 min 00 s')->assertSee('No registrado')->assertSee('<td>2</td>', false);
        $this->get("/docente/estudiantes/$id?tab=actividades&estado=EN_PROCESO")->assertOk()->assertSee('En proceso')->assertSee('No disponible');
        $this->get("/docente/estudiantes/$id?tab=evolucion")->assertOk()->assertSee('60,00 pp')->assertSee('0,00 %')->assertDontSee('100,00 %');
        $this->get("/docente/estudiantes/$id?tab=adaptaciones")->assertOk()->assertSee('SUBIR')->assertSee('BAJAR')->assertSee('MANTENER')->assertSee('Lectura uno')->assertSee('intento 1')->assertSee('0,00 %');
        $this->assertSame([], $writes);
    }

    public function test_history_pagination_single_result_and_inconsistent_dates(): void
    {
        $teacher = $this->teacher();
        $id = $this->student('Caso', 'ACTIVA', 1);
        for ($i = 1; $i <= 12; $i++) {
            DB::table('actividad_intento')->insert(['estudiante_id'=>$id, 'actividad_id'=>1, 'estado'=>$i === 1 ? 'FINALIZADO' : 'EN_PROCESO', 'puntaje'=>$i === 1 ? 0 : null, 'fecha_inicio'=>sprintf('2026-01-%02d 10:00:00', $i), 'fecha_fin'=>$i === 1 ? '2026-01-01 09:00:00' : null, 'puntos_obtenidos'=>$i === 1 ? 0 : null]);
        }
        $this->actingAs($teacher)->get("/docente/estudiantes/$id?tab=actividades&titulo=Lectura&hasta=2026-01-12")->assertOk()->assertSee('page=2', false)->assertSee('tab=actividades', false)->assertSee('titulo=Lectura', false);
        $this->get("/docente/estudiantes/$id?tab=actividades&titulo=Lectura&hasta=2026-01-12&page=2")->assertOk()->assertSee('<td>1</td>', false)->assertSee('No disponible')->assertSee('0,00 %');
        $this->get("/docente/estudiantes/$id?tab=evolucion")->assertOk()->assertSee('Información insuficiente')->assertSee('0,00 %');
    }

    public function test_diagnostic_suppresses_percentages_when_current_question_set_is_incomplete(): void
    {
        $teacher = $this->teacher();
        $id = $this->student('Caso', 'ACTIVA');
        $evaluation = DB::table('evaluacion')->insertGetId(['estudiante_id'=>$id, 'cuestionario_id'=>1, 'tipo'=>'DIAGNOSTICA', 'estado'=>'FINALIZADA', 'fecha_fin'=>'2026-01-01', 'puntaje'=>100]);
        DB::table('pregunta')->insert(['id_pregunta'=>1, 'cuestionario_id'=>1, 'dimension'=>'LITERAL']);
        DB::table('respuesta')->insert([['evaluacion_id'=>$evaluation, 'pregunta_id'=>1, 'es_correcta'=>1], ['evaluacion_id'=>$evaluation, 'pregunta_id'=>999, 'es_correcta'=>1]]);
        $this->actingAs($teacher)->get("/docente/estudiantes/$id?tab=diagnostico")->assertOk()->assertSee('denominador histórico confiable')->assertSee('Sin datos disponibles')->assertSee('100,00 %');
    }
}
