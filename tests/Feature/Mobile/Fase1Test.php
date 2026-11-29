<?php

use Laravel\Sanctum\Sanctum;
use Tests\Support\DatosQa;

beforeEach(function () {
    $this->qa = DatosQa::escenario();
});

test('una cuenta deshabilitada no puede usar rutas de su rol', function () {
    $jefe = DatosQa::jefe('inactivo', $this->qa->empresaA, ['estado_cuenta' => false]);
    Sanctum::actingAs($jefe);

    $this->getJson('/api/mobile/jefe/dashboard')->assertForbidden();
});

test('un usuario sin rol no recibe token al iniciar sesión', function () {
    DatosQa::usuario('sinrol');

    $this->postJson('/api/mobile/login', ['login' => 'qa_sinrol', 'password' => DatosQa::PASSWORD])
        ->assertForbidden()
        ->assertJsonMissing(['token']);
});

test('el login se bloquea después de 5 intentos por minuto', function () {
    foreach (range(1, 5) as $intento) {
        $this->postJson('/api/mobile/login', ['login' => 'qa_jefe_a1', 'password' => 'incorrecta'])
            ->assertUnauthorized();
    }

    $this->postJson('/api/mobile/login', ['login' => 'qa_jefe_a1', 'password' => 'incorrecta'])
        ->assertStatus(429);
});

test('deshabilitar una cuenta revoca sus tokens y el admin no puede deshabilitarse', function () {
    $admin = DatosQa::admin();
    $jefe = DatosQa::jefe('toggle', $this->qa->empresaA);
    $jefe->createToken('qa-token');

    Sanctum::actingAs($admin);

    $this->patchJson("/api/mobile/admin/usuarios/{$jefe->idUser}/estado")->assertOk();
    expect($jefe->fresh()->estado_cuenta)->toBeFalse()
        ->and($jefe->tokens()->count())->toBe(0);

    $this->patchJson("/api/mobile/admin/usuarios/{$jefe->idUser}/estado")->assertOk();
    expect($jefe->fresh()->estado_cuenta)->toBeTrue();

    $this->patchJson("/api/mobile/admin/usuarios/{$admin->idUser}/estado")->assertStatus(422);
});

test('un jefe no puede ver ni escribir a pasantes que no supervisa', function () {
    Sanctum::actingAs($this->qa->jefeA2);
    $pasante1 = $this->qa->pasante1->idUser;

    $this->getJson("/api/mobile/jefe/mensajes/{$pasante1}")->assertForbidden();
    $this->postJson('/api/mobile/jefe/mensajes', ['id_contacto' => $pasante1, 'mensaje' => 'QA'])->assertForbidden();
    $this->getJson("/api/mobile/jefe/evaluaciones/bitacoras/{$this->qa->pasantiaA}/{$pasante1}")->assertForbidden();
});

test('un jefe no puede evaluar, comentar ni generar informes de pasantes ajenos', function () {
    Sanctum::actingAs($this->qa->jefeA2);

    $datos = ['id_actividad' => $this->qa->actividadA, 'idU_pasante' => $this->qa->pasante1->idUser];

    $this->postJson('/api/mobile/jefe/bitacoras/evaluar', $datos + [
        'nota' => 80, 'descripcion' => 'QA', 'observacion' => 'QA', 'recomendacion' => 'QA', 'estado' => 'QA',
    ])->assertForbidden();

    $this->postJson('/api/mobile/jefe/bitacoras/comentario', $datos + ['comentario' => 'QA'])->assertForbidden();

    $this->postJson('/api/mobile/jefe/informes/generar', [
        'id_inscripcion' => $this->qa->inscripcion1, 'promedio' => 90, 'nota_final' => 90,
    ])->assertForbidden();
});

test('un jefe de otra empresa no puede ver actividades ni progresos', function () {
    Sanctum::actingAs($this->qa->jefeB);

    $this->getJson("/api/mobile/jefe/actividades/detalle/{$this->qa->actividadA}")->assertForbidden();
    $this->getJson("/api/mobile/jefe/actividades/progresos/{$this->qa->actividadA}")->assertForbidden();
});

test('un pasante solo registra progreso y autoevaluación en sus actividades', function () {
    Sanctum::actingAs($this->qa->pasante3);

    $this->postJson('/api/mobile/pasante/progreso', [
        'id_actividad' => $this->qa->actividadA, 'porcentaje' => 50,
    ])->assertForbidden();

    $this->postJson('/api/mobile/pasante/auto-eva', [
        'id_actividad' => $this->qa->actividadA, 'comentario' => 'QA', 'nota' => 80,
    ])->assertForbidden();

    Sanctum::actingAs($this->qa->pasante1);

    $this->postJson('/api/mobile/pasante/progreso', [
        'id_actividad' => $this->qa->actividadA, 'descripcion' => 'Progreso QA', 'porcentaje' => 50,
    ])->assertOk();
});

test('un pasante solo puede escribir a su jefe y a sus compañeros', function () {
    Sanctum::actingAs($this->qa->pasante1);

    $this->postJson('/api/mobile/pasante/mensajes', [
        'tipo' => 'jefe', 'id_contacto' => $this->qa->jefeB->idUser, 'mensaje' => 'QA',
    ])->assertForbidden();

    $this->postJson('/api/mobile/pasante/mensajes', [
        'tipo' => 'pasante', 'id_contacto' => $this->qa->pasante3->idUser, 'mensaje' => 'QA',
    ])->assertForbidden();

    $this->postJson('/api/mobile/pasante/mensajes', [
        'tipo' => 'jefe', 'id_contacto' => $this->qa->jefeA1->idUser, 'mensaje' => 'Mensaje QA al jefe',
    ])->assertOk();

    $this->postJson('/api/mobile/pasante/mensajes', [
        'tipo' => 'pasante', 'id_contacto' => $this->qa->pasante2->idUser, 'mensaje' => 'Mensaje QA al compañero',
    ])->assertOk();
});
