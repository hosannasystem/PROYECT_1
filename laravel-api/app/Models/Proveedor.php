<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Proveedor de una empresa (actor «proveedor», guard `sanctum_proveedor`):
 * sus datos generales y, a la vez, su cuenta para entrar (RUC + clave).
 *
 * Una cuenta por empresa: si el mismo RUC trabaja con dos empresas, son
 * dos registros, cada uno con su clave, y cada empresa ve solo lo suyo.
 * Se registra solo, con el link del logístico; nace «pendiente» y el
 * logístico lo aprueba. No se borra: se pasa a «inactivo».
 * Si ya aprobado cambia sus cuentas bancarias, vuelve a «pendiente» (por
 * seguridad: la cuenta donde se le paga) hasta que Logística lo apruebe.
 */
class Proveedor extends Authenticatable
{
    use HasApiTokens, PerteneceAEmpresa;

    /** Es una persona (su RUC no empieza con 20): su comprobante puede llevar un informe del servicio. */
    public function esPersona(): bool
    {
        return ! str_starts_with((string) $this->ruc, '20');
    }

    protected $table = 'proveedores';

    public const ESTADO_PENDIENTE = 'pendiente';

    public const ESTADO_APROBADO = 'aprobado';

    public const ESTADO_INACTIVO = 'inactivo';

    public const ESTADOS = [
        self::ESTADO_PENDIENTE => 'Pendiente de aprobación',
        self::ESTADO_APROBADO => 'Aprobado',
        self::ESTADO_INACTIVO => 'Inactivo',
    ];

    /** Lo que el proveedor llena (empresa, link, estado y clave los fija el sistema). */
    public const CAMPOS_DATOS = [
        'ruc', 'razon_social', 'direccion', 'distrito', 'provincia', 'departamento',
        'celular', 'correo', 'fecha_inicio_actividad',
        'actividad_1', 'ciiu_1', 'actividad_2', 'ciiu_2', 'actividad_3', 'ciiu_3', 'comentario',
    ];

    protected $fillable = self::CAMPOS_DATOS;

    protected $attributes = ['estado' => self::ESTADO_PENDIENTE];

    protected $hidden = ['password', 'remember_token'];

    protected $appends = ['codigo_texto'];

    /** A qué se dedica: uno o varios. Los pone Logística. */
    public function rubros(): BelongsToMany
    {
        return $this->belongsToMany(RubroProveedor::class, 'proveedor_rubro', 'proveedor_id', 'rubro_id')->orderBy('nombre');
    }

    /** Solo los de ese rubro (RubroProveedor::HOSPEDAJE o ALIMENTACION). */
    public function scopeDeRubro(Builder $q, string $clave): void
    {
        $q->whereHas('rubros', fn ($r) => $r->where('clave', $clave));
    }

    /** Si un proveedor nuevo no trae código, toma el siguiente de su empresa (PRO001, PRO002...). */
    protected static function booted(): void
    {
        static::creating(function (Proveedor $proveedor) {
            if ($proveedor->codigo === null) {
                $proveedor->codigo = static::siguienteCodigo($proveedor->empresa_id);
            }
        });
    }

    /** Dentro de una transacción bloquea la empresa, para que dos registros a la vez no tomen el mismo código. */
    public static function siguienteCodigo(int $empresaId): int
    {
        Empresa::whereKey($empresaId)->lockForUpdate()->first();

        return ((int) static::where('empresa_id', $empresaId)->max('codigo')) + 1;
    }

    /** «PRO001» (3 cifras como mínimo). */
    public static function formatoCodigo(int $codigo): string
    {
        return 'PRO'.str_pad((string) $codigo, 3, '0', STR_PAD_LEFT);
    }

    public function getCodigoTextoAttribute(): ?string
    {
        return $this->codigo === null ? null : self::formatoCodigo($this->codigo);
    }

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'codigo' => 'integer',
            'fecha_inicio_actividad' => 'date:Y-m-d',
            'aprobado_en' => 'datetime',
            'cuentas_cambiadas_en' => 'datetime',
        ];
    }

    /**
     * ¿El RUC es válido? 11 dígitos, empieza en 10, 15, 16, 17 o 20, y el
     * último dígito cuadra con la fórmula de SUNAT (atrapa errores de tipeo).
     */
    public static function rucValido(?string $ruc): bool
    {
        if (! is_string($ruc) || ! preg_match('/^(10|15|16|17|20)\d{9}$/', $ruc)) {
            return false;
        }
        $pesos = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];
        $suma = 0;
        foreach ($pesos as $i => $peso) {
            $suma += (int) $ruc[$i] * $peso;
        }
        $digito = (11 - $suma % 11) % 10;

        return $digito === (int) $ruc[10];
    }

    public function enlace(): BelongsTo
    {
        return $this->belongsTo(EnlaceProveedor::class, 'enlace_proveedor_id');
    }

    public function cuentasBancarias(): HasMany
    {
        return $this->hasMany(CuentaBancariaProveedor::class)->orderBy('id');
    }

    /** Requerimientos que Logística le envió para atender. */
    public function requerimientoEnvios(): HasMany
    {
        return $this->hasMany(RequerimientoEnvio::class);
    }

    public function estaAprobado(): bool
    {
        return $this->estado === self::ESTADO_APROBADO;
    }

    /**
     * Por qué no puede entrar (o null si puede). Mientras está pendiente sí
     * entra, para ver y corregir sus datos; inactivo o empresa desactivada, no.
     */
    public function motivoBloqueo(): ?string
    {
        if (! $this->empresa?->activo) {
            return 'Esta empresa no está activa en el sistema.';
        }
        if ($this->estado === self::ESTADO_INACTIVO) {
            return 'Tu acceso como proveedor no está activo. Comunícate con el área de Logística de la empresa.';
        }

        return null;
    }
}
