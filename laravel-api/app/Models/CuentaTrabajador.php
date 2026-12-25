<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use App\Services\MantenimientosEquipos;
use App\Services\OperadoresEquipos;
use App\Services\ParadasEquipos;
use App\Services\PartesEquipos;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\HasApiTokens;

/**
 * Cuenta del trabajador: UNA por empresa y DNI. Se crea con el link de
 * registro (queda «pendiente»); Recursos Humanos la aprueba o la rechaza.
 * Al aprobarla el trabajador entra a la lista del proyecto del link y se
 * crea su ficha con sus nombres. Con la cuenta aprobada entra con su DNI y
 * su clave; antes de seguir acepta los mensajes de condiciones de RRHH. Si
 * se olvida la clave, Recursos Humanos le da una temporal (debe cambiarla al
 * entrar). Si la rechazan, puede volver a registrarse.
 */
class CuentaTrabajador extends Authenticatable
{
    use HasApiTokens, PerteneceAEmpresa;

    protected $table = 'cuentas_trabajador';

    public const ESTADOS = [
        'pendiente' => 'Pendiente',
        'aprobado' => 'Aprobado',
        'rechazado' => 'Rechazado',
        'inactivo' => 'Inactivo',
    ];

    protected $fillable = [];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'registrado_en' => 'datetime',
            'revisado_en' => 'datetime',
            'mensajes_aceptados_version' => 'integer',
            'mensajes_aceptados_en' => 'datetime',
            'debe_cambiar_password' => 'boolean',
            'clave_temporal_en' => 'datetime',
            'ultimo_ingreso_en' => 'datetime',
        ];
    }

    public function enlace(): BelongsTo
    {
        return $this->belongsTo(EnlaceTrabajador::class, 'enlace_trabajador_id');
    }

    public function proyecto(): BelongsTo
    {
        return $this->belongsTo(Proyecto::class);
    }

    public function nombreCompleto(): string
    {
        return trim(preg_replace('/\s+/u', ' ', "{$this->nombres} {$this->apellido_paterno} {$this->apellido_materno}"));
    }

    /** Revisa y limpia lo que llena el trabajador en el link. */
    public static function limpiar(array $d): array
    {
        $txt = fn ($v) => trim(preg_replace('/\s+/u', ' ', (string) ($v ?? '')));
        $may = fn ($v) => mb_strtoupper($txt($v));
        $c = [
            'numero_documento' => preg_replace('/\D/', '', (string) ($d['numero_documento'] ?? '')),
            'apellido_paterno' => $may($d['apellido_paterno'] ?? ''),
            'apellido_materno' => $may($d['apellido_materno'] ?? '') ?: null,
            'nombres' => $may($d['nombres'] ?? ''),
            'celular' => $txt($d['celular'] ?? '') ?: null,
            'correo' => mb_strtolower($txt($d['correo'] ?? '')) ?: null,
        ];
        $err = [];
        if (! preg_match('/^\d{8}$/', $c['numero_documento'])) {
            $err['numero_documento'] = 'El DNI tiene 8 dígitos.';
        }
        foreach (['apellido_paterno' => ['Apellido paterno', 60], 'apellido_materno' => ['Apellido materno', 60], 'nombres' => ['Nombres', 80]] as $k => [$nombre, $max]) {
            if ($k !== 'apellido_materno' && $c[$k] === '') {
                $err[$k] = "Escribe tu «{$nombre}».";
            } elseif ($c[$k] !== null && mb_strlen($c[$k]) > $max) {
                $err[$k] = "«{$nombre}» es muy largo (hasta $max).";
            } elseif ($c[$k] !== null && ! preg_match('/^[\p{L} .\'-]+$/u', $c[$k])) {
                $err[$k] = "«{$nombre}» solo lleva letras.";
            }
        }
        if ($c['celular'] === null) {
            $err['celular'] = 'Escribe tu celular (para que Recursos Humanos pueda llamarte).';
        } elseif (! preg_match('/^[0-9 +()-]{6,20}$/', $c['celular'])) {
            $err['celular'] = 'El celular solo lleva números (6 a 20).';
        }
        if ($c['correo'] !== null && (! filter_var($c['correo'], FILTER_VALIDATE_EMAIL) || mb_strlen($c['correo']) > 150)) {
            $err['correo'] = 'El correo no es válido.';
        }
        $clave = (string) ($d['password'] ?? '');
        if (mb_strlen($clave) < 8 || mb_strlen($clave) > 100) {
            $err['password'] = 'La clave debe tener entre 8 y 100 caracteres.';
        } elseif ($clave !== (string) ($d['password_confirmation'] ?? '')) {
            $err['password'] = 'Las dos claves no son iguales.';
        }
        if ($err) {
            throw ValidationException::withMessages(array_map(fn ($m) => [$m], $err));
        }
        $c['password'] = $clave;

        return $c;
    }

    /**
     * Registro con el link. Si el DNI ya tiene cuenta en la empresa: pendiente
     * o aprobada = error; rechazada = se vuelve a enviar con los datos nuevos.
     */
    public static function registrar(EnlaceTrabajador $enlace, array $datos): self
    {
        $c = self::limpiar($datos);

        return DB::transaction(function () use ($enlace, $c) {
            $cuenta = self::where('empresa_id', $enlace->empresa_id)->where('numero_documento', $c['numero_documento'])->lockForUpdate()->first();
            if ($cuenta && $cuenta->estado === 'pendiente') {
                throw ValidationException::withMessages(['numero_documento' => ['Ya te registraste con este DNI: espera que Recursos Humanos revise tu registro.']]);
            }
            if ($cuenta && in_array($cuenta->estado, ['aprobado', 'inactivo'], true)) {
                throw ValidationException::withMessages(['numero_documento' => ['Ya tienes una cuenta con este DNI en esta empresa. Entra con tu DNI y tu clave.']]);
            }
            $cuenta ??= new self;
            $cuenta->empresa_id = $enlace->empresa_id;
            foreach (['numero_documento', 'apellido_paterno', 'apellido_materno', 'nombres', 'celular', 'correo', 'password'] as $k) {
                $cuenta->{$k} = $c[$k];
            }
            $cuenta->estado = 'pendiente';
            $cuenta->enlace_trabajador_id = $enlace->id;
            $cuenta->proyecto_id = $enlace->proyecto_id;
            $cuenta->registrado_en = now();
            $cuenta->revisado_por = null;
            $cuenta->revisado_nombre = null;
            $cuenta->revisado_en = null;
            $cuenta->motivo_rechazo = null;
            $cuenta->save();

            return $cuenta;
        });
    }

    /**
     * Aprobar: entra a la lista del proyecto (si no estaba con ese DNI) y se
     * crea su ficha con sus nombres, celular y correo (si aún no tenía).
     *
     * @return array{trabajador: Trabajador, nuevo: bool, ficha_nueva: bool}
     */
    public function aprobar(Proyecto $lista, ?string $cargo, ?Empleado $quien): array
    {
        abort_unless($this->estado === 'pendiente', 422, 'Solo se aprueba un registro pendiente.');

        return DB::transaction(function () use ($lista, $cargo, $quien) {
            $t = Trabajador::where('proyecto_id', $lista->id)->where('dni', $this->numero_documento)->first();
            $nuevo = ! $t;
            if ($nuevo) {
                $t = Trabajador::guardar(null, $lista, [
                    'codigo' => '', 'nombre_completo' => $this->nombreCompleto(), 'dni' => $this->numero_documento, 'cargo' => $cargo,
                ], $quien);
            } elseif (! $t->activo || ($cargo && ! $t->cargo)) {
                $t = Trabajador::guardar($t, $lista, [
                    'codigo' => $t->codigo, 'nombre_completo' => $t->nombre_completo, 'dni' => $t->dni, 'cargo' => $t->cargo ?: $cargo, 'activo' => true,
                ], $quien);
            }
            // El régimen del link con que se registró (si el trabajador aún no tenía uno).
            $regimen = $this->enlace_trabajador_id ? EnlaceTrabajador::whereKey($this->enlace_trabajador_id)->value('regimen') : null;
            if ($regimen && ! $t->regimen) {
                $t->regimen = $regimen;
                $t->save();
            }
            $ficha = FichaTrabajador::deDocumento($this->empresa_id, $this->numero_documento);
            $fichaNueva = ! $ficha;
            if ($fichaNueva) {
                FichaTrabajador::guardar(null, $this->empresa_id, [
                    'apellido_paterno' => $this->apellido_paterno, 'apellido_materno' => $this->apellido_materno, 'nombres' => $this->nombres,
                    'tipo_documento' => 'dni', 'numero_documento' => $this->numero_documento,
                    'telefono_celular' => $this->celular, 'correo' => $this->correo,
                ], true, $quien);
            }
            $this->estado = 'aprobado';
            $this->proyecto_id = $lista->id;
            $this->marcarRevision($quien, null);
            $this->save();

            return ['trabajador' => $t, 'nuevo' => $nuevo, 'ficha_nueva' => $fichaNueva];
        });
    }

    public function rechazar(?string $motivo, ?Empleado $quien): void
    {
        abort_unless($this->estado === 'pendiente', 422, 'Solo se rechaza un registro pendiente.');
        $motivo = trim(preg_replace('/\s+/u', ' ', (string) $motivo));
        if ($motivo === '' || mb_strlen($motivo) > 300) {
            throw ValidationException::withMessages(['motivo' => ['Escribe el motivo del rechazo (hasta 300 letras): el trabajador lo verá.']]);
        }
        $this->estado = 'rechazado';
        $this->marcarRevision($quien, $motivo);
        $this->save();
        $this->tokens()->delete();
    }

    /** Aprobado ↔ inactivo (inactivo no puede entrar; si estaba conectado, sale con el motivo). */
    public function cambiarActivo(bool $activo, ?Empleado $quien): void
    {
        abort_unless(in_array($this->estado, ['aprobado', 'inactivo'], true), 422, 'Solo se activa o desactiva una cuenta ya aprobada.');
        $this->estado = $activo ? 'aprobado' : 'inactivo';
        $this->marcarRevision($quien, null);
        $this->save();
        // Sus sesiones abiertas NO se borran aquí: en su siguiente pedido el
        // control de actores (actor:trabajador) las cierra y le dice por qué
        // («Tu cuenta está desactivada»). Borrarlas aquí daría un 401 mudo.
    }

    /**
     * Por qué no puede entrar (null = puede). Se revisa al entrar y en cada
     * pedido: si RRHH lo desactiva, se le cierra la sesión.
     */
    public function motivoBloqueo(): ?string
    {
        return match (true) {
            ! $this->empresa?->activo => 'Esta empresa no está activa en el sistema.',
            $this->estado === 'pendiente' => 'Tu registro aún está pendiente: Recursos Humanos debe revisarlo y aprobarlo. Cuando te aprueben podrás entrar.',
            $this->estado === 'rechazado' => 'Tu registro fue rechazado'.($this->motivo_rechazo ? ': '.rtrim($this->motivo_rechazo, '. ').'.' : '.').' Puedes volver a registrarte con el link que te dio Recursos Humanos.',
            $this->estado === 'inactivo' => 'Tu cuenta está desactivada. Comunícate con Recursos Humanos.',
            default => null,
        };
    }

    /** ¿Tiene que (volver a) aceptar los mensajes de condiciones? Sin mensajes, no. */
    public function debeAceptarMensajes(): bool
    {
        $version = RrhhConfiguracion::versionMensajes($this->empresa_id);
        if ($version <= 0 || ! RrhhMensaje::where('empresa_id', $this->empresa_id)->exists()) {
            return false;
        }

        return (int) $this->mensajes_aceptados_version < $version;
    }

    /**
     * Acepta los mensajes que leyó (`$version` = la que se le mostró). Si
     * mientras los leía RRHH los cambió, debe leer los nuevos.
     */
    public function aceptarMensajes(int $version): void
    {
        $actual = RrhhConfiguracion::versionMensajes($this->empresa_id);
        if ($version !== $actual) {
            throw ValidationException::withMessages(['version' => ['Recursos Humanos acaba de cambiar los mensajes: léelos otra vez y acepta.']]);
        }
        $this->mensajes_aceptados_version = $actual;
        $this->mensajes_aceptados_en = now();
        $this->save();
    }

    /**
     * Recursos Humanos le da una clave temporal (se olvidó la suya). Al
     * entrar debe crear una nueva. Cierra sus sesiones. Devuelve la clave:
     * se muestra una sola vez.
     */
    public function darClaveTemporal(?Empleado $quien): string
    {
        abort_unless(in_array($this->estado, ['aprobado', 'inactivo'], true), 422, 'Solo se da una clave nueva a una cuenta ya aprobada. (Si está pendiente o rechazada, el trabajador crea su clave al registrarse con el link.)');
        $clave = Str::password(10, symbols: false);

        DB::transaction(function () use ($clave, $quien) {
            $this->password = $clave;
            $this->debe_cambiar_password = true;
            $this->clave_temporal_nombre = $quien?->nombre_completo ?? 'Gerente';
            $this->clave_temporal_en = now();
            $this->save();
            $this->tokens()->delete();
        });

        return $clave;
    }

    /** Lo que la pantalla del trabajador necesita saber de quien entró. */
    public function perfil(): array
    {
        $empresa = $this->empresa;
        $proyecto = $this->proyecto;
        $parada = EstadoPersonal::abierta($this->empresa_id, $this->numero_documento);
        $operador = EstadoPersonal::operadorDe($this) !== null;

        return [
            'id' => $this->id,
            'numero_documento' => $this->numero_documento,
            'nombre_completo' => $this->nombreCompleto(),
            'nombres' => $this->nombres,
            'celular' => $this->celular,
            'correo' => $this->correo,
            'empresa' => $empresa ? ['razon_social' => $empresa->razon_social, 'logo_url' => $empresa->logo_url] : null,
            'proyecto' => $proyecto ? ['codigo' => $proyecto->codigo, 'nombre' => $proyecto->nombre] : null,
            // «Mi estado»: solo operadores y conductores (o quien aún tiene una parada abierta).
            'usa_estado' => $parada !== null || $operador,
            // «Mis equipos»: operadores y conductores (o quien todavía no entregó un equipo).
            'usa_equipos' => $operador || OperadoresEquipos::pendientesDe($this)->exists(),
            // «Partes diarios»: los mismos, y quien dejó alguno sin terminar.
            'usa_partes' => $operador || EquipoParte::deCuenta($this)->whereNull('realizado_en')->exists(),
            'equipos_por_recibir' => OperadoresEquipos::porRecibir($this),
            ...PartesEquipos::avisos($this),
            // «Paradas de equipo»: los mismos, y quien dejó alguna sin terminar.
            'usa_paradas' => $operador || EquipoParada::deCuenta($this)->whereNull('realizado_en')->exists(),
            ...ParadasEquipos::avisos($this),
            // Mantenimientos que ya tocan (o falta poco) en los equipos que maneja.
            'mantenimientos_por_hacer' => MantenimientosEquipos::avisosDe($this),
            'parado' => $parada ? ['nombre' => $parada->estado->nombre, 'inicio' => $parada->paraLista()['inicio']] : null,
            'debe_cambiar_password' => (bool) $this->debe_cambiar_password,
            'debe_aceptar_mensajes' => $this->debeAceptarMensajes(),
            'mensajes_aceptados_en' => $this->mensajes_aceptados_en?->toIso8601String(),
        ];
    }

    private function marcarRevision(?Empleado $quien, ?string $motivo): void
    {
        $this->revisado_por = $quien?->id;
        $this->revisado_nombre = $quien?->nombre_completo ?? 'Gerente';
        $this->revisado_en = now();
        $this->motivo_rechazo = $motivo;
    }

    public function paraLista(): array
    {
        return [
            'id' => $this->id,
            'numero_documento' => $this->numero_documento,
            'nombre_completo' => $this->nombreCompleto(),
            'apellido_paterno' => $this->apellido_paterno,
            'apellido_materno' => $this->apellido_materno,
            'nombres' => $this->nombres,
            'celular' => $this->celular,
            'correo' => $this->correo,
            'estado' => $this->estado,
            'proyecto_id' => $this->proyecto_id,
            'enlace' => $this->enlace?->nombre,
            'registrado_en' => $this->registrado_en?->toIso8601String(),
            'revisado_nombre' => $this->revisado_nombre,
            'revisado_en' => $this->revisado_en?->toIso8601String(),
            'motivo_rechazo' => $this->motivo_rechazo,
            'mensajes_aceptados_en' => $this->mensajes_aceptados_en?->toIso8601String(),
            'debe_cambiar_password' => (bool) $this->debe_cambiar_password,
            'clave_temporal_nombre' => $this->clave_temporal_nombre,
            'clave_temporal_en' => $this->clave_temporal_en?->toIso8601String(),
            'ultimo_ingreso_en' => $this->ultimo_ingreso_en?->toIso8601String(),
        ];
    }
}
