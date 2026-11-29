<?php
// app/Traits/SincronizaEstadosInscripciones.php

namespace App\Traits;

use App\Models\Inscripcion;
use App\Models\Pasantia;

trait SincronizaEstadosInscripciones
{
    /**
     * Sincroniza los estados de las inscripciones según el estado de la pasantía.
     *
     * Reglas:
     * - Si Pasantía.estado === 'ABIERTA' y Inscripcion.estado != 'inscrito' → actualiza a 'inscrito'
     * - Si Pasantía.estado === 'INICIADO' y Inscripcion.estado != 'iniciado' → actualiza a 'iniciado'
     * - Si Pasantía.estado === 'FINALIZADO' y Inscripcion.estado === 'inscrito' → actualiza a 'iniciado'
     *
     * @param \Illuminate\Database\Eloquent\Collection $inscripciones
     * @return \Illuminate\Database\Eloquent\Collection
     */
    protected function sincronizarEstadosInscripciones($inscripciones)
    {
        foreach ($inscripciones as $inscripcion) {
            $nuevoEstado = $this->estadoInscripcionSegunPasantia($inscripcion->pasantia->estado, $inscripcion->estado);

            if ($nuevoEstado !== $inscripcion->estado) {
                $inscripcion->estado = $nuevoEstado;
                $inscripcion->save();
            }
        }

        return $inscripciones;

        // foreach ($inscripciones as $inscripcion) {
        //     $estadoPasantia = $inscripcion->pasantia->estado;
        //     $estadoInscripcion = $inscripcion->estado;
        //     $actualizado = false;
        //
        //     // Regla 1: Si la pasantía está ABIERTA, la inscripción debe estar 'inscrito'
        //     if ($estadoPasantia === 'ABIERTA' && $estadoInscripcion !== 'finalizado') {
        //         $inscripcion->estado = 'iniciado';
        //         $actualizado = true;
        //     }
        //
        //     // Regla 2: Si la pasantía está INICIADO, la inscripción debe estar 'iniciado'
        //     if ($estadoPasantia === 'INICIADO' && $estadoInscripcion !== 'finalizado') {
        //         $inscripcion->estado = 'iniciado';
        //         $actualizado = true;
        //     }
        //
        //     if ($actualizado) {
        //         $inscripcion->save();
        //     }
        // }
        //
        // // Refrescar cada modelo individualmente para obtener datos actualizados (opcional)
        // $inscripciones->each->refresh();
        //
        // return $inscripciones;
    }

    protected function estadoInscripcionSegunPasantia(?string $estadoPasantia, ?string $estadoInscripcion): ?string
    {
        if ($estadoInscripcion === 'finalizado') {
            return $estadoInscripcion;
        }

        return match ($estadoPasantia) {
            'ABIERTA' => 'inscrito',
            'INICIADO' => 'iniciado',
            'FINALIZADO' => $estadoInscripcion === 'inscrito' ? 'iniciado' : $estadoInscripcion,
            default => $estadoInscripcion,
        };
    }

    protected function sincronizarInscripcionesDePasantia(Pasantia $pasantia): int
    {
        $consulta = Inscripcion::where('id_pasantia', $pasantia->id_pasantia)
            ->where('estado', '!=', 'finalizado');

        return match ($pasantia->estado) {
            'ABIERTA' => $consulta->where('estado', '!=', 'inscrito')->update(['estado' => 'inscrito']),
            'INICIADO' => $consulta->where('estado', '!=', 'iniciado')->update(['estado' => 'iniciado']),
            'FINALIZADO' => $consulta->where('estado', 'inscrito')->update(['estado' => 'iniciado']),
            default => 0,
        };
    }
}
