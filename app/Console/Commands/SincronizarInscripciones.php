<?php

namespace App\Console\Commands;

use App\Models\Pasantia;
use App\Traits\SincronizaEstadosInscripciones;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SincronizarInscripciones extends Command
{
    use SincronizaEstadosInscripciones;

    protected $signature = 'pasantias:sincronizar {--simular : Muestra los cambios sin guardarlos}';

    protected $description = 'Alinea el estado de las inscripciones con el de su pasantía y recalcula cupos_disponibles';

    public function handle(): int
    {
        $simular = (bool) $this->option('simular');
        $filas = [];

        DB::transaction(function () use ($simular, &$filas) {
            foreach (Pasantia::with('inscripciones')->orderBy('id_pasantia')->get() as $pasantia) {
                $cambiosEstado = $pasantia->inscripciones
                    ->filter(fn ($i) => $this->estadoInscripcionSegunPasantia($pasantia->estado, $i->estado) !== $i->estado)
                    ->map(fn ($i) => "#{$i->id_inscripcion} {$i->estado}→" . $this->estadoInscripcionSegunPasantia($pasantia->estado, $i->estado))
                    ->values();

                $disponiblesCorrectos = max(0, (int) $pasantia->cupos - $pasantia->cuposOcupados());
                $cuposDesalineados = (int) $pasantia->cupos_disponibles !== $disponiblesCorrectos;

                if ($cambiosEstado->isEmpty() && !$cuposDesalineados) {
                    continue;
                }

                $filas[] = [
                    $pasantia->id_pasantia,
                    $pasantia->estado,
                    $cambiosEstado->implode(', ') ?: '-',
                    $cuposDesalineados ? "{$pasantia->cupos_disponibles}→{$disponiblesCorrectos}" : '-',
                ];

                if (!$simular) {
                    $this->sincronizarInscripcionesDePasantia($pasantia);
                    $pasantia->recalcularCuposDisponibles();
                }
            }
        });

        if (!$filas) {
            $this->info('No hay datos desalineados.');
            return self::SUCCESS;
        }

        $this->table(['Pasantía', 'Estado', 'Inscripciones', 'Cupos disponibles'], $filas);
        $this->info($simular ? 'Simulación: no se guardó ningún cambio.' : 'Cambios guardados.');

        return self::SUCCESS;
    }
}
