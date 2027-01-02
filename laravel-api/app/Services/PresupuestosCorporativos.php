<?php

namespace App\Services;

use App\Models\Area;
use App\Models\CuentaEmpleado;
use App\Models\Empleado;
use App\Models\PresupuestoCorporativo;
use App\Models\PresupuestoCorporativoPartida;
use App\Models\UnidadMedida;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Presupuestos pequeños de la oficina central.
 * - Los crean el gerente y el administrador corporativo.
 * - En borrador se corrigen y pueden estar incompletos. Al guardarlos del todo
 *   quedan bloqueados: el del gerente, aprobado; el del administrador espera
 *   al gerente (o a quien lo reemplaza), que lo aprueba o lo devuelve.
 * - Uno aprobado solo lo reabre el gerente, con motivo.
 * - Los precios llevan IGV: son lo que se paga. Todo en soles.
 */
class PresupuestosCorporativos
{
    public const MAXIMO = 300; // filas, entre grupos y partidas

    public static function crea(CuentaEmpleado|User $actor): bool
    {
        return $actor instanceof User ? $actor->esGerente() && $actor->empresa_id !== null : self::administrador($actor) !== null;
    }

    public static function aprueba(CuentaEmpleado|User $actor): bool
    {
        return RequerimientosPersonal::aprueba($actor) !== null;
    }

    public static function entra(CuentaEmpleado|User $actor): bool
    {
        return self::crea($actor) || self::aprueba($actor);
    }

    public static function pendientes(CuentaEmpleado|User $actor): int
    {
        return self::aprueba($actor) ? PresupuestoCorporativo::where('empresa_id', $actor->empresa_id)->where('estado', PresupuestoCorporativo::POR_APROBAR)->count() : 0;
    }

    /** En borrador: el gerente, cualquiera; el administrador corporativo, los de los administradores. */
    public static function puedeEditar(PresupuestoCorporativo $p, CuentaEmpleado|User $actor): bool
    {
        return $p->estado === PresupuestoCorporativo::BORRADOR && self::crea($actor) && ($actor instanceof User || $p->empleado_id !== null);
    }

    /** Solo el que nunca se aprobó. */
    public static function puedeEliminar(PresupuestoCorporativo $p, CuentaEmpleado|User $actor): bool
    {
        return self::puedeEditar($p, $actor) && ! collect($p->historial)->contains('accion', 'aprobado');
    }

    /**
     * Crea uno o corrige un borrador. Con $cerrar queda guardado del todo.
     *
     * @param  array<string, mixed>  $d  {codigo, nombre, grupos: [{id?, nombre, partidas: [{id?, nombre, tipo_personal?, unidad_medida_id, cantidad, precio}]}], version}
     */
    public static function guardar(CuentaEmpleado|User $actor, ?PresupuestoCorporativo $p, array $d, bool $cerrar): PresupuestoCorporativo
    {
        abort_unless(self::crea($actor), 403, 'Los presupuestos corporativos los crean el gerente y el administrador corporativo.');
        $codigo = mb_strtoupper(preg_replace('/\s+/u', '', (string) $d['codigo']));
        $nombre = self::texto($d['nombre']);
        $grupos = self::limpiar($actor->empresa_id, $d['grupos'] ?? [], $cerrar);

        return DB::transaction(function () use ($actor, $p, $d, $codigo, $nombre, $grupos, $cerrar) {
            // Uno por vez en la empresa: el código no se repite.
            DB::table('empresas')->where('id', $actor->empresa_id)->lockForUpdate()->first();
            if ($p) {
                $p = self::tomar($p, $d['version'] ?? null);
                abort_unless(self::puedeEditar($p, $actor), 409, $p->estado === PresupuestoCorporativo::BORRADOR ? 'Ese presupuesto es del gerente: solo él lo corrige.' : 'Este presupuesto ya está guardado: no se puede cambiar.');
            } else {
                $quien = self::quien($actor);
                $p = new PresupuestoCorporativo;
                $p->forceFill(['empresa_id' => $actor->empresa_id, 'estado' => PresupuestoCorporativo::BORRADOR, 'version' => 0, 'historial' => [],
                    'user_id' => $actor instanceof User ? $actor->id : null, 'empleado_id' => $actor instanceof User ? null : self::administrador($actor)->id,
                    'creado_nombre' => $quien['nombre'], 'creado_cargo' => $quien['cargo']]);
            }
            if (PresupuestoCorporativo::where('empresa_id', $actor->empresa_id)->where('codigo', $codigo)->when($p->id, fn ($q) => $q->where('id', '<>', $p->id))->exists()) {
                throw ValidationException::withMessages(['codigo' => ["Ya hay un presupuesto con el código {$codigo}."]]);
            }
            $p->forceFill(['codigo' => $codigo, 'nombre' => $nombre, 'total' => round(collect($grupos)->sum('total'), 2), 'version' => $p->version + 1])->save();
            self::partidas($p, $grupos);

            if ($cerrar) {
                $actor instanceof User
                    ? self::aprobarYa($p, self::quien($actor))
                    : self::anotar($p, 'enviado', self::quien($actor), ['estado' => PresupuestoCorporativo::POR_APROBAR, 'observacion' => null]);
            }

            return $p;
        });
    }

    /** Aprueba uno que espera, o lo devuelve a borrador con el motivo. */
    public static function decidir(PresupuestoCorporativo $p, CuentaEmpleado|User $actor, int $version, bool $aprobar, ?string $motivo = null): PresupuestoCorporativo
    {
        abort_unless(self::aprueba($actor), 403, 'Los presupuestos corporativos los aprueba el gerente general.');
        $motivo = $aprobar ? null : self::motivo($motivo, 'Escribe qué debe corregir.');

        return DB::transaction(function () use ($p, $actor, $version, $aprobar, $motivo) {
            $p = self::tomar($p, $version);
            if ($p->estado !== PresupuestoCorporativo::POR_APROBAR) {
                throw new HttpException(409, 'Este presupuesto ya no espera aprobación.');
            }
            $quien = self::quien($actor, true);
            $p->version++;
            $aprobar ? self::aprobarYa($p, $quien) : self::anotar($p, 'devuelto', $quien, ['estado' => PresupuestoCorporativo::BORRADOR, 'observacion' => $motivo], $motivo);

            return $p;
        });
    }

    /** El gerente vuelve a borrador uno aprobado, para corregir un error. */
    public static function reabrir(PresupuestoCorporativo $p, CuentaEmpleado|User $actor, int $version, ?string $motivo): PresupuestoCorporativo
    {
        abort_unless($actor instanceof User && $actor->esGerente(), 403, 'Solo el gerente general reabre un presupuesto aprobado.');
        $motivo = self::motivo($motivo, 'Escribe por qué lo reabres.');

        return DB::transaction(function () use ($p, $actor, $version, $motivo) {
            $p = self::tomar($p, $version);
            if ($p->estado !== PresupuestoCorporativo::APROBADO) {
                throw new HttpException(409, 'Este presupuesto no está aprobado.');
            }
            $p->version++;
            self::anotar($p, 'reabierto', self::quien($actor), ['estado' => PresupuestoCorporativo::BORRADOR, 'observacion' => $motivo, 'aprobado_nombre' => null, 'aprobado_cargo' => null, 'aprobado_en' => null], $motivo);

            return $p;
        });
    }

    public static function eliminar(PresupuestoCorporativo $p, CuentaEmpleado|User $actor): void
    {
        DB::transaction(function () use ($p, $actor) {
            $p = self::tomar($p);
            abort_unless(self::puedeEliminar($p, $actor), 409, 'Solo se elimina un borrador que nunca se aprobó.');
            $p->delete();
        });
    }

    /** Cantidad × precio, al céntimo y sin errores de decimales. */
    public static function multiplicar(?float $cantidad, ?float $precio): float
    {
        return $cantidad && $precio ? intdiv((int) round($cantidad * 1000) * (int) round($precio * 100) + 500, 1000) / 100 : 0.0;
    }

    private static function tomar(PresupuestoCorporativo $p, ?int $version = null): PresupuestoCorporativo
    {
        $p = PresupuestoCorporativo::whereKey($p->id)->lockForUpdate()->firstOrFail();
        if ($version !== null && $version !== $p->version) {
            throw new HttpException(409, 'Otra persona cambió este presupuesto. Ciérralo y vuelve a abrirlo para ver lo último.');
        }

        return $p;
    }

    private static function aprobarYa(PresupuestoCorporativo $p, array $quien): void
    {
        self::anotar($p, 'aprobado', $quien, ['estado' => PresupuestoCorporativo::APROBADO, 'observacion' => null, 'aprobado_nombre' => $quien['nombre'], 'aprobado_cargo' => $quien['cargo'], 'aprobado_en' => now()]);
    }

    private static function anotar(PresupuestoCorporativo $p, string $accion, array $quien, array $cambios, ?string $motivo = null): void
    {
        $p->forceFill($cambios + ['historial' => [...$p->historial, ['accion' => $accion, 'nombre' => $quien['nombre'], 'cargo' => $quien['cargo'], 'en' => now()->toIso8601ZuluString(), 'total' => $p->total, 'motivo' => $motivo]]])->save();
    }

    /** @return array{nombre: string, cargo: string} */
    private static function quien(CuentaEmpleado|User $actor, bool $aprobando = false): array
    {
        if ($actor instanceof User) {
            return ['nombre' => mb_strtoupper($actor->name), 'cargo' => Area::GERENTE_GENERAL];
        }
        $e = $aprobando ? RequerimientosPersonal::aprueba($actor)[0] : self::administrador($actor);

        return ['nombre' => mb_strtoupper($e->nombre_completo), 'cargo' => $e->area?->nombre.($aprobando ? ' (en reemplazo del gerente general)' : '')];
    }

    private static function administrador(CuentaEmpleado $actor): ?Empleado
    {
        return AprobacionPrecios::administradoresCorporativos($actor->empresa_id)->where('cuenta_empleado_id', $actor->id)->first();
    }

    /** Deja las filas como vienen: las que siguen conservan su id. */
    private static function partidas(PresupuestoCorporativo $p, array $grupos): void
    {
        $hay = PresupuestoCorporativoPartida::where('presupuesto_corporativo_id', $p->id)->get()->keyBy('id');
        $quedan = [];
        $poner = function (array $x, ?int $grupoId, int $orden) use ($p, $hay, &$quedan) {
            $fila = $x['id'] !== null && ! isset($quedan[$x['id']]) ? $hay->get($x['id']) : null;
            // Un grupo sigue siendo grupo y una partida, partida.
            if (! $fila || ($fila->grupo_id === null) !== ($grupoId === null)) {
                $fila = new PresupuestoCorporativoPartida(['presupuesto_corporativo_id' => $p->id]);
            }
            $fila->fill(['grupo_id' => $grupoId, 'orden' => $orden] + array_diff_key($x, ['id' => 1, 'partidas' => 1]))->save();
            $quedan[$fila->id] = true;

            return $fila->id;
        };
        foreach ($grupos as $i => $g) {
            $id = $poner($g, null, $i + 1);
            foreach ($g['partidas'] as $j => $x) {
                $poner($x, $id, $j + 1);
            }
        }
        // Lo que ya se pidió se queda: se corrige, pero no se quita.
        $quitar = $hay->reject(fn ($x) => isset($quedan[$x->id]));
        if ($usadas = PedidoCorporativo::usadas($quitar->modelKeys())->map(fn ($id) => $hay[$id]->descripcion)->implode(', ')) {
            throw ValidationException::withMessages(['grupos' => ["No se puede quitar lo que ya tiene requerimientos: {$usadas}. Cancela y vuelve a editar."]]);
        }
        PresupuestoCorporativoPartida::whereKey($quitar->modelKeys())->delete();
    }

    /** Revisa los grupos y sus partidas; al cerrar no puede faltar nada. */
    private static function limpiar(int $empresaId, array $grupos, bool $cerrar): array
    {
        $unidades = UnidadMedida::where('empresa_id', $empresaId)->pluck('id')->flip();
        $persona = UnidadMedida::where('empresa_id', $empresaId)->where('nombre', UnidadMedida::PERSONA)->value('id');
        $err = [];
        $filas = 0;
        $id = fn ($x) => is_numeric($x['id'] ?? null) ? (int) $x['id'] : null;
        $nombre = function (array $x, string $donde, string $falta) use (&$err) {
            $n = self::texto($x['nombre'] ?? '');
            if ($n === '' || mb_strlen($n) > 200) {
                $err["$donde.nombre"] = [$n === '' ? $falta : 'Hasta 200 letras.'];
            }

            return $n;
        };
        $numero = function (array $x, string $campo, int $decimales, float $max, string $donde, string $texto) use (&$err, $cerrar) {
            $v = $x[$campo] ?? null;
            if ($v === null || $v === '') {
                if ($cerrar) {
                    $err["$donde.$campo"] = ["Falta $texto."];
                }

                return null;
            }
            if (! is_numeric($v) || $v <= 0 || $v > $max || abs(round((float) $v, $decimales) - (float) $v) > 0.0000001) {
                $err["$donde.$campo"] = [ucfirst($texto)." debe ser mayor que 0, con hasta $decimales decimales."];

                return null;
            }

            return round((float) $v, $decimales);
        };
        $limpios = [];
        foreach (array_values($grupos) as $i => $g) {
            $g = is_array($g) ? $g : [];
            $filas++;
            $partidas = [];
            foreach (array_values(is_array($g['partidas'] ?? null) ? $g['partidas'] : []) as $j => $x) {
                $x = is_array($x) ? $x : [];
                $filas++;
                $donde = "grupos.$i.partidas.$j";
                $unidad = $x['unidad_medida_id'] ?? null;
                if ($unidad === null || $unidad === '') {
                    $cerrar && $err["$donde.unidad_medida_id"] = ['Falta la unidad.'];
                    $unidad = null;
                } elseif (! is_numeric($unidad) || ! $unidades->has((int) $unidad)) {
                    $err["$donde.unidad_medida_id"] = ['Elige la unidad de la lista.'];
                }
                $fila = ['id' => $id($x), 'nombre' => $nombre($x, $donde, 'Escribe la partida.'), 'unidad_medida_id' => $unidad,
                    'cantidad' => $numero($x, 'cantidad', 3, 999999, $donde, 'la cantidad'), 'precio' => $numero($x, 'precio', 2, 9999999.99, $donde, 'el precio')];
                // Solo la mano de obra por persona lleva tipo.
                $porPersona = $persona !== null && (int) $fila['unidad_medida_id'] === $persona && preg_match('/^MANO DE OBRA\b/u', $fila['nombre']);
                $fila['tipo_personal'] = $porPersona ? ($x['tipo_personal'] ?? null ?: null) : null;
                if ($porPersona && $fila['tipo_personal'] === null) {
                    $cerrar && $err["$donde.tipo_personal"] = ['Falta el tipo.'];
                } elseif ($porPersona && ! in_array($fila['tipo_personal'], PresupuestoCorporativoPartida::TIPOS, true)) {
                    $err["$donde.tipo_personal"] = ['Elige el tipo de la lista.'];
                }
                $partidas[] = $fila + ['total' => self::multiplicar($fila['cantidad'], $fila['precio'])];
                if (end($partidas)['total'] === 0.0 && $fila['cantidad'] && $fila['precio']) {
                    $err["$donde.precio"] = ['El precio total sale S/ 0.00. Revisa la cantidad y el precio.'];
                }
            }
            if ($cerrar && ! $partidas) {
                $err["grupos.$i.partidas"] = ['Agrega al menos una partida a este grupo, o quítalo.'];
            }
            $limpios[] = ['id' => $id($g), 'nombre' => $nombre($g, "grupos.$i", 'Escribe el nombre del grupo.'), 'total' => round(array_sum(array_column($partidas, 'total')), 2), 'partidas' => $partidas];
        }
        if ($cerrar && ! $limpios) {
            $err['grupos'] = ['Agrega al menos un grupo con una partida.'];
        }
        if ($filas > self::MAXIMO) {
            $err = ['grupos' => ['El presupuesto puede tener hasta '.self::MAXIMO.' filas.']];
        } elseif (! $err && array_sum(array_column($limpios, 'total')) > 999999999) {
            $err['grupos'] = ['El total es demasiado grande. Revisa las cantidades y los precios.'];
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        return $limpios;
    }

    private static function texto(mixed $v): string
    {
        return mb_strtoupper(trim(preg_replace('/\s+/u', ' ', is_scalar($v) ? (string) $v : '')));
    }

    private static function motivo(?string $motivo, string $falta): string
    {
        $motivo = self::texto($motivo);
        if ($motivo === '' || mb_strlen($motivo) > 300) {
            throw ValidationException::withMessages(['motivo' => [$motivo === '' ? $falta : 'El motivo puede tener como máximo 300 letras.']]);
        }

        return $motivo;
    }
}
