<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un requerimiento enviado a un proveedor (uno por requerimiento y
 * proveedor). Sus productos están en las asignaciones; el aviso por correo
 * y por WhatsApp se registra aquí.
 */
class RequerimientoEnvio extends Model
{
    protected $table = 'requerimiento_envios';

    /** Todo lo llena el sistema. */
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'requerimiento_id' => 'integer',
            'proveedor_id' => 'integer',
            'empleado_id' => 'integer',
            'enviado_en' => 'datetime',
            'reenviado_en' => 'datetime',
            'correo_enviado_en' => 'datetime',
            'whatsapp_en' => 'datetime',
        ];
    }

    public function requerimiento(): BelongsTo
    {
        return $this->belongsTo(Requerimiento::class);
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    public function logistico(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'empleado_id');
    }

    /** Envíos a almacén sin orden de lo que atendió este proveedor. */
    public function enviosAlmacen(): HasMany
    {
        return $this->hasMany(EnvioAlmacen::class)->orderBy('id');
    }

    /** Todas, también las retiradas (historial). */
    public function asignaciones(): HasMany
    {
        return $this->hasMany(RequerimientoItemAsignacion::class);
    }

    /** Los productos que hoy le tocan a este proveedor. */
    public function asignacionesVigentes(): HasMany
    {
        return $this->asignaciones()->where('estado', '<>', RequerimientoItemAsignacion::RETIRADO);
    }
}
