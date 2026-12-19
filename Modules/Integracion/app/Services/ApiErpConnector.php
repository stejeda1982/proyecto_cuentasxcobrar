<?php

declare(strict_types=1);

namespace Modules\Integracion\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Modules\Integracion\Contracts\ErpSourceInterface;
use RuntimeException;

/**
 * Conector REST del ERP (T1.2).
 *
 * Cliente HTTP sobre la API REST del ERP con autenticación OAuth2
 * (client_credentials): el token se solicita una vez y se cachea hasta
 * su expiración; las peticiones reintentan ante fallos transitorios.
 *
 * La configuración (URL, credenciales, tiempos) vive en
 * config/integracion.php, por entorno, y jamás en el código.
 */
class ApiErpConnector implements ErpSourceInterface
{
    public function __construct(
        protected array $config = [],
    ) {
        $this->config = array_merge(config('integracion.erp', []), $config);
    }

    public function identificador(): string
    {
        return (string) ($this->config['identificador'] ?? 'erp-rest');
    }

    public function clientes(?string $desde = null): array
    {
        return $this->listar('clientes', $desde);
    }

    public function facturas(?string $desde = null): array
    {
        return $this->listar('facturas', $desde);
    }

    public function pagos(?string $desde = null): array
    {
        return $this->listar('pagos', $desde);
    }

    public function consultarFactura(string $clave): ?array
    {
        $respuesta = $this->peticion()->get($this->url("facturas/{$clave}"));

        if ($respuesta->status() === 404) {
            return null;
        }

        if (! $respuesta->successful()) {
            throw new RuntimeException(
                "ERP indisponible al consultar la factura {$clave}: HTTP {$respuesta->status()}",
            );
        }

        return $respuesta->json('data');
    }

    public function consultarCliente(string $clave): ?array
    {
        $respuesta = $this->peticion()->get($this->url("clientes/{$clave}"));

        if ($respuesta->status() === 404) {
            return null;
        }

        if (! $respuesta->successful()) {
            throw new RuntimeException(
                "ERP indisponible al consultar el cliente {$clave}: HTTP {$respuesta->status()}",
            );
        }

        return $respuesta->json('data');
    }

    /**
     * Token OAuth2 client_credentials, cacheado hasta su expiración.
     */
    protected function token(): string
    {
        return Cache::remember(
            'integracion.erp.token',
            (int) ($this->config['token_ttl'] ?? 1800),
            function (): string {
                $respuesta = Http::asForm()
                    ->timeout((int) ($this->config['timeout'] ?? 10))
                    ->post($this->config['token_url'] ?? '', [
                        'grant_type' => 'client_credentials',
                        'client_id' => $this->config['client_id'] ?? '',
                        'client_secret' => $this->config['client_secret'] ?? '',
                    ]);

                if (! $respuesta->successful() || ! $respuesta->json('access_token')) {
                    throw new RuntimeException(
                        'No fue posible autenticar contra el ERP (OAuth2): HTTP '.$respuesta->status(),
                    );
                }

                return (string) $respuesta->json('access_token');
            },
        );
    }

    /**
     * Cliente HTTP con token, timeout y reintentos transitorios.
     */
    protected function peticion()
    {
        return Http::withToken($this->token())
            ->timeout((int) ($this->config['timeout'] ?? 10))
            ->retry(
                (int) ($this->config['reintentos'] ?? 2),
                (int) ($this->config['espera_reintento_ms'] ?? 500),
            );
    }

    /**
     * GET paginado sobre un recurso; concatena todas las páginas.
     *
     * @return array[]
     */
    protected function listar(string $recurso, ?string $desde = null): array
    {
        $registros = [];
        $pagina = 1;

        do {
            $respuesta = $this->peticion()->get($this->url($recurso), array_filter([
                'page' => $pagina,
                'desde' => $desde,
            ]));

            if (! $respuesta->successful()) {
                throw new RuntimeException(
                    "ERP indisponible al listar {$recurso}: HTTP {$respuesta->status()}",
                );
            }

            $lote = $respuesta->json('data') ?? [];

            if (! is_array($lote)) {
                break;
            }

            foreach ($lote as $registro) {
                $registros[] = $registro;
            }

            $ultima = (int) ($respuesta->json('meta.last_page') ?? 1);
            $pagina++;
        } while ($pagina <= $ultima);

        return $registros;
    }

    protected function url(string $recurso): string
    {
        return rtrim((string) ($this->config['base_url'] ?? ''), '/').'/'.ltrim($recurso, '/');
    }
}
