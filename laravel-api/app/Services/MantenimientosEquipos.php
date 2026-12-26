<?php

namespace App\Services;

use App\Models\CuentaEmpleado;
use App\Models\CuentaTrabajador;
use App\Models\Equipo;
use App\Models\EquipoAsignacion;
use App\Models\EquipoCronograma;
use App\Models\EquipoParte;
use App\Models\EquipoReporte;
use App\Models\Proyecto;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cronograma de mantenimiento de cada equipo, preventivo y correctivo.
 *
 * - Lo digita el asistente del jefe de equipos (o el jefe, si no hay). El
 *   operador ve lo último que le enviaron (ENVIAR), no el borrador.
 * - Ingreso: el mantenimiento con que llegó al proyecto. Hechos: los que se
 *   hicieron en el proyecto (mantenimiento 1, 2, 3…).
 * - Horómetro o km actual: el final del último parte diario del equipo.
 * - Próximo (opcional, solo preventivo): cada cuántas horas o km toca. Se
 *   cuenta desde el último hecho; avisa cuando falta la décima parte.
 */
class MantenimientosEquipos
{
    private const MAX_ACTIVIDADES = 100;

    private const MAX_HECHOS = 100;

    // ── Ver ──

    public static function ver(CuentaEmpleado $cuenta, Proyecto $p): array
    {
        $equipos = Equipo::where('proyecto_id', $p->id)->with(['dato', 'cronograma'])->orderBy('id')->get();
        $actuales = self::actuales($equipos->pluck('id'));
        $operadores = EquipoAsignacion::whereIn('equipo_id', $equipos->pluck('id'))->whereNull('hasta')->orderBy('turno')->get()->groupBy('equipo_id');

        return [
            'puede_editar' => AccesoEquipos::digita($cuenta, $p),
            'equipos' => $equipos->map(function (Equipo $e) use ($actuales, $operadores) {
                $c = $e->cronograma;

                return self::equipo($e, $c?->borrador ?? [], $actuales[$e->id] ?? null) + [
                    'activo' => $e->activo,
                    'proveedor' => $e->proveedor,
                    'operadores' => ($operadores[$e->id] ?? collect())->pluck('nombre_completo')->unique()->values(),
                    'version' => $c?->version ?? 0,
                    'actualizado_nombre' => $c?->actualizado_nombre,
                    'enviado' => $c?->enviado_en ? ['nombre' => $c->enviado_nombre, 'en' => $c->enviado_en->toIso8601String()] : null,
                    // Hay algo que el operador todavía no ve.
                    'por_enviar' => $c !== null && $c->borrador != ($c->enviado ?? []),
                ];
            }),
            'reportes' => ReportesEquipos::delProyecto($p),
        ];
    }

    /** Equipos del operador con el cronograma que le enviaron, y sus reportes. */
    public static function deTrabajador(CuentaTrabajador $cuenta): array
    {
        $asignaciones = OperadoresEquipos::pendientesDe($cuenta)->with(['equipo.dato', 'equipo.cronograma', 'equipo.proyecto'])->orderBy('id')->get()->unique('equipo_id')->values();
        $actuales = self::actuales($asignaciones->pluck('equipo_id'));

        return [
            'equipos' => $asignaciones->map(function (EquipoAsignacion $a) use ($actuales) {
                $c = $a->equipo->cronograma;

                return self::equipo($a->equipo, $c?->enviado ?? [], $actuales[$a->equipo_id] ?? null) + [
                    'asignacion_id' => $a->id,
                    'proyecto' => "{$a->equipo->proyecto->codigo} — {$a->equipo->proyecto->nombre}",
                    'enviado' => $c?->enviado_en ? ['nombre' => $c->enviado_nombre, 'en' => $c->enviado_en->toIso8601String()] : null,
                ];
            }),
            'reportes' => ReportesEquipos::deCuenta($cuenta),
        ];
    }

    /** Número del menú: equipos activos con un mantenimiento que ya toca o falta poco, y reportes sin atender. */
    public static function pendientes(CuentaEmpleado $cuenta): int
    {
        $ids = AccesoEquipos::proyectos($cuenta)->pluck('id');
        if ($ids->isEmpty()) {
            return 0;
        }
        $equipos = Equipo::whereIn('proyecto_id', $ids)->where('activo', true)->whereHas('cronograma')->with(['dato', 'cronograma'])->get();
        $actuales = self::actuales($equipos->pluck('id'));

        return $equipos->filter(fn (Equipo $e) => self::equipo($e, $e->cronograma->borrador, $actuales[$e->id] ?? null)['avisos'] > 0)->count()
            + EquipoReporte::whereIn('proyecto_id', $ids)->whereNull('atendido_en')->count();
    }

    /** Aviso del Inicio del operador: cuántos mantenimientos tocan en sus equipos. */
    public static function avisosDe(CuentaTrabajador $cuenta): int
    {
        $equipos = OperadoresEquipos::pendientesDe($cuenta)->with(['equipo.dato', 'equipo.cronograma'])->get()->pluck('equipo')->unique('id')->filter(fn ($e) => $e->cronograma?->enviado);
        $actuales = self::actuales($equipos->pluck('id'));

        return $equipos->sum(fn (Equipo $e) => self::equipo($e, $e->cronograma->enviado, $actuales[$e->id] ?? null)['avisos']);
    }

    /** @return Collection<int, EquipoParte> último parte con lectura final, por equipo */
    private static function actuales(Collection $ids): Collection
    {
        return EquipoParte::whereIn('equipo_id', $ids)->whereNotNull('lectura_final')->selectRaw('DISTINCT ON (equipo_id) equipo_id, lectura_final, fecha')
            ->orderBy('equipo_id')->orderByDesc('fecha')->orderByDesc('turno')->get()->keyBy('equipo_id');
    }

    private static function equipo(Equipo $e, array $actividades, ?EquipoParte $ultimo): array
    {
        $actual = $ultimo?->lectura_final;
        $lista = array_map(fn (array $a) => $a + ['proximo' => self::proximo($a, $actual)], $actividades);

        return [
            'id' => $e->id, 'codigo' => $e->codigo, 'nombre' => PartesEquipos::nombreEquipo($e), 'tipo' => $e->tipo,
            'actual' => $actual, 'actual_fecha' => $ultimo?->fecha->toDateString(),
            'actividades' => $lista,
            'avisos' => count(array_filter($lista, fn ($a) => in_array($a['proximo']['estado'] ?? null, ['vencido', 'pronto'], true))),
        ];
    }

    /** A cuántas horas o km toca otra vez, y cuánto falta. Null si no se puso cada cuánto o desde dónde contar. */
    private static function proximo(array $a, ?float $actual): ?array
    {
        $ultima = collect([$a['ingreso'], ...$a['hechos']])->pluck('lectura')->filter(fn ($l) => $l !== null)->last();
        if (! $a['cada'] || $ultima === null) {
            return null;
        }
        $lectura = round($ultima + $a['cada'], 2);
        $faltan = $actual === null ? null : round($lectura - $actual, 2);

        return ['lectura' => $lectura, 'faltan' => $faltan, 'estado' => match (true) {
            $faltan === null => null,
            $faltan <= 0 => 'vencido',
            $faltan <= $a['cada'] / 10 => 'pronto',
            default => 'bien',
        }];
    }

    // ── Digitar y enviar ──

    public static function guardar(CuentaEmpleado $quien, Equipo $equipo, mixed $filas, mixed $version): void
    {
        self::conCronograma($equipo, $version, function (EquipoCronograma $c) use ($quien, $filas) {
            $c->borrador = self::leer($filas);
            $c->actualizado_nombre = $quien->nombreCompleto();
        });
    }

    public static function enviar(CuentaEmpleado $quien, Equipo $equipo, mixed $version): void
    {
        self::conCronograma($equipo, $version, function (EquipoCronograma $c) use ($quien) {
            if (! $c->exists || $c->borrador === []) {
                throw ValidationException::withMessages(['cronograma' => 'Crea y guarda al menos una actividad antes de enviar.']);
            }
            $c->enviado = $c->borrador;
            $c->enviado_en = now();
            $c->enviado_nombre = $quien->nombreCompleto();
        });
    }

    private static function conCronograma(Equipo $equipo, mixed $version, callable $hacer): void
    {
        DB::transaction(function () use ($equipo, $version, $hacer) {
            Equipo::whereKey($equipo->id)->lockForUpdate()->firstOrFail();
            $c = EquipoCronograma::where('equipo_id', $equipo->id)->first() ?? new EquipoCronograma;
            if (! is_numeric($version) || (int) $version !== ($c->version ?? 0)) {
                throw ValidationException::withMessages(['cronograma' => 'Otra persona cambió este cronograma mientras lo tenías abierto. Recarga la página.']);
            }
            $hacer($c);
            $c->empresa_id = $equipo->empresa_id;
            $c->equipo_id = $equipo->id;
            $c->version = ($c->version ?? 0) + 1;
            $c->save();
        });
    }

    /** @return list<array{clase: string, descripcion: string, cada: ?float, ingreso: array, hechos: list<?array>}> */
    private static function leer(mixed $filas): array
    {
        $errores = [];
        if (! is_array($filas) || count($filas) > self::MAX_ACTIVIDADES) {
            throw ValidationException::withMessages(['actividades' => 'La lista no es válida (máximo '.self::MAX_ACTIVIDADES.' actividades).']);
        }
        $hoy = ActividadesControl::hoy();
        $r = [];
        $vistas = [];
        foreach (array_values($filas) as $i => $f) {
            $f = is_array($f) ? $f : [];
            $campo = "actividades.$i";
            $clase = is_string($f['clase'] ?? null) && isset(EquipoCronograma::CLASES[$f['clase']]) ? $f['clase'] : null;
            $descripcion = PartesEquipos::texto($f['descripcion'] ?? null, 200, "$campo.descripcion", $errores, true);
            if ($clase === null || $descripcion === null) {
                $errores["$campo.descripcion"] ??= $clase ? 'Escribe la actividad o elimínala.' : 'La lista no es válida. Recarga la página.';
            } elseif (isset($vistas["$clase $descripcion"])) {
                $errores["$campo.descripcion"] ??= 'Está repetida.';
            }
            $vistas["$clase $descripcion"] = true;
            $cada = $clase === 'preventivo' ? PartesEquipos::numero($f['cada'] ?? null, 999999, "$campo.cada", $errores) : null;
            if ($cada === 0.0) {
                $errores["$campo.cada"] = 'Debe ser mayor que cero.';
            }
            $hechos = is_array($f['hechos'] ?? null) ? array_values($f['hechos']) : [];
            if (count($hechos) > self::MAX_HECHOS) {
                $errores["$campo.descripcion"] = 'Tiene demasiados mantenimientos.';
                $hechos = [];
            }
            $anterior = null;
            $leerUno = function (mixed $x, string $c, bool $pideLectura) use (&$errores, &$anterior, $hoy) {
                $x = is_array($x) ? $x : [];
                $fecha = MasterEquipos::fecha($x['fecha'] ?? null);
                $lectura = PartesEquipos::numero($x['lectura'] ?? null, 9999999, "$c.lectura", $errores);
                if ($fecha === null && MasterEquipos::texto($x['fecha'] ?? null) !== null) {
                    $errores["$c.fecha"] = 'No es válida.';
                } elseif ($fecha === null && $lectura !== null) {
                    $errores["$c.fecha"] = 'Falta la fecha.';
                } elseif ($fecha > $hoy) {
                    $errores["$c.fecha"] = 'No puede ser futura.';
                } elseif ($fecha !== null && $anterior !== null && $fecha < $anterior) {
                    $errores["$c.fecha"] = 'Es antes que el anterior.';
                }
                if ($fecha !== null && $lectura === null && $pideLectura) {
                    $errores["$c.lectura"] ??= 'Falta.';
                }
                $anterior = $fecha ?? $anterior;

                return $fecha === null && $lectura === null ? null : ['fecha' => $fecha, 'lectura' => $lectura];
            };
            $ingreso = $leerUno($f['ingreso'] ?? null, "$campo.ingreso", false) ?? ['fecha' => null, 'lectura' => null];
            // Con «cada cuánto», sin la lectura no se podría contar el próximo.
            $lista = array_map(fn ($x, $n) => $leerUno($x, "$campo.hechos.$n", $cada !== null), $hechos, array_keys($hechos));
            while ($lista !== [] && end($lista) === null) {
                array_pop($lista);
            }
            $r[] = ['clase' => $clase, 'descripcion' => $descripcion, 'cada' => $cada, 'ingreso' => $ingreso, 'hechos' => $lista];
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        return $r;
    }
}
