<?php

use Illuminate\Support\Facades\Route;
use Modules\Cartera\Http\Controllers\CarteraController;
use Modules\Cartera\Livewire\BandejaCartera;
use Modules\Cartera\Livewire\FichaCliente;

Route::middleware(['auth', 'verified'])->group(function () {
    // T2.3 (RF-CAR-03): bandeja priorizada de gestión, en vivo.
    Route::get('cartera/bandeja', BandejaCartera::class)->name('cartera.bandeja');

    // T2.4 (RF-CAR-04): ficha de cliente con desglose por factura y servicio.
    Route::get('cartera/clientes/{cliente}', FichaCliente::class)->name('cartera.ficha');

    Route::resource('carteras', CarteraController::class)->names('cartera');
});
