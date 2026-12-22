<?php

declare(strict_types=1);

namespace Modules\Cartera\Services;

use DomainException;
use Illuminate\Support\Collection;
use Modules\Cartera\Models\AsignacionCartera;
use Modules\Cartera\Models\CambioAsignacion;
use Modules\Cartera\Models\Cliente;
use Modules\Seguridad\Models\Usuario;
use SharedKernel\Enums\Rol;

/**
 * Gestor del dominio de asignación de cartera (Fase 4, T4.1/T4.2,
 * RF-ASI-01/02): asignación manual de clientes a especialistas,
 * reasignación con cierre de la asignación anterior y registro de cada
 * cambio en `cartera_cambios_asignacion` (anterior, nuevo, usuario que
 * ejecuta y fecha — criterio de aceptación de la fase).
 *
 * La carga de trabajo se mide sobre la cartera real de la Fase 2
 * (facturas gestionables, RF-CAR-05) para que el saldo de cada
 * especialista sea coherente con la bandeja.
 */
class GestorAsignaciones
{
    /**
     * Especialistas comerciales activos: los únicos que reciben cuentas
     * en la asignación manual o masiva.
     *
     * @return Collection<int, Usuario>
     */
    public static function especialistas(): Collection
    {
        /** @var Collection<int, Usuario> $especialistas */
        $especialistas = Usuario::query()
            ->where('activo', true)
            ->whereHas('rol', fn ($consulta) => $consulta->where('slug', Rol::Especialista->value))
            ->orderBy('id')
            ->get();

        return $especialistas;
    }

    /** Asignación activa de un cliente (o null si no la tiene asignada). */
    public static function asignacionActivaDe(Cliente $cliente): ?AsignacionCartera
    {
        /** @var AsignacionCartera|null */
        $asignacion = AsignacionCartera::query()
            ->where('cliente_id', $cliente->id)
            ->where('estado', 'activa')
            ->orderByDesc('fecha_asignacion')
            ->first();

        return $asignacion;
    }

    /** Especialista vigente de un cliente (o null si no tiene). */
    public static function especialistaDe(Cliente $cliente): ?Usuario
    {
        return self::asignacionActivaDe($cliente)?->usuario;
    }

    /**
     * Asignación manual (T4.1, RF-ASI-01): entrega la cuenta a un
     * especialista y deja el cambio en el historial. Rechaza clientes
     * con asignación activa (para eso está la reasignación).
     */
    public static function asignar(Cliente $cliente, Usuario $especialista, string $motivo, ?Usuario $accion = null): AsignacionCartera
    {
        if (self::asignacionActivaDe($cliente) !== null) {
            throw new DomainException('El cliente ya tiene una asignación activa; use la reasignación.');
        }

        $asignacion = AsignacionCartera::create([
            'cliente_id' => $cliente->id,
            'usuario_id' => $especialista->id,
            'fecha_asignacion' => now(),
            'motivo' => $motivo,
            'estado' => 'activa',
        ]);

        self::registrarCambio($cliente, null, $especialista, 'asignacion', $motivo, $accion);

        return $asignacion;
    }

    /**
     * Reasignación con historial (T4.2, RF-ASI-02): cierra la asignación
     * vigente, abre la nueva y registra especialista anterior, nuevo,
     * usuario que ejecuta y fecha (criterio de aceptación de la fase).
     */
    public static function reasignar(Cliente $cliente, Usuario $nuevoEspecialista, string $motivo, ?Usuario $accion = null): AsignacionCartera
    {
        $actual = self::asignacionActivaDe($cliente);

        if ($actual === null) {
            throw new DomainException('El cliente no tiene una asignación activa que reasignar.');
        }

        if ($actual->usuario_id === $nuevoEspecialista->id) {
            throw new DomainException('El cliente ya está asignado a ese especialista.');
        }

        $anteriorId = $actual->usuario_id;

        $actual->update([
            'estado' => 'reasignada',
            'fecha_finalizacion' => now(),
            'motivo_finalizacion' => $motivo,
        ]);

        $nueva = AsignacionCartera::create([
            'cliente_id' => $cliente->id,
            'usuario_id' => $nuevoEspecialista->id,
            'fecha_asignacion' => now(),
            'motivo' => $motivo,
            'estado' => 'activa',
        ]);

        /** @var Usuario|null $anterior */
        $anterior = Usuario::query()->find($anteriorId);

        self::registrarCambio($cliente, $anterior, $nuevoEspecialista, 'reasignacion', $motivo, $accion);

        return $nueva;
    }

    /**
     * Cartera vigente de un especialista (RF-ASI-04): los clientes con
     * asignación activa a su nombre.
     *
     * @return Collection<int, Cliente>
     */
    public static function clientesDe(Usuario $especialista): Collection
    {
        /** @var Collection<int, Cliente> $clientes */
        $clientes = Cliente::query()
            ->whereHas('asignaciones', fn ($consulta) => $consulta
                ->where('estado', 'activa')
                ->where('usuario_id', $especialista->id))
            ->orderBy('nombre')
            ->get();

        return $clientes;
    }

    /**
     * Clientes activos sin asignación vigente: candidatos para la
     * asignación manual o la distribución masiva (T4.3).
     *
     * @return Collection<int, Cliente>
     */
    public static function sinAsignar(): Collection
    {
        /** @var Collection<int, Cliente> $clientes */
        $clientes = Cliente::query()
            ->where('activo', true)
            ->whereDoesntHave('asignaciones', fn ($consulta) => $consulta->where('estado', 'activa'))
            ->orderBy('nombre')
            ->get();

        return $clientes;
    }

    /**
     * Saldo gestionable de un cliente: facturas vigentes y vencidas
     * (RF-CAR-05), la misma cartera que la bandeja gestiona.
     */
    public static function saldoGestionableDe(Cliente $cliente): float
    {
        return (float) $cliente->facturas()
            ->whereIn('estado', ['vigente', 'vencida'])
            ->sum('saldo_pendiente');
    }

    /**
     * Carga de trabajo por especialista (T4.4, RF-ASI-04): clientes
     * asignados, facturas gestionables y saldo pendiente — el
     * indicador que el supervisor consulta para rebalancear.
     *
     * @param  Collection<int, Usuario>  $usuarios
     * @return array<int, array{usuario: Usuario, clientes: int, facturas: int, saldo: float}>
     */
    public static function cargaPorEspecialista(Collection $usuarios): array
    {
        $carga = [];

        foreach ($usuarios as $usuario) {
            $clientes = self::clientesDe($usuario);
            $facturas = 0;
            $saldo = 0.0;

            foreach ($clientes as $cliente) {
                $facturas += (int) $cliente->facturas()
                    ->whereIn('estado', ['vigente', 'vencida'])
                    ->count();
                $saldo += self::saldoGestionableDe($cliente);
            }

            $carga[$usuario->id] = [
                'usuario' => $usuario,
                'clientes' => $clientes->count(),
                'facturas' => $facturas,
                'saldo' => round($saldo, 2),
            ];
        }

        return $carga;
    }

    /**
     * Distribución masiva según la regla configurada (T4.3, RF-ASI-03/06):
     * reparte un conjunto de clientes entre los especialistas al menor
     * costo de carga — por saldo gestionable (cartera.asignacion.reparto
     * = saldo, default) o por número de cuentas — dejando el historial
     * de cada asignación. El reparto se externaliza en `configuracion`
     * (§8.7: «externalizar las reglas de reparto en configuración»).
     *
     * @param  Collection<int, Cliente>  $clientes
     * @param  Collection<int, Usuario>  $especialistas
     * @return array{regla: string, asignadas: int, clientes_por_especialista: array<int, int>, saldo_por_especialista: array<int, float>}
     */
    public static function distribuirMasivo(Collection $clientes, Collection $especialistas, ?string $regla = null, ?Usuario $accion = null): array
    {
        if ($especialistas->isEmpty()) {
            throw new DomainException('No hay especialistas disponibles para la distribución.');
        }

        $regla ??= UmbralesCartera::reglaReparto();

        if (! in_array($regla, ['saldo', 'cuentas'], true)) {
            $regla = 'saldo';
        }

        // Carga inicial de cada especialista: lo que ya tiene asignado.
        /** @var array<int, array{especialista: Usuario, clientes: int, saldo: float}> $cargas */
        $cargas = [];

        foreach ($especialistas as $especialista) {
            $asignados = self::clientesDe($especialista);

            $cargas[$especialista->id] = [
                'especialista' => $especialista,
                'clientes' => $asignados->count(),
                'saldo' => $asignados->sum(fn (Cliente $cliente): float => self::saldoGestionableDe($cliente)),
            ];
        }

        $motivo = 'masiva_'.$regla;
        $asignadas = 0;

        // Los saldos mayores primero: el reparto equilibra mejor.
        $pendientes = $clientes
            ->sortByDesc(fn (Cliente $cliente): float => self::saldoGestionableDe($cliente))
            ->values();

        foreach ($pendientes as $cliente) {
            $elegido = self::menorCarga($cargas, $regla);

            self::asignar($cliente, $cargas[$elegido]['especialista'], $motivo, $accion);

            $cargas[$elegido]['clientes'] += 1;
            $cargas[$elegido]['saldo'] += self::saldoGestionableDe($cliente);
            $asignadas++;
        }

        return [
            'regla' => $regla,
            'asignadas' => $asignadas,
            'clientes_por_especialista' => collect($cargas)->map(fn (array $carga): int => $carga['clientes'])->all(),
            'saldo_por_especialista' => collect($cargas)->map(fn (array $carga): float => round($carga['saldo'], 2))->all(),
        ];
    }

    /**
     * Especialista con menor carga según la regla (empate: menor carga
     * de la otra métrica y, al final, menor id para determinismo).
     *
     * @param  array<int, array{especialista: Usuario, clientes: int, saldo: float}>  $cargas
     */
    protected static function menorCarga(array $cargas, string $regla): int
    {
        $elegido = null;
        $mejor = null;

        foreach ($cargas as $id => $carga) {
            $clave = $regla === 'saldo' ? $carga['saldo'] : (float) $carga['clientes'];
            $otra = $regla === 'saldo' ? (float) $carga['clientes'] : $carga['saldo'];

            if ($elegido === null
                || $clave < $mejor['clave']
                || ($clave === $mejor['clave'] && ($otra < $mejor['otra']
                    || ($otra === $mejor['otra'] && $id < $mejor['id'])))) {
                $elegido = $id;
                $mejor = ['clave' => $clave, 'otra' => $otra, 'id' => $id];
            }
        }

        /** @var int $elegido */
        return $elegido;
    }

    /** Registra el cambio en el historial trazable (T4.2, RF-ASI-02). */
    protected static function registrarCambio(Cliente $cliente, ?Usuario $anterior, Usuario $nuevo, string $tipo, string $motivo, ?Usuario $accion): CambioAsignacion
    {
        return CambioAsignacion::create([
            'cliente_id' => $cliente->id,
            'usuario_anterior_id' => $anterior?->id,
            'usuario_nuevo_id' => $nuevo->id,
            'usuario_accion_id' => $accion?->id,
            'tipo' => $tipo,
            'motivo' => $motivo,
            'fecha' => now(),
        ]);
    }
}
