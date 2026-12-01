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
        Schema::create('nivel', function (Blueprint $t) { $t->id('id_nivel'); $t->string('nombre'); $t->integer('rango_min'); $t->integer('rango_max')->default(100); $t->timestamps(); });
        Schema::create('estudiante', function (Blueprint $t) { $t->id('id_estudiante'); $t->unsignedBigInteger('id_usuario'); $t->string('nombre'); $t->string('apellido'); $t->unsignedBigInteger('nivel_actual_id')->nullable(); $t->timestamps(); });
        Schema::create('docente_estudiante', function (Blueprint $t) { $t->unsignedBigInteger('id_docente'); $t->unsignedBigInteger('id_estudiante'); $t->string('estado'); $t->dateTime('fecha_asignacion')->nullable(); $t->timestamps(); $t->primary(['id_docente', 'id_estudiante']); });
        Schema::create('evaluacion', function (Blueprint $t) { $t->id('id_evaluacion'); $t->unsignedBigInteger('estudiante_id'); $t->unsignedBigInteger('cuestionario_id')->nullable(); $t->string('tipo'); $t->string('estado')->nullable(); $t->dateTime('fecha')->nullable(); $t->dateTime('fecha_fin')->nullable(); $t->decimal('puntaje')->nullable(); $t->unsignedBigInteger('nivel_id')->nullable(); $t->timestamps(); });
        Schema::create('actividad_intento', function (Blueprint $t) { $t->id('id_intento'); $t->unsignedBigInteger('estudiante_id'); $t->unsignedBigInteger('actividad_id'); $t->string('estado'); $t->decimal('puntaje')->nullable(); $t->dateTime('fecha_inicio')->nullable(); $t->dateTime('fecha_fin')->nullable(); $t->integer('puntos_obtenidos')->nullable(); $t->timestamps(); });
        Schema::create('actividad', function (Blueprint $t) { $t->id('id_actividad'); $t->unsignedBigInteger('nivel_id'); $t->string('titulo'); $t->text('contenido')->default('Contenido de prueba'); $t->string('estado')->default('ACTIVA'); $t->softDeletes(); });
        Schema::create('cuestionario_diagnostico', function (Blueprint $t) { $t->id('id_cuestionario'); $t->string('nombre'); });
        Schema::create('pregunta', function (Blueprint $t) { $t->id('id_pregunta'); $t->unsignedBigInteger('cuestionario_id')->nullable(); $t->unsignedBigInteger('actividad_id')->nullable(); $t->integer('orden')->nullable(); $t->string('dimension')->nullable(); $t->text('enunciado')->nullable(); $t->text('alternativa_a')->nullable(); $t->text('alternativa_b')->nullable(); $t->text('alternativa_c')->nullable(); $t->text('alternativa_d')->nullable(); $t->string('respuesta_correcta')->nullable(); });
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

    public function test_group_followup_scopes_students_and_weights_results_by_student(): void
    {
        $teacher = $this->teacher();
        $a = $this->student('Alma', 'ACTIVA', 2);
        $b = $this->student('Bruno', 'ACTIVA', 1);
        $inactive = $this->student('Inactivo', 'INACTIVA', 1);
        $other = $this->student('Ajeno', '', 1);
        foreach ([$a, $b, $inactive, $other] as $id) DB::table('evaluacion')->insert(['estudiante_id'=>$id, 'cuestionario_id'=>1, 'tipo'=>'DIAGNOSTICA', 'estado'=>'FINALIZADA', 'fecha_fin'=>'2026-01-01 09:00:00', 'nivel_id'=>1, 'puntaje'=>50]);
        DB::table('actividad_intento')->insert([
            ['estudiante_id'=>$a,'actividad_id'=>1,'estado'=>'FINALIZADO','puntaje'=>0,'fecha_inicio'=>'2026-01-05 09:00:00','fecha_fin'=>'2026-01-05 10:00:00'],
            ['estudiante_id'=>$a,'actividad_id'=>2,'estado'=>'FINALIZADO','puntaje'=>100,'fecha_inicio'=>'2026-01-06 09:00:00','fecha_fin'=>'2026-01-06 10:00:00'],
            ['estudiante_id'=>$b,'actividad_id'=>1,'estado'=>'FINALIZADO','puntaje'=>100,'fecha_inicio'=>'2026-01-07 09:00:00','fecha_fin'=>'2026-01-07 10:00:00'],
            ['estudiante_id'=>$a,'actividad_id'=>1,'estado'=>'FINALIZADO','puntaje'=>100,'fecha_inicio'=>'2026-01-20 09:00:00','fecha_fin'=>'2026-01-20 10:00:00'],
            ['estudiante_id'=>$b,'actividad_id'=>2,'estado'=>'FINALIZADO','puntaje'=>80,'fecha_inicio'=>'2026-01-20 09:00:00','fecha_fin'=>null],
            ['estudiante_id'=>$inactive,'actividad_id'=>1,'estado'=>'FINALIZADO','puntaje'=>0,'fecha_inicio'=>'2026-01-07 09:00:00','fecha_fin'=>'2026-01-07 10:00:00'],
        ]);
        $this->actingAs($teacher);
        foreach (['resumen','comprension','evolucion','participacion'] as $tab) $this->get('/docente/seguimiento?tab='.$tab)->assertOk()->assertDontSee('Inactivo')->assertDontSee('Ajeno');
        $this->get('/docente/seguimiento?tab=resumen&desde=2026-01-05&hasta=2026-01-11')->assertOk()->assertSee('75,00 %')->assertViewHas('datos', fn ($d) => $d['comparables'] === 2 && $d['cambios']['superior'] === 1 && $d['cambios']['igual'] === 1 && $d['rendimientos']->count() === 2);
        $this->get('/docente/seguimiento?tab=evolucion')->assertOk()->assertViewHas('datos', fn ($d) => $d['semanas']->count() === 1 && $d['semanas'][0]['promedio'] == 75 && $d['semanas'][0]['participantes'] === 2 && $d['semanas'][0]['resultados'] === 3 && $d['sinFecha'] === 1);
        $this->get('/docente/seguimiento?tab=evolucion&desde=2026-01-19')->assertOk()->assertViewHas('datos', fn ($d) => $d['semanas']->isEmpty());
        $this->get('/docente/seguimiento?tab=resumen&estudiante='.$inactive)->assertOk()->assertDontSee('Inactivo')->assertSee('No hay estudiantes asignados');
        $this->get('/docente/seguimiento?tab=resumen&nivel=2')->assertOk()->assertViewHas('datos', fn ($d) => $d['grupo']->pluck('nombre')->all() === ['Alma']);
        $this->getJson('/docente/seguimiento?tab=invalido')->assertUnprocessable();
        $this->getJson('/docente/seguimiento?desde=2026-01-10&hasta=2026-01-01')->assertUnprocessable();
    }

    public function test_group_dimensions_adaptations_and_queries_are_read_only(): void
    {
        $teacher = $this->teacher();
        $a = $this->student('Ana', 'ACTIVA', 1);
        $b = $this->student('Beto', 'ACTIVA', 2);
        $evalA = DB::table('evaluacion')->insertGetId(['estudiante_id'=>$a,'cuestionario_id'=>1,'tipo'=>'DIAGNOSTICA','estado'=>'FINALIZADA','fecha_fin'=>'2026-01-01 10:00:00','nivel_id'=>1,'puntaje'=>50]);
        $evalB = DB::table('evaluacion')->insertGetId(['estudiante_id'=>$b,'cuestionario_id'=>1,'tipo'=>'DIAGNOSTICA','estado'=>'FINALIZADA','fecha_fin'=>'2026-01-01 10:00:00','nivel_id'=>1,'puntaje'=>0]);
        DB::table('pregunta')->insert([['id_pregunta'=>1,'cuestionario_id'=>1,'dimension'=>'LITERAL'],['id_pregunta'=>2,'cuestionario_id'=>1,'dimension'=>'LITERAL'],['id_pregunta'=>3,'cuestionario_id'=>1,'dimension'=>null]]);
        DB::table('respuesta')->insert([['evaluacion_id'=>$evalA,'pregunta_id'=>1,'es_correcta'=>1],['evaluacion_id'=>$evalA,'pregunta_id'=>2,'es_correcta'=>0],['evaluacion_id'=>$evalB,'pregunta_id'=>1,'es_correcta'=>0],['evaluacion_id'=>$evalB,'pregunta_id'=>2,'es_correcta'=>0]]);
        DB::table('adaptacion_nivel')->insert([['estudiante_id'=>$a,'nivel_anterior_id'=>1,'nivel_resultante_id'=>2,'decision'=>'SUBIR','promedio'=>80,'fecha'=>'2026-01-05'],['estudiante_id'=>$a,'nivel_anterior_id'=>2,'nivel_resultante_id'=>1,'decision'=>'BAJAR','promedio'=>20,'fecha'=>'2026-01-06'],['estudiante_id'=>$b,'nivel_anterior_id'=>1,'nivel_resultante_id'=>1,'decision'=>'MANTENER','promedio'=>50,'fecha'=>'2026-02-01']]);
        $writes = [];
        DB::listen(function ($q) use (&$writes) { if (! preg_match('/^\s*select\b/i', $q->sql)) $writes[] = $q->sql; });
        $this->actingAs($teacher)->get('/docente/seguimiento?tab=comprension')->assertOk()->assertSee('25,00 %')->assertViewHas('datos', fn ($d) => $d['dimensiones'][0]['cantidad'] === 2 && $d['dimensiones'][0]['promedio'] == 25 && $d['dimensiones'][1]['promedio'] === null)->assertSee('tab=diagnostico');
        $this->get('/docente/seguimiento?tab=participacion&hasta=2026-01-31')->assertOk()->assertViewHas('datos', fn ($d) => $d['stats']->total == 2 && $d['stats']->estudiantes == 1)->assertSee('SUBIR')->assertSee('BAJAR')->assertDontSee('MANTENER')->assertSee('tab=adaptaciones');
        $this->assertSame([], $writes);
    }

    public function test_group_followup_empty_and_unauthorized(): void
    {
        $this->get('/docente/seguimiento')->assertRedirect('/login');
        $this->actingAs($this->user('ESTUDIANTE'))->get('/docente/seguimiento')->assertForbidden();
        $this->actingAs($this->teacher());
        foreach (['resumen','comprension','evolucion','participacion'] as $tab) $this->get('/docente/seguimiento?tab='.$tab)->assertOk()->assertSee('No hay estudiantes asignados');
    }

    public function test_group_pagination_and_diagnostic_with_missing_historical_questions(): void
    {
        $teacher = $this->teacher();
        $a = $this->student('Lista00', 'ACTIVA', 1);
        for ($i = 1; $i <= 10; $i++) $this->student('Lista'.str_pad((string)$i, 2, '0', STR_PAD_LEFT), 'ACTIVA', 1);
        $evaluation = DB::table('evaluacion')->insertGetId(['estudiante_id'=>$a,'cuestionario_id'=>1,'tipo'=>'DIAGNOSTICA','estado'=>'FINALIZADA','fecha_fin'=>'2026-01-01','nivel_id'=>1,'puntaje'=>0]);
        DB::table('pregunta')->insert(['id_pregunta'=>1,'cuestionario_id'=>1,'dimension'=>'LITERAL']);
        DB::table('respuesta')->insert(['evaluacion_id'=>$evaluation,'pregunta_id'=>999,'es_correcta'=>1]);
        $this->actingAs($teacher)->get('/docente/seguimiento?tab=resumen&buscar=Lista&nivel=1')->assertOk()->assertSee('page=2', false)->assertSee('buscar=Lista', false)->assertSee('tab=resumen', false);
        $this->get('/docente/seguimiento?tab=resumen&buscar=Lista&nivel=1&page=2')->assertOk()->assertViewHas('datos', fn ($d) => $d['filas']->count() === 1 && $d['grupo']->count() === 11);
        $this->get('/docente/seguimiento?tab=comprension')->assertOk()->assertViewHas('datos', fn ($d) => $d['excluidosHistoricos'] === 1 && $d['dimensiones'][0]['cantidad'] === 0)->assertSee('Sin datos');
    }

    public function test_group_weeks_exclude_gaps_repeats_and_missing_scores(): void
    {
        $teacher = $this->teacher();
        $id = $this->student('Ana', 'ACTIVA', 1);
        DB::table('actividad_intento')->insert([
            ['estudiante_id'=>$id,'actividad_id'=>1,'estado'=>'FINALIZADO','puntaje'=>0,'fecha_inicio'=>'2026-01-05','fecha_fin'=>'2026-01-05'],
            ['estudiante_id'=>$id,'actividad_id'=>1,'estado'=>'FINALIZADO','puntaje'=>100,'fecha_inicio'=>'2026-01-12','fecha_fin'=>'2026-01-12'],
            ['estudiante_id'=>$id,'actividad_id'=>2,'estado'=>'FINALIZADO','puntaje'=>50,'fecha_inicio'=>'2026-01-19','fecha_fin'=>'2026-01-19'],
            ['estudiante_id'=>$id,'actividad_id'=>3,'estado'=>'FINALIZADO','puntaje'=>null,'fecha_inicio'=>'2026-01-19','fecha_fin'=>'2026-01-19'],
        ]);
        $this->actingAs($teacher)->get('/docente/seguimiento?tab=evolucion')->assertOk()->assertSee('50,00 pp')->assertViewHas('datos', fn ($d) => $d['semanas']->count() === 2 && $d['semanas'][0]['inicio'] === '2026-01-05' && $d['semanas'][1]['inicio'] === '2026-01-19' && $d['sinPuntaje'] === 1);
    }

    public function test_academic_alerts_rules_scope_filters_and_dynamic_changes(): void
    {
        \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-02-10 12:00:00', config('app.timezone')));
        try {
            $teacher = $this->teacher();
            $pending = $this->student('Pendiente', 'ACTIVA', 1);
            $noActivity = $this->student('SinLecturas', 'ACTIVA', 1);
            $low = $this->student('Reciente', 'ACTIVA', 1);
            $inactive = $this->student('AsignacionInactiva', 'INACTIVA', 1);
            $other = $this->student('NoAsignado', '', 1);
            $disabled = $this->student('CuentaInactiva', 'ACTIVA', 1);
            DB::table('usuario')->where('id_usuario', DB::table('estudiante')->where('id_estudiante', $disabled)->value('id_usuario'))->update(['estado'=>0]);
            $deleted = $this->student('CuentaEliminada', 'ACTIVA', 1);
            DB::table('usuario')->where('id_usuario', DB::table('estudiante')->where('id_estudiante', $deleted)->value('id_usuario'))->update(['deleted_at'=>'2026-02-01']);
            foreach ([$noActivity, $low] as $id) DB::table('evaluacion')->insert(['estudiante_id'=>$id,'cuestionario_id'=>1,'tipo'=>'DIAGNOSTICA','estado'=>'FINALIZADA','fecha_fin'=>'2026-01-01 10:00:00','nivel_id'=>1]);
            DB::table('actividad_intento')->insert([
                ['estudiante_id'=>$low,'actividad_id'=>1,'estado'=>'FINALIZADO','puntaje'=>0,'fecha_inicio'=>'2026-02-01 09:00:00','fecha_fin'=>'2026-02-01 10:00:00'],
                ['estudiante_id'=>$low,'actividad_id'=>1,'estado'=>'FINALIZADO','puntaje'=>100,'fecha_inicio'=>'2026-02-02 09:00:00','fecha_fin'=>'2026-02-02 10:00:00'],
                ['estudiante_id'=>$low,'actividad_id'=>2,'estado'=>'FINALIZADO','puntaje'=>30,'fecha_inicio'=>'2026-02-03 09:00:00','fecha_fin'=>'2026-02-03 10:00:00'],
                ['estudiante_id'=>$low,'actividad_id'=>3,'estado'=>'FINALIZADO','puntaje'=>60,'fecha_inicio'=>'2026-02-03 10:00:00','fecha_fin'=>'2026-02-03 12:00:00'],
                ['estudiante_id'=>$noActivity,'actividad_id'=>1,'estado'=>'EN_PROCESO','puntaje'=>null,'fecha_inicio'=>'2026-02-09','fecha_fin'=>null],
            ]);
            DB::table('adaptacion_nivel')->insert(['estudiante_id'=>$low,'nivel_anterior_id'=>2,'nivel_resultante_id'=>1,'decision'=>'BAJAR','promedio'=>30,'fecha'=>'2026-02-03 13:00:00']);
            $writes = [];
            DB::listen(function ($query) use (&$writes) { if (! preg_match('/^\s*select\b/i', $query->sql)) $writes[] = $query->sql; });
            $this->actingAs($teacher)->get('/docente/alertas')->assertOk()->assertViewHas('todas', fn ($a) => $a->count() === 5 && $a->where('prioridad','ALTA')->count() === 2 && $a->pluck('s.id_estudiante')->unique()->count() === 3)->assertSee('30,00 %')->assertSee('Pendiente')->assertSee('SinLecturas')->assertSee('Reciente')->assertDontSee('AsignacionInactiva')->assertDontSee('NoAsignado')->assertDontSee('CuentaInactiva')->assertDontSee('CuentaEliminada')->assertSee('tab=diagnostico')->assertSee('tab=actividades')->assertSee('tab=evolucion')->assertSee('tab=adaptaciones');
            $this->get('/docente/alertas?tipo=AL03&prioridad=ALTA&nivel=1&buscar=Reciente')->assertOk()->assertViewHas('alertas', fn ($a) => $a->total() === 1);
            $this->get('/docente')->assertOk()->assertSee('Alertas académicas activas: 5')->assertSee('Prioridad alta: 2');
            $this->assertSame([], $writes);
            DB::table('evaluacion')->insert(['estudiante_id'=>$pending,'cuestionario_id'=>1,'tipo'=>'DIAGNOSTICA','estado'=>'FINALIZADA','fecha_fin'=>'2026-02-10','nivel_id'=>1]);
            DB::table('adaptacion_nivel')->insert(['estudiante_id'=>$low,'nivel_anterior_id'=>1,'nivel_resultante_id'=>1,'decision'=>'MANTENER','promedio'=>60,'fecha'=>'2026-02-04']);
            DB::table('actividad_intento')->insert(['estudiante_id'=>$low,'actividad_id'=>2,'estado'=>'FINALIZADO','puntaje'=>90,'fecha_inicio'=>'2026-02-10 10:00:00','fecha_fin'=>'2026-02-10 11:00:00']);
            DB::table('actividad_intento')->insert(['estudiante_id'=>$noActivity,'actividad_id'=>1,'estado'=>'FINALIZADO','puntaje'=>50,'fecha_inicio'=>'2026-02-10 10:00:00','fecha_fin'=>'2026-02-10 11:00:00']);
            $this->get('/docente/alertas')->assertOk()->assertViewHas('todas', fn ($a) => $a->where('tipo','AL01')->isEmpty() && $a->where('tipo','AL04')->isEmpty() && $a->where('tipo','AL05')->isEmpty() && $a->where('tipo','AL02')->where('s.id_estudiante', $noActivity)->isEmpty());
        } finally { \Carbon\Carbon::setTestNow(); }
    }

    public function test_alert_thresholds_invalid_dates_empty_states_and_access(): void
    {
        \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-02-10 12:00:00', config('app.timezone')));
        try {
            $this->get('/docente/alertas')->assertRedirect('/login');
            $this->actingAs($this->user('ESTUDIANTE'))->get('/docente/alertas')->assertForbidden();
            $teacher = $this->teacher();
            $this->actingAs($teacher)->get('/docente/alertas')->assertOk()->assertSee('No tienes estudiantes asignados activamente');
            $id = $this->student('Limite', 'ACTIVA', 1);
            DB::table('evaluacion')->insert(['estudiante_id'=>$id,'cuestionario_id'=>1,'tipo'=>'DIAGNOSTICA','estado'=>'FINALIZADA','fecha_fin'=>'2026-01-01']);
            DB::table('actividad_intento')->insert([
                ['estudiante_id'=>$id,'actividad_id'=>1,'estado'=>'FINALIZADO','puntaje'=>0,'fecha_inicio'=>'2026-02-03 11:00:00','fecha_fin'=>'2026-02-03 12:00:01'],
                ['estudiante_id'=>$id,'actividad_id'=>2,'estado'=>'FINALIZADO','puntaje'=>80,'fecha_inicio'=>'2026-02-02','fecha_fin'=>'2026-02-02'],
                ['estudiante_id'=>$id,'actividad_id'=>3,'estado'=>'FINALIZADO','puntaje'=>100,'fecha_inicio'=>'2026-02-01','fecha_fin'=>'2026-02-01'],
            ]);
            $this->get('/docente/alertas')->assertOk()->assertViewHas('todas', fn ($a) => $a->where('tipo','AL03')->isEmpty() && $a->where('tipo','AL05')->isEmpty())->assertSee('No hay condiciones de alerta');
            \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-02-10 12:00:01', config('app.timezone')));
            $this->get('/docente/alertas')->assertOk()->assertViewHas('todas', fn ($a) => $a->where('tipo','AL05')->count() === 1);
            $this->getJson('/docente/alertas?tipo=INVALIDO')->assertUnprocessable();
            $this->get('/docente/alertas?buscar=NoExiste')->assertOk()->assertSee('No hay alertas para los filtros');
        } finally { \Carbon\Carbon::setTestNow(); }
    }

    public function test_alerts_ignore_invalid_future_and_missing_dates_and_require_three_results(): void
    {
        \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-02-10 12:00:00', config('app.timezone')));
        try {
            $teacher = $this->teacher();
            $id = $this->student('Fechas', 'ACTIVA', 1);
            DB::table('evaluacion')->insert(['estudiante_id'=>$id,'cuestionario_id'=>1,'tipo'=>'DIAGNOSTICA','estado'=>'FINALIZADA','fecha_fin'=>'2026-01-01']);
            DB::table('actividad_intento')->insert([
                ['estudiante_id'=>$id,'actividad_id'=>1,'estado'=>'FINALIZADO','puntaje'=>0,'fecha_inicio'=>'2026-02-08','fecha_fin'=>'2026-02-08'],
                ['estudiante_id'=>$id,'actividad_id'=>2,'estado'=>'FINALIZADO','puntaje'=>0,'fecha_inicio'=>'2026-02-09','fecha_fin'=>'2026-02-09'],
                ['estudiante_id'=>$id,'actividad_id'=>3,'estado'=>'FINALIZADO','puntaje'=>0,'fecha_inicio'=>'2026-02-11','fecha_fin'=>'2026-02-11'],
            ]);
            $this->actingAs($teacher)->get('/docente/alertas')->assertOk()->assertViewHas('todas', fn ($a) => $a->where('tipo','AL03')->isEmpty() && $a->where('tipo','AL05')->isEmpty());
            DB::table('actividad_intento')->where('estudiante_id',$id)->where('actividad_id',3)->update(['fecha_inicio'=>'2026-02-01','fecha_fin'=>null]);
            $this->get('/docente/alertas')->assertViewHas('todas', fn ($a) => $a->where('tipo','AL03')->isEmpty());
            DB::table('actividad_intento')->where('estudiante_id',$id)->where('actividad_id',3)->update(['fecha_inicio'=>'2026-02-09','fecha_fin'=>'2026-02-08']);
            $this->get('/docente/alertas')->assertViewHas('todas', fn ($a) => $a->where('tipo','AL03')->isEmpty() && $a->where('tipo','AL05')->isEmpty());
            DB::table('actividad_intento')->where('estudiante_id',$id)->where('actividad_id',3)->update(['fecha_inicio'=>'0000-00-00 00:00:00','fecha_fin'=>'0000-00-00 00:00:00']);
            $this->get('/docente/alertas')->assertViewHas('todas', fn ($a) => $a->where('tipo','AL03')->isEmpty());
        } finally { \Carbon\Carbon::setTestNow(); }
    }

    public function test_alert_pagination_and_empty_active_accounts(): void
    {
        $teacher = $this->teacher();
        for ($i = 0; $i < 11; $i++) $this->student('Nombre'.str_pad((string)$i,2,'0',STR_PAD_LEFT), 'ACTIVA', 1);
        $this->actingAs($teacher)->get('/docente/alertas?tipo=AL01&prioridad=MEDIA&nivel=1')->assertOk()->assertSee('page=2', false)->assertSee('tipo=AL01', false)->assertViewHas('alertas', fn ($a) => $a->total() === 11);
        $this->get('/docente/alertas?tipo=AL01&prioridad=MEDIA&nivel=1&page=2')->assertOk()->assertViewHas('alertas', fn ($a) => $a->count() === 1);
        DB::table('usuario')->where('rol','ESTUDIANTE')->update(['estado'=>0]);
        $this->get('/docente/alertas')->assertOk()->assertSee('No hay estudiantes asignados con cuentas activas');
    }

    public function test_activity_catalog_visibility_and_historical_context(): void
    {
        $this->get('/docente/actividades')->assertRedirect('/login');
        $this->actingAs($this->user('ESTUDIANTE'))->get('/docente/actividades')->assertForbidden();
        $teacher = $this->teacher();
        $own = $this->student('Propio', 'ACTIVA', 1);
        $inactive = $this->student('Inactivo', 'INACTIVA', 1);
        $other = $this->student('Ajeno', '', 1);
        DB::table('actividad')->insert([
            ['id_actividad'=>4,'nivel_id'=>1,'titulo'=>'Inactiva propia','estado'=>'INACTIVA','deleted_at'=>null],
            ['id_actividad'=>5,'nivel_id'=>1,'titulo'=>'Inactiva ajena','estado'=>'INACTIVA','deleted_at'=>null],
            ['id_actividad'=>6,'nivel_id'=>1,'titulo'=>'Borrador oculto','estado'=>'BORRADOR','deleted_at'=>null],
            ['id_actividad'=>7,'nivel_id'=>1,'titulo'=>'Retirada propia','estado'=>'ACTIVA','deleted_at'=>'2026-01-01'],
            ['id_actividad'=>8,'nivel_id'=>1,'titulo'=>'Retirada ajena','estado'=>'ACTIVA','deleted_at'=>'2026-01-01'],
        ]);
        DB::table('actividad_intento')->insert([
            ['estudiante_id'=>$own,'actividad_id'=>4,'estado'=>'EN_PROCESO'],
            ['estudiante_id'=>$inactive,'actividad_id'=>5,'estado'=>'FINALIZADO'],
            ['estudiante_id'=>$own,'actividad_id'=>6,'estado'=>'FINALIZADO'],
            ['estudiante_id'=>$own,'actividad_id'=>7,'estado'=>'FINALIZADO'],
            ['estudiante_id'=>$other,'actividad_id'=>8,'estado'=>'FINALIZADO'],
        ]);
        $this->actingAs($teacher)->get('/docente/actividades')->assertOk()->assertSee('Lectura uno')->assertSee('Inactiva propia')->assertDontSee('Inactiva ajena')->assertDontSee('Borrador oculto')->assertDontSee('Retirada propia')->assertViewHas('datos', fn ($d) => $d['totales']->activas == 3 && $d['totales']->inactivas == 1);
        $this->get('/docente/actividades?estado=INACTIVA&buscar=propia&nivel=1')->assertOk()->assertSee('Inactiva propia')->assertDontSee('Lectura uno');
        $this->get('/docente/actividades/4')->assertOk();
        $this->get('/docente/actividades/5')->assertNotFound();
        $this->get('/docente/actividades/6?estudiante='.$own)->assertNotFound();
        $this->get('/docente/actividades/7')->assertNotFound();
        $this->get('/docente/actividades/7?estudiante='.$own)->assertOk()->assertSee('Retirada · contexto histórico');
        $this->get('/docente/actividades/8?estudiante='.$other)->assertNotFound();
        $this->get('/docente/estudiantes/'.$own.'?tab=actividades')->assertOk()->assertSee('/docente/actividades/7', false)->assertSee('Retirada propia');
        $this->getJson('/docente/actividades?estado=BORRADOR')->assertUnprocessable();
    }

    public function test_activity_content_questions_and_authorized_performance(): void
    {
        $teacher = $this->teacher();
        $a = $this->student('Alma', 'ACTIVA', 1);
        $b = $this->student('Bruno', 'ACTIVA', 2);
        $c = $this->student('Carla', 'ACTIVA', 1);
        $other = $this->student('Ajeno', '', 1);
        $inactive = $this->student('Inactivo', 'INACTIVA', 1);
        DB::table('nivel')->where('id_nivel',1)->update(['rango_max'=>49]);
        DB::table('actividad')->where('id_actividad',1)->update(['contenido'=>"Línea uno\n<script>peligro</script>"]);
        DB::table('pregunta')->insert([
            ['id_pregunta'=>1,'actividad_id'=>1,'orden'=>1,'dimension'=>'LITERAL','enunciado'=>'Pregunta propia','alternativa_a'=>'Primera','alternativa_b'=>'Segunda','alternativa_c'=>'Tercera','alternativa_d'=>'Cuarta','respuesta_correcta'=>'B'],
            ['id_pregunta'=>2,'actividad_id'=>1,'orden'=>null,'dimension'=>null,'enunciado'=>'Sin dimensión','alternativa_a'=>'A','alternativa_b'=>'B','alternativa_c'=>'C','alternativa_d'=>'D','respuesta_correcta'=>'X'],
            ['id_pregunta'=>3,'actividad_id'=>2,'orden'=>1,'dimension'=>'CRITICA','enunciado'=>'Pregunta ajena','alternativa_a'=>'A','alternativa_b'=>'B','alternativa_c'=>'C','alternativa_d'=>'D','respuesta_correcta'=>'A'],
        ]);
        DB::table('actividad_intento')->insert([
            ['estudiante_id'=>$a,'actividad_id'=>1,'estado'=>'FINALIZADO','puntaje'=>0,'fecha_inicio'=>'2026-01-01 10:00:00','fecha_fin'=>'2026-01-01 10:10:00'],
            ['estudiante_id'=>$a,'actividad_id'=>1,'estado'=>'FINALIZADO','puntaje'=>100,'fecha_inicio'=>'2026-01-02 10:00:00','fecha_fin'=>'2026-01-02 10:10:00'],
            ['estudiante_id'=>$b,'actividad_id'=>1,'estado'=>'FINALIZADO','puntaje'=>80,'fecha_inicio'=>'2026-01-01 10:00:00','fecha_fin'=>'2026-01-01 10:20:00'],
            ['estudiante_id'=>$c,'actividad_id'=>1,'estado'=>'EN_PROCESO','puntaje'=>null,'fecha_inicio'=>null,'fecha_fin'=>null],
            ['estudiante_id'=>$other,'actividad_id'=>1,'estado'=>'FINALIZADO','puntaje'=>100,'fecha_inicio'=>null,'fecha_fin'=>null],
            ['estudiante_id'=>$inactive,'actividad_id'=>1,'estado'=>'FINALIZADO','puntaje'=>100,'fecha_inicio'=>null,'fecha_fin'=>null],
        ]);
        $writes = [];
        DB::listen(function ($q) use (&$writes) { if (! preg_match('/^\s*select\b/i', $q->sql)) $writes[] = $q->sql; });
        $this->actingAs($teacher)->get('/docente/actividades/1?tab=contenido')->assertOk()->assertSee('Línea uno')->assertSee('&lt;script&gt;peligro&lt;/script&gt;', false)->assertSee('Literal: 1')->assertSee('Sin dimensión registrada: 1');
        $this->get('/docente/actividades/1?tab=preguntas')->assertOk()->assertSee('Pregunta propia')->assertDontSee('Pregunta ajena')->assertSee('Respuesta correcta')->assertSee('Dimensión no registrada')->assertSee('Información no disponible');
        $this->get('/docente/actividades/1?tab=desempeno')->assertOk()->assertSee('40,00 %')->assertSee('0 h 15 min 00 s')->assertSee('Alma')->assertSee('Bruno')->assertSee('Carla')->assertDontSee('Ajeno')->assertDontSee('Inactivo')->assertSee('tab=actividades')->assertViewHas('datos', fn ($d) => $d['totalFilas']->sum('finalizados') === 3 && $d['totalFilas']->sum('procesos') === 1 && $d['puntajes']->count() === 2 && $d['rangos'][0]['total'] === 1 && $d['rangos'][1]['total'] === 1);
        $this->get('/docente/actividades/1?tab=desempeno&buscar=Alma')->assertOk()->assertSee('Alma')->assertDontSee('Bruno');
        $this->get('/docente/actividades/1?tab=desempeno&estado_resultado=en_proceso')->assertOk()->assertSee('Carla')->assertDontSee('Alma');
        $this->getJson('/docente/actividades/1?tab=otro')->assertUnprocessable();
        $this->assertSame([], $writes);
    }

    public function test_catalog_pagination_and_null_scores_and_invalid_durations(): void
    {
        $teacher = $this->teacher();
        $student = $this->student('Prueba', 'ACTIVA', 1);
        for ($i=4; $i<=15; $i++) DB::table('actividad')->insert(['id_actividad'=>$i,'nivel_id'=>1,'titulo'=>'Colección '.$i,'estado'=>'ACTIVA']);
        DB::table('actividad_intento')->insert([
            ['estudiante_id'=>$student,'actividad_id'=>1,'estado'=>'FINALIZADO','puntaje'=>null,'fecha_inicio'=>'2026-01-02 10:00:00','fecha_fin'=>null],
            ['estudiante_id'=>$student,'actividad_id'=>1,'estado'=>'FINALIZADO','puntaje'=>100,'fecha_inicio'=>'2026-01-03 10:00:00','fecha_fin'=>'2026-01-03 10:05:00'],
        ]);
        $another = $this->student('Segundo', 'ACTIVA', 1);
        DB::table('actividad_intento')->insert(['estudiante_id'=>$another,'actividad_id'=>1,'estado'=>'FINALIZADO','puntaje'=>0,'fecha_inicio'=>'2026-01-03 10:00:00','fecha_fin'=>'2026-01-03 09:00:00']);
        $this->actingAs($teacher)->get('/docente/actividades?buscar=Colecci%C3%B3n&nivel=1')->assertOk()->assertSee('page=2', false)->assertSee('nivel=1', false);
        $this->get('/docente/actividades?buscar=Colecci%C3%B3n&nivel=1&page=2')->assertOk()->assertViewHas('datos', fn ($d) => $d['actividades']->count() === 2);
        $this->get('/docente/actividades/1?tab=desempeno')->assertOk()->assertSee('0,00 %')->assertViewHas('datos', fn ($d) => $d['puntajes']->count() === 1 && $d['puntajes']->avg() == 0 && $d['tiempos']->isEmpty());
    }
}
