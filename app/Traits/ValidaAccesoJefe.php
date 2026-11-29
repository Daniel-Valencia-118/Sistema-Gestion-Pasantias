<?php

namespace App\Traits;

use App\Models\Actividad;
use App\Models\Inscripcion;

trait ValidaAccesoJefe
{
    protected function jefeSupervisaPasantia($jefe, $idPasantia): bool
    {
        return Inscripcion::where('idU_jefe', $jefe->idU_jefe)
            ->where('id_pasantia', $idPasantia)
            ->exists();
    }

    protected function jefeSupervisaPasante($jefe, $idPasante): bool
    {
        return Inscripcion::where('idU_jefe', $jefe->idU_jefe)
            ->where('idU_pasante', $idPasante)
            ->exists();
    }

    protected function jefeSupervisaActividad($jefe, $idPasante, $idActividad): bool
    {
        $actividad = Actividad::find($idActividad);

        if (!$actividad) {
            return false;
        }

        return Inscripcion::where('idU_jefe', $jefe->idU_jefe)
            ->where('idU_pasante', $idPasante)
            ->where('id_pasantia', $actividad->id_pasantia)
            ->exists();
    }
}
