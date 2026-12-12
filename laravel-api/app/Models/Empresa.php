<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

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

    protected $hidden = ['logo_path'];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
        ];
    }

    /** Para mostrar provincia y departamento: Empresa::with('distrito.provincia.departamento'). */
    public function distrito(): BelongsTo
    {
        return $this->belongsTo(Distrito::class);
    }

    public function getLogoUrlAttribute(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null;
    }
}
