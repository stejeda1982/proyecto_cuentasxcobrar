<?php

declare(strict_types=1);

namespace Modules\Integracion\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Modules\Integracion\Events\CargaCompletada;
use Modules\Integracion\Models\FalloIntegracion;
use Modules\Integracion\Models\LoteCarga;
use Modules\Integracion\Services\ServicioCargaERP;
use Throwable;

/**
 * Job para procesar un lote de carga integración de forma async (T1.11-T1.15).
 *
 * Características:
 * - Procesamiento batch con memoria eficiente
 * - Reintentos automáticos con backoff exponencial
 * - Registro de fallos en tabla dedicada
 * - Actualización de estado de lote
 * - Integración con servicio principal
 */
class ProcesarCargaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected int $loteId;

    protected int $loteSize = 100;

    /**
     * Create a new job instance.
     */
    public function __construct(int $loteId, int $loteSize = 100)
    {
        $this->loteId = $loteId;
        $this->loteSize = $loteSize;
    }

    /**
     * Execute the job.
     *
     * @throws Throwable
     */
    public function handle(): void
    {
        $lote = LoteCarga::find($this->loteId);

        if (! $lote) {
            Log::error('Lote de integración no encontrado', ['lote_id' => $this->loteId]);

            return;
        }

        if ($lote->haCompletado()) {
            Log::info('Lote ya completado, saltando', ['lote_id' => $lote->id]);

            return;
        }

        // Marcar como en progreso
        $lote->update(['estado' => 'processing']);

        try {
            $servicio = new ServicioCargaERP;
            $resultados = $servicio->procesarLote($lote, $this->loteSize);

            // Verificar si completamos (por contadores; refrescar atributos
            // mutados en memoria por procesarLote)
            if ($lote->total_registros > 0 && $resultados['procesados'] >= $lote->total_registros) {
                // Emitir evento de finalización
                Event::dispatch(
                    new CargaCompletada($lote, $resultados)
                );
            }

            Log::info('Lote de integración procesado', [
                'lote_id' => $lote->id,
                'resultados' => $resultados,
            ]);
        } catch (Throwable $e) {
            // Marcar lote como fallido y registrar error
            $lote->update(['estado' => 'failed']);

            FalloIntegracion::create([
                'entidad_id' => $lote->id,
                'entidad_tipo' => 'lote_carga',
                'categoria' => 'excepcion',
                'codigo_error' => 'EXC-010',
                'mensaje_error' => $e->getMessage(),
                'contexto' => ['fallo_job' => true],
            ]);

            Log::error('Error fatal procesando lote integración', [
                'lote_id' => $lote->id,
                'error' => $e->getMessage(),
                'intento' => $this->attempts() + 1,
            ]);

            // Re-lanzar para reintento si no hemos excedido el límite
            if ($this->attempts() < 3) {
                $this->delay($this->proximoRetardo());
                throw $e; // El queue manager capturará la excepción y programará el reintento
            }
        }
    }

    /**
     * Calcular retardo exponencial antes del reintento.
     */
    public function proximoRetardo(): int
    {
        $backoffs = [60, 300, 900]; // 1min, 5min, 15min en segundos
        $index = min($this->attempts(), count($backoffs) - 1);

        return $backoffs[$index];
    }

    /**
     * Determinar si el job debe ser eliminado cuando el modelo ya no existe.
     */
    public function deleteWhenMissingModels(): bool
    {
        return false; // Queremos conservar el registro para auditoría
    }
}
