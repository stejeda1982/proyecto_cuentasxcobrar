<?php

declare(strict_types=1);

namespace Modules\Integracion\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Modules\Integracion\Contracts\ErpSourceInterface;
use Modules\Integracion\Jobs\ProcesarCargaJob;
use Modules\Integracion\Models\LoteCarga;
use RuntimeException;

/**
 * Orquestador de cargas contra el ERP (T1.4, T1.9, T1.10).
 *
 * Tres tipos de ejecución, todos con las mismas garantías de idempotencia
 * (UPSERT por clave natural del ERP) y todos dejando bitácora en
 * integracion.carga con su origen:
 *
 * - cargaNocturna(): batch diario programado (origen 'batch_nocturno').
 * - consultaDirigida(): refresco durante el día de un cliente o factura
 *   concreta para reflejar pagos recientes (RF-INT-07, origen 'api_dirigida').
 * - reproceso(): reproceso controlado por rango de fechas ordenado por el
 *   administrador técnico (RF-INT-08, origen 'reproceso').
 */
class EjecutorCargaErp
{
    /** Entidad ERP plural → tipo de registro singular. */
    protected const TIPOS = [
        'clientes' => 'cliente',
        'facturas' => 'factura',
        'pagos' => 'pago',
    ];

    public function __construct(protected ErpSourceInterface $fuente) {}

    /**
     * Carga batch nocturna: un lote por entidad (T1.4).
     *
     * @param  array|null  $entidades  Subconjunto de ['clientes','facturas','pagos'] o null para todas
     * @param  string|null  $desde  Filtro incremental (RFC 3339 / AAAA-MM-DD)
     * @return array<string, LoteCarga> Lote creado por entidad
     */
    public function cargaNocturna(?array $entidades = null, ?string $desde = null): array
    {
        $entidades = $entidades ?? config('integracion.carga.entidades', array_keys(self::TIPOS));

        return $this->ejecutarPorEntidad(
            $entidades,
            origen: 'batch_nocturno',
            desde: $desde,
            fechaProceso: now()->toDateString(),
        );
    }

    /**
     * Reproceso controlado por rango de fechas (RF-INT-08, T1.10).
     *
     * @param  string  $desde  AAAA-MM-DD de inicio del rango
     * @param  string|null  $hasta  AAAA-MM-DD de fin (por defecto hoy)
     * @param  int|null  $usuarioId  Usuario que ordena el reproceso (bitácora)
     * @return array<string, LoteCarga> Lote creado por entidad
     */
    public function reproceso(string $desde, ?string $hasta = null, ?int $usuarioId = null): array
    {
        $hasta ??= now()->toDateString();
        $inicio = Carbon::parse($desde)->startOfDay();
        $fin = Carbon::parse($hasta)->endOfDay();

        if ($fin->lt($inicio)) {
            throw new RuntimeException('El rango de reproceso es inverso: desde es posterior a hasta');
        }

        $maximo = (int) config('integracion.carga.reproceso_maximo_dias', 31);
        if ($inicio->diffInDays($fin) + 1 > $maximo) {
            throw new RuntimeException("El rango de reproceso no puede exceder {$maximo} días");
        }

        Log::notice('Reproceso de integración ordenado', [
            'desde' => $inicio->toDateString(),
            'hasta' => $fin->toDateString(),
            'usuario_id' => $usuarioId,
        ]);

        return $this->ejecutarPorEntidad(
            entidades: null, // todas
            origen: 'reproceso',
            desde: $inicio->toDateString(),
            fechaProceso: $fin->toDateString(),
            usuarioId: $usuarioId,
        );
    }

    /**
     * Consulta dirigida de un cliente o factura durante el día (RF-INT-07,
     * T1.9): pide el registro fresco al ERP y lo procesa inmediatamente
     * (sin cola) para responder con el estado actualizado.
     *
     * @param  string  $entidad  'cliente' | 'factura'
     * @param  string  $clave  Clave ERP del registro
     * @return array{encontrado: bool, lote: LoteCarga, registro: mixed}
     */
    public function consultaDirigida(string $entidad, string $clave, ?int $usuarioId = null): array
    {
        if (! in_array($entidad, ['cliente', 'factura'], true)) {
            throw new RuntimeException("Entidad no soportada para consulta dirigida: '{$entidad}'");
        }

        $crudo = $entidad === 'factura'
            ? $this->fuente->consultarFactura($clave)
            : $this->fuente->consultarCliente($clave);

        if ($crudo === null) {
            return ['encontrado' => false, 'lote' => $this->loteVacioConsulta($entidad, $usuarioId), 'registro' => null];
        }

        $lote = $this->crearLote(
            entidad: $entidad,
            datos: [$crudo],
            tipo: $entidad,
            origen: 'api_dirigida',
            usuarioId: $usuarioId,
        );

        // Proceso inmediato (sin job): la respuesta debe reflejar el dato ya persistido
        app(ServicioCargaERP::class)->procesarLote($lote);
        $lote->refresh();

        return ['encontrado' => true, 'lote' => $lote, 'registro' => $lote->registros()->first()];
    }

    /**
     * Ejecutar la carga de las entidades indicadas, creando un lote por
     * entidad y despachando su job de procesamiento.
     *
     * @return array<string, LoteCarga>
     */
    protected function ejecutarPorEntidad(
        ?array $entidades,
        string $origen,
        ?string $desde,
        string $fechaProceso,
        ?int $usuarioId = null,
    ): array {
        $porEntidad = [];

        foreach (self::TIPOS as $entidadPlural => $tipo) {
            if ($entidades !== null && ! in_array($entidadPlural, $entidades, true)) {
                continue;
            }

            $datos = $this->extraer($entidadPlural, $desde);

            $porEntidad[$entidadPlural] = $this->crearLote(
                entidad: $entidadPlural,
                datos: $datos,
                tipo: $tipo,
                origen: $origen,
                desde: $desde,
                fechaProceso: $fechaProceso,
                usuarioId: $usuarioId,
            );

            ProcesarCargaJob::dispatch($porEntidad[$entidadPlural]->id);
        }

        return $porEntidad;
    }

    /** Registros crudos de una entidad del ERP (RFC 3339 opcional). */
    protected function extraer(string $entidad, ?string $desde): array
    {
        $desdeIso = $desde !== null
            ? Carbon::parse($desde)->toIso8601String()
            : null;

        return match ($entidad) {
            'clientes' => $this->fuente->clientes($desdeIso),
            'facturas' => $this->fuente->facturas($desdeIso),
            'pagos' => $this->fuente->pagos($desdeIso),
            default => throw new RuntimeException("Entidad ERP desconocida: '{$entidad}'"),
        };
    }

    /**
     * Crear el lote en la bitácora y encolar sus registros crudos.
     *
     * @param  array<int, array>  $datos
     */
    protected function crearLote(
        string $entidad,
        array $datos,
        string $tipo,
        string $origen,
        ?string $desde = null,
        ?string $fechaProceso = null,
        ?int $usuarioId = null,
    ): LoteCarga {
        $nombre = sprintf(
            'Carga %s %s %s%s',
            $origen,
            $this->fuente->identificador(),
            $entidad,
            $desde !== null ? " (desde {$desde})" : '',
        );

        return app(ServicioCargaERP::class)->iniciarCarga(
            nombre: $nombre,
            fuente_erp: $this->fuente->identificador(),
            datosRaw: $datos,
            tipoRegistro: $tipo,
            meta: [
                'origen' => $origen,
                'fecha_proceso' => $fechaProceso ?? now()->toDateString(),
                'usuario_id' => $usuarioId,
            ],
        );
    }

    /** Lote de bitácora para una consulta dirigida sin resultado en el ERP. */
    protected function loteVacioConsulta(string $entidad, ?int $usuarioId): LoteCarga
    {
        return $this->crearLote(
            entidad: $entidad,
            datos: [],
            tipo: $entidad,
            origen: 'api_dirigida',
            usuarioId: $usuarioId,
        );
    }
}
