<?php

use App\Models\Pasantia;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Support\DatosQa;

beforeEach(function () {
    $this->qa = DatosQa::escenario();
});

function evaluacionQa(int $idActividad, int $idPasante, $nota = 80): array
{
    return [
        'id_actividad' => $idActividad,
        'idU_pasante' => $idPasante,
        'nota' => $nota,
        'descripcion' => 'Evaluación QA',
        'observacion' => 'Sin observaciones',
        'recomendacion' => 'Ninguna',
        'estado' => 'COMPLETADA',
    ];
}

test('iniciar y abrir la pasantía sincroniza las inscripciones y los cupos', function () {
    $idPasantia = DatosQa::pasantia('QA Fase3 Estados', $this->qa->empresaA, 'ABIERTA');
    DB::table('pasantia')->where('id_pasantia', $idPasantia)->update(['estado' => 'ABIERTA', 'cupos_disponibles' => 5]);
    $idInscripcion = DatosQa::inscripcion($this->qa->pasante3, $idPasantia, $this->qa->jefeA1, 'inscrito');

    Sanctum::actingAs($this->qa->gerenteA);

    $this->patchJson("/api/mobile/gerente/pasantias/{$idPasantia}/iniciar")->assertOk();
    $this->assertDatabaseHas('inscripcion', ['id_inscripcion' => $idInscripcion, 'estado' => 'iniciado']);

    $this->patchJson("/api/mobile/gerente/pasantias/{$idPasantia}/abrir")->assertOk();
    $this->assertDatabaseHas('inscripcion', ['id_inscripcion' => $idInscripcion, 'estado' => 'inscrito']);
    $this->assertDatabaseHas('pasantia', ['id_pasantia' => $idPasantia, 'estado' => 'ABIERTA', 'cupos_disponibles' => 4]);
});

test('al ocupar el último cupo la inscripción queda iniciada y cupos_disponibles en 0', function () {
    $sufijo = substr(uniqid(), -8);
    $pasante = DatosQa::pasante('f3' . $sufijo);
    $idPasantia = DatosQa::pasantia('QA Fase3 Cupo ' . $sufijo, $this->qa->empresaA, 'ABIERTA', 1);

    Sanctum::actingAs($pasante);

    $this->postJson("/api/mobile/pasante/inscribirse/{$idPasantia}")
        ->assertOk()
        ->assertJson(['cupos_completados' => true]);

    $this->assertDatabaseHas('pasantia', ['id_pasantia' => $idPasantia, 'estado' => 'INICIADO', 'cupos_disponibles' => 0]);
    $this->assertDatabaseHas('inscripcion', ['id_pasantia' => $idPasantia, 'idU_pasante' => $pasante->idUser, 'estado' => 'iniciado']);
});

test('no se pueden dejar los cupos en 0', function () {
    $idPasantia = DatosQa::pasantia('QA Fase3 Sin Inscritos', $this->qa->empresaA, 'ABIERTA');

    Sanctum::actingAs($this->qa->gerenteA);

    $this->patchJson("/api/mobile/gerente/pasantias/{$idPasantia}/cupos", ['cupos' => 0])
        ->assertStatus(422)
        ->assertJsonValidationErrors('cupos');
});

test('evaluar dos veces la misma actividad actualiza la evaluación y no la duplica', function () {
    Sanctum::actingAs($this->qa->jefeA1);
    $idPasante = $this->qa->pasante1->idUser;

    $this->postJson('/api/mobile/jefe/bitacoras/evaluar', evaluacionQa($this->qa->actividadA, $idPasante, 70))->assertOk();
    $this->postJson('/api/mobile/jefe/bitacoras/evaluar', evaluacionQa($this->qa->actividadA, $idPasante, 90))->assertOk();

    $filas = DB::table('bitacora_eva')->where('idU_pasante', $idPasante)->where('id_actividad', $this->qa->actividadA)->get();
    expect($filas)->toHaveCount(1);
    expect($filas->first()->nota)->toBe(90);

    $this->postJson('/api/mobile/jefe/bitacoras/evaluar', evaluacionQa($this->qa->actividadA, $idPasante, 85.5))
        ->assertStatus(422)
        ->assertJsonValidationErrors('nota');
});

test('el informe final exige todas las evaluaciones, calcula el promedio y no se repite', function () {
    $sufijo = substr(uniqid(), -8);
    $pasante = DatosQa::pasante('f3i' . $sufijo);
    $idPasantia = DatosQa::pasantia('QA Fase3 Informe ' . $sufijo, $this->qa->empresaA, 'INICIADO');
    $act1 = DatosQa::actividad('QA Fase3 Act 1', $idPasantia);
    $act2 = DatosQa::actividad('QA Fase3 Act 2', $idPasantia);
    $idInscripcion = DatosQa::inscripcion($pasante, $idPasantia, $this->qa->jefeA1);

    Sanctum::actingAs($this->qa->jefeA1);
    $informe = ['id_inscripcion' => $idInscripcion, 'promedio' => 10, 'nota_final' => 88];

    $this->postJson('/api/mobile/jefe/bitacoras/evaluar', evaluacionQa($act1, $pasante->idUser, 80))->assertOk();
    $this->postJson('/api/mobile/jefe/informes/generar', $informe)->assertStatus(422);

    $this->postJson('/api/mobile/jefe/bitacoras/evaluar', evaluacionQa($act2, $pasante->idUser, 90))->assertOk();
    $this->postJson('/api/mobile/jefe/informes/generar', $informe)
        ->assertCreated()
        ->assertJson(['promedio' => 85]);

    expect((float) DB::table('informe_fin')->where('id_inscripcion', $idInscripcion)->value('promedio'))->toBe(85.0);

    $this->postJson('/api/mobile/jefe/informes/generar', $informe)->assertStatus(422);
    $this->postJson('/api/mobile/jefe/bitacoras/evaluar', evaluacionQa($act1, $pasante->idUser, 50))->assertStatus(422);
});

test('no se puede eliminar una actividad que ya tiene evaluaciones', function () {
    DB::table('bitacora_eva')->updateOrInsert(
        ['idU_pasante' => $this->qa->pasante1->idUser, 'id_actividad' => $this->qa->actividadA],
        ['idU_jefe' => $this->qa->jefeA1->idUser, 'nota' => 90, 'estado' => 'COMPLETADA', 'descripcion' => 'QA', 'fecha' => now()->toDateString(), 'hora' => now()->toTimeString()]
    );
    $idLibre = DatosQa::actividad('QA Fase3 Borrable ' . substr(uniqid(), -8), $this->qa->pasantiaA);

    Sanctum::actingAs($this->qa->gerenteA);

    $this->deleteJson("/api/mobile/gerente/pasantias/actividades/{$this->qa->actividadA}")->assertStatus(422);
    $this->assertDatabaseHas('actividad', ['id_actividad' => $this->qa->actividadA]);

    $this->deleteJson("/api/mobile/gerente/pasantias/actividades/{$idLibre}")->assertOk();
});

test('actualizar solo la fecha de fin de una actividad valida contra su fecha de inicio guardada', function () {
    $idActividad = DatosQa::actividad('QA Fase3 Fechas', DatosQa::pasantia('QA Fase3 Fechas', $this->qa->empresaA, 'INICIADO'));
    DB::table('actividad')->where('id_actividad', $idActividad)->update(['fecha_ini' => now()->subDays(5)->toDateString()]);

    Sanctum::actingAs($this->qa->gerenteA);

    $this->putJson("/api/mobile/gerente/pasantias/actividades/{$idActividad}", ['fecha_fin' => now()->subDays(6)->toDateString()])
        ->assertStatus(422)
        ->assertJsonValidationErrors('fecha_fin');

    $this->putJson("/api/mobile/gerente/pasantias/actividades/{$idActividad}", ['fecha_fin' => now()->addDays(3)->toDateString()])
        ->assertOk();
});

test('crear una pasantía valida el rango de las actividades y los largos máximos', function () {
    Sanctum::actingAs($this->qa->gerenteA);
    $base = [
        'nombre_pas' => 'QA Fase3 Nueva',
        'mencion' => DatosQa::MENCION,
        'cupos' => 2,
        'turno' => 'Mañana',
        'fecha_ini' => now()->addDays(1)->toDateString(),
        'fecha_fin' => now()->addDays(30)->toDateString(),
        'actividades' => [[
            'nombre_act' => 'QA Act fuera de rango',
            'tipo' => 'TECNICA',
            'fecha_ini' => now()->addDays(40)->toDateString(),
            'fecha_fin' => now()->addDays(45)->toDateString(),
        ]],
    ];

    $this->postJson('/api/mobile/gerente/pasantias', $base)
        ->assertStatus(422)
        ->assertJsonValidationErrors(['actividades.0.fecha_ini', 'actividades.0.fecha_fin']);

    $this->postJson('/api/mobile/gerente/pasantias', array_merge($base, ['nombre_pas' => str_repeat('a', 151)]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('nombre_pas');
});

test('los datos únicos repetidos responden 422 y no 500', function () {
    Sanctum::actingAs($this->qa->gerenteA);

    $this->putJson('/api/mobile/gerente/perfil', [
        'nombre' => 'QA', 'ap_paterno' => 'Ger_a', 'ap_materno' => 'Prueba',
        'ci' => $this->qa->gerenteB->ci,
        'numero_cel' => '70000000', 'correo' => $this->qa->gerenteA->correo, 'fecha_nac' => '2000-01-01',
    ])->assertStatus(422)->assertJsonValidationErrors('ci');

    $this->putJson('/api/mobile/gerente/empresa', ['nombre' => 'QA Empresa B'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('nombre');
});

test('el admin actualiza un gerente sin pisar el nombre de su empresa', function () {
    Sanctum::actingAs(DatosQa::admin());

    $this->putJson("/api/mobile/admin/gerentes/{$this->qa->gerenteA->idUser}", [
        'nombre' => 'QA',
        'empresa_direccion' => 'Calle QA Fase3',
    ])->assertOk();

    $this->assertDatabaseHas('empresa', ['id_empresa' => $this->qa->empresaA, 'nombre' => 'QA Empresa A', 'direccion' => 'Calle QA Fase3']);
});

test('el panel del admin cuenta las pasantías abiertas e iniciadas como activas', function () {
    Sanctum::actingAs(DatosQa::admin());

    $this->getJson('/api/mobile/admin/dashboard')
        ->assertOk()
        ->assertJsonPath('stats.pasantias_activas', Pasantia::whereIn('estado', ['ABIERTA', 'INICIADO'])->count());
});

test('el comando de sincronización corre en modo simulación', function () {
    $this->artisan('pasantias:sincronizar', ['--simular' => true])->assertSuccessful();
});
