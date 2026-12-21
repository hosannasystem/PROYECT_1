<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Flujo de los vales de un proyecto o adicional, por tipo (salida /
 * entrada). Lo configura el administrador corporativo:
 * - sin autorización (area_id null, o sin fila): el área solicita y el
 *   almacenero despacha;
 * - con autorización: antes del almacenero, lo autoriza un empleado activo
 *   del área elegida (por ejemplo «Residente de obra») de ese proyecto (o
 *   del proyecto principal, si es un adicional); si el área es corporativa,
 *   cualquier empleado activo de esa área.
 */
class ValeFlujo extends Model
{
    use PerteneceAEmpresa;

    public const SALIDA = 'salida';

    public const ENTRADA = 'entrada';

    public const TIPOS = [
        self::SALIDA => 'Vale de salida',
        self::ENTRADA => 'Vale de entrada',
    ];

    protected $table = 'vale_flujos';

    /** Todo lo fija configurar(). */
    protected $fillable = [];

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /**
     * Áreas que pueden autorizar: las activas de la empresa, menos «Gerente
     * general» (el gerente entra por otra puerta y no atiende vales).
     */
    public static function areasQueAutorizan(int $empresaId): Builder
    {
        return Area::where('empresa_id', $empresaId)->where('activo', true)->where('nombre', '<>', Area::GERENTE_GENERAL);
    }

    /**
     * Guarda el flujo: areaId null = sin autorización.
     */
    public static function configurar(Empleado $quien, Proyecto $proyecto, string $tipo, ?int $areaId): self
    {
        if ($quien->empresa_id !== $proyecto->empresa_id) {
            throw ValidationException::withMessages(['proyecto' => 'Ese proyecto no es de tu empresa.']);
        }
        if (! isset(self::TIPOS[$tipo])) {
            throw ValidationException::withMessages(['tipo' => 'Tipo de vale no válido.']);
        }
        if ($areaId !== null && ! self::areasQueAutorizan($proyecto->empresa_id)->whereKey($areaId)->exists()) {
            throw ValidationException::withMessages(['area_id' => 'Esa área no existe o está inactiva.']);
        }
        $flujo = self::where('proyecto_id', $proyecto->id)->where('tipo', $tipo)->first() ?? new self;
        $flujo->empresa_id = $proyecto->empresa_id;
        $flujo->proyecto_id = $proyecto->id;
        $flujo->tipo = $tipo;
        $flujo->area_id = $areaId;
        $flujo->actualizado_por = $quien->id;
        $flujo->actualizado_nombre = $quien->nombre_completo;
        $flujo->save();

        return $flujo;
    }

    /** El área que autoriza ese tipo de vale en ese proyecto, o null si no necesita autorización. */
    public static function areaQueAutoriza(Proyecto $proyecto, string $tipo): ?Area
    {
        $areaId = self::where('proyecto_id', $proyecto->id)->where('tipo', $tipo)->value('area_id');

        return $areaId ? Area::find($areaId) : null;
    }

    /**
     * Quiénes pueden autorizar ese tipo de vale en ese proyecto (vacío si
     * no necesita autorización o si nadie ocupa esa área).
     *
     * @return Collection<int, Empleado>
     */
    public static function autorizadores(Proyecto $proyecto, string $tipo): Collection
    {
        $area = self::areaQueAutoriza($proyecto, $tipo);

        return $area ? self::empleadosDelArea($area, $proyecto)->get() : collect();
    }

    /** Empleados activos de esa área para ese proyecto (o corporativos, si el área lo es). */
    public static function empleadosDelArea(Area $area, Proyecto $proyecto): Builder
    {
        $q = Empleado::where('empresa_id', $proyecto->empresa_id)->where('activo', true)->where('area_id', $area->id);

        return $area->tipo === Area::TIPO_CORPORATIVO
            ? $q->whereNull('proyecto_id')
            : $q->whereIn('proyecto_id', array_filter([$proyecto->id, $proyecto->proyecto_padre_id]));
    }
}
