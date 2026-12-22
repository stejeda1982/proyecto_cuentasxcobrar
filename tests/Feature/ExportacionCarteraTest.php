<?php

declare(strict_types=1);

use Modules\Cartera\Models\Factura;
use Modules\Cartera\Services\ConsultaBandeja;
use Modules\Cartera\Services\EscaladorNiveles;
use Modules\Cartera\Services\ExportadorCartera;
use Modules\Cartera\Services\UmbralesCartera;
use Modules\Seguridad\Database\Seeders\SeguridadDatabaseSeeder;
use Modules\Seguridad\Models\Usuario;

/**
 * Fase 2 — T2.7 (RF-CAR-07): exportación de la cartera filtrada a CSV
 * con BOM UTF-8 y las mismas columnas de la bandeja; la consulta es la
 * compartida con la bandeja (ConsultaBandeja), de modo que el archivo
 * es exactamente la cartera que el especialista ve filtrada
 * (criterio 6.6.5).
 */
beforeEach(function () {
    UmbralesCartera::refrescar();
    $this->seed(SeguridadDatabaseSeeder::class);
});

describe('T2.7 · Exportación de cartera a CSV', function () {
    it('genera CSV con BOM UTF-8 y encabezados en español', function () {
        $cliente = crearClienteCartera(nombre: 'Distribuidora Aurea');
        agregarFactura($cliente, -45, '2000.00', 'Internet', 'FAC-045');
        EscaladorNiveles::recalcularTodo();

        $csv = ExportadorCartera::csv(ConsultaBandeja::consulta()->get());

        expect(str_starts_with($csv, "\xEF\xBB\xBF"))->toBeTrue()
            ->and(str_contains($csv, 'Folio,Cliente,Servicio,Emisión,Vencimiento,"Días vencidos",Bucket,Nivel,Estado,"Saldo pendiente"'))->toBeTrue()
            ->and(str_contains($csv, 'FAC-045,"Distribuidora Aurea",Internet'))->toBeTrue()
            ->and(str_contains($csv, '31-60,N2,vencida,2000.00'))->toBeTrue();
    });

    it('exporta exactamente la cartera filtrada por nivel (criterio 6.6.5)', function () {
        $cliente = crearClienteCartera();
        agregarFactura($cliente, -45, '2000.00', null, 'FAC-045'); // N2
        agregarFactura($cliente, -20, '1000.00', null, 'FAC-020'); // N1
        agregarFactura($cliente, -200, '8000.00', null, 'FAC-200'); // N4
        EscaladorNiveles::recalcularTodo();

        $csv = ExportadorCartera::csv(ConsultaBandeja::consulta('N2')->get());

        expect(str_contains($csv, 'FAC-045'))->toBeTrue()
            ->and(str_contains($csv, 'FAC-020'))->toBeFalse()
            ->and(str_contains($csv, 'FAC-200'))->toBeFalse()
            ->and(substr_count($csv, "\n"))->toBe(2); // encabezados + una fila
    });

    it('respeta el filtro por bucket y la búsqueda por folio o cliente', function () {
        $cliente = crearClienteCartera(nombre: 'Hoteles del Centro');
        agregarFactura($cliente, -45, '2000.00', null, 'FAC-045'); // 31-60
        agregarFactura($cliente, -75, '1000.00', null, 'FAC-075'); // 61-90
        EscaladorNiveles::recalcularTodo();

        $porBucket = ExportadorCartera::csv(ConsultaBandeja::consulta('', '31-60')->get());

        expect(str_contains($porBucket, 'FAC-045'))->toBeTrue()
            ->and(str_contains($porBucket, 'FAC-075'))->toBeFalse();

        $porBusqueda = ExportadorCartera::csv(ConsultaBandeja::consulta('', '', 'Hoteles')->get());

        expect(str_contains($porBusqueda, 'FAC-045'))->toBeTrue()
            ->and(str_contains($porBusqueda, 'FAC-075'))->toBeTrue();

        $porFolio = ExportadorCartera::csv(ConsultaBandeja::consulta('', '', 'FAC-075')->get());

        expect(str_contains($porFolio, 'FAC-075'))->toBeTrue()
            ->and(str_contains($porFolio, 'FAC-045'))->toBeFalse();
    });

    it('excluye castigadas y conciliadas de la exportación', function () {
        $cliente = crearClienteCartera();
        agregarFactura($cliente, -45, '2000.00', null, 'FAC-045');
        agregarFactura($cliente, -90, '700.00', null, 'FAC-090', 'castigada');
        agregarFactura($cliente, -30, '300.00', null, 'FAC-030', 'conciliada');
        EscaladorNiveles::recalcularTodo();

        $csv = ExportadorCartera::csv(ConsultaBandeja::consulta()->get());

        expect(str_contains($csv, 'FAC-045'))->toBeTrue()
            ->and(str_contains($csv, 'FAC-090'))->toBeFalse()
            ->and(str_contains($csv, 'FAC-030'))->toBeFalse()
            ->and(Factura::query()->count())->toBe(3);
    });

    it('la ruta de descarga entrega CSV adjunto a un usuario autenticado', function () {
        $cliente = crearClienteCartera(nombre: 'Industrias del Norte');
        agregarFactura($cliente, -45, '2000.00', 'Internet', 'FAC-045');
        EscaladorNiveles::recalcularTodo();

        $tecnico = Usuario::query()->where('usuario', 'admin.tecnico')->first();

        $respuesta = $this->actingAs($tecnico)->get(route('cartera.exportar', ['nivel' => 'N2']));

        $csv = $respuesta->streamedContent();

        $respuesta->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        expect(str_starts_with($csv, "\xEF\xBB\xBF"))->toBeTrue()
            ->and(str_contains($csv, 'FAC-045,"Industrias del Norte"'))->toBeTrue();
    });
});
