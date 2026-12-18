<?php

declare(strict_types=1);

namespace Modules\Integracion\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Modules\Integracion\Models\LoteCarga;

class CargaCompletada
{
    use Dispatchable;

    public LoteCarga $lote;

    public array $resultados;

    /**
     * Create a new event instance.
     *
     * @param  array  $resultados  ['procesados' => int, 'exitosos' => int, 'con_error' => int]
     */
    public function __construct(LoteCarga $lote, array $resultados)
    {
        $this->lote = $lote;
        $this->resultados = $resultados;
    }
}
