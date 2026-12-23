<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use App\Services\AccesoHistorial;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Marca «Recomendado / No recomendado» para volver a contratar a una persona
 * (por DNI, vale en toda la empresa). Solo la pone Recursos Humanos, con su
 * motivo; nunca sale sola del promedio. Cada cambio es una fila nueva: vale la
 * última y las anteriores quedan como historial.
 */
class TrabajadorRecomendacion extends Model
{
    use PerteneceAEmpresa;

    public const SIN_MARCA = 'sin_marca';

    public const VALORES = ['recomendado' => 'Recomendado', 'no_recomendado' => 'No recomendado', self::SIN_MARCA => 'Sin marca'];

    public const MAX_MOTIVO = 500;

    protected $table = 'trabajador_recomendaciones';

    protected $fillable = [];

    /** @param  array<string, mixed>  $datos  {valor, motivo, ultima_id: la última que vio quien marca, o null} */
    public static function marcar(CuentaEmpleado|User $actor, Proyecto $obra, string $dni, array $datos): self
    {
        $quien = AccesoHistorial::marca($actor, $obra);
        abort_unless($quien, 403, 'Solo Recursos Humanos puede marcar si se recomienda volver a contratar.');
        $persona = AccesoHistorial::personas($actor, $obra)->get($dni);
        abort_unless($persona, 404, 'Esa persona no está en esta obra.');

        $err = [];
        $valor = $datos['valor'] ?? null;
        if (! is_string($valor) || ! isset(self::VALORES[$valor])) {
            $err['valor'] = 'Elige: recomendado o no recomendado.';
        }
        $motivo = is_scalar($datos['motivo'] ?? null) ? trim(preg_replace('/[ \t]+/u', ' ', str_replace("\r\n", "\n", (string) $datos['motivo']))) : '';
        if ($motivo === '') {
            $err['motivo'] = 'Escribe el motivo.';
        } elseif (mb_strlen($motivo) > self::MAX_MOTIVO) {
            $err['motivo'] = 'El motivo es muy largo (hasta '.self::MAX_MOTIVO.' letras).';
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        return DB::transaction(function () use ($obra, $persona, $datos, $valor, $motivo, $quien) {
            // De a uno por persona, para que nadie tape una marca que no vio.
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["recomendacion:{$obra->empresa_id}:{$persona['dni']}"]);
            $ultima = self::where('empresa_id', $obra->empresa_id)->where('dni', $persona['dni'])->latest('id')->first();
            abort_if((string) ($datos['ultima_id'] ?? '') !== (string) $ultima?->id, 409, 'Otra persona cambió esta marca mientras la tenías abierta. Vuelve a cargarla para ver lo último.');
            if (($ultima?->valor ?? self::SIN_MARCA) === self::SIN_MARCA && $valor === self::SIN_MARCA) {
                throw ValidationException::withMessages(['valor' => 'Esta persona no tiene ninguna marca que quitar.']);
            }
            $r = new self;
            $r->forceFill([
                'empresa_id' => $obra->empresa_id, 'dni' => $persona['dni'], 'nombre_completo' => $persona['nombre_completo'],
                'valor' => $valor, 'motivo' => $motivo, 'registrado_nombre' => $quien,
            ])->save();

            return $r;
        });
    }

    /**
     * La última marca de cada persona (incluye «sin_marca»).
     *
     * @param  array<int, string>  $dnis
     * @return Collection<string, self> por DNI
     */
    public static function ultimas(int $empresaId, array $dnis): Collection
    {
        return self::whereIn('id', self::where('empresa_id', $empresaId)->whereIn('dni', $dnis)->groupBy('dni')->selectRaw('MAX(id)'))->get()->toBase()->keyBy('dni');
    }

    public function paraPantalla(): array
    {
        return [
            'id' => $this->id, 'valor' => $this->valor, 'texto' => self::VALORES[$this->valor], 'motivo' => $this->motivo,
            'nombre' => $this->registrado_nombre, 'en' => $this->created_at?->toIso8601String(),
        ];
    }

    /** Corrigieron el DNI de una persona: sus marcas la siguen, si ya nadie más de la empresa usa el anterior. */
    public static function alCambiarDni(int $empresaId, ?string $antes, ?string $ahora): void
    {
        if (! $antes || ! $ahora || $antes === $ahora || Trabajador::where('empresa_id', $empresaId)->where('dni', $antes)->exists()
            || Empleado::where('empresa_id', $empresaId)->where('dni', $antes)->exists()) {
            return;
        }
        self::where('empresa_id', $empresaId)->where('dni', $antes)->update(['dni' => $ahora]);
    }
}
