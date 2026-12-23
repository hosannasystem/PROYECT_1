<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Un folio (hoja) del kardex de EPP. El almacenero escribe el número, agrega
 * los EPP uno por uno y llena hasta 6 entregas por EPP. Se guarda completo:
 * lo que ya no viene en el envío se borra. Corregir o borrar algo guardado
 * queda en el historial (EppCambio).
 */
class EppFolio extends Model
{
    public const MAX_ENTREGAS = 6;

    public const MAX_ITEMS = 60;

    public const MAX_NUMERO = 999999;

    public const ZONA = 'America/Lima';

    protected $table = 'epp_folios';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['numero' => 'integer', 'version' => 'integer'];
    }

    public function kardex(): BelongsTo
    {
        return $this->belongsTo(EppKardex::class, 'epp_kardex_id');
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(EppItem::class)->orderBy('orden')->orderBy('id');
    }

    /**
     * Guarda un folio nuevo ($folioId null) o uno que ya existe.
     *
     * $datos = {numero, version (si ya existe), items: [{id?, descripcion,
     * entregas: [{numero 1-6, fecha, vale?}]}]}. La condición siempre es
     * FIRMADO. Una entrega sin fecha ni vale es una casilla vacía. Errores
     * con claves «numero», «items.N.descripcion», «items.N.entregas.M.fecha»
     * (M = número de la entrega).
     *
     * @param  array{dni: string, nombre_completo: string}  $persona
     */
    public static function guardar(array $persona, Proyecto $obra, ?int $folioId, array $datos, Empleado $quien): self
    {
        return DB::transaction(function () use ($persona, $obra, $folioId, $datos, $quien) {
            $k = EppKardex::paraGuardar($obra->empresa_id, $persona['dni'], $persona['nombre_completo']);
            $f = $folioId === null ? null : self::where('epp_kardex_id', $k->id)->findOrFail($folioId);
            $f?->exigirVersion($datos['version'] ?? null);
            $previos = $f ? $f->items()->with('entregas')->get()->keyBy('id') : collect();
            [$numero, $items] = self::limpiar($datos, $k, $f, $previos->keys()->all());

            if (! $f) {
                $f = new self;
                $f->epp_kardex_id = $k->id;
                $f->proyecto_id = $obra->id;
                $f->version = 1;
                $f->creado_por = $quien->id;
                $f->creado_nombre = $quien->nombre_completo;
            } else {
                $f->version++;
                if ($f->numero !== $numero) {
                    $k->anotar($numero, 'folio', null, null, (string) $f->numero, (string) $numero, $quien);
                }
            }
            $f->numero = $numero;
            $f->actualizado_nombre = $quien->nombre_completo;
            $f->save();

            foreach ($previos->except(array_filter(array_column($items, 'id'))) as $sobra) {
                $k->anotar($numero, 'item_borrado', $sobra->descripcion, null,
                    $sobra->entregas->map(fn (EppEntrega $e) => "{$e->numero}: {$e->texto()}")->implode('; ') ?: 'Sin entregas', null, $quien);
                $sobra->delete();
            }
            foreach ($items as $i => $it) {
                $item = $it['id'] ? $previos[$it['id']] : new EppItem;
                if ($item->exists && $item->descripcion !== $it['descripcion']) {
                    $k->anotar($numero, 'item', $it['descripcion'], null, $item->descripcion, $it['descripcion'], $quien);
                }
                $item->epp_folio_id = $f->id;
                $item->orden = $i + 1;
                $item->descripcion = $it['descripcion'];
                $item->save();
                self::guardarEntregas($k, $numero, $item, $it['entregas'], $obra, $quien);
            }

            return $f->load('items.entregas');
        });
    }

    /** @param  array<int, array{fecha: string, vale: ?string}>  $entregas  por número */
    private static function guardarEntregas(EppKardex $k, int $folio, EppItem $item, array $entregas, Proyecto $obra, Empleado $quien): void
    {
        $previas = $item->entregas()->get()->keyBy('numero');
        foreach ($previas as $n => $e) {
            if (! isset($entregas[$n])) {
                $k->anotar($folio, 'entrega_borrada', $item->descripcion, $n, $e->texto(), null, $quien);
                $e->delete();
            }
        }
        foreach ($entregas as $n => $d) {
            $e = $previas->get($n);
            if ($e && $e->fecha->toDateString() === $d['fecha'] && $e->vale === $d['vale']) {
                continue;
            }
            $antes = $e?->texto();
            if (! $e) {
                $e = new EppEntrega;
                $e->epp_item_id = $item->id;
                $e->numero = $n;
                $e->condicion = EppEntrega::CONDICION;
                $e->proyecto_id = $obra->id;
                $e->registrado_por = $quien->id;
                $e->registrado_nombre = $quien->nombre_completo;
            }
            $e->fecha = $d['fecha'];
            $e->vale = $d['vale'];
            $e->save();
            if ($antes !== null) {
                $k->anotar($folio, 'entrega', $item->descripcion, $n, $antes, $e->texto(), $quien);
            }
        }
    }

    /** Borra un folio abierto por error: solo si no tiene ninguna entrega. */
    public function borrar(Empleado $quien): void
    {
        DB::transaction(function () use ($quien) {
            $k = EppKardex::whereKey($this->epp_kardex_id)->lockForUpdate()->firstOrFail();
            if (EppEntrega::whereHas('item', fn ($q) => $q->where('epp_folio_id', $this->id))->exists()) {
                abort(422, "El folio {$this->numero} tiene entregas: no se puede borrar.");
            }
            $k->anotar($this->numero, 'folio_borrado', null, null, $this->items()->pluck('descripcion')->implode(', ') ?: 'Sin EPP', null, $quien);
            $this->delete();
        });
    }

    private function exigirVersion(mixed $version): void
    {
        abort_unless(is_numeric($version) && (int) $version === $this->version, 409, 'Este folio cambió mientras lo tenías abierto. Vuelve a abrirlo para ver lo último.');
    }

    /**
     * @param  array<int, int>  $idsPropios  ítems que ya tiene el folio
     * @return array{0: int, 1: array<int, array{id: ?int, descripcion: string, entregas: array<int, array{fecha: string, vale: ?string}>}>}
     */
    private static function limpiar(array $datos, EppKardex $k, ?self $f, array $idsPropios): array
    {
        $txt = fn ($v) => is_scalar($v) ? mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) $v))) : '';
        $hoy = CarbonImmutable::now(self::ZONA)->toDateString();
        $err = [];

        $n = $txt($datos['numero'] ?? '');
        $numero = preg_match('/^\d{1,6}$/', $n) ? (int) $n : 0;
        if ($n === '') {
            $err['numero'] = 'Escribe el número de folio.';
        } elseif ($numero < 1) {
            $err['numero'] = 'El número de folio va de 1 a '.self::MAX_NUMERO.', sin letras.';
        } elseif (self::where('epp_kardex_id', $k->id)->where('numero', $numero)->when($f, fn ($q) => $q->whereKeyNot($f->id))->exists()) {
            $err['numero'] = "Esta persona ya tiene el folio $numero.";
        }

        $lista = is_array($datos['items'] ?? null) ? array_values($datos['items']) : [];
        if (count($lista) > self::MAX_ITEMS) {
            throw ValidationException::withMessages(['items' => 'Un folio puede tener hasta '.self::MAX_ITEMS.' EPP.']);
        }
        $items = [];
        $nombres = [];
        $ids = [];
        foreach ($lista as $i => $it) {
            $it = is_array($it) ? $it : [];
            $fila = $i + 1;
            $id = empty($it['id']) ? null : (int) (is_scalar($it['id']) ? $it['id'] : 0);
            if ($id !== null && (! in_array($id, $idsPropios, true) || isset($ids[$id]))) {
                $err["items.$i.id"] = "Ítem $fila: ese EPP no es de este folio.";
            }
            $ids[$id ?? "n$i"] = true;
            $desc = $txt($it['descripcion'] ?? '');
            if ($desc === '') {
                $err["items.$i.descripcion"] = "Ítem $fila: escribe el EPP.";
            } elseif (mb_strlen($desc) > 100) {
                $err["items.$i.descripcion"] = "Ítem $fila: el nombre del EPP es muy largo (hasta 100).";
            } elseif (isset($nombres[$desc])) {
                $err["items.$i.descripcion"] = "Ítem $fila: «{$desc}» ya está en el ítem {$nombres[$desc]}.";
            }
            $nombres[$desc] ??= $fila;

            $entregas = [];
            $vistas = [];
            foreach (is_array($it['entregas'] ?? null) ? $it['entregas'] : [] as $e) {
                $e = is_array($e) ? $e : [];
                $num = is_numeric($e['numero'] ?? null) ? (int) $e['numero'] : 0;
                if ($num < 1 || $num > self::MAX_ENTREGAS || isset($vistas[$num])) {
                    $err["items.$i.entregas"] = "Ítem $fila: las entregas van de la 1 a la ".self::MAX_ENTREGAS.', sin repetir.';

                    continue;
                }
                $vistas[$num] = true;
                $fecha = $txt($e['fecha'] ?? '');
                $vale = $txt($e['vale'] ?? '');
                if ($fecha === '' && $vale === '') {
                    continue;
                }
                $c = "items.$i.entregas.$num";
                if ($fecha === '') {
                    $err["$c.fecha"] = "Ítem $fila, entrega $num: pon la fecha.";
                } elseif (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || (int) $m[1] < 2000) {
                    $err["$c.fecha"] = "Ítem $fila, entrega $num: la fecha no es válida.";
                } elseif ($fecha > $hoy) {
                    $err["$c.fecha"] = "Ítem $fila, entrega $num: la fecha todavía no llega.";
                }
                if (mb_strlen($vale) > 20) {
                    $err["$c.vale"] = "Ítem $fila, entrega $num: el N.º de vale es muy largo (hasta 20).";
                }
                $entregas[$num] = ['fecha' => $fecha, 'vale' => $vale === '' ? null : $vale];
            }
            $items[] = ['id' => $id, 'descripcion' => $desc, 'entregas' => $entregas];
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        return [$numero, $items];
    }
}
