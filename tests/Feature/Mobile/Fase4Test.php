<?php

use App\Http\Controllers\Api\EmpresaController;
use App\Http\Controllers\Api\PasantiaController;
use App\Models\Inscripcion;
use App\Models\JefePas;
use Laravel\Sanctum\Sanctum;
use Tests\Support\DatosQa;

beforeEach(function () {
    $this->qa = DatosQa::escenario();
});

test('las estadísticas del gerente solo cuentan jefes activos y aprobados', function () {
    DatosQa::jefe('f4pendiente', $this->qa->empresaA, ['estado_aprobacion' => 'pendiente']);

    $esperado = JefePas::where('id_empresa', $this->qa->empresaA)
        ->whereHas('user', fn ($q) => $q->where('estado_cuenta', true)->where('estado_aprobacion', 'aprobado'))
        ->count();

    Sanctum::actingAs($this->qa->gerenteA);

    $this->getJson('/api/mobile/gerente/estadisticas')
        ->assertOk()
        ->assertJsonPath('kpis.total_jefes', $esperado);

    expect($esperado)->toBeLessThan(JefePas::where('id_empresa', $this->qa->empresaA)->count());
});

test('los pasantes asignados de un jefe no cuentan pasantías finalizadas', function () {
    $idFinalizada = DatosQa::pasantia('QA Fase4 Finalizada', $this->qa->empresaA, 'FINALIZADO');
    DatosQa::inscripcion(DatosQa::pasante('f4fin'), $idFinalizada, $this->qa->jefeA2, 'finalizado');

    $esperado = Inscripcion::where('idU_jefe', $this->qa->jefeA2->idUser)
        ->whereHas('pasantia', fn ($q) => $q->where('id_empresa', $this->qa->empresaA)->whereNotIn('estado', ['FINALIZADO', 'CANCELADO']))
        ->count();

    Sanctum::actingAs($this->qa->gerenteA);

    $jefe = collect($this->getJson('/api/mobile/gerente/jefes')->assertOk()->json())
        ->firstWhere('id', $this->qa->jefeA2->idUser);

    expect($jefe['pasantes_asignados'])->toBe($esperado);
});

test('show de pasantía y de empresa cargan relaciones que existen', function () {
    expect(app(PasantiaController::class)->show($this->qa->pasantiaA)->getStatusCode())->toBe(200);
    expect(app(EmpresaController::class)->show($this->qa->empresaA))->toBeInstanceOf(\Inertia\Response::class);
});
