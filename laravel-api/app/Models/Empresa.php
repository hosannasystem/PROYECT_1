<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Empresa del sistema multi-empresa. Solo la administra el Super Admin.
 * No se elimina: se desactiva con `activo`.
 */
class Empresa extends Model
{
    protected $fillable = [
        'razon_social',
        'ruc',
        'direccion',
        'distrito_id',
        'correo',
        'telefono',
        'logo_path',
        'activo',
    ];

    protected $appends = ['logo_url'];

    /** La contraseña del correo de envío nunca sale en las respuestas. */
    protected $hidden = ['logo_path', 'correo_envio_clave'];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'correo_envio_clave' => 'encrypted',
            'correo_envio_probado_en' => 'datetime',
        ];
    }

    /** Quién aprueba los precios de proveedores (lo elige el gerente; no es parte del formulario de empresa). */
    public function modoAprobacionPrecios(): string
    {
        return $this->aprobacion_precios ?? CotizacionPrecioEnvio::MODO_GERENTE;
    }

    /** Quién aprueba las órdenes de compra y servicio (lo elige el gerente). */
    public function modoAprobacionOrdenes(): string
    {
        return $this->aprobacion_ordenes ?? Orden::MODO_GERENTE;
    }

    /**
     * ¿El gerente ya configuró el correo desde el que el sistema envía los
     * requerimientos a los proveedores? (correo_envio, correo_envio_nombre y
     * correo_envio_clave no son fillable: los guarda solo esa pantalla).
     */
    public function tieneCorreoEnvio(): bool
    {
        return filled($this->correo_envio) && filled($this->getRawOriginal('correo_envio_clave'));
    }

    /** Para mostrar provincia y departamento: Empresa::with('distrito.provincia.departamento'). */
    public function distrito(): BelongsTo
    {
        return $this->belongsTo(Distrito::class);
    }

    public function usuarios(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function gerente(): HasOne
    {
        return $this->hasOne(User::class)->role(User::ROL_GERENTE);
    }

    /**
     * Única forma de crear un gerente: queda atado a esta empresa, con el
     * rol gerente y una contraseña temporal que debe cambiar al entrar.
     * Devuelve [usuario, contraseña temporal en texto plano] — la
     * contraseña solo se puede mostrar en ese momento, después queda cifrada.
     *
     * Regla: una empresa tiene UN solo gerente. La fila de la empresa se
     * bloquea mientras se crea, para que dos pedidos simultáneos no
     * terminen creando dos gerentes.
     *
     * @return array{0: User, 1: string}
     */
    public function crearGerente(string $nombre, string $correo): array
    {
        return DB::transaction(function () use ($nombre, $correo) {
            static::whereKey($this->getKey())->lockForUpdate()->first();

            if ($this->gerente()->exists()) {
                throw new DomainException("La empresa {$this->razon_social} ya tiene un gerente.");
            }

            $passwordTemporal = Str::password(10, symbols: false);

            $gerente = new User([
                'name' => $nombre,
                'email' => $correo,
                'password' => $passwordTemporal,
                'activo' => true,
            ]);
            $gerente->empresa_id = $this->getKey();
            $gerente->debe_cambiar_password = true;
            $gerente->save();
            $gerente->assignRole(User::ROL_GERENTE);

            return [$gerente, $passwordTemporal];
        });
    }

    /**
     * Le da al gerente una nueva contraseña temporal (p. ej. si olvidó la
     * suya o no se guardó la primera). Debe cambiarla al entrar, y se
     * cierran las sesiones que tuviera abiertas.
     * Devuelve [gerente, contraseña temporal en texto plano] — solo se
     * puede mostrar en ese momento.
     *
     * @return array{0: User, 1: string}
     */
    public function restablecerPasswordGerente(): array
    {
        $gerente = $this->gerente()->first();

        if (! $gerente) {
            throw new DomainException("La empresa {$this->razon_social} no tiene gerente.");
        }

        $passwordTemporal = Str::password(10, symbols: false);

        DB::transaction(function () use ($gerente, $passwordTemporal) {
            $gerente->password = $passwordTemporal;
            $gerente->debe_cambiar_password = true;
            $gerente->save();
            $gerente->tokens()->delete();
        });

        return [$gerente, $passwordTemporal];
    }

    public function getLogoUrlAttribute(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null;
    }
}
