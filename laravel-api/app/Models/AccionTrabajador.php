<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use App\Services\AccesoAcciones;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Acción de una persona de la obra (trabajador o staff) registrada por un
 * área: fecha, indicador, puntaje (el tipo sale del puntaje), observación y
 * documento de referencia.
 *
 * Mientras no está conciliada, su área la corrige o la borra (queda anotado
 * quién). Al CONCILIARLA (acción tomada, respuesta del trabajador y
 * comentario) queda cerrada: ya nadie la cambia. Quién puede: AccesoAcciones.
 */
class AccionTrabajador extends Model
{
    use PerteneceAEmpresa, SoftDeletes;

    public const ZONA = 'America/Lima';

    public const MAX_TEXTO = 1000;

    public const MAX_DOCUMENTO = 200;

    protected $table = 'acciones_trabajador';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['fecha' => 'date:Y-m-d', 'puntaje' => 'integer', 'version' => 'integer', 'conciliado_en' => 'datetime'];
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function indicador(): BelongsTo
    {
        return $this->belongsTo(RrhhIndicador::class, 'rrhh_indicador_id');
    }

    public function cambios(): HasMany
    {
        return $this->hasMany(AccionTrabajadorCambio::class)->orderByDesc('id');
    }

    public function tipo(): string
    {
        return RrhhIndicador::tipoDe($this->puntaje);
    }

    public function conciliada(): bool
    {
        return $this->conciliado_en !== null;
    }

    /**
     * Registra una acción. $areaId = desde cuál de sus áreas (null = el
     * gerente, o la única que tiene). La persona se elige por DNI.
     *
     * @param  array<string, mixed>  $datos  {dni, fecha, rrhh_indicador_id, puntaje, observacion, documento?}
     */
    public static function registrar(CuentaEmpleado|User $actor, Proyecto $obra, ?int $areaId, array $datos): self
    {
        $lugar = AccesoAcciones::lugar($actor, $obra, $areaId);
        abort_unless($lugar, 403, 'No puedes registrar acciones en esa obra.');
        $persona = AccesoAcciones::personas($actor, $obra, $lugar['area_id'])->get(is_scalar($datos['dni'] ?? null) ? trim((string) $datos['dni']) : '');
        $limpio = self::limpiar($datos, $obra->empresa_id, null, $persona ? [] : ['dni' => 'Elige a la persona de la lista.']);

        $a = new self;
        $a->forceFill([
            'empresa_id' => $obra->empresa_id, 'proyecto_id' => $obra->id, 'area_id' => $lugar['area_id'],
            'dni' => $persona['dni'], 'nombre_completo' => $persona['nombre_completo'], 'cargo' => $persona['cargo'], 'regimen' => $persona['regimen'],
            'registrado_nombre' => $lugar['nombre'], 'registrado_area' => $lugar['area'], 'version' => 1,
        ] + $limpio)->save();

        return $a;
    }

    /** Corrige los datos (no la persona: si se equivocó, se borra y se registra otra). */
    public function corregir(CuentaEmpleado|User $actor, array $datos): self
    {
        return $this->conBloqueo($actor, $datos['version'] ?? null, function (self $a, string $quien) use ($datos) {
            $limpio = self::limpiar($datos, $a->empresa_id, $a);
            $antes = $a->textos();
            $a->forceFill($limpio);
            $a->unsetRelation('indicador');
            foreach ($a->textos() as $campo => $texto) {
                if ($texto !== $antes[$campo]) {
                    $a->anotar($campo, $antes[$campo], $texto, $quien);
                }
            }
            if ($a->isDirty()) {
                $a->version++;
                $a->save();
            }
        });
    }

    /** @param  array<string, mixed>  $datos  {accion_tomada, respuesta, comentario?, version} */
    public function conciliar(CuentaEmpleado|User $actor, array $datos): self
    {
        return $this->conBloqueo($actor, $datos['version'] ?? null, function (self $a, string $quien) use ($datos) {
            $err = [];
            $accion = self::texto($datos, 'accion_tomada', 'La acción tomada', self::MAX_TEXTO, $err, 'Escribe la acción tomada.');
            $respuesta = self::texto($datos, 'respuesta', 'La respuesta', self::MAX_TEXTO, $err, 'Escribe la respuesta del trabajador.');
            $comentario = self::texto($datos, 'comentario', 'El comentario', self::MAX_TEXTO, $err);
            if ($err) {
                throw ValidationException::withMessages($err);
            }
            $a->forceFill(['accion_tomada' => $accion, 'respuesta' => $respuesta, 'comentario' => $comentario, 'conciliado_en' => now(), 'conciliado_nombre' => $quien]);
            $a->version++;
            $a->save();
        });
    }

    public function borrar(CuentaEmpleado|User $actor, mixed $version): void
    {
        $this->conBloqueo($actor, $version, function (self $a, string $quien) {
            $a->anotar('borrada', null, null, $quien);
            $a->borrado_nombre = $quien;
            $a->save();
            $a->delete();
        });
    }

    /** Relee la fila bloqueada y revisa que sea de su área, que siga abierta y que nadie la haya cambiado. */
    private function conBloqueo(CuentaEmpleado|User $actor, mixed $version, callable $hacer): self
    {
        return DB::transaction(function () use ($actor, $version, $hacer) {
            $a = self::whereKey($this->id)->lockForUpdate()->firstOrFail();
            $quien = AccesoAcciones::deSuArea($actor, $a);
            abort_unless($quien, 403, 'Solo el área que registró esta acción puede cambiarla.');
            abort_if($a->conciliada(), 422, 'Esta acción ya está conciliada: no se puede cambiar.');
            abort_unless(is_numeric($version) && (int) $version === $a->version, 409, 'Esta acción cambió mientras la tenías abierta. Vuelve a cargarla para ver lo último.');
            $hacer($a, $quien);

            return $a;
        });
    }

    private function anotar(string $campo, ?string $antes, ?string $despues, string $quien): void
    {
        (new AccionTrabajadorCambio)->forceFill(['accion_trabajador_id' => $this->id, 'campo' => $campo, 'antes' => $antes, 'despues' => $despues, 'nombre' => $quien])->save();
    }

    /** Lo que se puede corregir, como texto para el historial. @return array<string, ?string> */
    private function textos(): array
    {
        return [
            'fecha' => $this->fecha->format('d/m/Y'),
            'indicador' => $this->indicador->nombre,
            'puntaje' => (string) $this->puntaje,
            'observacion' => $this->observacion,
            'documento' => $this->documento,
        ];
    }

    /** @return array{fecha: string, rrhh_indicador_id: int, puntaje: int, observacion: string, documento: ?string} */
    private static function limpiar(array $d, int $empresaId, ?self $actual, array $err = []): array
    {
        $fecha = is_scalar($d['fecha'] ?? null) ? trim((string) $d['fecha']) : '';
        if ($fecha === '') {
            $err['fecha'] = 'Pon la fecha.';
        } elseif (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || (int) $m[1] < 2000) {
            $err['fecha'] = 'La fecha no es válida.';
        } elseif ($fecha > CarbonImmutable::now(self::ZONA)->toDateString()) {
            $err['fecha'] = 'La fecha todavía no llega.';
        }
        $id = $d['rrhh_indicador_id'] ?? null;
        $indicador = is_numeric($id) ? RrhhIndicador::where('empresa_id', $empresaId)->whereKey((int) $id)->first() : null;
        if (! $indicador) {
            $err['rrhh_indicador_id'] = 'Elige el indicador.';
        } elseif (! $indicador->activo && $actual?->rrhh_indicador_id !== $indicador->id) {
            $err['rrhh_indicador_id'] = "«{$indicador->nombre}» está desactivado.";
        }
        $puntaje = $d['puntaje'] ?? null;
        if (! is_numeric($puntaje) || (int) $puntaje != $puntaje || ! isset(RrhhIndicador::PUNTAJES[(int) $puntaje])) {
            $err['puntaje'] = 'El puntaje va de 1 a 5.';
        }
        $observacion = self::texto($d, 'observacion', 'La observación', self::MAX_TEXTO, $err, 'Escribe la observación.');
        $documento = self::texto($d, 'documento', 'El documento de referencia', self::MAX_DOCUMENTO, $err);
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        return ['fecha' => $fecha, 'rrhh_indicador_id' => $indicador->id, 'puntaje' => (int) $puntaje, 'observacion' => $observacion, 'documento' => $documento];
    }

    /** Un texto sin espacios de más (null si está vacío). $falta = mensaje si es obligatorio. */
    private static function texto(array $d, string $campo, string $nombre, int $max, array &$err, ?string $falta = null): ?string
    {
        $v = is_scalar($d[$campo] ?? null) ? trim(preg_replace('/[ \t]+/u', ' ', str_replace("\r\n", "\n", (string) $d[$campo]))) : '';
        if ($v === '' && $falta) {
            $err[$campo] = $falta;
        } elseif (mb_strlen($v) > $max) {
            $err[$campo] = "$nombre es muy larg".(str_starts_with($nombre, 'La') ? 'a' : 'o')." (hasta $max letras).";
        }

        return $v === '' ? null : $v;
    }

    /** Corrigieron el DNI de una persona: sus acciones la siguen, si ya nadie más de la empresa usa el anterior. */
    public static function alCambiarDni(int $empresaId, ?string $antes, ?string $ahora): void
    {
        if (! $antes || ! $ahora || $antes === $ahora || Trabajador::where('empresa_id', $empresaId)->where('dni', $antes)->exists()
            || Empleado::where('empresa_id', $empresaId)->where('dni', $antes)->exists()) {
            return;
        }
        self::withTrashed()->where('empresa_id', $empresaId)->where('dni', $antes)->update(['dni' => $ahora]);
    }
}
