<?php

namespace Tests\Support;

use App\Models\Pasantia;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatosQa
{
    public const PASSWORD = 'Qa12345!';
    public const MENCION = 'QA Mencion';

    public static function usuario(string $clave, array $estado = []): User
    {
        $nombreUser = 'qa_' . $clave;
        $existente = User::where('nombre_user', $nombreUser)->first();

        if ($existente) {
            DB::table('usuario')->where('idUser', $existente->idUser)->update(array_merge([
                'password' => Hash::make(self::PASSWORD),
                'estado_cuenta' => true,
                'estado_aprobacion' => 'aprobado',
            ], $estado));

            return User::find($existente->idUser);
        }

        $id = DB::table('usuario')->insertGetId(array_merge([
            'nombre_user' => $nombreUser,
            'password' => Hash::make(self::PASSWORD),
            'numero_cel' => '70000000',
            'ci' => 'QA-' . $clave,
            'correo' => $nombreUser . '@qa.test',
            'nombre' => 'QA',
            'ap_paterno' => ucfirst($clave),
            'ap_materno' => 'Prueba',
            'fecha_nac' => '2000-01-01',
            'estado_cuenta' => true,
            'estado_aprobacion' => 'aprobado',
        ], $estado), 'idUser');

        return User::find($id);
    }

    public static function gerente(string $clave): array
    {
        $user = self::usuario('ger_' . $clave);
        DB::table('gerente')->updateOrInsert(['idU_gerente' => $user->idUser], ['nro_secun' => '70000001']);

        $empresa = DB::table('empresa')->where('idU_gerente', $user->idUser)->first();
        $idEmpresa = $empresa ? $empresa->id_empresa : DB::table('empresa')->insertGetId([
            'nombre' => 'QA Empresa ' . strtoupper($clave),
            'direccion' => 'Calle QA',
            'email' => 'empresa_' . $clave . '@qa.test',
            'nit' => 'QA-NIT-' . $clave,
            'telefono' => '70000002',
            'idU_gerente' => $user->idUser,
        ], 'id_empresa');

        return [$user, $idEmpresa];
    }

    public static function jefe(string $clave, int $idEmpresa, array $estado = []): User
    {
        $user = self::usuario('jefe_' . $clave, $estado);
        DB::table('jefe_pas')->updateOrInsert(
            ['idU_jefe' => $user->idUser],
            ['id_empresa' => $idEmpresa, 'cargo' => 'Jefe QA', 'area' => 'QA']
        );

        return $user;
    }

    public static function pasante(string $clave): User
    {
        $user = self::usuario('pas_' . $clave);
        DB::table('pasante')->updateOrInsert(
            ['idU_pasante' => $user->idUser],
            ['ru' => 'QA-RU-' . $clave, 'matricula' => 'QA-MAT-' . $clave, 'semestre' => 8, 'mencion' => self::MENCION]
        );

        return $user;
    }

    public static function admin(): User
    {
        $user = self::usuario('admin');
        DB::table('administrador')->updateOrInsert(
            ['idU_admi' => $user->idUser],
            ['correo_secundario' => 'qa_admin_2@qa.test']
        );

        return $user;
    }

    public static function pasantia(string $nombre, int $idEmpresa, string $estado, int $cupos = 5): int
    {
        $existente = DB::table('pasantia')->where('nombre_pas', $nombre)->where('id_empresa', $idEmpresa)->first();

        if ($existente) {
            return $existente->id_pasantia;
        }

        return DB::table('pasantia')->insertGetId([
            'nombre_pas' => $nombre,
            'estado' => $estado,
            'mencion' => self::MENCION,
            'fecha_ini' => now()->subDays(10)->toDateString(),
            'fecha_fin' => now()->addDays(60)->toDateString(),
            'cupos' => $cupos,
            'cupos_disponibles' => $cupos,
            'carga_horaria' => 4,
            'turno' => 'Mañana',
            'id_empresa' => $idEmpresa,
        ], 'id_pasantia');
    }

    public static function actividad(string $nombre, int $idPasantia): int
    {
        $existente = DB::table('actividad')->where('nombre_act', $nombre)->where('id_pasantia', $idPasantia)->first();

        if ($existente) {
            return $existente->id_actividad;
        }

        return DB::table('actividad')->insertGetId([
            'nombre_act' => $nombre,
            'tipo' => 'QA',
            'fecha_ini' => now()->subDays(5)->toDateString(),
            'fecha_fin' => now()->addDays(5)->toDateString(),
            'descripcion' => 'Actividad de prueba QA',
            'id_pasantia' => $idPasantia,
        ], 'id_actividad');
    }

    public static function inscripcion(User $pasante, int $idPasantia, ?User $jefe, string $estado = 'iniciado'): int
    {
        DB::table('inscripcion')->updateOrInsert(
            ['idU_pasante' => $pasante->idUser, 'id_pasantia' => $idPasantia],
            [
                'estado' => $estado,
                'idU_jefe' => $jefe?->idUser,
                'fecha_insc' => now()->toDateString(),
                'hora_insc' => now()->toTimeString(),
            ]
        );

        Pasantia::find($idPasantia)->recalcularCuposDisponibles();

        return DB::table('inscripcion')
            ->where('idU_pasante', $pasante->idUser)
            ->where('id_pasantia', $idPasantia)
            ->value('id_inscripcion');
    }

    public static function escenario(): object
    {
        [$gerenteA, $empresaA] = self::gerente('a');
        [$gerenteB, $empresaB] = self::gerente('b');

        $jefeA1 = self::jefe('a1', $empresaA);
        $jefeA2 = self::jefe('a2', $empresaA);
        $jefeB = self::jefe('b', $empresaB);

        $pasante1 = self::pasante('1');
        $pasante2 = self::pasante('2');
        $pasante3 = self::pasante('3');

        $pasantiaA = self::pasantia('QA Pasantia A', $empresaA, 'INICIADO');
        $actividadA = self::actividad('QA Actividad A', $pasantiaA);

        $inscripcion1 = self::inscripcion($pasante1, $pasantiaA, $jefeA1);
        $inscripcion2 = self::inscripcion($pasante2, $pasantiaA, $jefeA2);

        return (object) compact(
            'gerenteA', 'empresaA', 'gerenteB', 'empresaB',
            'jefeA1', 'jefeA2', 'jefeB',
            'pasante1', 'pasante2', 'pasante3',
            'pasantiaA', 'actividadA', 'inscripcion1', 'inscripcion2'
        );
    }
}
