<?php

namespace App\Models\Concerns;

use App\Models\CuentaTrabajador;
use App\Models\Equipo;
use App\Models\EquipoAsignacion;
use App\Models\EquipoFlujo;
use App\Models\Proyecto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * Hoja que realiza el operador (o llena el controlador y él acepta) y aprueban
 * los de la opción A, B o C: el parte diario y la hoja de parada.
 *
 * El modelo define SITUACIONES, LLAVE (con qué nombre van sus errores), ESTE
 * («Este parte»), O (terminación: «o» o «a») y la relación aprobaciones().
 */
trait HojaAprobable
{
    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function equipo(): BelongsTo
    {
        return $this->belongsTo(Equipo::class);
    }

    public function asignacion(): BelongsTo
    {
        return $this->belongsTo(EquipoAsignacion::class, 'equipo_asignacion_id');
    }

    public function scopeDeCuenta(Builder $q, CuentaTrabajador $cuenta): Builder
    {
        return $q->where('empresa_id', $cuenta->empresa_id)->whereHas('asignacion', fn ($a) => $a->deCuenta($cuenta));
    }

    public function situacion(): string
    {
        return match (true) {
            $this->aprobado_en !== null => 'aprobado',
            $this->realizado_en !== null => 'por_aprobar',
            $this->digitado_en !== null => 'por_aceptar',
            $this->observado => 'observado',
            default => 'sin_terminar',
        };
    }

    /** Los que aprueban, en orden: los de su opción o, si nadie aprobó aún, los que valen hoy en el proyecto. */
    public function pasos(?array $delProyecto = null): array
    {
        return $this->opcion ? EquipoFlujo::OPCIONES[$this->opcion] : ($delProyecto ?? EquipoFlujo::pasos($this->proyecto));
    }

    /** A quién le toca aprobar ahora; null si a nadie (o si el gerente no lo configuró). */
    public function esperaA(?array $delProyecto = null): ?string
    {
        return $this->situacion() === 'por_aprobar' ? ($this->pasos($delProyecto)[$this->paso] ?? null) : null;
    }

    public function exigirVersion(mixed $version): void
    {
        if (! is_numeric($version) || (int) $version !== $this->version) {
            throw ValidationException::withMessages([self::LLAVE => 'Otra persona cambió '.mb_strtolower(self::ESTE).' mientras lo tenías abierto. Recarga la página.']);
        }
    }

    /** Lo realiza el operador, aunque lo haya llenado el controlador. */
    public function firmarOperador(): void
    {
        $this->realizado_en = now();
        $this->realizado_nombre = $this->operador;
        $this->realizado_cargo = ($this->tipo === 'liviano' ? 'CONDUCTOR' : 'OPERADOR').' DE '.$this->equipo_nombre;
    }

    /** Parte del resumen que es igual en las dos hojas. */
    private function resumenAprobacion(?array $pasos): array
    {
        $espera = $this->esperaA($pasos);

        return [
            'terminado' => $this->realizado_en !== null,
            'situacion' => $this->situacion(),
            'situacion_texto' => self::SITUACIONES[$this->situacion()],
            'espera_a' => $espera ? EquipoFlujo::APRUEBAN[$espera] : null,
        ];
    }

    /** Quién la realizó, la llenó, la aceptó, la aprobó o la devolvió. */
    private function hojaAprobacion(): array
    {
        return [
            'version' => $this->version,
            'realizado' => $this->realizado_en ? ['nombre' => $this->realizado_nombre, 'cargo' => $this->realizado_cargo, 'en' => $this->realizado_en->toIso8601String()] : null,
            'digitado' => $this->digitado_nombre ? ['nombre' => $this->digitado_nombre, 'en' => $this->digitado_en?->toIso8601String()] : null,
            'aceptado_nombre' => $this->aceptado_nombre,
            'corregible' => $this->paso === 0,
            'firmas' => $this->firmas(),
            // Las devoluciones, la última primero.
            'devoluciones' => $this->aprobaciones->where('decision', 'observado')->reverse()->values()
                ->map(fn ($x) => ['rol' => EquipoFlujo::APRUEBAN[$x->rol], 'nombre' => $x->nombre, 'motivo' => $x->motivo, 'en' => $x->created_at->toIso8601String()]),
        ];
    }

    /** Quiénes aprueban y quiénes ya lo hicieron. */
    private function firmas(): array
    {
        $hechas = $this->aprobaciones->where('decision', 'aprobado')->where('anulada', false)->keyBy('rol');

        return array_map(fn ($rol) => [
            'rol' => EquipoFlujo::APRUEBAN[$rol],
            'nombre' => $hechas->get($rol)?->nombre,
            'en' => $hechas->get($rol)?->created_at->toIso8601String(),
        ], $this->pasos());
    }
}
