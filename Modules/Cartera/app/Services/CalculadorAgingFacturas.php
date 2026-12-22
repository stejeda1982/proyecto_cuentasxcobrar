<?php

declare(strict_types=1);

namespace Modules\Cartera\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Cartera\Models\Factura;

/**
 * Cálculo del aging POR FACTURA (T2.1, RF-CAR-01) y su reflejo en los
 * niveles de cobranza N0-N4 (T2.2, RF-CAR-02).
 *
 * El aging de un documento es su distancia en días a la fecha de
 * vencimiento (positivo = días de vencida; negativo = días por vencer)
 * y el bucket se resuelve con los umbrales externalizados en
 * `configuracion` (UmbralesCartera, §6.4 del PLN). Las etiquetas de
 * los buckets se derivan de los umbrales vigentes: afinarlos cambia
 * las fronteras y las etiquetas sin tocar código.
 */
class CalculadorAgingFacturas
{
    /**
     * Días de vencida de un documento (con signo: negativo = aún no
     * vence). Se compara por fecha completa (startOfDay) para que la
     * hora del día no mueva la frontera.
     */
    public static function diasVencidos(CarbonInterface $fechaVencimiento, ?CarbonInterface $hoy = null): int
    {
        $dia = Carbon::parse($hoy ?? Carbon::now())->startOfDay();
        $vencimiento = Carbon::parse($fechaVencimiento->format('Y-m-d'));

        // Carbon 3: diffInDays es positivo hacia el futuro; se invierte
        // para que positivo = días de vencida (convenio de diasParaCumplir).
        return (int) round(-$dia->diffInDays($vencimiento));
    }

    /**
     * Bucket de aging (RF-CAR-01): etiqueta derivada de los umbrales
     * vigentes; con los valores por defecto produce los tramos del PLN
     * (0-30, 31-60, 61-90, 91-180, +180).
     */
    public static function bucket(int $diasVencidos): string
    {
        $b1 = UmbralesCartera::entero('cartera.aging.limite_b1');
        $b2 = UmbralesCartera::entero('cartera.aging.limite_b2');
        $b3 = UmbralesCartera::entero('cartera.aging.limite_b3');
        $b4 = UmbralesCartera::entero('cartera.aging.limite_b4');

        return match (true) {
            $diasVencidos <= $b1 => "0-{$b1}",
            $diasVencidos <= $b2 => ($b1 + 1)."-{$b2}",
            $diasVencidos <= $b3 => ($b2 + 1)."-{$b3}",
            $diasVencidos <= $b4 => ($b3 + 1)."-{$b4}",
            default => "+{$b4}",
        };
    }

    /**
     * Nivel de cobranza que corresponde por antigüedad (RF-CAR-02):
     * N0 = vigente, N1/N2/N3 por fronteras configurables y N4 para la
     * cartera más antigua.
     */
    public static function nivelCobranza(int $diasVencidos): string
    {
        $n2 = UmbralesCartera::entero('cartera.niveles.N2_dias');
        $n3 = UmbralesCartera::entero('cartera.niveles.N3_dias');
        $n4 = UmbralesCartera::entero('cartera.niveles.N4_dias');

        return match (true) {
            $diasVencidos <= 0 => 'N0',
            $diasVencidos < $n2 => 'N1',
            $diasVencidos < $n3 => 'N2',
            $diasVencidos < $n4 => 'N3',
            default => 'N4',
        };
    }

    /**
     * Etiquetas de los cinco buckets con los umbrales vigentes.
     *
     * @return string[]
     */
    public static function etiquetasBuckets(): array
    {
        $b1 = UmbralesCartera::entero('cartera.aging.limite_b1');
        $b2 = UmbralesCartera::entero('cartera.aging.limite_b2');
        $b3 = UmbralesCartera::entero('cartera.aging.limite_b3');
        $b4 = UmbralesCartera::entero('cartera.aging.limite_b4');

        return [
            "0-{$b1}",
            ($b1 + 1)."-{$b2}",
            ($b2 + 1)."-{$b3}",
            ($b3 + 1)."-{$b4}",
            "+{$b4}",
        ];
    }

    /**
     * Clasificación completa de una factura.
     *
     * @return array{dias_vencidos: int, bucket: string, nivel: string}
     */
    public static function clasificar(Factura $factura, ?CarbonInterface $hoy = null): array
    {
        $dias = self::diasVencidos($factura->fecha_vencimiento, $hoy);

        return [
            'dias_vencidos' => $dias,
            'bucket' => self::bucket($dias),
            'nivel' => self::nivelCobranza($dias),
        ];
    }

    /**
     * Resumen de aging de una cartera de facturas: facturas y saldo
     * por bucket (ficha de cliente y reportes).
     *
     * @param  Collection  $facturas
     * @return array<string, array{facturas: int, saldo: float}>
     */
    public static function resumen(Collection $facturas): array
    {
        $resumen = [];

        foreach (self::etiquetasBuckets() as $etiqueta) {
            $resumen[$etiqueta] = ['facturas' => 0, 'saldo' => 0.0];
        }

        foreach ($facturas as $factura) {
            $etiqueta = self::bucket(self::diasVencidos($factura->fecha_vencimiento));
            $resumen[$etiqueta]['facturas']++;
            $resumen[$etiqueta]['saldo'] += (float) $factura->saldo_pendiente;
        }

        return $resumen;
    }
}
