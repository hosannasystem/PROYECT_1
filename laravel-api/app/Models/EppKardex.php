<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Kardex de EPP de una persona: UNO por empresa y DNI, sea trabajador de
 * obra o staff, aunque cambie de obra o de lista. Se crea al guardar su
 * primer folio. Quién lo llena y quién lo ve: AccesoKardexEpp.
 */
class EppKardex extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'epp_kardex';

    protected $fillable = [];

    public function folios(): HasMany
    {
        return $this->hasMany(EppFolio::class)->orderBy('numero');
    }

    public function cambios(): HasMany
    {
        return $this->hasMany(EppCambio::class)->orderByDesc('id');
    }

    public static function de(int $empresaId, string $dni): ?self
    {
        return self::where('empresa_id', $empresaId)->where('dni', $dni)->first();
    }

    /** El kardex de esa persona, creado si no existe y bloqueado. Dentro de una transacción. */
    public static function paraGuardar(int $empresaId, string $dni, string $nombre): self
    {
        self::query()->insertOrIgnore(['empresa_id' => $empresaId, 'dni' => $dni, 'nombre_completo' => $nombre, 'created_at' => now(), 'updated_at' => now()]);
        $k = self::where('empresa_id', $empresaId)->where('dni', $dni)->lockForUpdate()->firstOrFail();
        if ($k->nombre_completo !== $nombre) {
            $k->nombre_completo = $nombre;
            $k->save();
        }

        return $k;
    }

    public function anotar(int $folio, string $accion, ?string $descripcion, ?int $entrega, ?string $antes, ?string $despues, ?Empleado $quien): void
    {
        (new EppCambio)->forceFill([
            'epp_kardex_id' => $this->id, 'folio' => $folio, 'accion' => $accion, 'descripcion' => $descripcion, 'entrega' => $entrega,
            'antes' => $antes, 'despues' => $despues, 'empleado_id' => $quien?->id, 'nombre' => $quien?->nombre_completo,
        ])->save();
    }

    /**
     * Corrigieron el DNI de un trabajador o empleado: su kardex lo sigue, si
     * ya nadie más de la empresa usa el DNI anterior. Si el DNI nuevo ya
     * tenía kardex, se juntan (un folio con número repetido pasa al
     * siguiente número libre y queda anotado).
     */
    public static function alCambiarDni(int $empresaId, ?string $antes, ?string $ahora): void
    {
        if (! $antes || ! $ahora || $antes === $ahora) {
            return;
        }
        DB::transaction(function () use ($empresaId, $antes, $ahora) {
            $viejo = self::where('empresa_id', $empresaId)->where('dni', $antes)->lockForUpdate()->first();
            if (! $viejo || Trabajador::where('empresa_id', $empresaId)->where('dni', $antes)->exists()
                || Empleado::where('empresa_id', $empresaId)->where('dni', $antes)->exists()) {
                return;
            }
            $nuevo = self::where('empresa_id', $empresaId)->where('dni', $ahora)->lockForUpdate()->first();
            if (! $nuevo) {
                $viejo->dni = $ahora;
                $viejo->save();

                return;
            }
            $usados = $nuevo->folios()->pluck('numero')->all();
            foreach ($viejo->folios()->get() as $f) {
                $n = $f->numero;
                if (in_array($n, $usados, true)) {
                    $f->numero = max([...$usados, ...$viejo->folios()->pluck('numero')->all()]) + 1;
                    $nuevo->anotar($f->numero, 'folio', null, null, (string) $n, "{$f->numero} (se juntaron dos kardex al corregir el DNI)", null);
                }
                $usados[] = $f->numero;
                $f->epp_kardex_id = $nuevo->id;
                $f->save();
            }
            EppCambio::where('epp_kardex_id', $viejo->id)->update(['epp_kardex_id' => $nuevo->id]);
            $viejo->delete();
        });
    }
}
