<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Cartera\Models\TipoAccionCobranza;

/**
 * Catálogo administrable de acciones de cobranza (Fase 3, T3.1,
 * RF-COB-01): los tipos que el especialista puede registrar, con su
 * plantilla de descripción y si la acción exige monto cobrado. Vive en
 * tabla (no en código) para que la administración lo afine sin
 * desplegar, como los umbrales de la Fase 2 (§7.4 del PLN). El seed es
 * idempotente por clave.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cartera_tipos_accion', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 30)->unique(); // llamada|email|carta|sms|visita|escalacion
            $table->string('nombre'); // etiqueta visible en la bandeja y la ficha
            $table->text('plantilla_descripcion')->nullable(); // texto sugerido al registrar
            $table->boolean('requiere_monto')->default(false); // exige monto_cobrado al realizar
            $table->boolean('activo')->default(true); // el catálogo se apaga sin borrar historia
            $table->unsignedInteger('orden')->default(0); // orden en los selectores
            $table->timestamps();
        });

        $tipos = [
            ['clave' => 'llamada', 'nombre' => 'Llamada de cobranza', 'plantilla_descripcion' => 'Llamada a :cliente para recordar el vencimiento y acordar forma de pago.', 'requiere_monto' => false, 'orden' => 1],
            ['clave' => 'email', 'nombre' => 'Correo electrónico', 'plantilla_descripcion' => 'Correo de recordatorio a :cliente con estado de cuenta adjunto.', 'requiere_monto' => false, 'orden' => 2],
            ['clave' => 'carta', 'nombre' => 'Carta formal', 'plantilla_descripcion' => 'Carta formal de cobranza a :cliente con vencimientos y saldo.', 'requiere_monto' => false, 'orden' => 3],
            ['clave' => 'sms', 'nombre' => 'Mensaje SMS', 'plantilla_descripcion' => 'Recordatorio breve por mensaje de texto a :cliente.', 'requiere_monto' => false, 'orden' => 4],
            ['clave' => 'visita', 'nombre' => 'Visita presencial', 'plantilla_descripcion' => 'Visita al domicilio fiscal o comercial de :cliente.', 'requiere_monto' => false, 'orden' => 5],
            ['clave' => 'escalacion', 'nombre' => 'Escalación a supervisor', 'plantilla_descripcion' => 'La cuenta de :cliente se escala al supervisor operativo por antigüedad o incumplimiento.', 'requiere_monto' => false, 'orden' => 6],
        ];

        foreach ($tipos as $tipo) {
            TipoAccionCobranza::query()->updateOrCreate(
                ['clave' => $tipo['clave']],
                $tipo,
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cartera_tipos_accion');
    }
};
