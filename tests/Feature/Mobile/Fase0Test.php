<?php

use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\Support\DatosQa;

beforeEach(function () {
    $this->qa = DatosQa::escenario();
});

test('el chat del jefe muestra solo a sus propios pasantes', function () {
    Sanctum::actingAs($this->qa->jefeA1);

    $ids = collect($this->getJson('/api/mobile/jefe/mensajes')->assertOk()->json('contactosIniciales'))
        ->pluck('id_contacto');

    expect($ids)->toContain($this->qa->pasante1->idUser)
        ->not->toContain($this->qa->pasante2->idUser);
});

test('el gerente puede cambiar su contraseña desde la app', function () {
    Sanctum::actingAs($this->qa->gerenteA);

    $this->putJson('/api/mobile/gerente/password', [
        'current_password' => DatosQa::PASSWORD,
        'password' => DatosQa::PASSWORD,
        'password_confirmation' => DatosQa::PASSWORD,
    ])->assertOk();
});

test('el pasante puede cambiar su contraseña desde la app', function () {
    Sanctum::actingAs($this->qa->pasante1);

    $this->putJson('/api/mobile/pasante/password', [
        'current_password' => DatosQa::PASSWORD,
        'password' => DatosQa::PASSWORD,
        'password_confirmation' => DatosQa::PASSWORD,
    ])->assertOk();
});

test('inscribirse ocupando el último cupo responde éxito y cierra los cupos', function () {
    $sufijo = substr(uniqid(), -8);
    $pasante = DatosQa::pasante('pi' . $sufijo);
    $idPasantia = DatosQa::pasantia('QA Ultimo Cupo ' . $sufijo, $this->qa->empresaA, 'ABIERTA', 1);

    Sanctum::actingAs($pasante);

    $this->postJson("/api/mobile/pasante/inscribirse/{$idPasantia}")
        ->assertOk()
        ->assertJson(['success' => true, 'cupos_completados' => true]);
});

test('desasignar el jefe de una pasantía sin jefe responde 422', function () {
    Sanctum::actingAs($this->qa->gerenteA);

    $this->patchJson("/api/mobile/gerente/pasantias/{$this->qa->pasantiaA}/designar-jefe-pasantia")
        ->assertStatus(422);
});

test('el jefe puede comentar una actividad de su pasante', function () {
    Sanctum::actingAs($this->qa->jefeA1);

    $this->postJson('/api/mobile/jefe/bitacoras/comentario', [
        'id_actividad' => $this->qa->actividadA,
        'idU_pasante' => $this->qa->pasante1->idUser,
        'comentario' => 'Comentario de prueba QA',
    ])->assertOk();
});

test('no hay nombres de ruta repetidos entre web y api', function () {
    $nombres = collect(Route::getRoutes()->getRoutes())->map->getName()->filter();

    expect($nombres->duplicates()->values()->all())->toBe([]);
});
