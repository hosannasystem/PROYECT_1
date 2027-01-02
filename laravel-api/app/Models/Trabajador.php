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

    protected static function booted(): void
    {
        static::updating(function (Trabajador $t) {
            if ($t->isDirty('dni') && $t->dni) {
                EstadoPersonal::revisarCambioDni($t);
            }
        });
        // Si se corrige el DNI, su kardex de EPP, sus acciones y su marca lo siguen.
        static::updated(function (Trabajador $t) {
            if ($t->wasChanged('dni')) {
                EppKardex::alCambiarDni($t->empresa_id, $t->getPrevious()['dni'] ?? null, $t->dni);
                AccionTrabajador::alCambiarDni($t->empresa_id, $t->getPrevious()['dni'] ?? null, $t->dni);
                TrabajadorRecomendacion::alCambiarDni($t->empresa_id, $t->getPrevious()['dni'] ?? null, $t->dni);
                if ($t->dni) {
                    EstadoPersonal::where('trabajador_id', $t->id)->update(['dni' => $t->dni]);
                }
            }
        });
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
     * inactivo). Hoy: figura como responsable en algún vale retornable, tiene
     * paradas en «Estado de personal», manejó un equipo o está en un pedido de
     * hospedaje.
     */
    public function enUso(): bool
    {
        return ValeSalidaResponsable::where('trabajador_id', $this->id)->exists()
            || EstadoPersonal::where('trabajador_id', $this->id)->exists()
            || EquipoAsignacion::where('trabajador_id', $this->id)->exists()
            || PedidoHospedajePersona::where('trabajador_id', $this->id)->exists();
    }

    /**
     * Revisa y limpia los datos de un trabajador: código en MAYÚSCULAS sin
     * espacios (si viene vacío, el siguiente libre), nombre en MAYÚSCULAS,
     * DNI de 8 dígitos o vacío, cargo opcional (de la lista de Recursos
     * Humanos, o el que ya tenía). Sin repetir código ni DNI en el proyecto. $clave = prefijo de los errores (por ejemplo «filas.3.»).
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
        } elseif ($cargo !== '' && ! ($ignorarId && $cargo === self::whereKey($ignorarId)->value('cargo'))) {
            $deLista = RrhhCargo::buscar((int) Proyecto::whereKey($proyectoId)->value('empresa_id'), $cargo);
            if (! $deLista) {
                $err[$clave.'cargo'] = $pre."El cargo «{$cargo}» no está en la lista: agrégalo en «Configuración de RRHH», pestaña «Cargos».";
            } elseif (! $deLista->activo) {
                $err[$clave.'cargo'] = $pre."El cargo «{$deLista->nombre}» está desactivado en «Configuración de RRHH».";
            }
            $cargo = $deLista->nombre ?? $cargo;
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

    public const CAMPOS_TAREO = ['regimen', 'tipo_trabajador', 'rrhh_categoria_id', 'rrhh_turno_id', 'rrhh_rooster_id', 'rooster_inicio', 'operador_tipo'];

    public const TIPOS = ['empleado' => 'Empleado', 'obrero' => 'Obrero'];

    /**
     * Revisa los datos que usa el tareo (solo los que vienen en $d):
     * régimen, tipo de trabajador, categoría (solo construcción civil), turno
     * (del proyecto), rooster y el día en que empezó su ciclo, y si es operador
     * o conductor (para «Estado de personal»). Lo desactivado
     * no se puede elegir, salvo que ya lo tuviera.
     *
     * @return array<string, mixed>
     */
    public static function limpiarTareo(array $d, int $empresaId, int $proyectoId, ?self $actual = null, string $clave = '', ?string $prefijoMensaje = null): array
    {
        $pre = $prefijoMensaje ? "$prefijoMensaje: " : '';
        $r = [];
        $err = [];
        $vacio = fn ($v) => $v === null || $v === '' || $v === false;
        if (array_key_exists('regimen', $d)) {
            $r['regimen'] = $vacio($d['regimen']) ? null : (string) $d['regimen'];
            if ($r['regimen'] !== null && ! isset(FichaTrabajador::REGIMENES[$r['regimen']])) {
                $err[$clave.'regimen'] = $pre.'El régimen es común o construcción civil.';
            }
        }
        if (array_key_exists('tipo_trabajador', $d)) {
            $r['tipo_trabajador'] = $vacio($d['tipo_trabajador']) ? null : (string) $d['tipo_trabajador'];
            if ($r['tipo_trabajador'] !== null && ! isset(self::TIPOS[$r['tipo_trabajador']])) {
                $err[$clave.'tipo_trabajador'] = $pre.'El tipo de trabajador es empleado u obrero.';
            }
        }
        if (array_key_exists('operador_tipo', $d)) {
            $r['operador_tipo'] = $vacio($d['operador_tipo']) ? null : (is_string($d['operador_tipo']) ? $d['operador_tipo'] : '?');
            if ($r['operador_tipo'] !== null && ! isset(EstadoPersonal::TIPOS_OPERADOR[$r['operador_tipo']])) {
                $err[$clave.'operador_tipo'] = $pre.'Elige operador de maquinaria pesada o conductor de equipo liviano (o déjalo vacío).';
            }
        }
        // Una opción de una lista: de la empresa (o del proyecto) y activa, salvo que ya la tuviera.
        $opcion = function (string $campo, string $clase, string $texto, array $donde) use ($d, $actual, $vacio, $clave, $pre, &$r, &$err) {
            if (! array_key_exists($campo, $d)) {
                return;
            }
            $id = $vacio($d[$campo]) ? null : $d[$campo];
            if ($id === null) {
                $r[$campo] = null;

                return;
            }
            $o = is_numeric($id) ? $clase::where($donde)->whereKey((int) $id)->first() : null;
            if (! $o) {
                $err[$clave.$campo] = $pre."$texto no existe.";
            } elseif (! $o->activo && (int) ($actual?->$campo) !== $o->id) {
                $err[$clave.$campo] = $pre."$texto «{$o->nombre}» está desactivado.";
            }
            $r[$campo] = $o?->id;
        };
        $opcion('rrhh_categoria_id', RrhhCategoria::class, 'La categoría', [['empresa_id', $empresaId]]);
        $opcion('rrhh_turno_id', RrhhTurno::class, 'El turno', [['proyecto_id', $proyectoId]]);
        $opcion('rrhh_rooster_id', RrhhRooster::class, 'El rooster', [['empresa_id', $empresaId]]);
        $regimenFinal = array_key_exists('regimen', $r) ? $r['regimen'] : $actual?->regimen;
        $categoriaFinal = array_key_exists('rrhh_categoria_id', $r) ? $r['rrhh_categoria_id'] : $actual?->rrhh_categoria_id;
        if ($categoriaFinal && $regimenFinal !== 'construccion_civil' && ! isset($err[$clave.'regimen'])) {
            $err[$clave.'rrhh_categoria_id'] = $pre.'La categoría es solo para el régimen de construcción civil.';
        }
        if (array_key_exists('rrhh_rooster_id', $r) || array_key_exists('rooster_inicio', $d)) {
            $rooster = array_key_exists('rrhh_rooster_id', $r) ? $r['rrhh_rooster_id'] : $actual?->rrhh_rooster_id;
            // Si viene (aunque vacío) manda lo que viene; si no, el que ya tenía.
            $inicio = trim((string) (array_key_exists('rooster_inicio', $d) ? $d['rooster_inicio'] : $actual?->rooster_inicio?->toDateString()));
            if (! $rooster) {
                $r['rooster_inicio'] = null;
            } elseif (! preg_match("/^(\d{4})-(\d{2})-(\d{2})$/", $inicio, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || (int) $m[1] < 2000) {
                $err[$clave.'rooster_inicio'] = $pre.'Pon el primer día de trabajo de su ciclo de rooster.';
            } else {
                $r['rooster_inicio'] = $inicio;
            }
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        return $r;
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
        $tareo = self::limpiarTareo($datos, $lista->empresa_id, $lista->id, $t->exists ? $t : null);
        $t->codigo = $limpio['codigo'] ?: self::siguienteCodigo($lista->id);
        $t->nombre_completo = $limpio['nombre_completo'];
        $t->dni = $limpio['dni'];
        $t->cargo = $limpio['cargo'];
        foreach ($tareo as $k => $v) {
            $t->$k = $v;
        }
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
            'regimen' => $this->regimen,
            'tipo_trabajador' => $this->tipo_trabajador,
            'rrhh_categoria_id' => $this->rrhh_categoria_id,
            'rrhh_turno_id' => $this->rrhh_turno_id,
            'rrhh_rooster_id' => $this->rrhh_rooster_id,
            'rooster_inicio' => $this->rooster_inicio?->toDateString(),
            'operador_tipo' => $this->operador_tipo,
            'actualizado_nombre' => $this->actualizado_nombre,
            'actualizado_en' => $this->updated_at?->toIso8601String(),
        ];
    }
}
