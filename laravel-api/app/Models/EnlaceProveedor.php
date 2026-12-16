<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Link que crea el logístico para que un proveedor se registre (llena sus
 * datos y crea su clave). Un mismo link sirve para varios proveedores. No
 * vence: el logístico lo desactiva o lo elimina cuando quiere (los
 * proveedores que ya se registraron con él se quedan).
 */
class EnlaceProveedor extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'enlaces_proveedor';

    /** empresa_id, token y quién lo creó los fija el sistema. */
    protected $fillable = ['nombre', 'activo'];

    protected $attributes = ['activo' => true];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    /** Crea un link nuevo con un token al azar, difícil de adivinar. */
    public static function crear(int $empresaId, ?string $nombre, ?int $cuentaEmpleadoId): static
    {
        $enlace = new static(['nombre' => $nombre]);
        $enlace->empresa_id = $empresaId;
        $enlace->cuenta_empleado_id = $cuentaEmpleadoId;
        $enlace->token = Str::random(48);
        $enlace->save();

        return $enlace;
    }

    /** El link activo con ese token (de una empresa activa), o null. */
    public static function usable(string $token): ?static
    {
        return static::where('token', $token)
            ->where('activo', true)
            ->whereHas('empresa', fn ($q) => $q->where('activo', true))
            ->first();
    }

    public function creadoPor(): BelongsTo
    {
        return $this->belongsTo(CuentaEmpleado::class, 'cuenta_empleado_id');
    }

    public function proveedores(): HasMany
    {
        return $this->hasMany(Proveedor::class);
    }
}
