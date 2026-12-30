<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** «2. Máster de equipos»: cada equipo que llegó al proyecto, con su código. */
class Equipo extends Model
{
    use PerteneceAEmpresa;

    /** El tipo decide qué pide el parte diario: pesado = horómetro, liviano = km. */
    public const TIPOS = ['pesado' => 'PESADO', 'liviano' => 'LIVIANO'];

    protected $fillable = [
        'equipo_dato_id', 'tipo', 'codigo', 'proveedor', 'proveedor_ruc', 'proveedor_correo', 'proveedor_celular',
        'propietario', 'propietario_ruc', 'fecha_llegada', 'activo',
    ];

    protected function casts(): array
    {
        return ['fecha_llegada' => 'date:Y-m-d', 'activo' => 'boolean', 'engrase_cada' => 'float'];
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function dato(): BelongsTo
    {
        return $this->belongsTo(EquipoDato::class, 'equipo_dato_id');
    }

    public function asignaciones(): HasMany
    {
        return $this->hasMany(EquipoAsignacion::class);
    }

    /** Las actividades de control que le asignó Control de proyecto. */
    public function actividadesControl(): BelongsToMany
    {
        return $this->belongsToMany(ControlActividad::class, 'equipo_control_actividades')->withPivot('horas')->withTimestamps();
    }

    /** Su cronograma de mantenimiento. */
    public function cronograma(): HasOne
    {
        return $this->hasOne(EquipoCronograma::class);
    }

    public function actas(): HasMany
    {
        return $this->hasMany(EquipoActa::class);
    }

    public function engrases(): HasMany
    {
        return $this->hasMany(EquipoEngrase::class);
    }

    /** La hoja de parada sin fin: si la tiene, el equipo está parado. */
    public function paradaAbierta(): HasOne
    {
        return $this->hasOne(EquipoParada::class)->whereNull('fin');
    }

    public function accesorios(): HasMany
    {
        return $this->hasMany(EquipoAccesorio::class)->orderBy('orden')->orderBy('id');
    }
}
