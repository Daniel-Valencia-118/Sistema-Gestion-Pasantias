<?php

use App\Models\Pasante;
use App\Models\Gerente;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Support\DatosQa;

beforeEach(function () {
    $this->qa = DatosQa::escenario();
});

function borrarUsuarioQa(string $nombreUser): void
{
    User::where('nombre_user', $nombreUser)->get()->each->delete();
}

function datosUsuarioQa(string $clave): array
{
    return [
        'nombre_user' => 'qa_' . $clave,
        'correo' => 'qa_' . $clave . '@qa.test',
        'password' => DatosQa::PASSWORD,
        'password_confirmation' => DatosQa::PASSWORD,
        'nombre' => 'QA',
        'ap_paterno' => 'Fase5',
        'ap_materno' => 'Prueba',
        'ci' => 'QA-' . $clave,
        'numero_cel' => '70000005',
        'fecha_nac' => '2000-01-01',
    ];
}

test('el registro de gerente exige empresa y responde los errores en español', function () {
    $this->postJson('/api/mobile/registro', array_merge(datosUsuarioQa('f5_sin_empresa'), ['role' => 'gerente']))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['empresa_nombre', 'empresa_nit'])
        ->assertJsonPath('errors.empresa_nombre.0', 'El campo nombre de la empresa es obligatorio.');

    expect(User::where('nombre_user', 'qa_f5_sin_empresa')->exists())->toBeFalse();
});

test('el registro rechaza NIT, nombre de empresa y matrícula repetidos con 422', function () {
    $empresaA = DB::table('empresa')->where('id_empresa', $this->qa->empresaA)->first();
    $pasante1 = Pasante::find($this->qa->pasante1->idUser);

    $this->postJson('/api/mobile/registro', array_merge(datosUsuarioQa('f5_nit_repetido'), [
        'role' => 'gerente',
        'empresa_nombre' => $empresaA->nombre,
        'empresa_nit' => $empresaA->nit,
    ]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['empresa_nombre', 'empresa_nit'])
        ->assertJsonPath('errors.empresa_nit.0', 'El valor de NIT ya está registrado.');

    $this->postJson('/api/mobile/registro', array_merge(datosUsuarioQa('f5_mat_repetida'), [
        'role' => 'pasante',
        'ru' => 'QA-RU-f5',
        'matricula' => $pasante1->matricula,
        'semestre' => 8,
        'mencion' => DatosQa::MENCION,
    ]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['matricula']);
});

test('un gerente se registra con su empresa y queda pendiente', function () {
    borrarUsuarioQa('qa_f5_reg_ger');

    $this->postJson('/api/mobile/registro', array_merge(datosUsuarioQa('f5_reg_ger'), [
        'role' => 'gerente',
        'empresa_nombre' => 'QA Empresa F5 Registro',
        'empresa_nit' => 'QA-NIT-f5reg',
    ]))->assertCreated();

    $user = User::where('nombre_user', 'qa_f5_reg_ger')->first();
    expect($user->estado_aprobacion)->toBe('pendiente');
    $this->assertDatabaseHas('empresa', ['idU_gerente' => $user->idUser, 'nombre' => 'QA Empresa F5 Registro', 'nit' => 'QA-NIT-f5reg']);
});

test('el gerente publica una pasantía sin actividades', function () {
    DB::table('pasantia')->where('id_empresa', $this->qa->empresaA)->where('nombre_pas', 'QA Fase5 Sin Actividades')->delete();

    Sanctum::actingAs($this->qa->gerenteA);

    $this->postJson('/api/mobile/gerente/pasantias', [
        'nombre_pas' => 'QA Fase5 Sin Actividades',
        'mencion' => DatosQa::MENCION,
        'cupos' => 3,
        'turno' => 'Mañana',
        'fecha_ini' => now()->addDays(5)->toDateString(),
        'fecha_fin' => now()->addDays(40)->toDateString(),
    ])->assertCreated();

    $pasantia = DB::table('pasantia')->where('id_empresa', $this->qa->empresaA)->where('nombre_pas', 'QA Fase5 Sin Actividades')->first();
    expect($pasantia->estado)->toBe('ABIERTA');
    expect(DB::table('actividad')->where('id_pasantia', $pasantia->id_pasantia)->count())->toBe(0);
});

test('el gerente finaliza una pasantía iniciada y se sincronizan las inscripciones', function () {
    $idPasantia = DatosQa::pasantia('QA Fase5 Finalizar', $this->qa->empresaA, 'INICIADO');
    DB::table('pasantia')->where('id_pasantia', $idPasantia)->update(['estado' => 'INICIADO']);
    $idInscripcion = DatosQa::inscripcion($this->qa->pasante3, $idPasantia, null, 'inscrito');

    Sanctum::actingAs($this->qa->gerenteB);
    $this->patchJson("/api/mobile/gerente/pasantias/{$idPasantia}/finalizar")->assertNotFound();

    Sanctum::actingAs($this->qa->gerenteA);
    $this->patchJson("/api/mobile/gerente/pasantias/{$idPasantia}/finalizar")
        ->assertOk()
        ->assertJsonPath('estado', 'FINALIZADO');

    $this->assertDatabaseHas('pasantia', ['id_pasantia' => $idPasantia, 'estado' => 'FINALIZADO', 'cupos_disponibles' => 4]);
    $this->assertDatabaseHas('inscripcion', ['id_inscripcion' => $idInscripcion, 'estado' => 'iniciado']);

    $this->patchJson("/api/mobile/gerente/pasantias/{$idPasantia}/finalizar")->assertStatus(422);

    $inscrito = collect($this->getJson("/api/mobile/gerente/pasantias/{$idPasantia}/inscritos")->assertOk()->json('inscritos'))
        ->firstWhere('id', $idInscripcion);
    expect($inscrito['estado'])->toBe('iniciado');
});

test('finalizar una pasantía abierta responde 422', function () {
    $idPasantia = DatosQa::pasantia('QA Fase5 Abierta', $this->qa->empresaA, 'ABIERTA');
    DB::table('pasantia')->where('id_pasantia', $idPasantia)->update(['estado' => 'ABIERTA']);

    Sanctum::actingAs($this->qa->gerenteA);

    $this->patchJson("/api/mobile/gerente/pasantias/{$idPasantia}/finalizar")->assertStatus(422);
    $this->assertDatabaseHas('pasantia', ['id_pasantia' => $idPasantia, 'estado' => 'ABIERTA']);
});

test('el admin crea y elimina gerentes y pasantes', function () {
    borrarUsuarioQa('qa_f5_adm_ger');
    borrarUsuarioQa('qa_f5_adm_pas');

    Sanctum::actingAs(DatosQa::admin());

    $this->postJson('/api/mobile/admin/gerentes', array_merge(datosUsuarioQa('f5_adm_ger'), [
        'empresa_nombre' => 'QA Empresa F5 Admin',
        'empresa_nit' => 'QA-NIT-f5adm',
        'empresa_email' => 'empresa_f5adm@qa.test',
    ]))->assertCreated();

    $this->postJson('/api/mobile/admin/pasantes', array_merge(datosUsuarioQa('f5_adm_pas'), [
        'ru' => 'QA-RU-f5adm',
        'matricula' => 'QA-MAT-f5adm',
        'semestre' => 7,
        'mencion' => DatosQa::MENCION,
    ]))->assertCreated();

    $gerente = User::where('nombre_user', 'qa_f5_adm_ger')->first();
    $pasante = User::where('nombre_user', 'qa_f5_adm_pas')->first();
    expect($gerente->estado_aprobacion)->toBe('aprobado');
    expect($pasante->estado_aprobacion)->toBe('aprobado');

    $this->deleteJson("/api/mobile/admin/gerentes/{$gerente->idUser}")->assertOk();
    $this->deleteJson("/api/mobile/admin/pasantes/{$pasante->idUser}")->assertOk();

    $this->assertDatabaseMissing('usuario', ['idUser' => $gerente->idUser]);
    $this->assertDatabaseMissing('empresa', ['nit' => 'QA-NIT-f5adm']);
    $this->assertDatabaseMissing('usuario', ['idUser' => $pasante->idUser]);
});

test('el admin no puede eliminar un pasante con inscripciones ni un gerente con pasantías', function () {
    Sanctum::actingAs(DatosQa::admin());

    $this->deleteJson("/api/mobile/admin/pasantes/{$this->qa->pasante1->idUser}")->assertStatus(422);
    $this->deleteJson("/api/mobile/admin/gerentes/{$this->qa->gerenteA->idUser}")->assertStatus(422);

    expect(Pasante::find($this->qa->pasante1->idUser))->not->toBeNull();
    expect(Gerente::find($this->qa->gerenteA->idUser))->not->toBeNull();
});

test('solo el admin puede crear o eliminar usuarios', function () {
    Sanctum::actingAs($this->qa->gerenteA);

    $this->deleteJson("/api/mobile/admin/pasantes/{$this->qa->pasante3->idUser}")->assertForbidden();
    $this->postJson('/api/mobile/admin/pasantes', [])->assertForbidden();
});
