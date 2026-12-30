<?php

namespace App\Services;

use App\Models\ContratoAlquilerItem;
use App\Models\CuentaEmpleado;
use App\Models\Equipo;
use App\Models\EquipoAccesorio;
use App\Models\EquipoAsignacion;
use App\Models\EquipoDato;
use App\Models\EquipoParteTiempo;
use App\Models\EquipoTiempo;
use App\Models\Proveedor;
use App\Models\Proyecto;
use App\Models\Requerimiento;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Crear datos de equipos», «Máster de equipos», accesorios y tiempos no
 * productivos de un proyecto.
 *
 * Cada lista se guarda con sus filas (nuevas sin id) y, aparte, los ids que se
 * quitan. Lo que no viene no se toca: si otra persona agregó un equipo
 * mientras tanto, no se pierde.
 */
class MasterEquipos
{
    public const MAX_FILAS = 500;

    public static function ver(Proyecto $proyecto): array
    {
        return [
            'tiempos' => self::tiempos($proyecto),
            'datos' => EquipoDato::where('proyecto_id', $proyecto->id)->withCount('equipos')->orderBy('orden')->orderBy('id')->get()
                ->map(fn (EquipoDato $d) => [
                    'id' => $d->id, 'descripcion' => $d->descripcion, 'modelo' => $d->modelo, 'condicion' => $d->condicion,
                    'activo' => $d->activo, 'equipos' => $d->equipos_count,
                    'actualizado_nombre' => $d->actualizado_nombre, 'actualizado_en' => $d->updated_at?->toIso8601String(),
                ]),
            'equipos' => Equipo::where('proyecto_id', $proyecto->id)->with(['dato', 'accesorios'])->withExists('asignaciones')->orderBy('id')->get()
                ->map(fn (Equipo $e) => $e->only([
                    'id', 'equipo_dato_id', 'tipo', 'codigo', 'proveedor', 'proveedor_ruc', 'proveedor_correo', 'proveedor_celular',
                    'propietario', 'propietario_ruc', 'activo', 'actualizado_nombre',
                ]) + [
                    'en_uso' => $e->asignaciones_exists,
                    'descripcion' => $e->dato->descripcion, 'modelo' => $e->dato->modelo, 'condicion' => $e->dato->condicion,
                    'fecha_llegada' => $e->fecha_llegada?->toDateString(), 'actualizado_en' => $e->updated_at?->toIso8601String(),
                    'accesorios' => $e->accesorios->map->only(['id', 'descripcion', 'cantidad', 'condicion', 'comentario']),
                ]),
        ];
    }

    /**
     * Los proveedores aprobados por Logística, para llenar los datos con su RUC. Solo para quien digita el máster.
     *
     * @return Collection<int, array{ruc: string, razon_social: string, correo: string, celular: string}>
     */
    public static function proveedores(Proyecto $proyecto): Collection
    {
        return Proveedor::where('empresa_id', $proyecto->empresa_id)->where('estado', Proveedor::ESTADO_APROBADO)->orderBy('razon_social')->get()
            ->map(fn (Proveedor $p) => $p->only(['ruc', 'razon_social', 'correo', 'celular']));
    }

    /** El máster con las columnas de la pantalla y, en otra hoja, los accesorios (para ConsultaEquiposDocumento::excel). */
    public static function paraExcel(Proyecto $proyecto): array
    {
        $equipos = collect(self::ver($proyecto)['equipos']);
        $columnas = fn (array $c) => array_map(fn ($titulo, $x) => ['titulo' => $titulo, 'ancho' => $x[0], 'clase' => $x[1] ?? 'texto'], array_keys($c), $c);
        $inactivos = $equipos->where('activo', false)->count();

        return [
            'titulo' => 'MÁSTER DE EQUIPOS', 'hoja' => 'Máster de equipos',
            'subtitulo' => "{$proyecto->codigo} — {$proyecto->nombre} · Al ".now(Requerimiento::ZONA)->format('d/m/Y'),
            'totales' => ['Equipos: '.$equipos->count().($inactivos ? " ($inactivos ".($inactivos === 1 ? 'inactivo' : 'inactivos').')' : '')],
            'aviso' => null, 'total' => [], 'resumen' => [],
            'columnas' => $columnas(['ITEM' => [6, 'numero'], 'TIPO DE EQUIPO' => [9], 'DESCRIPCIÓN' => [16], 'MODELO' => [8], 'CONDICIÓN' => [8], 'CÓDIGO' => [9], 'PROVEEDOR' => [18], 'RUC' => [8], 'CORREO' => [18], 'CELULAR' => [8],
                'PROPIETARIO' => [18], 'RUC PROPIETARIO' => [10], 'FECHA DE LLEGADA' => [9, 'fecha'], 'ESTADO' => [7]]),
            'filas' => $equipos->map(fn (array $e, int $i) => ['celdas' => [$i + 1, Equipo::TIPOS[$e['tipo']], $e['descripcion'], $e['modelo'], EquipoDato::CONDICIONES[$e['condicion']][0], $e['codigo'], $e['proveedor'], $e['proveedor_ruc'], $e['proveedor_correo'],
                $e['proveedor_celular'], $e['propietario'], $e['propietario_ruc'], $e['fecha_llegada'], $e['activo'] ? 'ACTIVO' : 'INACTIVO']])->all(),
            'hojas' => $equipos->contains(fn ($e) => $e['accesorios']->isNotEmpty()) ? ['Accesorios' => [
                'columnas' => $columnas(['CÓDIGO' => [9], 'EQUIPO' => [16], 'ACCESORIO' => [20], 'CANTIDAD' => [6, 'numero'], 'CONDICIÓN' => [10], 'COMENTARIO' => [24]]),
                'filas' => $equipos->flatMap(fn (array $e) => $e['accesorios']->map(fn (array $a) => [$e['codigo'], $e['descripcion'], $a['descripcion'], $a['cantidad'], $a['condicion'], $a['comentario']]))->all(),
            ]] : [],
        ];
    }

    /** Tiempos no productivos del proyecto (si no tiene, empieza con los de la hoja). */
    public static function tiempos(Proyecto $proyecto): Collection
    {
        EquipoTiempo::asegurarIniciales($proyecto);

        return EquipoTiempo::enOrden(EquipoTiempo::where('proyecto_id', $proyecto->id)->withExists('partes as en_uso'))
            ->map->only(['id', 'grupo', 'codigo', 'nombre', 'activo', 'en_uso', 'actualizado_nombre']);
    }

    public static function guardarDatos(CuentaEmpleado $quien, Proyecto $proyecto, mixed $filas, mixed $quitar): void
    {
        self::guardar($proyecto, fn () => EquipoDato::where('proyecto_id', $proyecto->id)->get(), $filas, $quitar,
            function (array $f, Closure $error) {
                $descripcion = self::mayusculas($f['descripcion'] ?? null);
                $modelo = self::mayusculas($f['modelo'] ?? null);
                $condicion = self::texto($f['condicion'] ?? null);
                self::largo($descripcion, 120, 'descripcion', $error);
                self::largo($modelo, 60, 'modelo', $error);
                if ($descripcion === null) {
                    $error('descripcion', 'escribe la descripción (o quita el ítem).');
                }
                if (! isset(EquipoDato::CONDICIONES[$condicion ?? ''])) {
                    $error('condicion', 'elige ALQUILADO o PROPIO.');
                }

                return compact('descripcion', 'modelo', 'condicion') + ['activo' => (bool) ($f['activo'] ?? true)];
            },
            function (Collection $quedan, Closure $error) {
                $vistos = [];
                foreach ($quedan as $f) {
                    $clave = "{$f['descripcion']}|{$f['modelo']}|{$f['condicion']}";
                    if (isset($vistos[$clave]) && $f['fila'] !== null) {
                        $error($f['fila'], 'descripcion', 'ya hay otro igual (misma descripción, modelo y condición).');
                    }
                    $vistos[$clave] = true;
                }
            },
            function (EquipoDato $d) {
                if ($d->equipos()->exists()) {
                    throw ValidationException::withMessages(['quitar' => "«{$d->descripcion}» ya se usa en el máster de equipos: no se puede quitar. Puedes desactivarlo."]);
                }
            },
            function (?EquipoDato $d, array $f, int $i) use ($quien, $proyecto) {
                $d ??= new EquipoDato;
                $d->fill($f + ['orden' => $i + 1]);
                self::firmar($d, $quien, $proyecto);
            });
    }

    public static function guardarEquipos(CuentaEmpleado $quien, Proyecto $proyecto, mixed $filas, mixed $quitar): void
    {
        $datos = EquipoDato::where('proyecto_id', $proyecto->id)->get()->keyBy('id');
        self::guardar($proyecto, fn () => Equipo::where('proyecto_id', $proyecto->id)->get(), $filas, $quitar,
            function (array $f, Closure $error, ?Equipo $antes) use ($datos) {
                $dato = is_numeric($f['equipo_dato_id'] ?? null) ? $datos->get((int) $f['equipo_dato_id']) : null;
                if (! $dato) {
                    $error('equipo_dato_id', 'elige el equipo (se crea en «Crear datos de equipos»).');
                } elseif (! $dato->activo && $antes?->equipo_dato_id !== $dato->id) {
                    $error('equipo_dato_id', "«{$dato->descripcion}» está inactivo: elige otro.");
                }
                $tipo = self::texto($f['tipo'] ?? null);
                if (! isset(Equipo::TIPOS[$tipo ?? ''])) {
                    $error('tipo', 'elige PESADO o LIVIANO.');
                }
                $r = ['equipo_dato_id' => $dato?->id, 'tipo' => $tipo, 'activo' => (bool) ($f['activo'] ?? true)];
                $r['codigo'] = self::mayusculas($f['codigo'] ?? null);
                if ($r['codigo'] === null) {
                    $error('codigo', 'escribe el código del equipo.');
                }
                foreach (['codigo' => 40, 'proveedor' => 200, 'propietario' => 200] as $campo => $max) {
                    $r[$campo] = self::mayusculas($f[$campo] ?? null);
                    self::largo($r[$campo], $max, $campo, $error);
                }
                if ($r['proveedor'] === null && $dato?->condicion === 'alquilado') {
                    $error('proveedor', 'es alquilado: escribe el proveedor.');
                }
                foreach (['proveedor_ruc', 'propietario_ruc'] as $campo) {
                    $r[$campo] = self::texto($f[$campo] ?? null);
                    if ($r[$campo] !== null && ! (preg_match('/^\d{11}$/', $r[$campo]) && Proveedor::rucValido($r[$campo]))) {
                        $error($campo, 'el RUC no es válido: revisa los 11 números.');
                    }
                }
                $r['proveedor_correo'] = self::texto($f['proveedor_correo'] ?? null);
                self::largo($r['proveedor_correo'], 150, 'proveedor_correo', $error);
                if ($r['proveedor_correo'] !== null && ! filter_var($r['proveedor_correo'], FILTER_VALIDATE_EMAIL)) {
                    $error('proveedor_correo', 'el correo no es válido.');
                }
                $r['proveedor_celular'] = self::texto($f['proveedor_celular'] ?? null);
                if ($r['proveedor_celular'] !== null && ! preg_match('/^\+?[0-9 ]{6,19}$/', $r['proveedor_celular'])) {
                    $error('proveedor_celular', 'el celular lleva solo números (6 o más).');
                }
                $r['fecha_llegada'] = self::fecha($f['fecha_llegada'] ?? null);
                if ($r['fecha_llegada'] === null && self::texto($f['fecha_llegada'] ?? null) !== null) {
                    $error('fecha_llegada', 'la fecha no es válida.');
                }
                if (! $r['activo'] && $antes?->activo && EquipoAsignacion::where('equipo_id', $antes->id)->whereNull('hasta')->exists()) {
                    $error('codigo', 'tiene un operador asignado: termina primero su asignación en «Operadores de equipos».');
                }

                return $r;
            },
            function (Collection $quedan, Closure $error) {
                foreach ($quedan->whereNotNull('codigo')->groupBy('codigo')->filter(fn ($g) => $g->count() > 1) as $codigo => $iguales) {
                    foreach ($iguales->whereNotNull('fila') as $f) {
                        $error($f['fila'], 'codigo', "el código «{$codigo}» está repetido en este proyecto.");
                    }
                }
            },
            function (Equipo $e) {
                if (EquipoAsignacion::where('equipo_id', $e->id)->exists()) {
                    throw ValidationException::withMessages(['quitar' => "«{$e->codigo}» ya tuvo operadores: no se puede quitar. Puedes desactivarlo."]);
                }
                if ($e->cronograma()->exists()) {
                    throw ValidationException::withMessages(['quitar' => "«{$e->codigo}» ya tiene mantenimientos: no se puede quitar. Puedes desactivarlo."]);
                }
                if ($e->engrases()->exists()) {
                    throw ValidationException::withMessages(['quitar' => "«{$e->codigo}» ya tiene puntos de engrase: no se puede quitar. Puedes desactivarlo."]);
                }
                if ($e->actas()->exists()) {
                    throw ValidationException::withMessages(['quitar' => "«{$e->codigo}» ya tiene actas de inspección: no se puede quitar. Puedes desactivarlo."]);
                }
                if (ContratoAlquilerItem::where('equipo_id', $e->id)->exists()) {
                    throw ValidationException::withMessages(['quitar' => "«{$e->codigo}» está en un contrato de alquiler: no se puede quitar. Puedes desactivarlo."]);
                }
            },
            function (?Equipo $e, array $f) use ($quien, $proyecto) {
                $e ??= new Equipo;
                $e->fill($f);
                self::firmar($e, $quien, $proyecto);
            });
    }

    public static function guardarAccesorios(CuentaEmpleado $quien, Equipo $equipo, mixed $filas, mixed $quitar): void
    {
        self::guardar($equipo->proyecto, fn () => $equipo->accesorios()->get(), $filas, $quitar,
            function (array $f, Closure $error) {
                $r = ['descripcion' => self::mayusculas($f['descripcion'] ?? null), 'condicion' => self::mayusculas($f['condicion'] ?? null), 'comentario' => self::texto($f['comentario'] ?? null)];
                if ($r['descripcion'] === null) {
                    $error('descripcion', 'escribe el accesorio (o quita el ítem).');
                }
                foreach (['descripcion' => 120, 'condicion' => 40, 'comentario' => 200] as $campo => $max) {
                    self::largo($r[$campo], $max, $campo, $error);
                }
                $r['cantidad'] = filter_var($f['cantidad'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 9999]]);
                if ($r['cantidad'] === false) {
                    $error('cantidad', 'la cantidad es un número entero, de 1 a 9999.');
                }

                return $r;
            },
            fn () => null,
            fn () => null,
            function (?EquipoAccesorio $a, array $f, int $i) use ($equipo) {
                $a ??= new EquipoAccesorio;
                $a->equipo_id = $equipo->id;
                $a->fill($f + ['orden' => $i + 1])->save();
            });
        $equipo->actualizado_nombre = $quien->nombreCompleto();
        $equipo->touch();
    }

    /** Los guarda Control de proyecto (ActividadControlController). */
    public static function guardarTiempos(CuentaEmpleado $quien, Proyecto $proyecto, mixed $filas, mixed $quitar): void
    {
        self::guardar($proyecto, fn () => EquipoTiempo::where('proyecto_id', $proyecto->id)->get(), $filas, $quitar,
            function (array $f, Closure $error) {
                $grupo = self::mayusculas($f['grupo'] ?? null);
                $codigo = self::mayusculas($f['codigo'] ?? null);
                $nombre = self::mayusculas($f['nombre'] ?? null);
                if ($grupo === null) {
                    $error('grupo', 'escribe el nombre del ítem (MAQUINARIA, MANO DE OBRA…).');
                }
                self::largo($grupo, 60, 'grupo', $error);
                if ($codigo === null || ! preg_match('/^[\p{Lu}0-9]{1,5}$/u', $codigo)) {
                    $error('codigo', 'el código lleva solo letras o números, sin espacios (de 1 a 5).');
                } elseif ($codigo === EquipoTiempo::TRABAJANDO) {
                    $error('codigo', 'la T es «trabajando»: usa otro código.');
                }
                if ($nombre === null) {
                    $error('nombre', 'escribe la descripción (o quita el subítem).');
                }
                self::largo($nombre, 120, 'nombre', $error);

                return compact('grupo', 'codigo', 'nombre') + ['activo' => (bool) ($f['activo'] ?? true)];
            },
            function (Collection $quedan, Closure $error) {
                if ($quedan->isEmpty()) {
                    throw ValidationException::withMessages(['filas' => 'Deja por lo menos un tiempo no productivo.']);
                }
                foreach (['codigo' => 'el código', 'nombre' => 'la descripción'] as $campo => $que) {
                    foreach ($quedan->whereNotNull($campo)->groupBy($campo)->filter(fn ($g) => $g->count() > 1) as $valor => $iguales) {
                        foreach ($iguales->whereNotNull('fila') as $f) {
                            $error($f['fila'], $campo, "$que «{$valor}» está repetido.");
                        }
                    }
                }
            },
            function (EquipoTiempo $t) {
                if (EquipoParteTiempo::where('equipo_tiempo_id', $t->id)->exists()) {
                    throw ValidationException::withMessages(['quitar' => "«{$t->nombre}» ya se usó en partes diarios: no se puede quitar. Puedes desactivarlo."]);
                }
            },
            function (?EquipoTiempo $t, array $f, int $i) use ($quien, $proyecto) {
                $t ??= new EquipoTiempo;
                $t->fill($f + ['orden' => $i + 1]);
                self::firmar($t, $quien, $proyecto);
            });
    }

    /**
     * Guarda una lista completa o nada. Los errores salen como
     * «filas.{n}.{campo}» para mostrarlos en su casilla.
     *
     * @param  Closure  $existentes  () => filas guardadas
     * @param  Closure  $leer  (fila, error(campo, texto), modelo|null) => valores limpios
     * @param  Closure  $revisarTodas  (filas que quedarán, con «fila» = su número o null si no vino, error(n, campo, texto))
     * @param  Closure  $antesDeQuitar  (modelo) lanza un aviso si no se puede quitar
     * @param  Closure  $escribir  (modelo|null, valores, n)
     */
    private static function guardar(Proyecto $proyecto, Closure $existentes, mixed $filas, mixed $quitar, Closure $leer, Closure $revisarTodas, Closure $antesDeQuitar, Closure $escribir): void
    {
        $filas ??= [];
        $quitar ??= [];
        if (! is_array($filas) || ! array_is_list($filas) || count($filas) > self::MAX_FILAS || ! is_array($quitar)) {
            throw ValidationException::withMessages(['filas' => 'La lista no es válida (hasta '.self::MAX_FILAS.' ítems).']);
        }

        DB::transaction(function () use ($proyecto, $existentes, $filas, $quitar, $leer, $revisarTodas, $antesDeQuitar, $escribir) {
            // Uno por vez en el proyecto: dos personas no guardan el mismo código.
            Proyecto::whereKey($proyecto->id)->lockForUpdate()->first();
            $guardados = $existentes()->keyBy('id');
            $salen = $guardados->only(array_filter($quitar, 'is_numeric'))->keyBy('id'); // only() pierde las llaves
            $errores = [];
            $error = function (int $i, string $campo, string $texto) use (&$errores) {
                $errores["filas.$i.$campo"] ??= 'Ítem '.($i + 1).": $texto";
            };
            $limpias = [];
            $ids = [];
            foreach ($filas as $i => $f) {
                $f = is_array($f) ? $f : [];
                $id = $f['id'] ?? null;
                $modelo = is_numeric($id) ? $guardados->get((int) $id) : null;
                if ($id !== null && (! $modelo || $salen->has($modelo->id) || isset($ids[$modelo->id]))) {
                    $error($i, 'id', 'ya no existe en esta lista. Recarga la página.');

                    continue;
                }
                if ($modelo) {
                    $ids[$modelo->id] = true;
                }
                $limpias[$i] = ['modelo' => $modelo, 'valores' => $leer($f, fn ($campo, $texto) => $error($i, $campo, $texto), $modelo)];
            }
            $noVinieron = $guardados->except([...array_keys($ids), ...$salen->keys()]);
            $revisarTodas(collect($noVinieron->map(fn ($m) => $m->getAttributes() + ['fila' => null])->values())
                ->concat(collect($limpias)->map(fn ($l, $i) => $l['valores'] + ['fila' => $i])->values()), $error);
            if ($errores !== []) {
                throw ValidationException::withMessages($errores);
            }

            DB::statement('SET CONSTRAINTS equipos_codigo_unico, equipo_tiempos_codigo_unico DEFERRED');
            foreach ($salen as $m) {
                $antesDeQuitar($m);
                $m->delete();
            }
            foreach ($limpias as $i => $l) {
                $escribir($l['modelo'], $l['valores'], $i);
            }
            DB::statement('SET CONSTRAINTS equipos_codigo_unico, equipo_tiempos_codigo_unico IMMEDIATE');
        });
    }

    /** Guarda solo si algo cambió, con el nombre de quien lo hizo. */
    private static function firmar(EquipoDato|Equipo|EquipoTiempo $m, CuentaEmpleado $quien, Proyecto $proyecto): void
    {
        $m->empresa_id = $proyecto->empresa_id;
        $m->proyecto_id = $proyecto->id;
        // Mover un ítem de lugar no es corregirlo.
        if (! $m->exists || array_diff(array_keys($m->getDirty()), ['orden']) !== []) {
            $m->actualizado_nombre = $quien->nombreCompleto();
        }
        $m->save();
    }

    /** Texto sin espacios de más; null si queda vacío o no es un texto. */
    public static function texto(mixed $v): ?string
    {
        $v = is_scalar($v) ? trim(preg_replace('/\s+/u', ' ', (string) $v) ?? '') : '';

        return $v === '' ? null : $v;
    }

    /** Fecha «2026-12-25» que existe en el calendario; si no, null. */
    public static function fecha(mixed $v): ?string
    {
        $v = self::texto($v);

        return $v !== null && (date_create_immutable_from_format('!Y-m-d', $v) ?: null)?->format('Y-m-d') === $v ? $v : null;
    }

    public static function mayusculas(mixed $v): ?string
    {
        $v = self::texto($v);

        return $v === null ? null : mb_strtoupper($v);
    }

    private static function largo(?string $v, int $max, string $campo, Closure $error): void
    {
        if (mb_strlen((string) $v) > $max) {
            $error($campo, "es muy largo (hasta $max letras).");
        }
    }
}
