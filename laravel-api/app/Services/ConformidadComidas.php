<?php

namespace App\Services;

use App\Models\CuentaEmpleado;
use App\Models\PedidoAlimentacion;
use App\Models\PedidoAlimentacionDia;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Conformidad» de un pedido de alimentación. La da el responsable de
 * alimentación de la obra, comida por comida de cada día que ya llegó:
 * cuántos platos están conformes, un comentario y si se valoriza.
 * Valorizar SI: se pagan los platos conformes. NO: de esa comida no se paga
 * nada (y el comentario dice por qué).
 */
class ConformidadComidas
{
    /** comida => [conformes, por valorizar, comentario, valorizar] de todo el pedido; null si aún no hay conformidad. */
    public static function resumen(PedidoAlimentacion $p): array
    {
        return array_map(function ($c) use ($p) {
            $dadas = $p->dias->where('comida', $c)->whereNotNull('conforme');
            if ($dadas->isEmpty()) {
                return null;
            }
            $no = $dadas->where('valorizar', false);
            $dia = fn ($d) => $d->fecha->format('d/m');

            return ['conformes' => (int) $dadas->sum('conforme'), 'por_valorizar' => (int) $dadas->where('valorizar', true)->sum('conforme'),
                'comentario' => $dadas->whereNotNull('comentario')->map(fn ($d) => "{$dia($d)}: {$d->comentario}")->implode(' · ') ?: null,
                'valorizar' => $no->isEmpty() ? 'SI' : ($no->count() === $dadas->count() ? 'NO' : 'SI, MENOS '.$no->map($dia)->implode(', '))];
        }, array_combine($k = array_keys(PedidoAlimentacion::COMIDAS), $k));
    }

    /** Para la pantalla: cada comida pedida, en orden, y cómo va la conformidad. */
    public static function datos(PedidoAlimentacion $p): array
    {
        $hoy = PedidosAlimentacion::hoy();
        $orden = array_flip(array_keys(PedidoAlimentacion::COMIDAS));
        $filas = $p->dias->sortBy(fn ($d) => $d->fecha->toDateString().$orden[$d->comida])->map(fn ($d) => ['fecha' => $f = $d->fecha->toDateString(), 'comida' => $d->comida, 'plato' => $p->rol_platos["$f|{$d->comida}"] ?? null, 'cantidad' => $d->cantidad,
            'conforme' => $d->conforme, 'comentario' => $d->comentario, 'valorizar' => $d->valorizar, 'nombre' => $d->conforme_nombre, 'en' => $d->conforme_en?->toIso8601String(), 'llego' => $f <= $hoy, 'valorizada' => $d->valorizacion_alimentacion_id !== null])->values();

        return ['filas' => $filas, 'total' => $filas->count(), 'dadas' => $filas->whereNotNull('conforme')->count(), 'atrasadas' => $filas->whereNull('conforme')->where('fecha', '<', $hoy)->count(),
            'por_valorizar' => (int) $filas->whereNotNull('conforme')->where('valorizar', true)->sum('conforme')];
    }

    /** Los pedidos de sus obras con comidas de días pasados sin conformidad (el número del menú). */
    public static function pendientes(CuentaEmpleado $c): int
    {
        $obras = PedidosAlimentacion::lugares($c)->pluck('proyecto_id');

        return $obras->isEmpty() ? 0 : PedidoAlimentacion::whereIn('proyecto_id', $obras)->whereNull('anulado_en')->whereHas('dias', self::atrasada(...))->count();
    }

    /** Filtro sobre los días: ya pasó y sigue sin conformidad. */
    public static function atrasada($q): void
    {
        $q->whereNull('conforme')->where('fecha', '<', PedidosAlimentacion::hoy());
    }

    /** ¿Ya se dio alguna conformidad en este pedido? */
    public static function hay(PedidoAlimentacion $p): bool
    {
        return $p->dias()->whereNotNull('conforme')->exists();
    }

    /** @param array<int, array{fecha: string, comida: string, cantidad: int, conforme: ?int, comentario: ?string, valorizar: bool}> $filas conforme null: se quita la conformidad */
    public static function guardar(CuentaEmpleado $c, int $id, array $filas): void
    {
        DB::transaction(function () use ($c, $id, $filas) {
            $p = PedidosAlimentacion::suyo($c, $id);
            $quien = mb_strtoupper(PedidosAlimentacion::lugarDe($c, $p)->empleado->nombre_completo);
            $dias = $p->dias()->lockForUpdate()->get()->keyBy(fn (PedidoAlimentacionDia $d) => "{$d->fecha->toDateString()}|{$d->comida}");
            foreach ($filas as $f) {
                $d = $dias["{$f['fecha']}|{$f['comida']}"] ?? null;
                abort_if($d === null || $d->cantidad !== $f['cantidad'], 409, 'El pedido cambió mientras lo veías. Ábrelo otra vez.');
                $cual = mb_strtolower(PedidoAlimentacion::COMIDAS[$d->comida]).' del '.$d->fecha->format('d/m/Y');
                $nuevo = $f['conforme'] === null ? ['conforme' => null, 'comentario' => null, 'valorizar' => true]
                    : ['conforme' => $f['conforme'], 'comentario' => $f['comentario'], 'valorizar' => $f['valorizar']];
                if ($nuevo === $d->only(['conforme', 'comentario', 'valorizar'])) {
                    continue;
                }
                abort_if($d->valorizacion_alimentacion_id !== null, 409, ucfirst($cual).' ya está en una valorización: su conformidad no se cambia.');
                if ($f['conforme'] !== null) {
                    $f['fecha'] <= PedidosAlimentacion::hoy() || self::error("Todavía no llega el día: $cual.");
                    $f['conforme'] <= $d->cantidad || self::error("No pueden estar conformes más platos que los pedidos ({$d->cantidad}): $cual.");
                    $f['valorizar'] || $f['comentario'] !== null || self::error("Escribe en el comentario por qué no se valoriza: $cual.");
                }
                $d->forceFill($nuevo + ['conforme_nombre' => $f['conforme'] === null ? null : $quien, 'conforme_en' => $f['conforme'] === null ? null : now()])->save();
            }
        });
    }

    private static function error(string $texto): never
    {
        throw ValidationException::withMessages(['filas' => [$texto]]);
    }
}
