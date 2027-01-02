<?php

namespace App\Services;

use App\Models\CuentaEmpleado;
use App\Models\PrecioAlimentacion;
use App\Models\Proveedor;
use App\Models\Proyecto;
use App\Models\RubroProveedor;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Precio del desayuno, el almuerzo y la cena de cada proveedor en cada obra.
 * Lo registra el administrador corporativo (o el gerente). Cada precio vale
 * desde su día hasta que empiece otro. Un adicional sin precios propios usa
 * los de su obra principal. Cambiar un precio no toca lo ya enviado: la
 * valorización guarda los suyos.
 */
class PreciosAlimentacion
{
    public static function registra(User|CuentaEmpleado $u): bool
    {
        return $u instanceof User ? $u->esGerente() : AprobacionPrecios::administradoresCorporativos($u->empresa_id)->where('cuenta_empleado_id', $u->id)->exists();
    }

    public static function lista(User|CuentaEmpleado $u): array
    {
        $e = $u->empresa_id;

        return ['registra' => $registra = self::registra($u), 'precios' => PrecioAlimentacion::where('empresa_id', $e)->with(['proyecto:id,codigo,nombre', 'proveedor:id,ruc,razon_social'])->get()
            ->sortBy([fn ($a, $b) => $a->proyecto->codigo <=> $b->proyecto->codigo, fn ($a, $b) => $a->proveedor->razon_social <=> $b->proveedor->razon_social, fn ($a, $b) => $b->desde <=> $a->desde])
            ->map(fn (PrecioAlimentacion $p) => ['id' => $p->id, 'proyecto_id' => $p->proyecto_id, 'proyecto' => $p->proyecto->codigo, 'proyecto_nombre' => $p->proyecto->nombre, 'proveedor_id' => $p->proveedor_id, 'proveedor' => $p->proveedor->razon_social, 'ruc' => $p->proveedor->ruc,
                'desde' => $p->desde->toDateString(), 'desayuno' => $p->desayuno, 'almuerzo' => $p->almuerzo, 'cena' => $p->cena, 'incluye_igv' => $p->incluye_igv, 'igv_pct' => $p->igv_pct, 'actualizado' => $p->actualizado_nombre])->values(),
            'proyectos' => $registra ? Proyecto::where('empresa_id', $e)->orderBy('codigo')->get(['id', 'codigo', 'nombre']) : [],
            'proveedores' => $registra ? Proveedor::where('empresa_id', $e)->where('estado', 'aprobado')->deRubro(RubroProveedor::ALIMENTACION)->orderBy('razon_social')->get()->map(fn ($p) => $p->only(['id', 'ruc', 'razon_social'])) : []];
    }

    /** El mismo día de la misma obra y proveedor se reemplaza. @param array $d ya validado */
    public static function guardar(User|CuentaEmpleado $u, ?int $id, array $d): void
    {
        abort_unless(self::registra($u), 403, 'Los precios los registra el administrador corporativo.');
        $p = $id === null ? new PrecioAlimentacion : PrecioAlimentacion::where('empresa_id', $u->empresa_id)->findOrFail($id);
        if ($id === null) {
            Proyecto::where('empresa_id', $u->empresa_id)->whereKey($d['proyecto_id'])->exists() || self::error('proyecto_id', 'Elige la obra.');
            Proveedor::where('empresa_id', $u->empresa_id)->where('estado', 'aprobado')->deRubro(RubroProveedor::ALIMENTACION)->whereKey($d['proveedor_id'])->exists() || self::error('proveedor_id', 'Elige un proveedor de alimentación aprobado.');
            $p->forceFill(['empresa_id' => $u->empresa_id, 'proyecto_id' => $d['proyecto_id'], 'proveedor_id' => $d['proveedor_id']]);
        }
        if ($d['desayuno'] === null && $d['almuerzo'] === null && $d['cena'] === null) {
            self::error('desayuno', 'Escribe al menos un precio.');
        }
        if (PrecioAlimentacion::where('proyecto_id', $p->proyecto_id)->where('proveedor_id', $p->proveedor_id)->where('desde', $d['desde'])->when($p->exists, fn ($q) => $q->whereKeyNot($p->id))->exists()) {
            self::error('desde', 'Ya hay precios de ese proveedor desde ese día. Modifica esos.');
        }
        $p->forceFill(['desde' => $d['desde'], 'desayuno' => $d['desayuno'], 'almuerzo' => $d['almuerzo'], 'cena' => $d['cena'], 'incluye_igv' => $d['incluye_igv'], 'igv_pct' => $d['igv_pct'], 'actualizado_nombre' => mb_strtoupper(ValorizacionesAlimentacion::nombre($u))])->save();
    }

    public static function quitar(User|CuentaEmpleado $u, int $id): void
    {
        abort_unless(self::registra($u), 403, 'Los precios los registra el administrador corporativo.');
        PrecioAlimentacion::where('empresa_id', $u->empresa_id)->findOrFail($id)->delete();
    }

    /** Los precios que usa esa obra con ese proveedor, del más nuevo al más antiguo. */
    public static function de(Proyecto $p, int $proveedorId): Collection
    {
        foreach (array_filter([$p->id, $p->proyecto_padre_id]) as $obra) {
            if (($hay = PrecioAlimentacion::where('proyecto_id', $obra)->where('proveedor_id', $proveedorId)->orderByDesc('desde')->get())->isNotEmpty()) {
                return $hay;
            }
        }

        return collect();
    }

    private static function error(string $campo, string $texto): never
    {
        throw ValidationException::withMessages([$campo => [$texto]]);
    }
}
