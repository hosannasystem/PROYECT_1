<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use App\Services\AccesoTareo;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Rooster: los días de guardia y libres planeados para los trabajadores de un
 * proyecto (principal) y un régimen, en un rango DESDE-HASTA de hasta 31
 * días (puede pasar de un mes a otro). Dos roosters del mismo proyecto y
 * régimen no se cruzan.
 *
 * Estados: borrador (RRHH lo llena) → revision (las áreas del proyecto lo
 * aceptan o lo modifican) → cerrado (RRHH lo cierra; ya nadie lo cambia).
 *
 * En revisión, cualquier área puede cambiar cualquier casilla: queda en el
 * historial y el rooster pasa a «modificado» hasta que el Residente lo
 * apruebe. Sin modificaciones se entiende aprobado. Cada cambio sube la
 * versión: las áreas que ya lo habían aceptado deben aceptarlo otra vez.
 * RRHH lo cierra cuando está aprobado, aunque falte la aceptación de alguna
 * área (quedan anotadas).
 */
class Rooster extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'roosters';

    protected $fillable = [];

    public const REGIMENES = FichaTrabajador::REGIMENES;

    public const ESTADOS = ['borrador' => 'Borrador', 'revision' => 'En revisión', 'cerrado' => 'Cerrado'];

    public const ZONA = Tareo::ZONA;

    /** Días como máximo de un rooster. */
    public const MAX_DIAS = 31;

    /** Casillas como máximo en un solo guardado. */
    public const MAX_CAMBIOS = 6000;

    protected function casts(): array
    {
        return [
            'modificado' => 'boolean', 'version' => 'integer',
            'enviado_en' => 'datetime', 'aprobado_en' => 'datetime', 'cerrado_en' => 'datetime',
        ];
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function trabajadores(): HasMany
    {
        return $this->hasMany(RoosterTrabajador::class)->orderBy('orden')->orderBy('codigo');
    }

    // ── Fechas (siempre como texto AAAA-MM-DD: no se corren por la zona) ──

    public function desdeTexto(): string
    {
        return substr((string) ($this->attributes['desde'] ?? ''), 0, 10);
    }

    public function hastaTexto(): string
    {
        return substr((string) ($this->attributes['hasta'] ?? ''), 0, 10);
    }

    /** @return array<int, string> los días del rooster, en orden */
    public function fechas(): array
    {
        $r = [];
        $hasta = CarbonImmutable::parse($this->hastaTexto(), 'UTC');
        for ($d = CarbonImmutable::parse($this->desdeTexto(), 'UTC'); $d->lte($hasta); $d = $d->addDay()) {
            $r[] = $d->toDateString();
        }

        return $r;
    }

    /** Lee una fecha AAAA-MM-DD válida, o null. */
    private static function leerFecha($v): ?string
    {
        if (! is_string($v) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return $v;
    }

    // ── Estados ──

    public function editable(): bool
    {
        return $this->estado !== 'cerrado';
    }

    /** Sin cambios por aprobar (y ya enviado): se entiende aprobado. */
    public function aprobado(): bool
    {
        return $this->estado !== 'borrador' && ! $this->modificado;
    }

    public function estadoTexto(): string
    {
        if ($this->estado === 'revision') {
            return $this->modificado ? 'Modificado: espera la aprobación del residente' : 'En revisión (aprobado)';
        }

        return self::ESTADOS[$this->estado];
    }

    private function exigirEditable(): void
    {
        if (! $this->editable()) {
            abort(422, 'El rooster ya está cerrado: no se puede cambiar.');
        }
    }

    private function exigirRevision(): void
    {
        if ($this->estado !== 'revision') {
            abort(422, $this->estado === 'cerrado' ? 'El rooster ya está cerrado.' : 'Recursos Humanos todavía no envía el rooster a las áreas.');
        }
    }

    // ── Crear ──

    /**
     * Crea el rooster de ese proyecto, régimen y rango. Los adicionales usan
     * el de su proyecto. No se cruza con otro del mismo proyecto y régimen.
     */
    public static function crear(Proyecto $proyecto, $regimen, $desde, $hasta, ?Empleado $quien): self
    {
        $err = [];
        if (! isset(self::REGIMENES[$regimen])) {
            $err['regimen'] = 'Elige el régimen: común o construcción civil.';
        }
        $d = self::leerFecha($desde);
        $h = self::leerFecha($hasta);
        if (! $d) {
            $err['desde'] = 'Elige la fecha DESDE.';
        }
        if (! $h) {
            $err['hasta'] = 'Elige la fecha HASTA.';
        }
        if ($d && $h) {
            if ($h < $d) {
                $err['hasta'] = 'La fecha HASTA no puede ser antes de DESDE.';
            } elseif (CarbonImmutable::parse($d, 'UTC')->diffInDays(CarbonImmutable::parse($h, 'UTC')) >= self::MAX_DIAS) {
                $err['hasta'] = 'El rooster es de '.self::MAX_DIAS.' días como máximo.';
            }
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }
        $lista = Trabajador::proyectoDeLista($proyecto);

        return DB::transaction(function () use ($lista, $regimen, $d, $h, $quien) {
            // Un rooster a la vez por proyecto: así dos personas no crean dos que se cruzan.
            Proyecto::whereKey($lista->id)->lockForUpdate()->first();
            $cruce = self::where('proyecto_id', $lista->id)->where('regimen', $regimen)
                ->where('desde', '<=', $h)->where('hasta', '>=', $d)->orderBy('desde')->first();
            if ($cruce) {
                throw ValidationException::withMessages(['desde' => 'Ya hay un rooster de '.self::REGIMENES[$regimen].' del '
                    .self::fechaCorta($cruce->desdeTexto()).' al '.self::fechaCorta($cruce->hastaTexto()).' que se cruza con esas fechas.']);
            }
            $r = new self;
            $r->empresa_id = $lista->empresa_id;
            $r->proyecto_id = $lista->id;
            $r->regimen = $regimen;
            $r->desde = $d;
            $r->hasta = $h;
            $r->estado = 'borrador';
            $r->modificado = false;
            $r->version = 1;
            $r->creado_por = $quien?->id;
            $r->creado_nombre = $quien?->nombre_completo;
            $r->save();
            $r->sincronizar();

            return $r;
        });
    }

    private static function fechaCorta(string $f): string
    {
        return substr($f, 8, 2).'/'.substr($f, 5, 2).'/'.substr($f, 0, 4);
    }

    /**
     * Mientras no está cerrado: entran los trabajadores ACTIVOS de la lista
     * del proyecto con este régimen; los que ya están actualizan su copia;
     * sale el que ya no cumple solo si no tiene ninguna casilla.
     */
    public function sincronizar(): void
    {
        if (! $this->editable()) {
            return;
        }
        $activos = Trabajador::where('proyecto_id', $this->proyecto_id)->where('activo', true)->where('regimen', $this->regimen)->get()->keyBy('id');
        $ya = RoosterTrabajador::where('rooster_id', $this->id)->withCount('dias')->get()->keyBy('trabajador_id');
        foreach ($ya as $trabajadorId => $rt) {
            if (! $activos->has($trabajadorId) && $rt->dias_count === 0) {
                $rt->delete();
                $ya->forget($trabajadorId);
            }
        }
        foreach (Trabajador::whereIn('id', $ya->keys()->merge($activos->keys())->unique())->get() as $t) {
            $rt = $ya->get($t->id) ?? new RoosterTrabajador;
            $rt->rooster_id = $this->id;
            unset($rt->dias_count);
            $rt->copiarDe($t);
            $rt->save();
        }
        // Orden: por código (N01, N02…, N10 después de N09).
        RoosterTrabajador::where('rooster_id', $this->id)->get()
            ->sortBy(fn ($rt) => [preg_match('/^([A-Z\-]*)(\d+)$/', $rt->codigo, $m) ? $m[1] : $rt->codigo, (int) ($m[2] ?? 0), $rt->codigo])
            ->values()->each(function ($rt, $i) {
                if ($rt->orden !== $i + 1) {
                    $rt->orden = $i + 1;
                    $rt->save();
                }
            });
    }

    // ── Casillas ──

    /**
     * Guarda varias casillas de una vez (todo o nada).
     * $cambios = [{rooster_trabajador_id, fecha, leyenda_id|null}] — null vacía la casilla.
     * En revisión cada cambio queda en el historial, el rooster pasa a
     * «modificado» y sube la versión. Devuelve cuántas casillas cambiaron.
     */
    public function cambiar($cambios, ?Empleado $quien): int
    {
        $this->exigirEditable();
        if (! is_array($cambios) || ! array_is_list($cambios) || $cambios === []) {
            throw ValidationException::withMessages(['cambios' => 'No hay casillas por guardar.']);
        }
        if (count($cambios) > self::MAX_CAMBIOS) {
            throw ValidationException::withMessages(['cambios' => 'Son demasiadas casillas de una vez (hasta '.self::MAX_CAMBIOS.').']);
        }
        $filas = RoosterTrabajador::where('rooster_id', $this->id)->get()->keyBy('id');
        $leyenda = RrhhLeyendaRooster::where('empresa_id', $this->empresa_id)->get()->keyBy('id');
        $fechas = array_flip($this->fechas());
        $err = [];
        $limpios = [];
        foreach ($cambios as $i => $c) {
            $rt = is_array($c) && is_int($c['rooster_trabajador_id'] ?? null) ? $filas->get($c['rooster_trabajador_id']) : null;
            if (! $rt) {
                $err["cambios.$i.rooster_trabajador_id"] = 'Casilla '.($i + 1).': el trabajador no está en este rooster.';

                continue;
            }
            $pre = "{$rt->codigo} {$rt->nombre_completo}";
            $fecha = self::leerFecha($c['fecha'] ?? null);
            if (! $fecha || ! isset($fechas[$fecha])) {
                $err["cambios.$i.fecha"] = "$pre: el día no está entre DESDE y HASTA.";

                continue;
            }
            $pre .= ', día '.(int) substr($fecha, 8, 2);
            $lid = $c['leyenda_id'] ?? null;
            if ($lid !== null) {
                $l = is_int($lid) ? $leyenda->get($lid) : null;
                if (! $l || ! $l->activo) {
                    $err["cambios.$i.leyenda_id"] = "$pre: elige una letra de la leyenda del rooster.";

                    continue;
                }
            }
            $clave = $rt->id.'|'.$fecha;
            if (isset($limpios[$clave])) {
                $err["cambios.$i.fecha"] = "$pre: esa casilla viene dos veces.";

                continue;
            }
            $limpios[$clave] = [$rt, $fecha, $lid];
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        return DB::transaction(function () use ($limpios, $leyenda, $quien) {
            $yo = self::whereKey($this->id)->lockForUpdate()->first();
            $yo->exigirEditable();
            $area = $quien?->area?->nombre;
            $existentes = RoosterDia::whereIn('rooster_trabajador_id', collect($limpios)->pluck(0)->pluck('id')->unique())->get()
                ->keyBy(fn ($d) => $d->rooster_trabajador_id.'|'.$d->fecha->toDateString());
            $n = 0;
            foreach ($limpios as $clave => [$rt, $fecha, $lid]) {
                $dia = $existentes->get($clave);
                $antes = $dia ? $leyenda->get($dia->rrhh_leyenda_rooster_id)?->abreviatura : null;
                if (($dia?->rrhh_leyenda_rooster_id) === $lid) {
                    continue;
                }
                if ($lid === null) {
                    $dia->delete();
                } else {
                    $dia ??= new RoosterDia;
                    $dia->rooster_trabajador_id = $rt->id;
                    $dia->fecha = $fecha;
                    $dia->rrhh_leyenda_rooster_id = $lid;
                    $dia->actualizado_nombre = $quien?->nombre_completo;
                    $dia->actualizado_area = $area;
                    $dia->save();
                }
                if ($yo->estado === 'revision') {
                    $h = new RoosterCambio;
                    $h->rooster_id = $yo->id;
                    $h->rooster_trabajador_id = $rt->id;
                    $h->fecha = $fecha;
                    $h->antes = $antes;
                    $h->despues = $lid === null ? null : $leyenda->get($lid)->abreviatura;
                    $h->empleado_id = $quien?->id;
                    $h->nombre = $quien?->nombre_completo;
                    $h->area = $area;
                    $h->save();
                }
                $n++;
            }
            if ($n && $yo->estado === 'revision') {
                $yo->modificado = true;
                $yo->version++;
                $yo->save();
            }
            $this->setRawAttributes($yo->getAttributes(), true);

            return $n;
        });
    }

    /**
     * «Llenar con el ciclo» (14X7, 5X2…): pone letras solo en las casillas
     * VACÍAS. Los días de trabajo del ciclo llevan la letra de guardia y los
     * libres la de día libre. Antes del inicio del ciclo no pone nada.
     *
     * $o = {leyenda_guardia_id, leyenda_libre_id, modo: 'propio' | 'elegido',
     *       rrhh_rooster_id?, inicio?, trabajadores?: [rooster_trabajador_id]}
     * - propio: el ciclo y el día de inicio que cada trabajador tiene en su ficha.
     * - elegido: un ciclo y un día de inicio para los trabajadores elegidos
     *   (todos si no se eligen); no cambia la ficha del trabajador.
     *
     * @return array{casillas: int, sin_ciclo: int}
     */
    public function llenarConCiclo($o, ?Empleado $quien): array
    {
        $this->exigirEditable();
        $o = is_array($o) ? $o : [];
        $leyenda = RrhhLeyendaRooster::where('empresa_id', $this->empresa_id)->where('activo', true)->get()->keyBy('id');
        $err = [];
        $guardia = $leyenda->get(is_int($o['leyenda_guardia_id'] ?? null) ? $o['leyenda_guardia_id'] : 0);
        $libre = $leyenda->get(is_int($o['leyenda_libre_id'] ?? null) ? $o['leyenda_libre_id'] : 0);
        if (! $guardia) {
            $err['leyenda_guardia_id'] = 'Elige la letra de los días de trabajo.';
        }
        if (! $libre) {
            $err['leyenda_libre_id'] = 'Elige la letra de los días libres.';
        }
        $modo = $o['modo'] ?? 'propio';
        if (! in_array($modo, ['propio', 'elegido'], true)) {
            $err['modo'] = 'Elige de dónde sale el ciclo.';
        }
        $ciclo = null;
        $inicio = null;
        if ($modo === 'elegido') {
            $ciclo = RrhhRooster::where('empresa_id', $this->empresa_id)->where('activo', true)->whereKey(is_int($o['rrhh_rooster_id'] ?? null) ? $o['rrhh_rooster_id'] : 0)->first();
            $inicio = self::leerFecha($o['inicio'] ?? null);
            if (! $ciclo) {
                $err['rrhh_rooster_id'] = 'Elige el ciclo (14X7, 5X2…).';
            }
            if (! $inicio) {
                $err['inicio'] = 'Elige el primer día de trabajo del ciclo.';
            }
        }
        $filas = RoosterTrabajador::where('rooster_id', $this->id)->with(['trabajador', 'dias'])->get();
        if (isset($o['trabajadores'])) {
            $ids = is_array($o['trabajadores']) ? array_filter($o['trabajadores'], 'is_int') : [];
            if (! $ids) {
                $err['trabajadores'] = 'Elige al menos un trabajador.';
            }
            $filas = $filas->whereIn('id', $ids)->values();
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }
        $ciclos = $modo === 'propio'
            ? RrhhRooster::where('empresa_id', $this->empresa_id)->whereIn('id', $filas->pluck('trabajador.rrhh_rooster_id')->filter()->unique())->get()->keyBy('id')
            : collect();
        $cambios = [];
        $sinCiclo = 0;
        foreach ($filas as $rt) {
            [$c, $ini] = $modo === 'elegido'
                ? [$ciclo, $inicio]
                : [$ciclos->get($rt->trabajador?->rrhh_rooster_id), $rt->trabajador?->rooster_inicio?->toDateString()];
            if (! $c || ! $ini) {
                $sinCiclo++;

                continue;
            }
            $ocupadas = $rt->dias->map(fn ($d) => $d->fecha->toDateString())->flip();
            foreach ($this->fechas() as $fecha) {
                if (isset($ocupadas[$fecha]) || $fecha < $ini) {
                    continue;
                }
                $cambios[] = ['rooster_trabajador_id' => $rt->id, 'fecha' => $fecha, 'leyenda_id' => $c->esLibre($ini, $fecha) ? $libre->id : $guardia->id];
            }
        }

        return ['casillas' => $cambios ? $this->cambiar($cambios, $quien) : 0, 'sin_ciclo' => $sinCiclo];
    }

    /** Solo un borrador se puede eliminar (por ejemplo, si las fechas quedaron mal). */
    private function eliminarYa(): void
    {
        if ($this->estado !== 'borrador') {
            abort(422, 'Solo se elimina un rooster en borrador: este ya fue enviado a las áreas.');
        }
        $this->delete();
    }

    // ── Enviar, aceptar, aprobar, cerrar ──
    // Cada paso bloquea la fila del rooster y la vuelve a leer: si dos
    // personas actúan a la vez (por ejemplo, RRHH cierra mientras un área
    // guarda un cambio), una espera a la otra y nadie se salta las reglas.

    public function eliminar(): void
    {
        $this->conBloqueo(fn () => $this->eliminarYa());
    }

    public function enviar(?Empleado $quien): void
    {
        $this->conBloqueo(fn () => $this->enviarYa($quien));
    }

    public function aceptar(Empleado $quien): void
    {
        $this->conBloqueo(fn () => $this->aceptarYa($quien));
    }

    public function aprobar(Empleado $quien): void
    {
        $this->conBloqueo(fn () => $this->aprobarYa($quien));
    }

    public function cerrar(?Empleado $quien): void
    {
        $this->conBloqueo(fn () => $this->cerrarYa($quien));
    }

    private function conBloqueo(\Closure $paso): void
    {
        DB::transaction(function () use ($paso) {
            $yo = self::whereKey($this->id)->lockForUpdate()->firstOrFail();
            $this->setRawAttributes($yo->getAttributes(), true);
            $paso();
        });
    }

    /** RRHH lo envía a las áreas del proyecto (borrador → revision). */
    private function enviarYa(?Empleado $quien): void
    {
        if ($this->estado !== 'borrador') {
            abort(422, $this->estado === 'cerrado' ? 'El rooster ya está cerrado.' : 'El rooster ya fue enviado a las áreas.');
        }
        if (! RoosterTrabajador::where('rooster_id', $this->id)->exists()) {
            throw ValidationException::withMessages(['rooster' => 'El rooster no tiene trabajadores: no hay nada que enviar.']);
        }
        $this->estado = 'revision';
        $this->enviado_nombre = $quien?->nombre_completo;
        $this->enviado_en = now();
        $this->save();
    }

    /**
     * Áreas del proyecto que deben aceptarlo: las que tienen empleados
     * activos en el proyecto o en sus adicionales, menos Recursos Humanos
     * (que es quien lo hace).
     *
     * @return Collection<int, Area>
     */
    public function areasQueAceptan(): Collection
    {
        $proyectos = $this->proyectosIds();

        return Area::where('empresa_id', $this->empresa_id)
            ->whereIn('id', Empleado::whereIn('proyecto_id', $proyectos)->where('activo', true)->select('area_id'))
            ->get()->reject(fn ($a) => in_array(Trabajador::MODULO, $a->modulos ?? [], true))
            ->sortBy('nombre')->values();
    }

    /** @return Collection<int, int> el proyecto y sus adicionales */
    public function proyectosIds(): Collection
    {
        return Proyecto::where('id', $this->proyecto_id)->orWhere('proyecto_padre_id', $this->proyecto_id)->pluck('id');
    }

    /** ¿Ese lugar (empleado activo) es de este proyecto o de un adicional suyo? */
    public function esDelProyecto(Empleado $e): bool
    {
        return $e->activo && $e->empresa_id === $this->empresa_id && $this->proyectosIds()->contains($e->proyecto_id);
    }

    /** El área de quien acepta lo acepta en la versión actual. */
    private function aceptarYa(Empleado $quien): void
    {
        $this->exigirRevision();
        if ($this->modificado) {
            abort(422, 'El rooster tiene cambios que el residente todavía no aprueba: espera su aprobación para aceptarlo.');
        }
        $area = $this->esDelProyecto($quien) ? $this->areasQueAceptan()->firstWhere('id', $quien->area_id) : null;
        if (! $area) {
            abort(403, 'Tu área no es de las que aceptan este rooster.');
        }
        $this->anotarAceptacion($area->id, $quien);
    }

    private function anotarAceptacion(int $areaId, Empleado $quien): void
    {
        $a = RoosterAceptacion::where('rooster_id', $this->id)->where('area_id', $areaId)->first() ?? new RoosterAceptacion;
        $a->rooster_id = $this->id;
        $a->area_id = $areaId;
        $a->version = $this->version;
        $a->empleado_id = $quien->id;
        $a->nombre = $quien->nombre_completo;
        $a->save();
    }

    /** El Residente aprueba los cambios (modificado → aprobado); su área queda aceptándolo. */
    private function aprobarYa(Empleado $quien): void
    {
        $this->exigirRevision();
        $area = $quien->area;
        if (! $this->esDelProyecto($quien) || ! $area || $area->tipo !== Area::TIPO_PROYECTO || $area->nombre !== AccesoTareo::AREA_RESIDENTE) {
            abort(403, 'Solo el residente de obra del proyecto aprueba el rooster.');
        }
        if (! $this->modificado) {
            abort(422, 'No hay cambios por aprobar: el rooster ya está aprobado.');
        }
        DB::transaction(function () use ($quien) {
            $this->modificado = false;
            $this->aprobado_por = $quien->id;
            $this->aprobado_nombre = $quien->nombre_completo;
            $this->aprobado_en = now();
            $this->save();
            if ($this->esDelProyecto($quien) && $this->areasQueAceptan()->contains('id', $quien->area_id)) {
                $this->anotarAceptacion($quien->area_id, $quien);
            }
        });
    }

    /** RRHH lo cierra (revision aprobado → cerrado). Las áreas que no aceptaron quedan anotadas. */
    private function cerrarYa(?Empleado $quien): void
    {
        $this->exigirRevision();
        if ($this->modificado) {
            abort(422, 'Hay cambios que el residente todavía no aprueba: no se puede cerrar.');
        }
        $this->estado = 'cerrado';
        $this->cerrado_por = $quien?->id;
        $this->cerrado_nombre = $quien?->nombre_completo;
        $this->cerrado_en = now();
        $this->save();
    }

    /** Cada área que debe aceptarlo: si lo aceptó en la versión actual, quién y cuándo. */
    public function aceptaciones(): array
    {
        $hechas = RoosterAceptacion::where('rooster_id', $this->id)->get()->keyBy('area_id');

        return $this->areasQueAceptan()->map(function ($area) use ($hechas) {
            $a = $hechas->get($area->id);
            $vale = $a && $a->version === $this->version;

            return [
                'area_id' => $area->id,
                'area' => $area->nombre,
                'aceptado' => $vale,
                'nombre' => $vale ? $a->nombre : null,
                'en' => $vale ? $a->updated_at?->toIso8601String() : null,
            ];
        })->all();
    }

    // ── Para mostrar ──

    /** Conteo de una fila: guardia y libres según la leyenda. */
    public static function contar(iterable $dias, Collection $leyenda): array
    {
        $r = ['guardia' => 0, 'libres' => 0];
        foreach ($dias as $d) {
            $cuenta = $leyenda->get($d->rrhh_leyenda_rooster_id)?->cuenta;
            if ($cuenta === 'guardia') {
                $r['guardia']++;
            } elseif ($cuenta === 'libre') {
                $r['libres']++;
            }
        }

        return $r;
    }

    /**
     * El rooster para mostrar. Con $soloTrabajadorId, solo esa fila (para el
     * trabajador).
     */
    public function resumen(?int $soloTrabajadorId = null): array
    {
        $leyenda = RrhhLeyendaRooster::where('empresa_id', $this->empresa_id)->orderBy('orden')->orderBy('id')->get()->keyBy('id');
        $filas = RoosterTrabajador::where('rooster_id', $this->id)
            ->when($soloTrabajadorId, fn ($q) => $q->where('trabajador_id', $soloTrabajadorId))
            ->orderBy('orden')->orderBy('codigo')->with(['dias' => fn ($q) => $q->orderBy('fecha')])->get();

        return [
            'id' => $this->id,
            'proyecto_id' => $this->proyecto_id,
            'regimen' => $this->regimen,
            'regimen_texto' => self::REGIMENES[$this->regimen],
            'desde' => $this->desdeTexto(),
            'hasta' => $this->hastaTexto(),
            'fechas' => $this->fechas(),
            'estado' => $this->estado,
            'estado_texto' => $this->estadoTexto(),
            'modificado' => $this->modificado,
            'aprobado' => $this->aprobado(),
            'editable' => $this->editable(),
            'version' => $this->version,
            'leyenda' => $leyenda->values()->map(fn ($l) => $l->paraLista())->all(),
            'creado' => $this->creado_nombre,
            'enviado' => $this->enviado_en ? ['nombre' => $this->enviado_nombre, 'en' => $this->enviado_en->toIso8601String()] : null,
            'aprobado_por' => $this->aprobado_en ? ['nombre' => $this->aprobado_nombre, 'en' => $this->aprobado_en->toIso8601String()] : null,
            'cerrado' => $this->cerrado_en ? ['nombre' => $this->cerrado_nombre, 'en' => $this->cerrado_en->toIso8601String()] : null,
            'trabajadores' => $filas->values()->map(fn ($rt, $i) => [
                'id' => $rt->id,
                'item' => $rt->orden ?: $i + 1,
                'trabajador_id' => $rt->trabajador_id,
                'codigo' => $rt->codigo,
                'nombre_completo' => $rt->nombre_completo,
                'dni' => $rt->dni,
                'cargo' => $rt->cargo,
                'tipo_trabajador' => $rt->tipo_trabajador,
                'tipo_texto' => Trabajador::TIPOS[$rt->tipo_trabajador] ?? null,
                'dias' => $rt->dias->mapWithKeys(fn ($d) => [$d->fecha->toDateString() => [
                    'leyenda_id' => $d->rrhh_leyenda_rooster_id,
                    'abreviatura' => $leyenda->get($d->rrhh_leyenda_rooster_id)?->abreviatura,
                    'actualizado' => $d->actualizado_nombre,
                    'area' => $d->actualizado_area,
                ]])->all(),
                'conteo' => self::contar($rt->dias, $leyenda),
            ])->all(),
        ];
    }

    /** Historial de cambios en revisión (los más nuevos primero). */
    public function historial(int $max = 200): array
    {
        $filas = RoosterTrabajador::where('rooster_id', $this->id)->get()->keyBy('id');

        return RoosterCambio::where('rooster_id', $this->id)->orderByDesc('created_at')->orderByDesc('id')->limit($max)->get()
            ->map(fn ($c) => [
                'trabajador' => trim(($filas->get($c->rooster_trabajador_id)?->codigo ?? '').' '.($filas->get($c->rooster_trabajador_id)?->nombre_completo ?? '')),
                'fecha' => $c->fecha->toDateString(),
                'antes' => $c->antes,
                'despues' => $c->despues,
                'nombre' => $c->nombre,
                'area' => $c->area,
                'en' => $c->created_at?->toIso8601String(),
            ])->all();
    }
}
