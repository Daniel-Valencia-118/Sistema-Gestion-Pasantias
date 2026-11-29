<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Support\DatosQa;

beforeEach(function () {
    $this->qa = DatosQa::escenario();
});

test('las rutas del jefe responden JSON y no Inertia', function (string $ruta) {
    Sanctum::actingAs($this->qa->jefeA1);

    $this->getJson(str_replace('{pasantia}', $this->qa->pasantiaA, $ruta))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/json')
        ->assertHeaderMissing('X-Inertia');
})->with([
    'actividades de la pasantía' => '/api/mobile/jefe/actividades/{pasantia}',
    'redactar informe' => '/api/mobile/jefe/informes/redactar',
    'tarjetas de pasantías' => '/api/mobile/jefe/pasantias/tarjetas',
]);

test('las rutas del admin responden JSON y no Inertia', function (string $ruta, string $clave) {
    Sanctum::actingAs(DatosQa::admin());

    $this->getJson($ruta)
        ->assertOk()
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonStructure([$clave]);
})->with([
    ['/api/mobile/admin/pasantes', 'pasantes'],
    ['/api/mobile/admin/jefes', 'jefes'],
    ['/api/mobile/admin/gerentes', 'gerentes'],
    ['/api/mobile/admin/tutores', 'tutores'],
    ['/api/mobile/admin/administradores', 'administradores'],
    ['/api/mobile/admin/empresas', 'empresas'],
    ['/api/mobile/admin/pasantias', 'pasantias'],
]);

test('generar el informe final responde JSON y finaliza la inscripción', function () {
    $pasante = DatosQa::pasante('inf' . substr(uniqid(), -8));
    $idInscripcion = DatosQa::inscripcion($pasante, $this->qa->pasantiaA, $this->qa->jefeA1);

    Sanctum::actingAs($this->qa->jefeA1);

    $this->postJson('/api/mobile/jefe/bitacoras/evaluar', [
        'id_actividad' => $this->qa->actividadA,
        'idU_pasante' => $pasante->idUser,
        'nota' => 85,
        'descripcion' => 'Evaluación QA',
        'observacion' => 'Sin observaciones',
        'recomendacion' => 'Ninguna',
        'estado' => 'COMPLETADA',
    ])->assertOk();

    $this->postJson('/api/mobile/jefe/informes/generar', [
        'id_inscripcion' => $idInscripcion,
        'promedio' => 85,
        'nota_final' => 85,
    ])->assertCreated()->assertJson(['success' => true, 'id_pasantia' => $this->qa->pasantiaA]);

    $this->assertDatabaseHas('inscripcion', ['id_inscripcion' => $idInscripcion, 'estado' => 'finalizado']);
    $this->assertDatabaseHas('informe_fin', ['id_inscripcion' => $idInscripcion, 'resultado' => 'APROBADO']);
});

test('la app puede actualizar la foto de perfil en /api/mobile/avatar/actualizar', function () {
    Storage::fake('public');
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

    Sanctum::actingAs($this->qa->jefeA1);

    $this->post('/api/mobile/avatar/actualizar', [
        'avatar' => UploadedFile::fake()->createWithContent('avatar.png', $png),
    ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJson(['success' => true]);
});
