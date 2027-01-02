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
 * - LEYENDA DE TAREO: ítems con que se marca cada día del tareo y sus horas
 *   por régimen, y las horas proyectadas al mes por régimen.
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
        return ['mensajes_version' => 'integer', 'mensajes_cambiados_en' => 'datetime', 'horas_mes_comun' => 'float', 'horas_mes_rcc' => 'float'];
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

    public const MAX_INDICADORES = 30;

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
            'leyenda' => self::leyenda($empresaId),
            'horas_mes' => self::horasMes($empresaId),
            'leyenda_rooster' => self::leyendaRooster($empresaId),
            'cuentas_rooster' => collect(RrhhLeyendaRooster::CUENTAS)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values()->all(),
            'leyenda_estado' => self::leyendaEstado($empresaId),
            'categorias' => self::categorias($empresaId),
            'cargos' => self::cargos($empresaId),
            'indicadores' => self::indicadores($empresaId),
            'puntajes' => RrhhIndicador::leyenda(),
            'roosters' => self::roosters($empresaId),
            'plazo_justificacion' => (int) ($c?->plazo_justificacion ?? 3),
            'feriados' => self::feriados($empresaId),
            'dias_semana' => collect(RrhhRooster::DIAS_SEMANA)->map(fn ($t, $v) => ['valor' => $v, 'texto' => $t])->values()->all(),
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

    // ── Leyenda de tareo ──

    public const MAX_LEYENDA = 40;

    /**
     * Los ítems de la leyenda en su orden (item = posición). Esta es la
     * lectura que usarán el tareo, Producción y las demás áreas.
     */
    public static function leyenda(int $empresaId, bool $soloActivos = false): array
    {
        return RrhhLeyendaTareo::where('empresa_id', $empresaId)
            ->when($soloActivos, fn ($q) => $q->where('activo', true))
            ->orderBy('orden')->orderBy('id')->get()
            ->map(fn ($l) => $l->paraLista())->all();
    }

    /** Horas proyectadas al mes por régimen (común y construcción civil). */
    public static function horasMes(int $empresaId): array
    {
        $c = self::where('empresa_id', $empresaId)->first();

        return [
            'comun' => (float) ($c?->horas_mes_comun ?? RrhhLeyendaTareo::HORAS_MES_COMUN),
            'rcc' => (float) ($c?->horas_mes_rcc ?? RrhhLeyendaTareo::HORAS_MES_RCC),
        ];
    }

    /**
     * Guarda la leyenda completa (en el orden en que viene) y las horas
     * proyectadas al mes. Con id = corregir; sin id = nuevo; el que no
     * viene se borra (o se desactiva si ya se usó en un tareo).
     * Abreviatura, código y descripción no se repiten en la empresa.
     *
     * @param  array<int, mixed>  $filas  [{id?, descripcion, abreviatura, codigo, horas_comun, horas_rcc, activo?}]
     * @param  array<string, mixed>|null  $horasMes  {comun, rcc}
     */
    public static function guardarLeyenda(int $empresaId, $filas, $horasMes, ?string $quien): void
    {
        if (! is_array($filas)) {
            throw ValidationException::withMessages(['leyenda' => 'Envía la lista de la leyenda.']);
        }
        $existentes = RrhhLeyendaTareo::where('empresa_id', $empresaId)->get()->keyBy('id');
        $err = [];
        $limpias = [];
        $vistos = ['descripcion' => [], 'abreviatura' => [], 'codigo' => []];
        $txt = fn ($v) => mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) ($v ?? ''))));
        // Horas: número de 0 a $max, en medias horas (8, 8.5…). Devuelve null si no vale.
        $horas = function ($v, float $max) {
            if (is_string($v)) {
                $v = str_replace(',', '.', trim($v));
            }
            if ($v === '' || $v === null || ! is_numeric($v)) {
                return null;
            }
            $v = (float) $v;

            return $v >= 0 && $v <= $max && fmod($v * 2, 1.0) === 0.0 ? $v : null;
        };

        foreach (array_values($filas) as $i => $f) {
            $f = is_array($f) ? $f : [];
            $n = $i + 1;
            $id = isset($f['id']) && $f['id'] !== '' && $f['id'] !== null ? (int) $f['id'] : null;
            if ($id !== null && ! $existentes->has($id)) {
                $err["leyenda.$i.id"] = "Ítem $n: ya no existe (recarga la página).";
            }
            $descripcion = $txt($f['descripcion'] ?? '');
            $abreviatura = $txt($f['abreviatura'] ?? '');
            $codigo = $f['codigo'] ?? null;
            if ($descripcion === '') {
                $err["leyenda.$i.descripcion"] = "Ítem $n: escribe la descripción (o quita el ítem).";
            } elseif (mb_strlen($descripcion) > 60) {
                $err["leyenda.$i.descripcion"] = "Ítem $n: la descripción es muy larga (hasta 60).";
            } elseif (isset($vistos['descripcion'][$descripcion])) {
                $err["leyenda.$i.descripcion"] = "Ítem $n: «{$descripcion}» está repetido.";
            }
            if ($abreviatura === '') {
                $err["leyenda.$i.abreviatura"] = "Ítem $n: escribe la abreviatura.";
            } elseif (! preg_match('/^[\p{Lu}0-9]{1,5}$/u', $abreviatura)) {
                $err["leyenda.$i.abreviatura"] = "Ítem $n: la abreviatura lleva solo letras o números, sin espacios (hasta 5).";
            } elseif (isset($vistos['abreviatura'][$abreviatura])) {
                $err["leyenda.$i.abreviatura"] = "Ítem $n: la abreviatura «{$abreviatura}» ya la usa el ítem {$vistos['abreviatura'][$abreviatura]}.";
            }
            if (! is_numeric($codigo) || (string) (int) $codigo !== trim((string) $codigo) || (int) $codigo < 1 || (int) $codigo > 999) {
                $err["leyenda.$i.codigo"] = "Ítem $n: el código es un número entero de 1 a 999.";
                $codigo = null;
            } else {
                $codigo = (int) $codigo;
                if (isset($vistos['codigo'][$codigo])) {
                    $err["leyenda.$i.codigo"] = "Ítem $n: el código {$codigo} ya lo usa el ítem {$vistos['codigo'][$codigo]}.";
                }
            }
            $hc = $horas($f['horas_comun'] ?? null, 24);
            $hr = $horas($f['horas_rcc'] ?? null, 24);
            if ($hc === null) {
                $err["leyenda.$i.horas_comun"] = "Ítem $n: las horas del régimen común van de 0 a 24 (puede ser media hora: 4.5).";
            }
            if ($hr === null) {
                $err["leyenda.$i.horas_rcc"] = "Ítem $n: las horas de construcción civil van de 0 a 24 (puede ser media hora: 4.5).";
            }
            $vistos['descripcion'][$descripcion] = $n;
            $vistos['abreviatura'][$abreviatura] = $n;
            if ($codigo !== null) {
                $vistos['codigo'][$codigo] = $n;
            }
            $limpias[] = ['id' => $id, 'descripcion' => $descripcion, 'abreviatura' => $abreviatura, 'codigo' => $codigo, 'horas_comun' => $hc, 'horas_rcc' => $hr,
                'activo' => array_key_exists('activo', $f) ? filter_var($f['activo'], FILTER_VALIDATE_BOOLEAN) : true];
        }
        if (! $limpias) {
            $err['leyenda'] = 'La leyenda necesita al menos un ítem.';
        } elseif (! collect($limpias)->contains('activo', true)) {
            $err['leyenda'] = 'Deja al menos un ítem activo.';
        } elseif (count($limpias) > self::MAX_LEYENDA) {
            $err['leyenda'] = 'Puedes tener hasta '.self::MAX_LEYENDA.' ítems.';
        }
        $mesComun = $horas($horasMes['comun'] ?? null, 744);
        $mesRcc = $horas($horasMes['rcc'] ?? null, 744);
        if ($mesComun === null) {
            $err['horas_mes.comun'] = 'Las horas proyectadas al mes del régimen común van de 0 a 744.';
        }
        if ($mesRcc === null) {
            $err['horas_mes.rcc'] = 'Las horas proyectadas al mes de construcción civil van de 0 a 744.';
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        DB::transaction(function () use ($empresaId, $limpias, $existentes, $mesComun, $mesRcc, $quien) {
            $quedan = collect($limpias)->pluck('id')->filter();
            $extra = 0;
            foreach ($existentes as $l) {
                if ($quedan->contains($l->id)) {
                    continue;
                }
                if ($l->enUso()) {
                    // Ya se usó en un tareo: queda desactivado al final de la lista.
                    $l->activo = false;
                    $l->orden = 1000 + (++$extra);
                    $l->save();
                } else {
                    $l->delete();
                }
            }
            // Las reglas de «sin repetir» se revisan al terminar (DEFERRABLE):
            // se pueden intercambiar abreviaturas o códigos entre ítems.
            foreach ($limpias as $i => $f) {
                $l = $f['id'] ? $existentes[$f['id']] : new RrhhLeyendaTareo;
                $l->empresa_id = $empresaId;
                $l->orden = $i + 1;
                $l->descripcion = $f['descripcion'];
                $l->abreviatura = $f['abreviatura'];
                $l->codigo = $f['codigo'];
                $l->horas_comun = $f['horas_comun'];
                $l->horas_rcc = $f['horas_rcc'];
                $l->activo = $f['activo'];
                $l->save();
            }
            $c = self::de($empresaId);
            $c->horas_mes_comun = $mesComun;
            $c->horas_mes_rcc = $mesRcc;
            $c->save();
            self::marcar($empresaId, $quien);
        });
    }

    // ── Leyenda del rooster ──

    public const MAX_LEYENDA_ROOSTER = 20;

    public static function leyendaRooster(int $empresaId, bool $soloActivos = false): array
    {
        return RrhhLeyendaRooster::where('empresa_id', $empresaId)
            ->when($soloActivos, fn ($q) => $q->where('activo', true))
            ->orderBy('orden')->orderBy('id')->get()
            ->map(fn ($l) => $l->paraLista())->all();
    }

    /**
     * Guarda la leyenda del rooster completa (en el orden en que viene). Con
     * id = corregir; sin id = nuevo; el que no viene se borra (o se desactiva
     * si ya se usó en un rooster). Abreviatura y descripción no se repiten.
     *
     * @param  array<int, mixed>  $filas  [{id?, descripcion, abreviatura, color, cuenta, activo?}]
     */
    public static function guardarLeyendaRooster(int $empresaId, $filas, ?string $quien): void
    {
        if (! is_array($filas)) {
            throw ValidationException::withMessages(['leyenda_rooster' => 'Envía la lista de la leyenda del rooster.']);
        }
        $existentes = RrhhLeyendaRooster::where('empresa_id', $empresaId)->get()->keyBy('id');
        $err = [];
        $limpias = [];
        $vistos = ['descripcion' => [], 'abreviatura' => []];
        foreach (array_values($filas) as $i => $f) {
            $f = is_array($f) ? $f : [];
            $n = $i + 1;
            $id = isset($f['id']) && $f['id'] !== '' && $f['id'] !== null ? (int) $f['id'] : null;
            if ($id !== null && ! $existentes->has($id)) {
                $err["leyenda_rooster.$i.id"] = "Ítem $n: ya no existe (recarga la página).";
            }
            $descripcion = self::nombreLimpio($f['descripcion'] ?? '');
            $abreviatura = self::nombreLimpio($f['abreviatura'] ?? '');
            $color = strtoupper(trim((string) ($f['color'] ?? '')));
            $cuenta = $f['cuenta'] ?? null;
            if ($descripcion === '') {
                $err["leyenda_rooster.$i.descripcion"] = "Ítem $n: escribe la descripción (o quita el ítem).";
            } elseif (mb_strlen($descripcion) > 40) {
                $err["leyenda_rooster.$i.descripcion"] = "Ítem $n: la descripción es muy larga (hasta 40).";
            } elseif (isset($vistos['descripcion'][$descripcion])) {
                $err["leyenda_rooster.$i.descripcion"] = "Ítem $n: «{$descripcion}» está repetido.";
            }
            if ($abreviatura === '') {
                $err["leyenda_rooster.$i.abreviatura"] = "Ítem $n: escribe la abreviatura.";
            } elseif (! preg_match('/^[\p{Lu}0-9]{1,5}$/u', $abreviatura)) {
                $err["leyenda_rooster.$i.abreviatura"] = "Ítem $n: la abreviatura lleva solo letras o números, sin espacios (hasta 5).";
            } elseif (isset($vistos['abreviatura'][$abreviatura])) {
                $err["leyenda_rooster.$i.abreviatura"] = "Ítem $n: la abreviatura «{$abreviatura}» ya la usa el ítem {$vistos['abreviatura'][$abreviatura]}.";
            }
            if (! preg_match('/^#[0-9A-F]{6}$/', $color)) {
                $err["leyenda_rooster.$i.color"] = "Ítem $n: elige el color.";
            }
            if (! is_string($cuenta) || ! isset(RrhhLeyendaRooster::CUENTAS[$cuenta])) {
                $err["leyenda_rooster.$i.cuenta"] = "Ítem $n: elige cómo cuenta (guardia, libre o no cuenta).";
            }
            $vistos['descripcion'][$descripcion] = $n;
            $vistos['abreviatura'][$abreviatura] = $n;
            $limpias[] = ['id' => $id, 'descripcion' => $descripcion, 'abreviatura' => $abreviatura, 'color' => $color, 'cuenta' => $cuenta,
                'activo' => array_key_exists('activo', $f) ? filter_var($f['activo'], FILTER_VALIDATE_BOOLEAN) : true];
        }
        if (! $limpias) {
            $err['leyenda_rooster'] = 'La leyenda del rooster necesita al menos un ítem.';
        } elseif (! collect($limpias)->contains('activo', true)) {
            $err['leyenda_rooster'] = 'Deja al menos un ítem activo.';
        } elseif (count($limpias) > self::MAX_LEYENDA_ROOSTER) {
            $err['leyenda_rooster'] = 'Puedes tener hasta '.self::MAX_LEYENDA_ROOSTER.' ítems.';
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        DB::transaction(function () use ($empresaId, $limpias, $existentes, $quien) {
            $quedan = collect($limpias)->pluck('id')->filter();
            $extra = 0;
            foreach ($existentes as $l) {
                if ($quedan->contains($l->id)) {
                    continue;
                }
                if ($l->enUso()) {
                    $l->activo = false;
                    $l->orden = 1000 + (++$extra);
                    $l->save();
                } else {
                    $l->delete();
                }
            }
            // «Sin repetir» se revisa al terminar (DEFERRABLE): se pueden intercambiar abreviaturas.
            foreach ($limpias as $i => $f) {
                $l = $f['id'] ? $existentes[$f['id']] : new RrhhLeyendaRooster;
                $l->empresa_id = $empresaId;
                $l->orden = $i + 1;
                $l->descripcion = $f['descripcion'];
                $l->abreviatura = $f['abreviatura'];
                $l->color = $f['color'];
                $l->cuenta = $f['cuenta'];
                $l->activo = $f['activo'];
                $l->save();
            }
            self::marcar($empresaId, $quien);
        });
    }

    // ── Leyenda de estado de personal ──

    public const MAX_LEYENDA_ESTADO = 20;

    public static function leyendaEstado(int $empresaId, bool $soloActivos = false): array
    {
        return RrhhLeyendaEstado::where('empresa_id', $empresaId)
            ->when($soloActivos, fn ($q) => $q->where('activo', true))
            ->orderBy('orden')->orderBy('id')->get()
            ->map(fn ($l) => $l->paraLista())->all();
    }

    /**
     * Guarda la leyenda de estado de personal completa (en el orden en que
     * viene). Con id = corregir; sin id = nuevo; el que no viene se borra (o
     * se desactiva si ya se usó). Código y nombre no se repiten. El ítem
     * «trabajando» se puede renombrar, pero no quitar ni desactivar.
     *
     * @param  array<int, mixed>  $filas  [{id?, codigo, nombre, activo?}]
     */
    public static function guardarLeyendaEstado(int $empresaId, $filas, ?string $quien): void
    {
        $existentes = RrhhLeyendaEstado::where('empresa_id', $empresaId)->get()->keyBy('id');
        $vistos = ['codigo' => [], 'nombre' => []];
        $limpias = self::leerLista('leyenda_estado', $filas, $existentes, self::MAX_LEYENDA_ESTADO, 'ítems', function ($f, $n, $i, &$err) use (&$vistos) {
            $codigo = self::nombreLimpio($f['codigo'] ?? '');
            $nombre = self::nombreLimpio($f['nombre'] ?? '');
            if (! preg_match('/^[\p{Lu}0-9]{1,5}$/u', $codigo)) {
                $err["leyenda_estado.$i.codigo"] = "Ítem $n: el código lleva solo letras o números, sin espacios (de 1 a 5).";
            } elseif (isset($vistos['codigo'][$codigo])) {
                $err["leyenda_estado.$i.codigo"] = "Ítem $n: el código «{$codigo}» ya lo usa el ítem {$vistos['codigo'][$codigo]}.";
            }
            if ($nombre === '') {
                $err["leyenda_estado.$i.nombre"] = "Ítem $n: escribe el nombre (o quita el ítem).";
            } elseif (mb_strlen($nombre) > 60) {
                $err["leyenda_estado.$i.nombre"] = "Ítem $n: el nombre es muy largo (hasta 60).";
            } elseif (isset($vistos['nombre'][$nombre])) {
                $err["leyenda_estado.$i.nombre"] = "Ítem $n: «{$nombre}» está repetido.";
            }
            $vistos['codigo'][$codigo] ??= $n;
            $vistos['nombre'][$nombre] ??= $n;

            return ['codigo' => $codigo, 'nombre' => $nombre];
        });
        $porId = collect($limpias)->whereNotNull('id')->keyBy('id');
        $trabajando = $existentes->firstWhere('trabajando', true);
        if ($trabajando && ! ($porId[$trabajando->id]['activo'] ?? false)) {
            throw ValidationException::withMessages(['leyenda_estado' => "«{$trabajando->nombre}» es el estado por defecto: no se puede quitar ni desactivar."]);
        }
        $salen = $existentes->reject(fn ($l) => $porId->has($l->id));
        // El que ya se usó queda desactivado: su código y su nombre siguen ocupados.
        foreach ($salen->filter->enUso() as $l) {
            if (isset($vistos['codigo'][$l->codigo]) || isset($vistos['nombre'][$l->nombre])) {
                throw ValidationException::withMessages(['leyenda_estado' => "«{$l->codigo} {$l->nombre}» ya se usó y quedará desactivado: no repitas su código ni su nombre en otro ítem."]);
            }
        }

        DB::transaction(function () use ($empresaId, $limpias, $existentes, $salen, $quien) {
            $extra = 0;
            foreach ($salen as $l) {
                if ($l->enUso()) {
                    $l->activo = false;
                    $l->orden = 1000 + (++$extra);
                    $l->save();
                } else {
                    $l->delete();
                }
            }
            foreach ($limpias as $i => $f) {
                $l = $f['id'] ? $existentes[$f['id']] : new RrhhLeyendaEstado;
                $l->empresa_id = $empresaId;
                $l->orden = $i + 1;
                $l->codigo = $f['codigo'];
                $l->nombre = $f['nombre'];
                $l->activo = $f['activo'];
                $l->save();
            }
            self::marcar($empresaId, $quien);
        });
    }

    // ── Tareo: categorías, roosters, plazo y feriados, turnos ──

    public const MAX_CATEGORIAS = 40;

    public const MAX_CARGOS = 100;

    public const MAX_ROOSTERS = 20;

    public const MAX_FERIADOS = 100;

    public const MAX_TURNOS = 10;

    public static function categorias(int $empresaId, bool $soloActivas = false): array
    {
        return RrhhCategoria::where('empresa_id', $empresaId)->when($soloActivas, fn ($q) => $q->where('activo', true))
            ->orderBy('orden')->orderBy('id')->get()->map(fn ($c) => $c->paraLista())->all();
    }

    /** Cargos que se eligen en «Trabajadores de obra». */
    public static function cargos(int $empresaId): array
    {
        return RrhhCargo::where('empresa_id', $empresaId)->orderBy('orden')->orderBy('id')->get()->map(fn ($c) => $c->paraLista())->all();
    }

    /** Indicadores de conducta del personal de obra. */
    public static function indicadores(int $empresaId, bool $soloActivos = false): array
    {
        return RrhhIndicador::where('empresa_id', $empresaId)->when($soloActivos, fn ($q) => $q->where('activo', true))
            ->orderBy('orden')->orderBy('id')->get()->map(fn ($x) => $x->paraLista())->all();
    }

    public static function roosters(int $empresaId, bool $soloActivos = false): array
    {
        return RrhhRooster::where('empresa_id', $empresaId)->when($soloActivos, fn ($q) => $q->where('activo', true))
            ->orderBy('orden')->orderBy('id')->get()->map(fn ($r) => $r->paraLista())->all();
    }

    public static function feriados(int $empresaId): array
    {
        return RrhhFeriado::where('empresa_id', $empresaId)->orderBy('fecha')->get()->map(fn ($f) => $f->paraLista())->all();
    }

    public static function plazoJustificacion(int $empresaId): int
    {
        return (int) (self::where('empresa_id', $empresaId)->value('plazo_justificacion') ?? 3);
    }

    /** Turnos de un proyecto (principal). */
    public static function turnos(int $proyectoId, bool $soloActivos = false): array
    {
        return RrhhTurno::where('proyecto_id', $proyectoId)->when($soloActivos, fn ($q) => $q->where('activo', true))
            ->orderBy('orden')->orderBy('id')->get()->map(fn ($t) => $t->paraLista())->all();
    }

    /**
     * Ayuda común de las listas: lee filas {id?, ...}, revisa que el id sea
     * de la lista y devuelve [limpias, existentes]. $revisar($f, $n, $i,
     * &$err) devuelve los campos limpios de una fila.
     */
    private static function leerLista(string $clave, $filas, $existentes, int $max, string $texto, callable $revisar): array
    {
        if (! is_array($filas)) {
            throw ValidationException::withMessages([$clave => "Envía la lista de $texto."]);
        }
        $err = [];
        $limpias = [];
        foreach (array_values($filas) as $i => $f) {
            $f = is_array($f) ? $f : [];
            $n = $i + 1;
            $id = isset($f['id']) && $f['id'] !== '' && $f['id'] !== null ? (int) $f['id'] : null;
            if ($id !== null && ! $existentes->has($id)) {
                $err["$clave.$i.id"] = "Fila $n: ya no existe (recarga la página).";
            }
            $limpias[] = ['id' => $id, 'activo' => array_key_exists('activo', $f) ? filter_var($f['activo'], FILTER_VALIDATE_BOOLEAN) : true]
                + $revisar($f, $n, $i, $err);
        }
        if (count($limpias) > $max) {
            $err[$clave] = "Puedes tener hasta $max $texto.";
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        return $limpias;
    }

    /** Nombre en MAYÚSCULAS sin espacios de más. */
    private static function nombreLimpio($v): string
    {
        return mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) ($v ?? ''))));
    }

    /**
     * Guarda las filas de una lista en el orden en que vienen: con id se
     * corrige, sin id es nuevo; la que no viene se borra o, si está en uso,
     * se desactiva. Los nombres se apartan primero para poder intercambiarlos.
     */
    private static function sincronizarLista(string $clase, $existentes, array $limpias, array $campos, array $fijos): void
    {
        $quedan = collect($limpias)->pluck('id')->filter();
        $extra = 0;
        foreach ($existentes as $r) {
            if ($quedan->contains($r->id)) {
                continue;
            }
            if ($r->enUso()) {
                $r->activo = false;
                $r->orden = 1000 + (++$extra);
                $r->save();
            } else {
                $r->delete();
            }
        }
        if ($quedan->isNotEmpty()) {
            $clase::whereIn('id', $quedan)->update(['nombre' => DB::raw("'~' || id")]);
        }
        foreach ($limpias as $i => $f) {
            $r = $f['id'] ? $clase::find($f['id']) : new $clase;
            foreach ($fijos as $k => $v) {
                $r->$k = $v;
            }
            $r->orden = $i + 1;
            $r->activo = $f['activo'];
            foreach ($campos as $k) {
                $r->$k = $f[$k];
            }
            $r->save();
        }
    }

    /** @param  array<int, mixed>  $filas  [{id?, nombre, activo?}] */
    public static function guardarCategorias(int $empresaId, $filas, ?string $quien): void
    {
        $existentes = RrhhCategoria::where('empresa_id', $empresaId)->get()->keyBy('id');
        $vistos = [];
        $limpias = self::leerLista('categorias', $filas, $existentes, self::MAX_CATEGORIAS, 'categorías', function ($f, $n, $i, &$err) use (&$vistos) {
            $nombre = self::nombreLimpio($f['nombre'] ?? '');
            if ($nombre === '') {
                $err["categorias.$i.nombre"] = "Categoría $n: escribe el nombre (o quítala).";
            } elseif (mb_strlen($nombre) > 40) {
                $err["categorias.$i.nombre"] = "Categoría $n: el nombre es muy largo (hasta 40).";
            } elseif (isset($vistos[$nombre])) {
                $err["categorias.$i.nombre"] = "Categoría $n: «{$nombre}» está repetida.";
            }
            $vistos[$nombre] = true;

            return ['nombre' => $nombre];
        });
        DB::transaction(function () use ($empresaId, $existentes, $limpias, $quien) {
            self::sincronizarLista(RrhhCategoria::class, $existentes, $limpias, ['nombre'], ['empresa_id' => $empresaId]);
            self::marcar($empresaId, $quien);
        });
    }

    /**
     * Los trabajadores guardan el nombre del cargo: si aquí se corrige, se
     * corrige en los suyos. El usado que no viene queda desactivado, así que
     * su nombre sigue ocupado. «PEON» y «PEÓN» cuentan como repetidos.
     *
     * @param  array<int, mixed>  $filas  [{id?, nombre, activo?}]
     */
    public static function guardarCargos(int $empresaId, $filas, ?string $quien): void
    {
        $existentes = RrhhCargo::where('empresa_id', $empresaId)->get()->keyBy('id');
        $vienen = is_array($filas) ? array_map(fn ($f) => is_array($f) ? (int) ($f['id'] ?? 0) : 0, $filas) : [];
        $ocupados = $existentes->filter(fn ($x) => ! in_array($x->id, $vienen, true) && $x->enUso())->map(fn ($x) => RrhhCargo::clave($x->nombre))->all();
        $vistos = [];
        $limpias = self::leerLista('cargos', $filas, $existentes, self::MAX_CARGOS, 'cargos', function ($f, $n, $i, &$err) use (&$vistos, $ocupados) {
            $nombre = self::nombreLimpio(is_scalar($f['nombre'] ?? '') ? $f['nombre'] ?? '' : '');
            $clave = RrhhCargo::clave($nombre);
            if ($nombre === '') {
                $err["cargos.$i.nombre"] = "Cargo $n: escribe el nombre (o quítalo).";
            } elseif (mb_strlen($nombre) > 100) {
                $err["cargos.$i.nombre"] = "Cargo $n: el nombre es muy largo (hasta 100).";
            } elseif (isset($vistos[$clave])) {
                $err["cargos.$i.nombre"] = "Cargo $n: «{$nombre}» está repetido.";
            } elseif (in_array($clave, $ocupados, true)) {
                $err["cargos.$i.nombre"] = "Cargo $n: «{$nombre}» ya existe y lo tienen trabajadores: recarga la página y usa el que ya está.";
            }
            $vistos[$clave] = true;

            return ['nombre' => $nombre];
        });
        DB::transaction(function () use ($empresaId, $existentes, $limpias, $quien) {
            // Se anota antes quién tiene cada cargo: así se pueden intercambiar dos nombres.
            $cambios = collect($limpias)->filter(fn ($f) => $f['id'] && $existentes[$f['id']]->nombre !== $f['nombre'])
                ->map(fn ($f) => [Trabajador::where('empresa_id', $empresaId)->where('cargo', $existentes[$f['id']]->nombre)->pluck('id'), $f['nombre']]);
            self::sincronizarLista(RrhhCargo::class, $existentes, $limpias, ['nombre'], ['empresa_id' => $empresaId]);
            foreach ($cambios as [$ids, $nombre]) {
                Trabajador::whereIn('id', $ids)->update(['cargo' => $nombre]);
            }
            self::marcar($empresaId, $quien);
        });
    }

    /**
     * El indicador usado que no viene queda desactivado (no se borra), así
     * que su nombre sigue ocupado.
     *
     * @param  array<int, mixed>  $filas  [{id?, nombre, activo?}]
     */
    public static function guardarIndicadores(int $empresaId, $filas, ?string $quien): void
    {
        $existentes = RrhhIndicador::where('empresa_id', $empresaId)->get()->keyBy('id');
        $vienen = is_array($filas) ? array_map(fn ($f) => is_array($f) ? (int) ($f['id'] ?? 0) : 0, $filas) : [];
        $ocupados = $existentes->filter(fn ($x) => ! in_array($x->id, $vienen, true) && $x->enUso())->pluck('nombre')->all();
        $vistos = [];
        $limpias = self::leerLista('indicadores', $filas, $existentes, self::MAX_INDICADORES, 'indicadores', function ($f, $n, $i, &$err) use (&$vistos, $ocupados) {
            $nombre = self::nombreLimpio($f['nombre'] ?? '');
            if ($nombre === '') {
                $err["indicadores.$i.nombre"] = "Indicador $n: escribe el nombre (o quítalo).";
            } elseif (mb_strlen($nombre) > 60) {
                $err["indicadores.$i.nombre"] = "Indicador $n: el nombre es muy largo (hasta 60).";
            } elseif (isset($vistos[$nombre])) {
                $err["indicadores.$i.nombre"] = "Indicador $n: «{$nombre}» está repetido.";
            } elseif (in_array($nombre, $ocupados, true)) {
                $err["indicadores.$i.nombre"] = "Indicador $n: «{$nombre}» ya existe y tiene acciones: actívalo en lugar de crear otro.";
            }
            $vistos[$nombre] = true;

            return ['nombre' => $nombre];
        });
        DB::transaction(function () use ($empresaId, $existentes, $limpias, $quien) {
            self::sincronizarLista(RrhhIndicador::class, $existentes, $limpias, ['nombre'], ['empresa_id' => $empresaId]);
            self::marcar($empresaId, $quien);
        });
    }

    /** @param  array<int, mixed>  $filas  [{id?, nombre, dias_trabajo, dias_libres, dia_salida?, dia_retorno?, activo?}] */
    public static function guardarRoosters(int $empresaId, $filas, ?string $quien): void
    {
        $existentes = RrhhRooster::where('empresa_id', $empresaId)->get()->keyBy('id');
        $vistos = [];
        $entero = fn ($v, $min, $max) => is_numeric($v) && (int) $v == $v && (int) $v >= $min && (int) $v <= $max ? (int) $v : null;
        $limpias = self::leerLista('roosters', $filas, $existentes, self::MAX_ROOSTERS, 'roosters', function ($f, $n, $i, &$err) use (&$vistos, $entero) {
            $trabajo = $entero($f['dias_trabajo'] ?? null, 1, 90);
            $libres = $entero($f['dias_libres'] ?? null, 0, 90);
            $nombre = self::nombreLimpio($f['nombre'] ?? '');
            if ($nombre === '' && $trabajo !== null && $libres !== null) {
                $nombre = $trabajo.'X'.$libres;
            }
            if ($nombre === '') {
                $err["roosters.$i.nombre"] = "Rooster $n: escribe el nombre (ejemplo: 14X7).";
            } elseif (mb_strlen($nombre) > 20) {
                $err["roosters.$i.nombre"] = "Rooster $n: el nombre es muy largo (hasta 20).";
            } elseif (isset($vistos[$nombre])) {
                $err["roosters.$i.nombre"] = "Rooster $n: «{$nombre}» está repetido.";
            }
            $vistos[$nombre] = true;
            if ($trabajo === null) {
                $err["roosters.$i.dias_trabajo"] = "Rooster $n: los días de trabajo van de 1 a 90.";
            }
            if ($libres === null) {
                $err["roosters.$i.dias_libres"] = "Rooster $n: los días libres van de 0 a 90.";
            }
            $dia = function ($campo, $texto) use ($f, $n, $i, &$err, $entero) {
                $v = $f[$campo] ?? null;
                if ($v === null || $v === '') {
                    return null;
                }
                $d = $entero($v, 1, 7);
                if ($d === null) {
                    $err["roosters.$i.$campo"] = "Rooster $n: elige el día de $texto.";
                }

                return $d;
            };

            return ['nombre' => $nombre, 'dias_trabajo' => $trabajo, 'dias_libres' => $libres, 'dia_salida' => $dia('dia_salida', 'salida'), 'dia_retorno' => $dia('dia_retorno', 'retorno')];
        });
        DB::transaction(function () use ($empresaId, $existentes, $limpias, $quien) {
            self::sincronizarLista(RrhhRooster::class, $existentes, $limpias, ['nombre', 'dias_trabajo', 'dias_libres', 'dia_salida', 'dia_retorno'], ['empresa_id' => $empresaId]);
            self::marcar($empresaId, $quien);
        });
    }

    /**
     * Plazo (días hábiles) para que el trabajador justifique una falta y la
     * lista de feriados (reemplaza la anterior).
     *
     * @param  array<int, mixed>  $feriados  [{fecha, descripcion}]
     */
    public static function guardarPlazoFeriados(int $empresaId, $plazo, $feriados, ?string $quien): void
    {
        $err = [];
        if (! is_numeric($plazo) || (int) $plazo != $plazo || (int) $plazo < 1 || (int) $plazo > 30) {
            $err['plazo_justificacion'] = 'El plazo va de 1 a 30 días hábiles.';
        }
        if (! is_array($feriados)) {
            $err['feriados'] = 'Envía la lista de feriados.';
            $feriados = [];
        }
        $limpias = [];
        foreach (array_values($feriados) as $i => $f) {
            $f = is_array($f) ? $f : [];
            $n = $i + 1;
            $fecha = trim((string) ($f['fecha'] ?? ''));
            $desc = self::nombreLimpio($f['descripcion'] ?? '');
            if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || (int) $m[1] < 2000 || (int) $m[1] > 2100) {
                $err["feriados.$i.fecha"] = "Feriado $n: la fecha no es válida.";
            } elseif (isset($limpias[$fecha])) {
                $err["feriados.$i.fecha"] = "Feriado $n: la fecha ".date('d/m/Y', strtotime($fecha)).' está repetida.';
            }
            if ($desc === '') {
                $err["feriados.$i.descripcion"] = "Feriado $n: escribe qué se celebra.";
            } elseif (mb_strlen($desc) > 100) {
                $err["feriados.$i.descripcion"] = "Feriado $n: la descripción es muy larga (hasta 100).";
            }
            $limpias[$fecha] = $desc;
        }
        if (count($limpias) > self::MAX_FERIADOS) {
            $err['feriados'] = 'Puedes tener hasta '.self::MAX_FERIADOS.' feriados.';
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }
        DB::transaction(function () use ($empresaId, $plazo, $limpias, $quien) {
            RrhhFeriado::where('empresa_id', $empresaId)->delete();
            ksort($limpias);
            foreach ($limpias as $fecha => $desc) {
                $r = new RrhhFeriado;
                $r->empresa_id = $empresaId;
                $r->fecha = $fecha;
                $r->descripcion = $desc;
                $r->save();
            }
            $c = self::de($empresaId);
            $c->plazo_justificacion = (int) $plazo;
            $c->save();
            self::marcar($empresaId, $quien);
        });
    }

    /**
     * Turnos (horario de trabajo) de un proyecto principal.
     *
     * @param  array<int, mixed>  $filas  [{id?, nombre, ingreso, salida, refrigerio_inicio?, refrigerio_fin?, almuerzo_inicio?, almuerzo_fin?, activo?}]
     */
    public static function guardarTurnos(Proyecto $proyecto, $filas, ?string $quien): void
    {
        $existentes = RrhhTurno::where('proyecto_id', $proyecto->id)->get()->keyBy('id');
        $vistos = [];
        $hora = function ($v) {
            $v = trim((string) ($v ?? ''));
            if ($v === '') {
                return '';
            }
            if (! preg_match('/^(\d{1,2}):(\d{2})(:\d{2})?$/', $v, $m) || (int) $m[1] > 23 || (int) $m[2] > 59) {
                return null;
            }

            return str_pad($m[1], 2, '0', STR_PAD_LEFT).':'.$m[2];
        };
        $limpias = self::leerLista('turnos', $filas, $existentes, self::MAX_TURNOS, 'turnos', function ($f, $n, $i, &$err) use (&$vistos, $hora) {
            $nombre = self::nombreLimpio($f['nombre'] ?? '');
            if ($nombre === '') {
                $err["turnos.$i.nombre"] = "Turno $n: escribe el nombre (ejemplo: DÍA).";
            } elseif (mb_strlen($nombre) > 30) {
                $err["turnos.$i.nombre"] = "Turno $n: el nombre es muy largo (hasta 30).";
            } elseif (isset($vistos[$nombre])) {
                $err["turnos.$i.nombre"] = "Turno $n: «{$nombre}» está repetido.";
            }
            $vistos[$nombre] = true;
            $r = ['nombre' => $nombre];
            foreach (['ingreso' => 'el ingreso', 'salida' => 'la salida'] as $k => $texto) {
                $h = $hora($f[$k] ?? null);
                if ($h === null || $h === '') {
                    $err["turnos.$i.$k"] = "Turno $n: pon la hora de $texto (ejemplo: 07:00).";
                }
                $r[$k] = $h ?: null;
            }
            if ($r['ingreso'] && $r['ingreso'] === $r['salida']) {
                $err["turnos.$i.salida"] = "Turno $n: la salida no puede ser igual al ingreso.";
            }
            foreach (['refrigerio' => 'del refrigerio', 'almuerzo' => 'del almuerzo'] as $k => $texto) {
                $a = $hora($f[$k.'_inicio'] ?? null);
                $b = $hora($f[$k.'_fin'] ?? null);
                if ($a === null) {
                    $err["turnos.$i.{$k}_inicio"] = "Turno $n: la hora de inicio $texto no es válida.";
                }
                if ($b === null) {
                    $err["turnos.$i.{$k}_fin"] = "Turno $n: la hora de fin $texto no es válida.";
                }
                if ($a !== null && $b !== null && ($a === '') !== ($b === '')) {
                    $err["turnos.$i.".($a === '' ? $k.'_inicio' : $k.'_fin')] = "Turno $n: pon el inicio y el fin $texto (o ninguno).";
                } elseif ($a && $a === $b) {
                    $err["turnos.$i.{$k}_fin"] = "Turno $n: el fin $texto no puede ser igual al inicio.";
                }
                $r[$k.'_inicio'] = $a ?: null;
                $r[$k.'_fin'] = $b ?: null;
            }

            return $r;
        });
        DB::transaction(function () use ($proyecto, $existentes, $limpias, $quien) {
            self::sincronizarLista(RrhhTurno::class, $existentes, $limpias,
                ['nombre', 'ingreso', 'salida', 'refrigerio_inicio', 'refrigerio_fin', 'almuerzo_inicio', 'almuerzo_fin'],
                ['empresa_id' => $proyecto->empresa_id, 'proyecto_id' => $proyecto->id]);
            self::marcar($proyecto->empresa_id, $quien);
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
