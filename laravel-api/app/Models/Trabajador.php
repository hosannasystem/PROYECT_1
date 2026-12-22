<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Trabajador de obra (obrero) de un proyecto: código (N01, N02…), nombre,
 * DNI y cargo opcionales, activo. Lo registra el área con el módulo
 * «Recursos Humanos»; en los vales retornables se elige como responsable.
 *
 * Los ADICIONALES usan la lista de su proyecto (la misma cuadrilla): la
 * lista siempre es del proyecto principal.
 */
class Trabajador extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'trabajadores';

    public const MODULO = 'recursos_humanos';

    public const MAXIMO_IMPORTAR = 2000;

    protected $fillable = [];

    protected function casts(): array
    {
        return ['activo' => 'boolean', 'rooster_inicio' => 'date'];
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    /** El proyecto dueño de la lista: el mismo, o su padre si es un adicional. */
    public static function proyectoDeLista(Proyecto $p): Proyecto
    {
        return $p->proyecto_padre_id ? Proyecto::findOrFail($p->proyecto_padre_id) : $p;
    }

    /**
     * Proyectos (principales) cuya lista maneja esta cuenta: con un área de
     * Recursos Humanos corporativa, todos; con una de proyecto, ese proyecto
     * (si es un adicional, el de su padre).
     *
     * @return Collection<int, Proyecto>
     */
    public static function proyectosDe(CuentaEmpleado $cuenta): Collection
    {
        $lugares = $cuenta->empleadosActivos()->whereHas('area', fn ($q) => $q->whereJsonContains('modulos', self::MODULO))->get(['id', 'proyecto_id']);
        if ($lugares->isEmpty()) {
            return collect();
        }
        $q = Proyecto::where('empresa_id', $cuenta->empresa_id)->whereNull('proyecto_padre_id');
        if (! $lugares->contains(fn ($l) => $l->proyecto_id === null)) {
            $ids = $lugares->pluck('proyecto_id')->unique();
            $padres = Proyecto::whereIn('id', $ids)->pluck('proyecto_padre_id')->filter();
            $q->whereIn('id', $ids->merge($padres)->unique()->values());
        }

        return $q->orderBy('codigo')->get();
    }

    public static function maneja(CuentaEmpleado $cuenta, Proyecto $p): bool
    {
        return self::proyectosDe($cuenta)->contains('id', self::proyectoDeLista($p)->id);
    }

    /** Siguiente código libre N01, N02… (el mayor N + 1). */
    public static function siguienteCodigo(int $proyectoId): string
    {
        $max = self::where('proyecto_id', $proyectoId)->pluck('codigo')
            ->map(fn ($c) => preg_match('/^N(\d+)$/', $c, $m) ? (int) $m[1] : 0)->max() ?? 0;

        return 'N'.str_pad((string) ($max + 1), 2, '0', STR_PAD_LEFT);
    }

    /**
     * ¿Ya se usa en algún documento? Entonces no se puede borrar (se pasa a
     * inactivo). Hoy: figura como responsable en algún vale retornable.
     */
    public function enUso(): bool
    {
        return ValeSalidaResponsable::where('trabajador_id', $this->id)->exists();
    }

    /**
     * Revisa y limpia los datos de un trabajador: código en MAYÚSCULAS sin
     * espacios (si viene vacío, el siguiente libre), nombre en MAYÚSCULAS,
     * DNI de 8 dígitos o vacío, cargo opcional. Sin repetir código ni DNI en
     * el proyecto. $clave = prefijo de los errores (por ejemplo «filas.3.»).
     *
     * @param  array<string, mixed>  $d
     * @param  array<string, true>  $codigosUsados  los de las otras filas del mismo envío
     * @return array{codigo: string, nombre_completo: string, dni: ?string, cargo: ?string}
     */
    public static function limpiar(array $d, int $proyectoId, ?int $ignorarId = null, string $clave = '', ?string $prefijoMensaje = null): array
    {
        $txt = fn ($v) => trim(preg_replace('/\s+/u', ' ', (string) ($v ?? '')));
        $codigo = mb_strtoupper(str_replace(' ', '', $txt($d['codigo'] ?? '')));
        $nombre = mb_strtoupper($txt($d['nombre_completo'] ?? ''));
        $dni = $txt($d['dni'] ?? '');
        $cargo = mb_strtoupper($txt($d['cargo'] ?? ''));
        $pre = $prefijoMensaje ? "$prefijoMensaje: " : '';
        $err = [];

        if ($codigo !== '' && (mb_strlen($codigo) > 10 || ! preg_match('/^[A-Z0-9\-]+$/', $codigo))) {
            $err[$clave.'codigo'] = $pre.'El código lleva solo letras, números o guion (hasta 10). Ejemplo: N01.';
        }
        if ($nombre === '') {
            $err[$clave.'nombre_completo'] = $pre.'Escribe los nombres y apellidos.';
        } elseif (mb_strlen($nombre) > 200) {
            $err[$clave.'nombre_completo'] = $pre.'El nombre es muy largo (hasta 200).';
        }
        if ($dni !== '' && ! preg_match('/^\d{8}$/', $dni)) {
            $err[$clave.'dni'] = $pre.'El DNI tiene 8 dígitos (o déjalo vacío).';
        }
        if (mb_strlen($cargo) > 100) {
            $err[$clave.'cargo'] = $pre.'El cargo es muy largo (hasta 100).';
        }
        $otros = self::where('proyecto_id', $proyectoId)->when($ignorarId, fn ($q) => $q->whereKeyNot($ignorarId));
        if ($codigo !== '' && ! isset($err[$clave.'codigo']) && (clone $otros)->where('codigo', $codigo)->exists()) {
            $err[$clave.'codigo'] = $pre."El código $codigo ya es de otro trabajador de este proyecto.";
        }
        if ($dni !== '' && ! isset($err[$clave.'dni']) && ($otro = (clone $otros)->where('dni', $dni)->first())) {
            $err[$clave.'dni'] = $pre."El DNI $dni ya es de {$otro->nombre_completo} ({$otro->codigo}).";
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        return ['codigo' => $codigo, 'nombre_completo' => $nombre, 'dni' => $dni ?: null, 'cargo' => $cargo ?: null];
    }

    /** Guarda (nuevo o corregido) con quién lo hizo. */
    public static function guardar(?self $t, Proyecto $lista, array $datos, ?Empleado $quien): self
    {
        $t ??= new self;
        if (! $t->exists) {
            $t->empresa_id = $lista->empresa_id;
            $t->proyecto_id = $lista->id;
            $t->activo = true;
        }
        $limpio = self::limpiar($datos, $lista->id, $t->id);
        $t->codigo = $limpio['codigo'] ?: self::siguienteCodigo($lista->id);
        $t->nombre_completo = $limpio['nombre_completo'];
        $t->dni = $limpio['dni'];
        $t->cargo = $limpio['cargo'];
        if (array_key_exists('activo', $datos)) {
            $t->activo = (bool) $datos['activo'];
        }
        $t->actualizado_por = $quien?->id;
        $t->actualizado_nombre = $quien?->nombre_completo;
        $t->save();

        return $t;
    }

    public function paraLista(): array
    {
        return [
            'id' => $this->id,
            'codigo' => $this->codigo,
            'nombre_completo' => $this->nombre_completo,
            'dni' => $this->dni,
            'cargo' => $this->cargo,
            'activo' => $this->activo,
            'actualizado_nombre' => $this->actualizado_nombre,
            'actualizado_en' => $this->updated_at?->toIso8601String(),
        ];
    }
}
