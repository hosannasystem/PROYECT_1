<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Configuración de Recursos Humanos de una empresa:
 * - MENSAJES de condiciones (lista numerada) que el trabajador lee y debe
 *   aceptar antes de seguir. Si cambian, sube la versión y los trabajadores
 *   vuelven a aceptar.
 * - REQUISITOS de ingreso (lista; RRHH los marca después por trabajador).
 * - FORMATOS impresos: código, versión y fecha de aprobación de cada uno.
 *
 * La edita Recursos Humanos; el gerente solo la ve.
 */
class RrhhConfiguracion extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'rrhh_configuracion';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['mensajes_version' => 'integer', 'mensajes_cambiados_en' => 'datetime'];
    }

    public const FORMATOS = [
        'ficha' => 'Registro de datos del colaborador (ficha)',
        'induccion' => 'Registro de inducción de ingreso',
        'pensionario' => 'Elección del sistema pensionario',
        'domicilio' => 'Declaración jurada de domicilio',
        'quinta' => 'Declaración jurada de renta de quinta categoría',
        'kardex_epp' => 'Kardex de entrega de EPP',
    ];

    public const MAX_MENSAJES = 20;

    public const MAX_TEXTO = 2000;

    public const MAX_REQUISITOS = 50;

    public static function de(int $empresaId): self
    {
        $c = self::where('empresa_id', $empresaId)->first();
        if (! $c) {
            $c = new self;
            $c->empresa_id = $empresaId;
            $c->mensajes_version = 0;
        }

        return $c;
    }

    /** Versión vigente de los mensajes (0 = nunca se escribieron). */
    public static function versionMensajes(int $empresaId): int
    {
        return (int) (self::where('empresa_id', $empresaId)->value('mensajes_version') ?? 0);
    }

    /** @return array<int, array{id: int, numero: int, texto: string}> */
    public static function mensajes(int $empresaId): array
    {
        return RrhhMensaje::where('empresa_id', $empresaId)->orderBy('orden')->orderBy('id')->get()
            ->values()->map(fn ($m, $i) => ['id' => $m->id, 'numero' => $i + 1, 'texto' => $m->texto])->all();
    }

    /** @return array<int, array{id: int, numero: int, nombre: string, activo: bool}> */
    public static function requisitos(int $empresaId, bool $soloActivos = false): array
    {
        return RrhhRequisito::where('empresa_id', $empresaId)->when($soloActivos, fn ($q) => $q->where('activo', true))
            ->orderBy('orden')->orderBy('id')->get()
            ->values()->map(fn ($r, $i) => ['id' => $r->id, 'numero' => $i + 1, 'nombre' => $r->nombre, 'activo' => $r->activo])->all();
    }

    /** El formato de un tipo; sin configurar: sin código, versión 1, sin fecha. */
    public static function formato(int $empresaId, string $tipo): array
    {
        $f = RrhhFormato::where('empresa_id', $empresaId)->where('tipo', $tipo)->first();

        return [
            'tipo' => $tipo,
            'texto' => self::FORMATOS[$tipo] ?? $tipo,
            'codigo' => $f?->codigo,
            'version' => $f?->version ?? '1',
            'fecha_aprobacion' => $f?->fecha_aprobacion?->toDateString(),
        ];
    }

    /** Todo para la pantalla de configuración. */
    public static function datos(int $empresaId): array
    {
        $c = self::where('empresa_id', $empresaId)->first();

        return [
            'mensajes' => self::mensajes($empresaId),
            'mensajes_version' => (int) ($c?->mensajes_version ?? 0),
            'mensajes_cambiados_en' => $c?->mensajes_cambiados_en?->toIso8601String(),
            'requisitos' => self::requisitos($empresaId),
            'formatos' => collect(array_keys(self::FORMATOS))->map(fn ($t) => self::formato($empresaId, $t))->all(),
            'actualizado_nombre' => $c?->actualizado_nombre,
            'actualizado_en' => $c?->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Guarda la lista de mensajes (reemplaza la anterior en el orden en que
     * vienen). Si el texto cambió, sube la versión: los trabajadores deben
     * volver a aceptar.
     *
     * @param  array<int, mixed>  $filas  [{texto}]
     */
    public static function guardarMensajes(int $empresaId, $filas, ?string $quien): bool
    {
        if (! is_array($filas)) {
            throw ValidationException::withMessages(['mensajes' => 'Envía la lista de mensajes.']);
        }
        $textos = [];
        $err = [];
        foreach (array_values($filas) as $i => $f) {
            $t = is_array($f) ? ($f['texto'] ?? '') : $f;
            $t = trim(preg_replace("/[ \t]+\n/u", "\n", str_replace("\r\n", "\n", (string) $t)));
            $t = preg_replace("/\n{3,}/u", "\n\n", $t);
            if ($t === '') {
                $err["mensajes.$i.texto"] = 'Mensaje '.($i + 1).': escribe el texto (o quítalo).';
            } elseif (mb_strlen($t) > self::MAX_TEXTO) {
                $err["mensajes.$i.texto"] = 'Mensaje '.($i + 1).': es muy largo (hasta '.self::MAX_TEXTO.' letras).';
            }
            $textos[] = $t;
        }
        if (count($textos) > self::MAX_MENSAJES) {
            $err['mensajes'] = 'Puedes tener hasta '.self::MAX_MENSAJES.' mensajes.';
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }
        $antes = array_column(self::mensajes($empresaId), 'texto');
        if ($antes === $textos) {
            return false;
        }

        DB::transaction(function () use ($empresaId, $textos, $quien) {
            RrhhMensaje::where('empresa_id', $empresaId)->delete();
            foreach ($textos as $i => $t) {
                $m = new RrhhMensaje;
                $m->empresa_id = $empresaId;
                $m->orden = $i + 1;
                $m->texto = $t;
                $m->save();
            }
            $c = self::de($empresaId);
            $c->empresa_id = $empresaId;
            $c->mensajes_version = (int) $c->mensajes_version + 1;
            $c->mensajes_cambiados_en = now();
            $c->actualizado_nombre = $quien;
            $c->save();
        });

        return true;
    }

    /**
     * Guarda la lista de requisitos en el orden en que vienen: con id se
     * corrige, sin id es nuevo, el que ya no viene se borra (si ya se usó,
     * no se puede borrar: se pasa a inactivo).
     *
     * @param  array<int, mixed>  $filas  [{id?, nombre, activo?}]
     */
    public static function guardarRequisitos(int $empresaId, $filas, ?string $quien): void
    {
        if (! is_array($filas)) {
            throw ValidationException::withMessages(['requisitos' => 'Envía la lista de requisitos.']);
        }
        $existentes = RrhhRequisito::where('empresa_id', $empresaId)->get()->keyBy('id');
        $limpias = [];
        $err = [];
        $nombres = [];
        foreach (array_values($filas) as $i => $f) {
            $f = is_array($f) ? $f : ['nombre' => $f];
            $id = isset($f['id']) && $f['id'] !== '' && $f['id'] !== null ? (int) $f['id'] : null;
            $nombre = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) ($f['nombre'] ?? ''))));
            $n = $i + 1;
            if ($id !== null && ! $existentes->has($id)) {
                $err["requisitos.$i.id"] = "Requisito $n: ya no existe (recarga la página).";
            }
            if ($nombre === '') {
                $err["requisitos.$i.nombre"] = "Requisito $n: escribe el nombre (o quítalo).";
            } elseif (mb_strlen($nombre) > 150) {
                $err["requisitos.$i.nombre"] = "Requisito $n: el nombre es muy largo (hasta 150).";
            } elseif (isset($nombres[$nombre])) {
                $err["requisitos.$i.nombre"] = "Requisito $n: «{$nombre}» está repetido.";
            }
            $nombres[$nombre] = true;
            $limpias[] = ['id' => $id, 'nombre' => $nombre, 'activo' => array_key_exists('activo', $f) ? filter_var($f['activo'], FILTER_VALIDATE_BOOLEAN) : true];
        }
        if (count($limpias) > self::MAX_REQUISITOS) {
            $err['requisitos'] = 'Puedes tener hasta '.self::MAX_REQUISITOS.' requisitos.';
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        DB::transaction(function () use ($empresaId, $limpias, $existentes, $quien) {
            $quedan = collect($limpias)->pluck('id')->filter();
            $orden = 0;
            foreach ($existentes as $r) {
                if ($quedan->contains($r->id)) {
                    continue;
                }
                if (self::requisitoEnUso($r)) {
                    $r->activo = false;
                    $r->orden = 1000 + (++$orden);
                    $r->save();
                } else {
                    $r->delete();
                }
            }
            // Primero se apartan los nombres para que reordenar/renombrar no choque con el índice único.
            RrhhRequisito::where('empresa_id', $empresaId)->whereIn('id', $quedan)->update(['nombre' => DB::raw("'~' || id")]);
            foreach ($limpias as $i => $f) {
                // Se lee de nuevo de la base: el objeto de antes no sabe que su nombre
                // quedó apartado («~id») y, si el nombre no cambió, no lo volvería a guardar.
                $r = $f['id'] ? RrhhRequisito::find($f['id']) : new RrhhRequisito;
                $r->empresa_id = $empresaId;
                $r->orden = $i + 1;
                $r->nombre = $f['nombre'];
                $r->activo = $f['activo'];
                $r->save();
            }
            self::marcar($empresaId, $quien);
        });
    }

    /**
     * ¿Ya se marcó como entregado a algún trabajador? Entonces no se borra:
     * se desactiva (así no se pierde lo que entregó cada uno).
     */
    public static function requisitoEnUso(RrhhRequisito $r): bool
    {
        return FichaRequisito::where('rrhh_requisito_id', $r->id)->exists();
    }

    /**
     * Guarda código, versión y fecha de aprobación de los formatos.
     *
     * @param  array<int, mixed>  $filas  [{tipo, codigo?, version, fecha_aprobacion?}]
     */
    public static function guardarFormatos(int $empresaId, $filas, ?string $quien): void
    {
        if (! is_array($filas)) {
            throw ValidationException::withMessages(['formatos' => 'Envía la lista de formatos.']);
        }
        $limpias = [];
        $err = [];
        foreach (array_values($filas) as $i => $f) {
            $f = is_array($f) ? $f : [];
            $tipo = (string) ($f['tipo'] ?? '');
            $nombre = self::FORMATOS[$tipo] ?? null;
            if (! $nombre) {
                $err["formatos.$i.tipo"] = 'Formato no válido.';

                continue;
            }
            $codigo = mb_strtoupper(trim((string) ($f['codigo'] ?? '')));
            $version = mb_strtoupper(trim((string) ($f['version'] ?? '')));
            $fecha = trim((string) ($f['fecha_aprobacion'] ?? ''));
            if (mb_strlen($codigo) > 20) {
                $err["formatos.$i.codigo"] = "$nombre: el código puede tener hasta 20 caracteres.";
            }
            if ($version === '') {
                $err["formatos.$i.version"] = "$nombre: escribe la versión.";
            } elseif (mb_strlen($version) > 10) {
                $err["formatos.$i.version"] = "$nombre: la versión puede tener hasta 10 caracteres.";
            }
            if ($fecha !== '' && (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || ! checkdate((int) substr($fecha, 5, 2), (int) substr($fecha, 8, 2), (int) substr($fecha, 0, 4)))) {
                $err["formatos.$i.fecha_aprobacion"] = "$nombre: la fecha no es válida.";
            }
            if (isset($limpias[$tipo])) {
                $err["formatos.$i.tipo"] = "$nombre está repetido.";
            }
            $limpias[$tipo] = ['codigo' => $codigo ?: null, 'version' => $version, 'fecha' => $fecha ?: null];
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        DB::transaction(function () use ($empresaId, $limpias, $quien) {
            foreach ($limpias as $tipo => $f) {
                $r = RrhhFormato::where('empresa_id', $empresaId)->where('tipo', $tipo)->first() ?? new RrhhFormato;
                $r->empresa_id = $empresaId;
                $r->tipo = $tipo;
                $r->codigo = $f['codigo'];
                $r->version = $f['version'];
                $r->fecha_aprobacion = $f['fecha'];
                $r->save();
            }
            self::marcar($empresaId, $quien);
        });
    }

    /** Anota quién cambió la configuración por última vez. */
    private static function marcar(int $empresaId, ?string $quien): void
    {
        $c = self::de($empresaId);
        $c->empresa_id = $empresaId;
        $c->actualizado_nombre = $quien;
        $c->updated_at = now();
        $c->save();
    }
}
