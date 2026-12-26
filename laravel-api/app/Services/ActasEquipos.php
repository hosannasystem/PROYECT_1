<?php

namespace App\Services;

use App\Models\CuentaEmpleado;
use App\Models\Equipo;
use App\Models\EquipoActa;
use App\Models\EquipoActaModelo;
use App\Models\EquipoCorreo;
use App\Models\EquipoDato;
use App\Models\Proyecto;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Actas de inspección de equipos: ingreso, mensual y salida. Son la misma
 * hoja; solo cambia el tipo.
 *
 * - Las llena el asistente del jefe de equipos (o el jefe, si no hay).
 * - Un acta nueva empieza con los ítems de la lista modelo (pesado o
 *   liviano), los datos ya registrados del equipo y los de su última acta.
 * - Se puede guardar a medias: «faltan» dice cuántas filas no se llenaron.
 */
class ActasEquipos
{
    private const MAX_FILAS = 150;

    // ── Ver ──

    public static function ver(CuentaEmpleado $cuenta, Proyecto $p): array
    {
        return [
            'puede_editar' => AccesoEquipos::digita($cuenta, $p),
            'secciones' => self::secciones(),
            'clases' => EquipoActa::CLASES,
            'correo' => EquipoCorreo::de($p),
            'hoy' => ActividadesControl::hoy(),
            'equipos' => Equipo::where('proyecto_id', $p->id)->where('activo', true)->with('dato')->orderBy('codigo')->get()
                ->map(fn (Equipo $e) => ['id' => $e->id, 'codigo' => $e->codigo, 'nombre' => PartesEquipos::nombreEquipo($e), 'tipo' => $e->tipo]),
            'actas' => EquipoActa::where('proyecto_id', $p->id)->orderByDesc('fecha')->orderByDesc('id')->get()->map(fn (EquipoActa $a) => self::resumen($a)),
            'modelos' => collect(Equipo::TIPOS)->map(fn ($x, $tipo) => self::modelo($p, $tipo)),
        ];
    }

    public static function acta(CuentaEmpleado $cuenta, EquipoActa $a): array
    {
        return [
            'puede_editar' => AccesoEquipos::digita($cuenta, $a->proyecto),
            'secciones' => self::secciones(),
            'hoy' => ActividadesControl::hoy(),
            'acta' => self::resumen($a) + [
                'contenido' => $a->contenido,
                'observaciones' => $a->observaciones,
                'version' => $a->version,
            ],
        ];
    }

    private static function resumen(EquipoActa $a): array
    {
        return [
            'id' => $a->id, 'numero' => $a->numero, 'clase' => $a->clase, 'clase_texto' => EquipoActa::CLASES[$a->clase], 'tipo' => $a->tipo,
            'equipo_id' => $a->equipo_id, 'equipo_nombre' => $a->equipo_nombre, 'equipo_codigo' => $a->equipo_codigo,
            'proyecto' => "{$a->proyecto->codigo} — {$a->proyecto->nombre}",
            'fecha' => $a->fecha->toDateString(), 'elaborado_nombre' => $a->elaborado_nombre,
            'actualizado_en' => $a->updated_at->toIso8601String(),
            'faltan' => array_sum(self::faltan($a->contenido)),
        ];
    }

    /** Las tablas del acta como listas, para que la pantalla respete el orden. */
    private static function secciones(): array
    {
        $r = [];
        foreach (EquipoActa::SECCIONES as $clave => $s) {
            $columnas = [];
            foreach ($s['columnas'] as $c => $x) {
                if (isset($x['opciones'])) {
                    $x['opciones'] = array_map(fn ($v, $t) => ['valor' => $v, 'texto' => $t], array_keys($x['opciones']), $x['opciones']);
                }
                $columnas[] = ['clave' => $c] + $x;
            }
            $r[] = ['clave' => $clave, 'columnas' => $columnas] + $s;
        }

        return $r;
    }

    /** @return array<string, int> filas sin llenar, por sección */
    public static function faltan(array $contenido): array
    {
        return collect(EquipoActa::SECCIONES)->map(function (array $s, string $clave) use ($contenido) {
            $principal = collect($s['columnas'])->search(fn ($c) => $c['principal'] ?? false);

            return collect($contenido[$clave] ?? [])->filter(fn ($f) => ! ($f['titulo'] ?? false) && ($f[$principal] ?? null) === null)->count();
        })->all();
    }

    // ── Listas modelo ──

    /** La del proyecto; si no tiene, propone la de su principal, la última de la empresa o la inicial. */
    private static function modelo(Proyecto $p, string $tipo): array
    {
        $propio = EquipoActaModelo::where('proyecto_id', $p->id)->where('tipo', $tipo)->first();
        $m = $propio
            ?? ($p->proyecto_padre_id ? EquipoActaModelo::where('proyecto_id', $p->proyecto_padre_id)->where('tipo', $tipo)->first() : null)
            ?? EquipoActaModelo::where('empresa_id', $p->empresa_id)->where('tipo', $tipo)->latest('updated_at')->first();

        return [
            'contenido' => $m->contenido ?? EquipoActaModelo::INICIAL,
            'propio' => $propio !== null,
            'version' => $propio->version ?? 0,
            'actualizado_nombre' => $propio?->actualizado_nombre,
        ];
    }

    public static function guardarModelo(CuentaEmpleado $quien, Proyecto $p, string $tipo, mixed $contenido, mixed $version): void
    {
        DB::transaction(function () use ($quien, $p, $tipo, $contenido, $version) {
            Proyecto::whereKey($p->id)->lockForUpdate()->firstOrFail();
            $m = EquipoActaModelo::where('proyecto_id', $p->id)->where('tipo', $tipo)->first() ?? new EquipoActaModelo;
            self::revisarVersion($version, $m->version ?? 0, 'Otra persona cambió esta lista mientras la tenías abierta. Recarga la página.');
            $errores = [];
            $m->contenido = self::leer($contenido, true, $errores);
            self::lanzar($errores);
            $m->empresa_id = $p->empresa_id;
            $m->proyecto_id = $p->id;
            $m->tipo = $tipo;
            $m->actualizado_nombre = $quien->nombreCompleto();
            $m->version = ($m->version ?? 0) + 1;
            $m->save();
        });
    }

    // ── Llenar ──

    public static function crear(CuentaEmpleado $quien, Proyecto $p, mixed $equipoId, mixed $clase, mixed $fecha): EquipoActa
    {
        return DB::transaction(function () use ($quien, $p, $equipoId, $clase, $fecha) {
            Proyecto::whereKey($p->id)->lockForUpdate()->firstOrFail(); // la numeración
            $e = is_numeric($equipoId) ? Equipo::where('proyecto_id', $p->id)->where('activo', true)->with('dato')->find((int) $equipoId) : null;
            $errores = [];
            if ($e === null) {
                $errores['equipo_id'] = 'Elige un equipo de la lista.';
            }
            if (! is_string($clase) || ! isset(EquipoActa::CLASES[$clase])) {
                $errores['clase'] = 'Elige ingreso, mensual o salida.';
            }
            self::lanzar($errores);
            $a = new EquipoActa;
            $a->empresa_id = $p->empresa_id;
            $a->proyecto_id = $p->id;
            $a->equipo_id = $e->id;
            $a->clase = $clase;
            $a->fecha = self::fecha($a, $fecha, $errores);
            self::lanzar($errores);
            $a->numero = (int) EquipoActa::where('proyecto_id', $p->id)->where('clase', $clase)->max('numero') + 1;
            $a->tipo = $e->tipo;
            $a->equipo_nombre = PartesEquipos::nombreEquipo($e);
            $a->equipo_codigo = $e->codigo;
            $a->contenido = self::contenidoInicial($p, $e);
            $a->elaborado_nombre = $quien->nombreCompleto();
            $a->version = 1;
            $a->save();

            return $a;
        });
    }

    private static function contenidoInicial(Proyecto $p, Equipo $e): array
    {
        $contenido = self::modelo($p, $e->tipo)['contenido'] + ['neumaticos' => []];
        $ultima = EquipoActa::where('equipo_id', $e->id)->orderByDesc('fecha')->orderByDesc('id')->first()?->contenido ?? [];
        // Primero lo registrado del equipo; si no está, lo que se escribió en su última acta.
        $registrado = array_filter([
            'TIPO DE EQUIPO' => $e->dato->descripcion,
            'MODELO' => $e->dato->modelo,
            'CONDICIÓN' => EquipoDato::CONDICIONES[$e->dato->condicion][0] ?? null,
            'CÓDIGO' => $e->codigo,
            'PROVEEDOR' => $e->proveedor,
            'PROPIETARIO' => $e->propietario,
        ]) + array_column($ultima['datos'] ?? [], 'valor', 'descripcion');
        $contenido['datos'] = array_map(fn ($f) => ['valor' => $registrado[$f['descripcion']] ?? null] + $f, $contenido['datos'] ?? []);
        // Los mismos neumáticos, sin su revisión: esa se hace de nuevo.
        $contenido['neumaticos'] = array_map(fn ($f) => array_intersect_key($f, array_flip(['marca', 'diseno', 'medida', 'aro'])), $ultima['neumaticos'] ?? []);

        // Todas las columnas presentes, para la pantalla.
        foreach (EquipoActa::SECCIONES as $clave => $s) {
            $contenido[$clave] = array_map(fn ($f) => $f + array_fill_keys(array_keys($s['columnas']), null), $contenido[$clave] ?? []);
        }

        return $contenido;
    }

    public static function guardar(CuentaEmpleado $quien, EquipoActa $acta, array $datos): EquipoActa
    {
        return self::conActa($acta, $datos['version'] ?? null, function (EquipoActa $a) use ($quien, $datos) {
            $errores = [];
            $fecha = self::fecha($a, $datos['fecha'] ?? null, $errores);
            $a->contenido = self::leer($datos['contenido'] ?? null, false, $errores);
            $a->observaciones = self::parrafo($datos['observaciones'] ?? null, 2000, 'observaciones', $errores);
            self::lanzar($errores);
            $a->fecha = $fecha;
            $a->elaborado_nombre = $quien->nombreCompleto();
            $a->version++;
            $a->save();

            return $a;
        });
    }

    public static function borrar(EquipoActa $acta, mixed $version): void
    {
        self::conActa($acta, $version, fn (EquipoActa $a) => $a->delete());
    }

    private static function conActa(EquipoActa $acta, mixed $version, callable $hacer): mixed
    {
        return DB::transaction(function () use ($acta, $version, $hacer) {
            Proyecto::whereKey($acta->proyecto_id)->lockForUpdate()->firstOrFail();
            $a = EquipoActa::whereKey($acta->id)->lockForUpdate()->firstOrFail();
            self::revisarVersion($version, $a->version, 'Otra persona cambió esta acta mientras la tenías abierta. Recarga la página.');

            return $hacer($a);
        });
    }

    // ── Revisar lo escrito ──

    /** No futura, y sin repetir: un acta del mismo tipo por equipo y día (la mensual, por mes). */
    private static function fecha(EquipoActa $a, mixed $valor, array &$errores): ?string
    {
        $fecha = MasterEquipos::fecha($valor);
        if ($fecha === null) {
            $errores['fecha'] = 'Elige la fecha.';
        } elseif ($fecha > ActividadesControl::hoy()) {
            $errores['fecha'] = 'No puede ser futura.';
        } else {
            $mensual = $a->clase === 'mensual';
            $otra = EquipoActa::where('equipo_id', $a->equipo_id)->where('clase', $a->clase)->when($a->exists, fn ($q) => $q->whereKeyNot($a->id))
                ->whereBetween('fecha', $mensual ? [substr($fecha, 0, 8).'01', date('Y-m-t', strtotime($fecha))] : [$fecha, $fecha])->first();
            if ($otra) {
                $errores['fecha'] = 'Este equipo ya tiene '.($mensual ? 'el acta mensual de ese mes' : 'un acta de '.$a->clase.' de ese día')." (N.° {$otra->numero}).";
            }
        }

        return $fecha;
    }

    /** @return array<string, list<array>> */
    private static function leer(mixed $contenido, bool $modelo, array &$errores): array
    {
        if (! is_array($contenido)) {
            $errores['contenido'] = 'Los datos no son válidos. Recarga la página.';

            return [];
        }
        $r = [];
        foreach (EquipoActa::SECCIONES as $clave => $s) {
            if ($modelo && ! $s['modelo']) {
                continue;
            }
            $filas = $contenido[$clave] ?? [];
            if (! is_array($filas) || count($filas) > self::MAX_FILAS) {
                $errores["contenido.$clave"] = 'La lista no es válida (máximo '.self::MAX_FILAS.' ítems).';

                continue;
            }
            $columnas = $modelo ? array_filter($s['columnas'], fn ($c) => $c['modelo'] ?? false) : $s['columnas'];
            $r[$clave] = [];
            $hayTitulo = false;
            foreach (array_values($filas) as $i => $f) {
                $f = is_array($f) ? $f : [];
                $campo = "contenido.$clave.$i";
                $titulo = $s['titulos'] && ($f['titulo'] ?? false) === true;
                $fila = $s['titulos'] ? ['titulo' => $titulo] : [];
                foreach ($columnas as $c => $x) {
                    $fila[$c] = $titulo && $c !== 'descripcion' ? null : self::valor($f[$c] ?? null, $x, "$campo.$c", $errores);
                }
                if (isset($columnas['descripcion']) && $fila['descripcion'] === null) {
                    $errores["$campo.descripcion"] ??= 'Escribe la descripción o elimina la fila.';
                }
                if ($s['titulos'] && ! $titulo && ! $hayTitulo) {
                    $errores["$campo.descripcion"] ??= 'Este subítem no tiene un ítem arriba.';
                }
                $hayTitulo = $hayTitulo || $titulo;
                $r[$clave][] = $fila;
            }
        }

        return $r;
    }

    private static function valor(mixed $v, array $columna, string $campo, array &$errores): string|float|null
    {
        if ($columna['numero'] ?? false) {
            return PartesEquipos::numero($v, 999999, $campo, $errores);
        }
        if (! isset($columna['opciones'])) {
            return PartesEquipos::texto($v, $columna['max'], $campo, $errores, true);
        }
        $v = MasterEquipos::texto($v);
        if ($v !== null && ! isset($columna['opciones'][$v])) {
            $errores[$campo] = 'Elige una opción de la lista.';
        }

        return $v;
    }

    /** Texto de varias líneas. */
    private static function parrafo(mixed $v, int $max, string $campo, array &$errores): ?string
    {
        $t = is_scalar($v) ? trim(str_replace("\r\n", "\n", (string) $v)) : '';
        if (mb_strlen($t) > $max) {
            $errores[$campo] = "Máximo $max letras.";
        }

        return $t === '' ? null : $t;
    }

    private static function revisarVersion(mixed $version, int $actual, string $mensaje): void
    {
        if (! is_numeric($version) || (int) $version !== $actual) {
            throw ValidationException::withMessages(['version' => $mensaje]);
        }
    }

    private static function lanzar(array $errores): void
    {
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }
    }
}
