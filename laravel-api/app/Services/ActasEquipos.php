<?php

namespace App\Services;

use App\Models\Area;
use App\Models\CuentaEmpleado;
use App\Models\Equipo;
use App\Models\EquipoActa;
use App\Models\EquipoActaModelo;
use App\Models\EquipoCorreo;
use App\Models\EquipoDato;
use App\Models\Proyecto;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Actas de inspección de equipos: ingreso, mensual y salida. Son la misma
 * hoja; solo cambia el tipo.
 *
 * - Las llena el asistente del jefe de equipos (o el jefe, si no hay).
 * - Un acta nueva empieza con los ítems de la lista modelo (pesado o
 *   liviano), los datos ya registrados del equipo y los de su última acta.
 * - Un equipo puede tener varias del mismo tipo, también el mismo día.
 * - Se puede guardar a medias: «faltan» dice cuántas filas no se llenaron.
 * - ENVIAR manda el PDF con las fotos al correo de equipos y la pasa al jefe,
 *   que la aprueba o la devuelve con un motivo. Enviada ya no se cambia,
 *   salvo que la devuelvan. Las fotos y el PDF NO se guardan.
 */
class ActasEquipos
{
    private const MAX_FILAS = 150;

    // ── Ver ──

    public static function ver(CuentaEmpleado|User $actor, Proyecto $p): array
    {
        return [
            'puede_editar' => AccesoActas::llena($actor, $p),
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

    public static function acta(CuentaEmpleado|User $actor, EquipoActa $a): array
    {
        $editable = in_array($a->situacion(), ['borrador', 'devuelta'], true);

        return [
            'puede_editar' => $editable && AccesoActas::llena($actor, $a->proyecto),
            'puede_aprobar' => $a->situacion() === 'por_aprobar' && AccesoActas::aprueba($actor, $a->proyecto),
            'correo' => EquipoCorreo::de($a->proyecto),
            'max_fotos' => EquipoActa::MAX_FOTOS,
            'secciones' => self::secciones(),
            'hoy' => ActividadesControl::hoy(),
            'acta' => self::resumen($a) + [
                'contenido' => $a->contenido,
                'observaciones' => $a->observaciones,
                'fotos' => $a->fotos ?? [],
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
            'situacion' => $a->situacion(),
            'enviado' => $a->enviado_en ? ['nombre' => $a->enviado_nombre, 'cargo' => $a->enviado_cargo, 'en' => $a->enviado_en->toIso8601String(), 'correo' => $a->enviado_correo] : null,
            'aprobado' => $a->aprobado_en ? ['nombre' => $a->aprobado_nombre, 'cargo' => $a->aprobado_cargo, 'en' => $a->aprobado_en->toIso8601String()] : null,
            'devuelto' => $a->devuelto_motivo ? ['nombre' => $a->devuelto_nombre, 'motivo' => $a->devuelto_motivo] : null,
        ];
    }

    /** Número del menú: las que el jefe debe aprobar y las devueltas que hay que corregir. */
    public static function pendientes(CuentaEmpleado $cuenta): int
    {
        $jefe = AccesoEquipos::proyectos($cuenta, [Area::MODULO_JEFE_EQUIPOS]);
        $llena = AccesoEquipos::proyectos($cuenta, [Area::MODULO_JEFE_EQUIPOS, Area::MODULO_ASISTENTE_EQUIPOS])->filter(fn (Proyecto $p) => AccesoEquipos::digita($cuenta, $p));

        return EquipoActa::whereIn('proyecto_id', $jefe->pluck('id'))->whereNotNull('enviado_en')->whereNull('aprobado_en')->count()
            + EquipoActa::whereIn('proyecto_id', $llena->pluck('id'))->whereNotNull('devuelto_motivo')->count();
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
            $a->fecha = self::fecha($fecha, $errores);
            self::lanzar($errores);
            $a->numero = (int) EquipoActa::where('proyecto_id', $p->id)->where('clase', $clase)->max('numero') + 1;
            $a->tipo = $e->tipo;
            $a->equipo_nombre = PartesEquipos::nombreEquipo($e);
            $a->equipo_codigo = $e->codigo;
            $a->contenido = self::contenidoInicial($p, $e);
            $a->elaborado_nombre = $quien->nombreCompleto();
            $a->fotos = [];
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
            self::exigirEditable($a);
            $errores = [];
            $fecha = self::fecha($datos['fecha'] ?? null, $errores);
            $a->contenido = self::leer($datos['contenido'] ?? null, false, $errores);
            $a->observaciones = self::parrafo($datos['observaciones'] ?? null, 2000, 'observaciones', $errores);
            $a->fotos = self::leerFotos($datos['fotos'] ?? [], $errores);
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
        self::conActa($acta, $version, function (EquipoActa $a) {
            self::exigirEditable($a);
            $a->delete();
        });
    }

    // ── Enviar y aprobar ──

    /**
     * Manda el PDF con las fotos al correo de equipos y, solo si salió, deja
     * el acta por aprobar.
     *
     * @param  mixed  $archivos  las fotos, en el orden de los campos guardados
     */
    public static function enviar(CuentaEmpleado $quien, EquipoActa $acta, mixed $archivos, mixed $version): EquipoActa
    {
        return self::conActa($acta, $version, function (EquipoActa $a) use ($quien, $archivos) {
            self::exigirEditable($a);
            $faltan = array_sum(self::faltan($a->contenido));
            if ($faltan > 0) {
                self::lanzar(['faltan' => $faltan === 1 ? 'Falta 1 fila por llenar: llénala o elimínala, y guarda.' : "Faltan $faltan filas por llenar: llénalas o elimínalas, y guarda."]);
            }
            $correo = EquipoCorreo::de($a->proyecto);
            if ($correo === null) {
                self::lanzar(['correo' => 'El gerente aún no registró el correo de equipos de este proyecto (en «Aprobación de equipos»).']);
            }
            $fotos = self::imagenes($a, $archivos);
            $a->enviado_en = now();
            $a->enviado_nombre = $quien->nombreCompleto();
            $a->enviado_cargo = self::cargo($quien, $a->proyecto, [Area::MODULO_ASISTENTE_EQUIPOS, Area::MODULO_JEFE_EQUIPOS]);
            $a->enviado_correo = $correo;
            $a->devuelto_motivo = $a->devuelto_nombre = null;
            $motivo = app(CorreoEmpresa::class)->enviarActaEquipo($a, app(ActaEquipoDocumento::class)->pdf($a, $fotos), count($fotos));
            if ($motivo !== null) {
                self::lanzar(['correo' => "No se envió: $motivo"]);
            }
            $a->envios++;
            $a->version++;
            $a->save();

            return $a;
        });
    }

    public static function aprobar(CuentaEmpleado $jefe, EquipoActa $acta, mixed $version): EquipoActa
    {
        return self::conActa($acta, $version, function (EquipoActa $a) use ($jefe) {
            self::exigirPorAprobar($a);
            $a->aprobado_en = now();
            $a->aprobado_nombre = $jefe->nombreCompleto();
            $a->aprobado_cargo = self::cargo($jefe, $a->proyecto, [Area::MODULO_JEFE_EQUIPOS]);
            $a->version++;
            $a->save();

            return $a;
        });
    }

    public static function devolver(CuentaEmpleado $jefe, EquipoActa $acta, mixed $motivo, mixed $version): EquipoActa
    {
        return self::conActa($acta, $version, function (EquipoActa $a) use ($jefe, $motivo) {
            self::exigirPorAprobar($a);
            $errores = [];
            $motivo = self::parrafo($motivo, 500, 'motivo', $errores);
            if ($motivo === null) {
                $errores['motivo'] = 'Escribe qué se debe corregir.';
            }
            self::lanzar($errores);
            $a->devuelto_motivo = $motivo;
            $a->devuelto_nombre = $jefe->nombreCompleto();
            $a->enviado_en = $a->enviado_nombre = $a->enviado_cargo = $a->enviado_correo = null;
            $a->version++;
            $a->save();

            return $a;
        });
    }

    private static function exigirEditable(EquipoActa $a): void
    {
        if (! in_array($a->situacion(), ['borrador', 'devuelta'], true)) {
            self::lanzar(['acta' => $a->situacion() === 'aprobada' ? 'El acta ya está aprobada: no se puede cambiar.' : 'El acta ya se envió: solo se corrige si el jefe la devuelve.']);
        }
    }

    private static function exigirPorAprobar(EquipoActa $a): void
    {
        if ($a->situacion() !== 'por_aprobar') {
            self::lanzar(['acta' => 'Esta acta no está por aprobar. Recarga la página.']);
        }
    }

    /** Con qué cargo firma: su área en esa obra (o en la principal). */
    private static function cargo(CuentaEmpleado $quien, Proyecto $p, array $modulos): ?string
    {
        $areas = $quien->empleadosActivos()->whereIn('proyecto_id', array_filter([$p->id, $p->proyecto_padre_id]))->with('area')->get()->pluck('area')->filter();

        return collect($modulos)->map(fn ($m) => $areas->first(fn (Area $x) => in_array($m, $x->modulos ?? [], true))?->nombre)->filter()->first();
    }

    /** @return list<string> las fotos (JPEG ya achicado por la pantalla), una por cada campo */
    private static function imagenes(EquipoActa $a, mixed $archivos): array
    {
        $archivos = is_array($archivos) ? $archivos : [];
        $errores = [];
        $r = [];
        foreach ($a->fotos as $i => $x) {
            $f = $archivos[$i] ?? null;
            if (! $f instanceof UploadedFile || ! $f->isValid()) {
                $errores["fotos.$i.imagen"] = 'Sube la foto o elimina este campo.';

                continue;
            }
            $datos = @getimagesize($f->getRealPath());
            if ($f->getSize() > 1024 * 1024 || ! $datos || $datos[2] !== IMAGETYPE_JPEG || $datos[0] * $datos[1] > 4_000_000) {
                $errores["fotos.$i.imagen"] = 'Esta foto no sirve: vuelve a subirla.';

                continue;
            }
            $r[] = $f->getContent();
        }
        if (count($archivos) > count($a->fotos)) {
            $errores['fotos'] = 'Hay más fotos que campos guardados. Guarda el acta y envía otra vez.';
        }
        self::lanzar($errores);

        return $r;
    }

    private static function conActa(EquipoActa $acta, mixed $version, callable $hacer): mixed
    {
        return DB::transaction(function () use ($acta, $version, $hacer) {
            $a = EquipoActa::whereKey($acta->id)->lockForUpdate()->firstOrFail();
            self::revisarVersion($version, $a->version, 'Otra persona cambió esta acta mientras la tenías abierta. Recarga la página.');

            return $hacer($a);
        });
    }

    // ── Revisar lo escrito ──

    private static function fecha(mixed $valor, array &$errores): ?string
    {
        $fecha = MasterEquipos::fecha($valor);
        if ($fecha === null) {
            $errores['fecha'] = 'Elige la fecha.';
        } elseif ($fecha > ActividadesControl::hoy()) {
            $errores['fecha'] = 'No puede ser futura.';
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

    /** Nombre y comentario de cada campo de foto. @return list<array{nombre: ?string, comentario: ?string}> */
    private static function leerFotos(mixed $filas, array &$errores): array
    {
        if (! is_array($filas) || count($filas) > EquipoActa::MAX_FOTOS) {
            $errores['fotos'] = 'Máximo '.EquipoActa::MAX_FOTOS.' fotos.';

            return [];
        }
        $r = [];
        foreach (array_values($filas) as $i => $f) {
            $f = is_array($f) ? $f : [];
            $nombre = PartesEquipos::texto($f['nombre'] ?? null, 80, "fotos.$i.nombre", $errores, true);
            if ($nombre === null) {
                $errores["fotos.$i.nombre"] ??= 'Escribe el nombre.';
            }
            $r[] = ['nombre' => $nombre, 'comentario' => PartesEquipos::texto($f['comentario'] ?? null, 200, "fotos.$i.comentario", $errores, true)];
        }

        return $r;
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
