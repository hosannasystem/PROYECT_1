<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Ficha del trabajador (formato «Registro de datos del colaborador»): UNA
 * por empresa y número de documento. Con estos datos se arman al momento
 * los PDF de ingreso (ficha, inducción, sistema pensionario, declaración
 * jurada de domicilio y de renta de quinta categoría); los PDF no se
 * guardan.
 *
 * La llena el trabajador y la corrige Recursos Humanos. Solo Recursos
 * Humanos pone el código del trabajador, el régimen, la fecha de inicio y
 * la remuneración (opcionales: vacíos salen en blanco en el PDF).
 */
class FichaTrabajador extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'fichas_trabajador';

    protected $fillable = [];

    public const SEXOS = ['M' => 'Masculino', 'F' => 'Femenino'];

    public const TIPOS_DOCUMENTO = ['dni' => 'DNI', 'ce' => 'Carné de extranjería', 'pasaporte' => 'Pasaporte', 'otro' => 'Otro'];

    public const ESTADOS_CIVILES = ['soltero' => 'Soltero(a)', 'casado' => 'Casado(a)', 'conviviente' => 'Conviviente'];

    public const SISTEMAS_PENSION = ['afp' => 'AFP (sistema privado)', 'snp' => 'SNP (ONP)'];

    public const AFPS = ['integra' => 'Integra', 'prima' => 'Prima', 'profuturo' => 'Profuturo', 'habitat' => 'Habitat'];

    public const NIVELES = [
        'secundaria_incompleta' => 'Secundaria incompleta',
        'secundaria_completa' => 'Secundaria completa',
        'superior_incompleta' => 'Superior incompleta',
        'superior_completa' => 'Superior completa',
        'posgrado' => 'Superior completa post-grado',
    ];

    public const PENSION_ELIGE = ['snp' => 'Sistema Nacional de Pensiones', 'spp' => 'Sistema Privado de Pensiones (AFP)'];

    public const REGIMENES = ['construccion_civil' => 'Construcción civil', 'regimen_comun' => 'Régimen común'];

    /** Lo que solo pone Recursos Humanos. */
    public const SOLO_RRHH = ['codigo_trabajador', 'regimen', 'fecha_inicio_laboral', 'remuneracion'];

    /** Idiomas y programas que el formato trae impresos (se pueden agregar otros). */
    public const IDIOMAS_FORMATO = ['ESPAÑOL', 'QUECHUA', 'AYMARA', 'INGLÉS'];

    public const SOFTWARE_FORMATO = ['MICROSOFT OFFICE', 'WINDOWS', 'AUTOCAD'];

    /**
     * Listas del formato: cuántas filas como máximo, el campo obligatorio de
     * cada fila y los campos con su tipo (texto:largo, anio, fecha,
     * opcion:a|b, tel).
     */
    public const LISTAS = [
        'profesiones' => ['titulo' => 'Profesiones', 'max' => 10, 'clave' => 'profesion', 'campos' => [
            'profesion' => 'texto:100', 'centro' => 'texto:150', 'ciudad' => 'texto:60', 'anio' => 'anio', 'titulo' => 'texto:60',
        ]],
        'cursos' => ['titulo' => 'Maestrías, cursos y seminarios', 'max' => 20, 'clave' => 'programa', 'campos' => [
            'programa' => 'texto:150', 'centro' => 'texto:150', 'ciudad' => 'texto:60', 'anio' => 'anio', 'certificado' => 'texto:60',
        ]],
        'idiomas' => ['titulo' => 'Idiomas', 'max' => 8, 'clave' => 'idioma', 'campos' => [
            'idioma' => 'texto:40', 'lee' => 'opcion:bien|regular', 'escribe' => 'opcion:bien|regular', 'comprende' => 'opcion:bien|regular',
        ]],
        'software' => ['titulo' => 'Software', 'max' => 10, 'clave' => 'nombre', 'campos' => [
            'nombre' => 'texto:60', 'nivel' => 'opcion:basico|intermedio|avanzado', 'centro' => 'texto:150', 'anio' => 'anio',
        ]],
        'experiencias' => ['titulo' => 'Experiencia laboral', 'max' => 15, 'clave' => 'empresa', 'campos' => [
            'empresa' => 'texto:150', 'desde' => 'fecha', 'hasta' => 'fecha', 'cargo' => 'texto:100', 'motivo_cese' => 'texto:100',
        ]],
        'referencias_laborales' => ['titulo' => 'Referencias laborales', 'max' => 5, 'clave' => 'nombre', 'campos' => [
            'nombre' => 'texto:150', 'cargo' => 'texto:100', 'empresa' => 'texto:150', 'telefono' => 'tel',
        ]],
        'referencias_personales' => ['titulo' => 'Referencias personales', 'max' => 5, 'clave' => 'nombre', 'campos' => [
            'nombre' => 'texto:150', 'parentesco' => 'texto:40', 'direccion' => 'texto:200', 'telefono' => 'tel',
        ]],
        'maquinas' => ['titulo' => 'Máquinas que opera', 'max' => 10, 'clave' => 'tipo', 'campos' => [
            'tipo' => 'texto:100', 'unidad' => 'texto:100', 'perforacion' => 'opcion:superficie|mina', 'taladro' => 'opcion:positivo|negativo', 'experiencia' => 'texto:60',
        ]],
        'familiares' => ['titulo' => 'Familiares', 'max' => 15, 'clave' => 'nombres', 'campos' => [
            'parentesco' => 'opcion:esposo|conviviente|hijo', 'nombres' => 'texto:150', 'fecha_nacimiento' => 'fecha', 'sexo' => 'opcion:M|F',
            'tipo_documento' => 'opcion:dni|ce|pasaporte|otro', 'numero_documento' => 'texto:15', 'ocupacion' => 'texto:100',
        ]],
    ];

    /** Lo que debe estar lleno para que la ficha esté completa (para la conformidad). */
    public const PARA_COMPLETA = [
        'sexo' => 'Sexo',
        'fecha_nacimiento' => 'Fecha de nacimiento',
        'nacimiento_distrito_id' => 'Lugar de nacimiento',
        'nacionalidad' => 'Nacionalidad',
        'domicilio_direccion' => 'Dirección del domicilio',
        'domicilio_distrito_id' => 'Distrito del domicilio',
        'telefono_celular' => 'Teléfono celular',
        'estado_civil' => 'Estado civil',
        'sistema_pension' => 'Sistema de pensiones',
        'nivel_educativo' => 'Grado de instrucción',
        'disponible_viajar' => 'Disponibilidad para viajar',
        'comunidad_pertenece' => 'Personal de comunidad',
        'pension_elige' => 'Elección del sistema pensionario',
        'quinta_ingresos' => 'Renta de quinta categoría',
    ];

    protected function casts(): array
    {
        $c = [
            'fecha_nacimiento' => 'date:Y-m-d',
            'fecha_afiliacion' => 'date:Y-m-d',
            'fecha_inicio_laboral' => 'date:Y-m-d',
            'remuneracion' => 'decimal:2',
            'educacion_desde' => 'integer',
            'educacion_hasta' => 'integer',
            'comunidad_pertenece' => 'boolean',
            'disponible_viajar' => 'boolean',
            'estado_cuenta_por_correo' => 'boolean',
            'quinta_ingresos' => 'boolean',
            'revision_en' => 'datetime',
        ];
        foreach (array_keys(self::LISTAS) as $lista) {
            $c[$lista] = 'array';
        }

        return $c;
    }

    public function nacimientoDistrito(): BelongsTo
    {
        return $this->belongsTo(Distrito::class, 'nacimiento_distrito_id');
    }

    public function domicilioDistrito(): BelongsTo
    {
        return $this->belongsTo(Distrito::class, 'domicilio_distrito_id');
    }

    /** Requisitos que ya entregó en físico (los marca Recursos Humanos). */
    public function requisitosRecibidos(): HasMany
    {
        return $this->hasMany(FichaRequisito::class, 'ficha_trabajador_id');
    }

    public function fechasInduccion(): HasMany
    {
        return $this->hasMany(FichaInduccion::class, 'ficha_trabajador_id');
    }

    // ── Inducción con fechas (fase 9) ──
    // Decisiones del usuario: una fecha por ÁREA (como el formato), áreas y
    // temas FIJOS (los de FichaTrabajadorPdf::INDUCCION) y la inducción NO
    // influye en la conformidad: se puede llenar antes o después.

    /** Clave => nombre del área, en el orden del formato (los nombres son las claves de FichaTrabajadorPdf::INDUCCION). */
    public const AREAS_INDUCCION = [
        'rrhh' => 'Recursos Humanos',
        'ssomac' => 'SSOMAC',
        'logistica' => 'Logística',
        'contabilidad' => 'Contabilidad/Caja',
        'jefe_area' => 'Jefe de Área',
    ];

    /** Las 5 áreas con sus temas y la fecha (si ya la tiene). */
    public function induccion(): array
    {
        // Sin ficha guardada todavía: las 5 áreas sin fecha.
        $fechas = $this->exists ? $this->fechasInduccion()->get()->keyBy('area') : collect();

        return collect(self::AREAS_INDUCCION)->map(fn ($nombre, $area) => [
            'area' => $area,
            'nombre' => $nombre,
            'temas' => \App\Services\FichaTrabajadorPdf::INDUCCION[$nombre] ?? [],
            'fecha' => isset($fechas[$area]) ? $fechas[$area]->fecha->toDateString() : null,
            'registrado_nombre' => $fechas[$area]->registrado_nombre ?? null,
            'registrado_en' => isset($fechas[$area]) ? $fechas[$area]->updated_at->toIso8601String() : null,
        ])->values()->all();
    }

    /** Cuántas áreas ya tienen fecha (de 5). */
    public function avanceInduccion(): array
    {
        return ['hechas' => $this->fechasInduccion()->count(), 'total' => count(self::AREAS_INDUCCION)];
    }

    /** Fechas para el PDF: nombre del área => «dd/mm/aaaa». */
    public function fechasInduccionPdf(): array
    {
        return $this->fechasInduccion()->get()
            ->mapWithKeys(fn ($f) => [self::AREAS_INDUCCION[$f->area] => $f->fecha->format('d/m/Y')])->all();
    }

    /**
     * Guarda las fechas de la inducción. $fechas: área => «aaaa-mm-dd» o
     * vacío (vacío = quitar la fecha). Las áreas que no vienen no se tocan.
     * No pueden ser futuras (la inducción ya se dio) ni antes del año 2000.
     *
     * @param  array<string, mixed>  $fechas
     */
    public function guardarInduccion(array $fechas, ?Empleado $quien): void
    {
        $err = [];
        $limpias = [];
        $hoy = Carbon::now('America/Lima')->toDateString();
        foreach ($fechas as $area => $v) {
            if (! isset(self::AREAS_INDUCCION[$area])) {
                $err['induccion'] = 'Esa área no está en el registro de inducción.';

                continue;
            }
            $nombre = self::AREAS_INDUCCION[$area];
            $v = trim((string) ($v ?? ''));
            if ($v === '') {
                $limpias[$area] = null;

                continue;
            }
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) || ! checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4))) {
                $err["induccion.$area"] = "La fecha de «{$nombre}» no es válida.";
            } elseif ($v > $hoy) {
                $err["induccion.$area"] = "La fecha de «{$nombre}» no puede ser futura: pon el día en que se dio la inducción.";
            } elseif ($v < '2000-01-01') {
                $err["induccion.$area"] = "La fecha de «{$nombre}» es muy antigua.";
            } else {
                $limpias[$area] = $v;
            }
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        DB::transaction(function () use ($limpias, $quien) {
            $actuales = $this->fechasInduccion()->get()->keyBy('area');
            foreach ($limpias as $area => $fecha) {
                $fila = $actuales[$area] ?? null;
                if ($fecha === null) {
                    $fila?->delete();

                    continue;
                }
                if ($fila && $fila->fecha->toDateString() === $fecha) {
                    continue; // sin cambios: se queda quien la puso
                }
                $fila ??= new FichaInduccion;
                $fila->ficha_trabajador_id = $this->id;
                $fila->area = $area;
                $fila->fecha = $fecha;
                $fila->registrado_por = $quien?->id;
                $fila->registrado_nombre = $quien?->nombre_completo ?? 'Gerente';
                $fila->save();
            }
        });
    }

    /** «APELLIDO PATERNO APELLIDO MATERNO NOMBRES». */
    public function nombreCompleto(): string
    {
        return trim(preg_replace('/\s+/u', ' ', "{$this->apellido_paterno} {$this->apellido_materno} {$this->nombres}"));
    }

    /**
     * Los registros de la lista de trabajadores (uno por proyecto) con el
     * mismo DNI en la misma empresa: así la ficha es una sola aunque el
     * trabajador esté en varios proyectos.
     *
     * @return Collection<int, Trabajador>
     */
    public function trabajadores(): Collection
    {
        return Trabajador::where('empresa_id', $this->empresa_id)->where('dni', $this->numero_documento)
            ->with('proyecto:id,codigo,nombre')->orderBy('proyecto_id')->get();
    }

    public static function deDocumento(int $empresaId, string $numero): ?self
    {
        return self::where('empresa_id', $empresaId)->where('numero_documento', trim($numero))->first();
    }

    /**
     * Estado de la ficha para la lista de trabajadores: sin_dni (no se
     * puede unir), sin_ficha, incompleta o completa.
     */
    public static function estadoDe(?self $ficha, bool $tieneDni = true): string
    {
        if (! $tieneDni) {
            return 'sin_dni';
        }
        if (! $ficha) {
            return 'sin_ficha';
        }

        return $ficha->faltantes() === [] ? 'completa' : 'incompleta';
    }

    /**
     * ¿El trabajador ya NO puede cambiar su ficha? Decisión del usuario: la
     * cambia hasta que Recursos Humanos le dé la conformidad; después solo
     * RRHH la corrige (y RRHH puede quitar la conformidad con un motivo).
     */
    public function cerradaParaTrabajador(): bool
    {
        return $this->revision_estado === 'conforme';
    }

    // ── Requisitos y conformidad (fase 8) ──

    public const REVISIONES = ['pendiente' => 'Pendiente', 'observado' => 'Observado', 'conforme' => 'Conforme'];

    /**
     * Los requisitos de la empresa con lo que ya entregó: todos los activos
     * y, de los desactivados, solo los que ya había entregado.
     */
    public function requisitos(): array
    {
        $recibidos = $this->requisitosRecibidos()->get()->keyBy('rrhh_requisito_id');

        return RrhhRequisito::where('empresa_id', $this->empresa_id)->orderBy('orden')->orderBy('id')->get()
            ->filter(fn ($r) => $r->activo || $recibidos->has($r->id))
            ->values()
            ->map(fn ($r, $i) => [
                'id' => $r->id,
                'numero' => $i + 1,
                'nombre' => $r->nombre,
                'activo' => $r->activo,
                'recibido' => $recibidos->has($r->id),
                'recibido_nombre' => $recibidos[$r->id]->recibido_nombre ?? null,
                'recibido_en' => isset($recibidos[$r->id]) ? $recibidos[$r->id]->recibido_en->toIso8601String() : null,
            ])->all();
    }

    /** Lo que falta para dar la conformidad (vacío = se puede): ficha completa y todos los requisitos activos entregados. */
    public function faltaParaConformidad(): array
    {
        $falta = [];
        if ($this->faltantes() !== []) {
            $falta[] = 'Completar la ficha (falta: '.implode(', ', $this->faltantes()).')';
        }
        foreach ($this->requisitos() as $r) {
            if ($r['activo'] && ! $r['recibido']) {
                $falta[] = "Recibir «{$r['nombre']}»";
            }
        }

        return $falta;
    }

    /** La revisión de Recursos Humanos, para las pantallas. */
    public function revision(): array
    {
        return [
            'estado' => $this->revision_estado ?? 'pendiente',
            'estado_texto' => self::REVISIONES[$this->revision_estado ?? 'pendiente'],
            'observacion' => $this->revision_observacion,
            'revisado_nombre' => $this->revision_nombre,
            'revisado_en' => $this->revision_en?->toIso8601String(),
        ];
    }

    private function noConforme(string $que): void
    {
        abort_if($this->revision_estado === 'conforme', 422, "La ficha ya tiene la conformidad: para {$que}, quita primero la conformidad.");
    }

    /** Marca (o desmarca) un requisito como entregado en físico. */
    public function marcarRequisito(RrhhRequisito $r, bool $recibido, ?Empleado $quien): void
    {
        abort_unless($r->empresa_id === $this->empresa_id, 404);
        $this->noConforme('cambiar los requisitos');
        $fila = $this->requisitosRecibidos()->where('rrhh_requisito_id', $r->id)->first();
        if (! $recibido) {
            $fila?->delete();

            return;
        }
        if ($fila) {
            return; // ya estaba entregado
        }
        abort_unless($r->activo, 422, 'Ese requisito está desactivado en «Configuración de RRHH».');
        $fila = new FichaRequisito;
        $fila->ficha_trabajador_id = $this->id;
        $fila->rrhh_requisito_id = $r->id;
        $fila->recibido_por = $quien?->id;
        $fila->recibido_nombre = $quien?->nombre_completo ?? 'Gerente';
        $fila->recibido_en = now();
        $fila->save();
    }

    /** RRHH le pide corregir algo (el trabajador lo ve). */
    public function observar(?string $texto, ?Empleado $quien): void
    {
        $this->noConforme('observarla');
        $this->cambiarRevision('observado', $this->textoRevision($texto, 'observacion', 'Escribe qué debe corregir (hasta 500 letras): el trabajador lo verá.'), $quien);
    }

    /** Conformidad: solo con la ficha completa y todos los requisitos activos entregados. */
    public function darConformidad(?Empleado $quien): void
    {
        $this->noConforme('darla otra vez');
        $falta = $this->faltaParaConformidad();
        if ($falta) {
            throw ValidationException::withMessages(['conformidad' => ['Aún no se puede dar la conformidad. Falta: '.implode('; ', $falta).'.']]);
        }
        $this->cambiarRevision('conforme', null, $quien);
    }

    /** Quitar la conformidad con un motivo: la ficha se vuelve a abrir para el trabajador, que ve el motivo. */
    public function quitarConformidad(?string $motivo, ?Empleado $quien): void
    {
        abort_unless($this->revision_estado === 'conforme', 422, 'La ficha no tiene la conformidad.');
        $this->cambiarRevision('observado', $this->textoRevision($motivo, 'motivo', 'Escribe el motivo (hasta 500 letras): el trabajador lo verá.'), $quien);
    }

    /** El trabajador corrigió su ficha observada: vuelve a «pendiente» de revisión (la observación queda a la vista de RRHH). */
    public function corregidaPorTrabajador(): void
    {
        if ($this->revision_estado === 'observado') {
            $this->revision_estado = 'pendiente';
            $this->save();
        }
    }

    private function textoRevision(?string $texto, string $campo, string $error): string
    {
        $texto = trim(preg_replace('/[ \t]+/u', ' ', str_replace("\r", '', (string) $texto)));
        if ($texto === '' || mb_strlen($texto) > 500) {
            throw ValidationException::withMessages([$campo => [$error]]);
        }

        return $texto;
    }

    private function cambiarRevision(string $estado, ?string $observacion, ?Empleado $quien): void
    {
        DB::transaction(function () use ($estado, $observacion, $quien) {
            $this->revision_estado = $estado;
            $this->revision_observacion = $observacion;
            $this->revision_nombre = $quien?->nombre_completo ?? 'Gerente';
            $this->revision_en = now();
            $this->save();
        });
    }

    /** Lo que falta llenar para que la ficha esté completa (vacío = completa). */
    public function faltantes(): array
    {
        $falta = [];
        foreach (self::PARA_COMPLETA as $campo => $nombre) {
            if ($this->{$campo} === null || $this->{$campo} === '') {
                $falta[] = $nombre;
            }
        }
        if ($this->sistema_pension === 'afp' && ! $this->afp_nombre) {
            $falta[] = 'Nombre de la AFP';
        }
        if ($this->comunidad_pertenece && ! $this->comunidad_nombre) {
            $falta[] = 'Nombre de la comunidad';
        }

        return $falta;
    }

    /**
     * Revisa y limpia todos los datos de la ficha. Lo que no viene queda
     * vacío. Si $rrhh es falso, los campos que solo pone Recursos Humanos
     * no se tocan (se queda lo que ya tenía la ficha).
     *
     * @param  array<string, mixed>  $d
     * @return array<string, mixed> columnas listas para guardar
     */
    public static function limpiar(array $d, int $empresaId, ?self $ficha = null, bool $rrhh = false): array
    {
        $err = [];
        $txt = fn ($v) => trim(preg_replace('/\s+/u', ' ', (string) ($v ?? '')));
        $may = fn ($v) => mb_strtoupper($txt($v));
        $nulo = fn ($v) => $v === '' ? null : $v;
        $largo = function (string $campo, ?string $v, int $max, string $nombre) use (&$err) {
            if ($v !== null && mb_strlen($v) > $max) {
                $err[$campo] = "$nombre es muy largo (hasta $max).";
            }
        };
        $opcion = function (string $campo, $v, array $validas, string $nombre) use (&$err, $txt) {
            $v = $txt($v);
            if ($v === '') {
                return null;
            }
            if (! array_key_exists($v, $validas)) {
                $err[$campo] = "Elige una opción válida en «{$nombre}».";

                return null;
            }

            return $v;
        };
        $fecha = function (string $campo, $v, string $nombre, bool $noFutura = true) use (&$err, $txt) {
            $v = $txt($v);
            if ($v === '') {
                return null;
            }
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) || ! checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4))) {
                $err[$campo] = "La fecha de «{$nombre}» no es válida.";

                return null;
            }
            if ($v < '1900-01-01' || ($noFutura && $v > Carbon::now('America/Lima')->toDateString())) {
                $err[$campo] = "La fecha de «{$nombre}» no puede ser futura ni muy antigua.";

                return null;
            }

            return $v;
        };
        $tel = function (string $campo, $v, string $nombre) use (&$err, $txt) {
            $v = $txt($v);
            if ($v === '') {
                return null;
            }
            if (! preg_match('/^[0-9+\-() ]{6,20}$/', $v)) {
                $err[$campo] = "El teléfono «{$nombre}» lleva solo números (de 6 a 20).";

                return null;
            }

            return $v;
        };
        $si = fn ($v) => $v === null || $v === '' ? null : filter_var($v, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        $distrito = function (string $campo, $v, string $nombre) use (&$err, $txt) {
            $v = $txt($v);
            if ($v === '') {
                return null;
            }
            if (! Distrito::whereKey($v)->exists()) {
                $err[$campo] = "Elige el distrito de «{$nombre}».";

                return null;
            }

            return $v;
        };
        $anio = function (string $campo, $v, string $nombre) use (&$err, $txt) {
            $v = $txt($v);
            if ($v === '') {
                return null;
            }
            $hoy = (int) Carbon::now('America/Lima')->format('Y');
            if (! preg_match('/^\d{4}$/', $v) || (int) $v < 1930 || (int) $v > $hoy + 10) {
                $err[$campo] = "El año de «{$nombre}» no es válido.";

                return null;
            }

            return (int) $v;
        };

        $c = [];
        // I. Datos generales
        $c['apellido_paterno'] = $may($d['apellido_paterno'] ?? '');
        $c['apellido_materno'] = $nulo($may($d['apellido_materno'] ?? ''));
        $c['nombres'] = $may($d['nombres'] ?? '');
        if ($c['apellido_paterno'] === '') {
            $err['apellido_paterno'] = 'Escribe el apellido paterno.';
        }
        if ($c['nombres'] === '') {
            $err['nombres'] = 'Escribe los nombres.';
        }
        $largo('apellido_paterno', $c['apellido_paterno'], 60, 'El apellido paterno');
        $largo('apellido_materno', $c['apellido_materno'], 60, 'El apellido materno');
        $largo('nombres', $c['nombres'], 80, 'El nombre');

        $c['tipo_documento'] = $opcion('tipo_documento', $d['tipo_documento'] ?? 'dni', self::TIPOS_DOCUMENTO, 'Tipo de documento') ?? 'dni';
        $c['numero_documento'] = mb_strtoupper(str_replace(' ', '', $txt($d['numero_documento'] ?? '')));
        if ($c['numero_documento'] === '') {
            $err['numero_documento'] = 'Escribe el número de documento.';
        } elseif ($c['tipo_documento'] === 'dni' && ! preg_match('/^\d{8}$/', $c['numero_documento'])) {
            $err['numero_documento'] = 'El DNI tiene 8 dígitos.';
        } elseif (! preg_match('/^[A-Z0-9]{4,15}$/', $c['numero_documento'])) {
            $err['numero_documento'] = 'El documento lleva solo letras y números (de 4 a 15).';
        } elseif (($otra = self::where('empresa_id', $empresaId)->where('numero_documento', $c['numero_documento'])
            ->when($ficha?->id, fn ($q) => $q->whereKeyNot($ficha->id))->first())) {
            $err['numero_documento'] = "El documento {$c['numero_documento']} ya tiene ficha: {$otra->nombreCompleto()}.";
        }

        $c['sexo'] = $opcion('sexo', $d['sexo'] ?? null, self::SEXOS, 'Sexo');
        $c['fecha_nacimiento'] = $fecha('fecha_nacimiento', $d['fecha_nacimiento'] ?? null, 'Fecha de nacimiento');
        $c['nacimiento_distrito_id'] = $distrito('nacimiento_distrito_id', $d['nacimiento_distrito_id'] ?? null, 'Lugar de nacimiento');
        $c['nacionalidad'] = $nulo($may($d['nacionalidad'] ?? ''));
        $largo('nacionalidad', $c['nacionalidad'], 40, 'La nacionalidad');
        $c['ubigeo_dni'] = $nulo($txt($d['ubigeo_dni'] ?? ''));
        if ($c['ubigeo_dni'] !== null && ! preg_match('/^\d{6}$/', $c['ubigeo_dni'])) {
            $err['ubigeo_dni'] = 'El ubigeo del DNI tiene 6 dígitos.';
        }
        $c['correo'] = $nulo(mb_strtolower($txt($d['correo'] ?? '')));
        if ($c['correo'] !== null && (! filter_var($c['correo'], FILTER_VALIDATE_EMAIL) || mb_strlen($c['correo']) > 150)) {
            $err['correo'] = 'El correo no es válido.';
        }
        $c['licencia_categoria'] = $nulo($may($d['licencia_categoria'] ?? ''));
        $c['licencia_numero'] = $nulo($may($d['licencia_numero'] ?? ''));
        $largo('licencia_categoria', $c['licencia_categoria'], 15, 'La categoría de licencia');
        $largo('licencia_numero', $c['licencia_numero'], 20, 'El número de licencia');

        // Domicilio
        $c['domicilio_direccion'] = $nulo($may($d['domicilio_direccion'] ?? ''));
        $largo('domicilio_direccion', $c['domicilio_direccion'], 200, 'La dirección');
        $c['domicilio_distrito_id'] = $distrito('domicilio_distrito_id', $d['domicilio_distrito_id'] ?? null, 'Domicilio');
        $c['telefono_domicilio'] = $tel('telefono_domicilio', $d['telefono_domicilio'] ?? null, 'domicilio');
        $c['telefono_celular'] = $tel('telefono_celular', $d['telefono_celular'] ?? null, 'celular');
        $c['telefono_emergencia'] = $tel('telefono_emergencia', $d['telefono_emergencia'] ?? null, 'emergencia');
        $c['estado_civil'] = $opcion('estado_civil', $d['estado_civil'] ?? null, self::ESTADOS_CIVILES, 'Estado civil');

        // Pensiones
        $c['sistema_pension'] = $opcion('sistema_pension', $d['sistema_pension'] ?? null, self::SISTEMAS_PENSION, 'Sistema de pensiones');
        $esAfp = $c['sistema_pension'] === 'afp';
        $c['afp_nombre'] = $esAfp ? $opcion('afp_nombre', $d['afp_nombre'] ?? null, self::AFPS, 'Nombre de la AFP') : null;
        $c['cuspp'] = $esAfp ? $nulo(mb_strtoupper(str_replace(' ', '', $txt($d['cuspp'] ?? '')))) : null;
        if ($c['cuspp'] !== null && ! preg_match('/^[A-Z0-9]{6,15}$/', $c['cuspp'])) {
            $err['cuspp'] = 'El CUSPP lleva solo letras y números (hasta 15).';
        }
        $c['fecha_afiliacion'] = $c['sistema_pension'] ? $fecha('fecha_afiliacion', $d['fecha_afiliacion'] ?? null, 'Fecha de afiliación') : null;

        // Cuentas
        foreach (['sueldo' => 'sueldo', 'cts' => 'CTS'] as $k => $nombre) {
            $num = $nulo(str_replace(' ', '', $txt($d["cuenta_{$k}_numero"] ?? '')));
            if ($num !== null && ! preg_match('/^[0-9\-]{6,30}$/', $num)) {
                $err["cuenta_{$k}_numero"] = "La cuenta de $nombre lleva solo números o guion (hasta 30).";
            }
            $c["cuenta_{$k}_numero"] = $num;
            $c["cuenta_{$k}_banco"] = $nulo($may($d["cuenta_{$k}_banco"] ?? ''));
            $largo("cuenta_{$k}_banco", $c["cuenta_{$k}_banco"], 60, "El banco de la cuenta de $nombre");
        }

        // Grado de instrucción
        $c['nivel_educativo'] = $opcion('nivel_educativo', $d['nivel_educativo'] ?? null, self::NIVELES, 'Grado de instrucción');
        $c['educacion_centro'] = $nulo($may($d['educacion_centro'] ?? ''));
        $largo('educacion_centro', $c['educacion_centro'], 150, 'El centro de estudios');
        $c['educacion_desde'] = $anio('educacion_desde', $d['educacion_desde'] ?? null, 'Desde');
        $c['educacion_hasta'] = $anio('educacion_hasta', $d['educacion_hasta'] ?? null, 'Hasta');
        if ($c['educacion_desde'] && $c['educacion_hasta'] && $c['educacion_desde'] > $c['educacion_hasta']) {
            $err['educacion_hasta'] = 'El año «hasta» no puede ser antes del año «desde».';
        }
        $c['educacion_certificado'] = $nulo($may($d['educacion_certificado'] ?? ''));
        $largo('educacion_certificado', $c['educacion_certificado'], 40, 'El certificado');

        // Listas
        foreach (self::LISTAS as $lista => $def) {
            $c[$lista] = self::limpiarLista($lista, $def, $d[$lista] ?? [], $err, compact('txt', 'may', 'fecha', 'tel', 'anio'));
        }
        $parejas = collect($c['familiares'])->whereIn('parentesco', ['esposo', 'conviviente'])->count();
        if ($parejas > 1) {
            $err['familiares'] = 'Solo puede haber un esposo(a) o conviviente.';
        }

        // Comunidad y viajes
        $c['comunidad_pertenece'] = $si($d['comunidad_pertenece'] ?? null);
        $c['comunidad_nombre'] = $c['comunidad_pertenece'] ? $nulo($may($d['comunidad_nombre'] ?? '')) : null;
        $largo('comunidad_nombre', $c['comunidad_nombre'], 120, 'El nombre de la comunidad');
        $c['disponible_viajar'] = $si($d['disponible_viajar'] ?? null);

        // Formato pensionario y declaraciones juradas
        $c['pension_elige'] = $opcion('pension_elige', $d['pension_elige'] ?? null, self::PENSION_ELIGE, 'Deseo afiliarme');
        $c['estado_cuenta_por_correo'] = $si($d['estado_cuenta_por_correo'] ?? null);
        $c['quinta_ingresos'] = $si($d['quinta_ingresos'] ?? null);
        $c['lugar_firma'] = $nulo($may($d['lugar_firma'] ?? ''));
        $largo('lugar_firma', $c['lugar_firma'], 60, 'El lugar de firma');

        // Lo que solo pone Recursos Humanos
        if ($rrhh) {
            $c['codigo_trabajador'] = $nulo(mb_strtoupper(str_replace(' ', '', $txt($d['codigo_trabajador'] ?? ''))));
            $largo('codigo_trabajador', $c['codigo_trabajador'], 20, 'El código del trabajador');
            $c['regimen'] = $opcion('regimen', $d['regimen'] ?? null, self::REGIMENES, 'Régimen');
            $c['fecha_inicio_laboral'] = $fecha('fecha_inicio_laboral', $d['fecha_inicio_laboral'] ?? null, 'Fecha de inicio', false);
            $rem = $txt($d['remuneracion'] ?? '');
            $c['remuneracion'] = null;
            if ($rem !== '') {
                if (! is_numeric($rem) || (float) $rem < 0 || (float) $rem > 9999999999) {
                    $err['remuneracion'] = 'La remuneración es un monto mayor o igual a cero.';
                } else {
                    $c['remuneracion'] = round((float) $rem, 2);
                }
            }
        }

        if ($err) {
            throw ValidationException::withMessages($err);
        }

        return $c;
    }

    /**
     * Limpia una lista del formato: quita las filas vacías, revisa cada
     * campo y que no pase del máximo de filas.
     */
    private static function limpiarLista(string $lista, array $def, $filas, array &$err, array $f): array
    {
        if (! is_array($filas)) {
            $err[$lista] = "«{$def['titulo']}» no es una lista.";

            return [];
        }
        $limpias = [];
        foreach (array_values($filas) as $i => $fila) {
            if (! is_array($fila)) {
                continue;
            }
            $n = $i + 1;
            $fila_ = [];
            $vacia = true;
            foreach ($def['campos'] as $campo => $tipo) {
                $v = $fila[$campo] ?? null;
                $clave = "$lista.$i.$campo";
                $nombre = "{$def['titulo']}, fila $n";
                if (str_starts_with($tipo, 'texto:')) {
                    $v = $f['may']($v);
                    $max = (int) substr($tipo, 6);
                    if (mb_strlen($v) > $max) {
                        $err[$clave] = "$nombre: el texto es muy largo (hasta $max).";
                    }
                    $v = $v === '' ? null : $v;
                } elseif (str_starts_with($tipo, 'opcion:')) {
                    $v = $f['txt']($v);
                    $validas = explode('|', substr($tipo, 7));
                    if ($v !== '' && ! in_array($v, $validas, true)) {
                        $err[$clave] = "$nombre: elige una opción válida.";
                    }
                    $v = $v === '' || ! in_array($v, $validas, true) ? null : $v;
                } elseif ($tipo === 'fecha') {
                    $v = $f['fecha']($clave, $v, $nombre);
                } elseif ($tipo === 'anio') {
                    $v = $f['anio']($clave, $v, $nombre);
                } elseif ($tipo === 'tel') {
                    $v = $f['tel']($clave, $v, $nombre);
                }
                if ($v !== null) {
                    $vacia = false;
                }
                $fila_[$campo] = $v;
            }
            if ($vacia) {
                continue;
            }
            if ($fila_[$def['clave']] === null) {
                $err["$lista.$i.{$def['clave']}"] = "{$def['titulo']}, fila $n: falta llenar «".str_replace('_', ' ', $def['clave']).'».';
            }
            if ($lista === 'familiares' && $fila_['parentesco'] === null) {
                $err["$lista.$i.parentesco"] = "{$def['titulo']}, fila $n: elige el parentesco.";
            }
            if ($lista === 'experiencias' && $fila_['desde'] && $fila_['hasta'] && $fila_['desde'] > $fila_['hasta']) {
                $err["$lista.$i.hasta"] = "{$def['titulo']}, fila $n: la fecha «hasta» no puede ser antes de «desde».";
            }
            $limpias[] = $fila_;
        }
        if (count($limpias) > $def['max']) {
            $err[$lista] = "«{$def['titulo']}» admite hasta {$def['max']} filas.";
        }
        if (in_array($lista, ['idiomas', 'software'], true)) {
            $campo = $def['clave'];
            $repetidos = collect($limpias)->pluck($campo)->filter()->duplicates();
            if ($repetidos->isNotEmpty()) {
                $err[$lista] = "«{$def['titulo']}»: «{$repetidos->first()}» está repetido.";
            }
        }

        return $limpias;
    }

    /**
     * Guarda la ficha (nueva o corregida) con quién lo hizo. $rrhh = la
     * guarda Recursos Humanos (puede poner lo que solo ellos ponen).
     */
    public static function guardar(?self $ficha, int $empresaId, array $datos, bool $rrhh, ?Empleado $quien = null): self
    {
        $ficha ??= new self;
        $limpio = self::limpiar($datos, $empresaId, $ficha->exists ? $ficha : null, $rrhh);
        if (! $ficha->exists) {
            $ficha->empresa_id = $empresaId;
        }
        foreach ($limpio as $campo => $valor) {
            $ficha->{$campo} = $valor;
        }
        $ficha->actualizado_por = $quien?->id;
        $ficha->actualizado_nombre = $quien?->nombre_completo ?? $ficha->nombreCompleto();
        $ficha->save();

        return $ficha;
    }

    /** Texto «Distrito, Provincia, Departamento» de un distrito. */
    public static function lugar(?Distrito $d): ?array
    {
        if (! $d) {
            return null;
        }
        $d->loadMissing('provincia.departamento');

        return [
            'distrito_id' => $d->id,
            'distrito' => $d->nombre,
            'provincia_id' => $d->provincia_id,
            'provincia' => $d->provincia?->nombre,
            'departamento_id' => $d->provincia?->departamento_id,
            'departamento' => $d->provincia?->departamento?->nombre,
        ];
    }

    /** Todos los datos de la ficha para la pantalla. */
    public function paraFicha(): array
    {
        $datos = [];
        foreach ($this->getAttributes() as $campo => $v) {
            if (in_array($campo, ['empresa_id', 'created_at', 'updated_at', 'actualizado_por', 'revision_estado', 'revision_observacion', 'revision_nombre', 'revision_en'], true)) {
                continue;
            }
            $datos[$campo] = $this->{$campo};
        }
        foreach (['fecha_nacimiento', 'fecha_afiliacion', 'fecha_inicio_laboral'] as $campo) {
            $datos[$campo] = $this->{$campo}?->format('Y-m-d');
        }
        $datos['remuneracion'] = $this->remuneracion !== null ? (float) $this->remuneracion : null;
        $datos['nombre_completo'] = $this->nombreCompleto();
        $datos['nacimiento_lugar'] = self::lugar($this->nacimientoDistrito);
        $datos['domicilio_lugar'] = self::lugar($this->domicilioDistrito);
        $datos['faltantes'] = $this->faltantes();
        $datos['proyectos'] = $this->trabajadores()->map(fn ($t) => [
            'trabajador_id' => $t->id, 'codigo' => $t->codigo, 'cargo' => $t->cargo, 'activo' => $t->activo,
            'proyecto' => $t->proyecto?->codigo, 'proyecto_nombre' => $t->proyecto?->nombre,
        ])->values()->all();
        $datos['actualizado_en'] = $this->updated_at?->toIso8601String();

        return $datos;
    }

    /** Las opciones de cada campo con su texto, para los formularios. */
    public static function opciones(): array
    {
        $par = fn (array $a) => collect($a)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values()->all();

        return [
            'sexos' => $par(self::SEXOS),
            'tipos_documento' => $par(self::TIPOS_DOCUMENTO),
            'estados_civiles' => $par(self::ESTADOS_CIVILES),
            'sistemas_pension' => $par(self::SISTEMAS_PENSION),
            'afps' => $par(self::AFPS),
            'niveles' => $par(self::NIVELES),
            'pension_elige' => $par(self::PENSION_ELIGE),
            'regimenes' => $par(self::REGIMENES),
            'idiomas_formato' => self::IDIOMAS_FORMATO,
            'software_formato' => self::SOFTWARE_FORMATO,
            'listas' => collect(self::LISTAS)->map(fn ($d) => ['titulo' => $d['titulo'], 'max' => $d['max'], 'campos' => array_keys($d['campos'])])->all(),
            'solo_rrhh' => self::SOLO_RRHH,
        ];
    }
}
