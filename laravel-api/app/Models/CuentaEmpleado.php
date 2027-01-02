<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use App\Services\AccesoAcciones;
use App\Services\AccesoActas;
use App\Services\AccesoConsultas;
use App\Services\AccesoFuerzaLaboral;
use App\Services\AccesoHistorial;
use App\Services\AccesoKardexEpp;
use App\Services\AccesoRooster;
use App\Services\AccesoTareo;
use App\Services\AccesoTrabajadores;
use App\Services\ActasEquipos;
use App\Services\ActividadesControl;
use App\Services\AlcanceStock;
use App\Services\AprobacionOrdenes;
use App\Services\AprobacionPartes;
use App\Services\AprobacionPrecios;
use App\Services\CierreValorizacion;
use App\Services\ConformidadComidas;
use App\Services\ConformidadHospedaje;
use App\Services\CuentasEmpresa;
use App\Services\EngrasesEquipos;
use App\Services\FueraPresupuesto;
use App\Services\MantenimientosEquipos;
use App\Services\MisHerramientas;
use App\Services\OperadoresEquipos;
use App\Services\PedidosAlimentacion;
use App\Services\PedidosHospedaje;
use App\Services\PresupuestosCorporativos;
use App\Services\ReportePagos;
use App\Services\ReportesDiarios;
use App\Services\RequerimientosPersonal;
use App\Services\RolComidas;
use App\Services\ValorizacionesAlimentacion;
use App\Services\ValorizacionesHospedaje;
use App\Services\ValorizacionesProveedor;
use DomainException;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

/**
 * Cuenta con la que un empleado entra al sistema (actor «empleado»,
 * guard `sanctum_empleado`): correo + clave. Una por persona; puede
 * estar unida a varios registros de empleado (los lugares donde trabaja)
 * siempre que tengan el mismo correo y sean de la misma empresa.
 *
 * Se da UNA vez por persona: al darla, se unen todos sus registros de
 * la empresa con ese correo (oficina central, proyectos, adicionales), y
 * los que se registren después con ese correo se unen solos al guardar.
 * Quitar el acceso lo quita en todos sus lugares.
 *
 * El gerente la da desde la lista de empleados. La clave inicial es
 * temporal: se muestra una sola vez y el empleado debe cambiarla al
 * entrar.
 */
class CuentaEmpleado extends Authenticatable
{
    use HasApiTokens, PerteneceAEmpresa;

    protected $table = 'cuentas_empleado';

    /** Todo lo fija el sistema; nada viene directo de un formulario. */
    protected $fillable = [];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'debe_cambiar_password' => 'boolean',
        ];
    }

    /** Registros de empleado (lugares de trabajo) que usan esta cuenta. */
    public function empleados(): HasMany
    {
        return $this->hasMany(Empleado::class);
    }

    /** El nombre de su registro activo más reciente (por si se corrigió). */
    public function nombreCompleto(): string
    {
        return $this->empleadosActivos()->orderByDesc('id')->value('nombre_completo') ?? $this->email;
    }

    /** Lugares de trabajo ACTIVOS de esta cuenta (los únicos que le dan entrada). */
    public function empleadosActivos(): HasMany
    {
        return $this->empleados()->where('activo', true);
    }

    /** ¿Alguno de sus lugares ACTIVOS tiene un área con este módulo? */
    public function usaModulo(string $modulo): bool
    {
        return $this->empleadosActivos()
            ->whereHas('area', fn ($q) => $q->whereJsonContains('modulos', $modulo))
            ->exists();
    }

    /**
     * Por qué no puede entrar (o null si puede): sin ningún lugar activo
     * (renunció en todos o le quitaron el acceso) o empresa desactivada.
     */
    public function motivoBloqueo(): ?string
    {
        if (! $this->empresa?->activo) {
            return 'Tu empresa está desactivada. Comunícate con tu empresa.';
        }
        if (! $this->empleadosActivos()->exists()) {
            return 'Tu acceso al sistema no está activo. Comunícate con el gerente de tu empresa.';
        }

        return null;
    }

    /**
     * Lo que el sistema necesita saber del empleado que entró: su nombre,
     * su empresa, sus lugares de trabajo activos (con área) y los módulos
     * que puede usar (los que tienen marcados sus áreas).
     */
    public function perfil(): array
    {
        $empleados = $this->empleadosActivos()
            ->with(['area:id,nombre,modulos,tipo', 'proyecto:id,codigo,nombre,estado,proyecto_padre_id', 'proyecto.padre:id,codigo'])
            ->orderBy('proyecto_id')
            ->orderBy('id')
            ->get();
        $empresa = $this->empresa;

        $lugares = $empleados->map(fn (Empleado $e) => [
            'empleado_id' => $e->id,
            'corporativo' => $e->esCorporativo(),
            'proyecto' => $e->proyecto ? [
                'id' => $e->proyecto->id,
                'codigo' => $e->proyecto->codigo,
                'nombre' => $e->proyecto->nombre,
                'estado_texto' => $e->proyecto->estado_texto,
                'es_adicional' => $e->proyecto->esAdicional(),
                'padre_codigo' => $e->proyecto->padre?->codigo,
            ] : null,
            'area' => $e->area?->nombre,
            'modulos' => $e->area?->modulos ?? [],
        ])->values();

        $modulos = collect(Area::MODULOS)
            ->filter(fn ($texto, $clave) => $lugares->contains(fn ($l) => in_array($clave, $l['modulos'], true)))
            ->map(fn ($texto, $clave) => ['valor' => $clave, 'texto' => $texto])
            ->values();

        return [
            'id' => $this->id,
            'email' => $this->email,
            'debe_cambiar_password' => $this->debe_cambiar_password,
            // El nombre del registro más reciente (por si se corrigió).
            'nombre_completo' => $empleados->sortByDesc('id')->first()?->nombre_completo ?? $this->email,
            'empresa' => $empresa ? [
                'razon_social' => $empresa->razon_social,
                'logo_url' => $empresa->logo_url,
            ] : null,
            'lugares' => $lugares,
            'modulos' => $modulos,
            // Administrador corporativo: aprueba precios de proveedores (si así lo configuró el gerente).
            'aprueba_precios' => AprobacionPrecios::administradoresCorporativos($this->empresa_id)
                ->where('cuenta_empleado_id', $this->id)->exists(),
            // Administrador de obra o corporativo: aprueba órdenes (si así lo configuró el gerente).
            'aprueba_ordenes' => $administrador = AprobacionOrdenes::administradoresDeObra($this->empresa_id)->where('cuenta_empleado_id', $this->id)->exists()
                || AprobacionPrecios::administradoresCorporativos($this->empresa_id)->where('cuenta_empleado_id', $this->id)->exists(),
            // «Comprobantes recibidos»: Logística, Contabilidad y los administradores (de obra: solo sus proyectos).
            've_comprobantes' => $modulos->contains(fn ($m) => in_array($m['valor'], ['logistica', 'contabilidad'], true)) || $administrador,
            // «Cuentas de la empresa»: Tesorería (las lleva) y el administrador corporativo (solo ve).
            've_cuentas_empresa' => CuentasEmpresa::ve($this),
            // «Reporte de pagos»: los de «Cuentas de la empresa» y Contabilidad.
            've_reporte_pagos' => ReportePagos::ve($this),
            // «Stock de materiales» (solo ver): residente, administrador de obra y administrador corporativo.
            've_stock' => $veStock = AlcanceStock::puedeConsultar($this),
            // «Consulta de vales» (solo ver): los de «Stock de materiales», el logístico y Control de proyecto.
            've_vales' => $veStock || $modulos->contains(fn ($m) => in_array($m['valor'], ['logistica', Area::MODULO_CONTROL_PROYECTO], true)),
            // «Trabajadores de obra» (y sus fichas): Recursos Humanos (edita) y los administradores (solo ven).
            've_trabajadores' => AccesoTrabajadores::veAlgo($this),
            // «Ver tareo» (solo ver): residente, administradores, contador, planillero pagador y RRHH.
            've_tareo' => AccesoTareo::veAlgo($this),
            // «Tareo corporativo»: el administrador corporativo llena y cierra el de la oficina central.
            'tareo_corporativo' => AccesoTareo::llenaCorporativo($this) !== null,
            // «Kardex de EPP»: lo llena el responsable del almacén de la obra.
            'llena_kardex_epp' => AccesoKardexEpp::llena($this)->isNotEmpty(),
            // «Ver kardex de EPP» (solo ver): residente, Producción, RRHH y administrador corporativo.
            've_kardex_epp' => AccesoKardexEpp::veAlgo($this),
            // «Acciones del trabajador»: todas las áreas de obra, RRHH y administrador corporativo.
            'registra_acciones' => AccesoAcciones::lugares($this)->isNotEmpty(),
            // «Historial del trabajador»: RRHH, administrador corporativo y residente.
            've_historial' => AccesoHistorial::veAlgo($this),
            // «Mi tareo» (solo su fila): todos, el de su obra o el de la oficina central.
            'mi_tareo' => $empleados->isNotEmpty(),
            // «Mis herramientas» (solo lo suyo): el staff de obra y quien alguna vez recibió algo con un vale retornable.
            'mis_herramientas' => $empleados->contains(fn (Empleado $e) => $e->proyecto_id !== null) || MisHerramientas::tieneAlgo($this),
            // «Revisar rooster»: las áreas de proyecto (menos Recursos Humanos) aceptan o modifican el rooster.
            've_rooster' => AccesoRooster::veAlgo($this),
            // «Ver fuerza laboral» (solo ver): administrador corporativo, RRHH, residente, Producción y Control de proyecto.
            've_fuerza_laboral' => AccesoFuerzaLaboral::veAlgo($this),
            // «Partes de equipos»: personal de equipos, Producción, Residente y Control de proyecto; y cuántos le toca aprobar.
            've_partes_equipos' => $vePartes = AprobacionPartes::proyectos($this)->isNotEmpty(),
            'partes_por_aprobar' => $vePartes ? AprobacionPartes::porAprobar($this)->count() : 0,
            // «Paradas de equipos»: los mismos.
            'paradas_por_aprobar' => $vePartes ? AprobacionPartes::porAprobar($this, EquipoParada::class)->count() : 0,
            // «Mantenimiento de equipos»: los que ya tocan o falta poco, y los reportes sin atender.
            'mantenimientos_pendientes' => MantenimientosEquipos::pendientes($this),
            // «Puntos de engrase»: las hojas que el jefe de equipos debe aprobar.
            'engrases_pendientes' => EngrasesEquipos::pendientes($this),
            // «Actas de inspección»: personal de equipos (las llena), y administradores, Producción y Control de proyecto (solo ver).
            've_actas_equipos' => AccesoActas::proyectos($this)->isNotEmpty(),
            // «Consultas de equipos»: los mismos, y el Residente solo el resumen de horómetro.
            've_consultas_equipos' => AccesoConsultas::proyectos($this)->isNotEmpty(),
            'actas_pendientes' => ActasEquipos::pendientes($this),
            // «Operadores de equipos»: jefe de equipos, asistente y Producción asignan; el controlador mira.
            've_operadores_equipos' => OperadoresEquipos::proyectos($this)->isNotEmpty(),
            // «Actividades de control»: Control de proyecto las cambia, Producción marca si están realizadas y el personal de equipos mira.
            've_actividades_control' => ActividadesControl::proyectos($this)->isNotEmpty(),
            // «Stock de mi área»: solo si lo que pidió su área tiene stock en algún almacén.
            'stock_mi_area' => AlcanceStock::de($this, 'area')?->tieneStock() ?? false,
            // «Presupuesto base»: residente de obra, Control de proyecto y administrador corporativo.
            've_presupuesto' => $vePresupuesto = Presupuesto::veAlguno($this),
            // «Cronograma»: los que esperan su conformidad como residente.
            'cronogramas_por_conformar' => Cronograma::porConformar($this),
            // «Resumen de metrados»: las cerradas que esperan su conformidad y las observadas que debe corregir.
            'valorizaciones_pendientes' => CierreValorizacion::pendientes($this),
            // «Reporte diario»: Producción lo llena, Control de proyecto lo revisa y el residente lo ve; y lo que espera a cada uno.
            've_reporte_diario' => $veReporte = ReportesDiarios::veAlguno($this),
            'llena_reporte_diario' => $veReporte && ReportesDiarios::llenaAlguno($this),
            'reportes_diarios_pendientes' => $veReporte ? ReportesDiarios::pendientes($this) : 0,
            // «Flujo de vales» y «Control del gasto»: solo el administrador corporativo.
            'configura_vales' => $corporativo = AprobacionPrecios::administradoresCorporativos($this->empresa_id)->where('cuenta_empleado_id', $this->id)->exists(),
            've_control_gasto' => $corporativo,
            // «Contratos de alquiler» de equipos: los digita el administrador corporativo (y el gerente).
            've_contratos_alquiler' => $corporativo,
            // «Valorización de equipos» (a proveedores): quien la elabora o aprueba, y cuántas esperan por esa persona.
            've_valorizacion_equipos' => $veEquipos = ValorizacionesProveedor::proyectos($this)->isNotEmpty(),
            'valorizaciones_equipos_pendientes' => $veEquipos ? ValorizacionesProveedor::pendientes($this) : 0,
            // «Planilla quincenal»: la sube el administrador corporativo; Recursos Humanos la ve.
            've_planillas' => $vePlanillas = $corporativo || Trabajador::proyectosDe($this)->isNotEmpty(),
            // «Requerimientos de personal»: residente, administradores y quien reemplaza al gerente (que los aprueba).
            've_requerimiento_personal' => $vePersonal = RequerimientosPersonal::entra($this),
            'requerimientos_personal_pendientes' => $vePersonal ? RequerimientosPersonal::pendientes($this) : 0,
            // «Presupuestos corporativos»: el administrador corporativo y quien reemplaza al gerente (que los aprueba).
            've_presupuestos_corporativos' => $veCorporativos = PresupuestosCorporativos::entra($this),
            'presupuestos_corporativos_pendientes' => $veCorporativos ? PresupuestosCorporativos::pendientes($this) : 0,
            // «Reportes»: con el presupuesto, todos; con las planillas, el de personal.
            've_reportes' => $vePresupuesto || $vePlanillas,
            // «Fuera de presupuesto»: compras que esperan que decida de dónde salen.
            'fuera_por_decidir' => $corporativo ? FueraPresupuesto::pendientes($this->empresa_id) : 0,
            // «Pedidos de alimentación»: pide el responsable que designa el gerente; residente y administradores ven.
            've_alimentacion' => $veAlimentacion = PedidosAlimentacion::veAlgo($this),
            // Los roles de comidas que esperan su aprobación.
            'roles_comidas_pendientes' => $veAlimentacion ? RolComidas::pendientes($this) : 0,
            // Los pedidos de alimentación de su obra con comidas pasadas sin conformidad.
            'conformidades_comida_pendientes' => $veAlimentacion ? ConformidadComidas::pendientes($this) : 0,
            // «Pedidos de hospedaje»: pide el responsable que designa el gerente; residente y administradores ven.
            've_hospedaje' => $veHospedaje = PedidosHospedaje::veAlgo($this),
            // Los pedidos de hospedaje de su obra con noches pasadas sin conformidad.
            'conformidades_hospedaje_pendientes' => $veHospedaje ? ConformidadHospedaje::pendientes($this) : 0,
            // «Valorización de alimentación»: el logístico y el administrador corporativo.
            've_valorizacion_alimentacion' => $veComida = ValorizacionesAlimentacion::ve($this),
            'valorizaciones_alimentacion_pendientes' => $veComida ? ValorizacionesAlimentacion::pendientes($this) : 0,
            // «Valorización de hospedaje»: los mismos.
            've_valorizacion_hospedaje' => $veComida,
            'valorizaciones_hospedaje_pendientes' => $veComida ? ValorizacionesHospedaje::pendientes($this) : 0,
            // «Vales de salida»: trabaja en un área de proyecto cuyo proyecto tiene almacén.
            'pide_vales' => $empleados->contains(fn (Empleado $e) => ValeSalida::almacenesPara($e)->isNotEmpty()),
            // «Autorizar vales»: su área (no siendo digitador) autoriza vales de su proyecto en «Flujo de vales», o tiene vales por autorizar.
            'autoriza_vales' => $empleados->contains(fn (Empleado $e) => ! $e->digitador && ValeFlujo::where('empresa_id', $e->empresa_id)->where('area_id', $e->area_id)
                ->when($e->area?->tipo !== Area::TIPO_CORPORATIVO, fn ($q) => $e->proyecto_id === null ? $q->whereRaw('1 = 0')
                    : $q->where(fn ($w) => $w->where('proyecto_id', $e->proyecto_id)->orWhereIn('proyecto_id', Proyecto::where('proyecto_padre_id', $e->proyecto_id)->select('id'))))
                ->exists()) || ValeSalida::paraAutorizar($this)->where('estado', ValeSalida::POR_AUTORIZAR)->exists()
                || ValeEntrada::paraAutorizar($this)->where('estado', ValeEntrada::POR_AUTORIZAR)->exists(),
            // DIGITADOR en alguno de sus lugares: solo guarda; «Revisar»: es jefe de algún digitador.
            'es_digitador' => $empleados->contains(fn (Empleado $e) => $e->digitador),
            'revisa_digitadores' => $empleados->contains(fn (Empleado $e) => ! $e->digitador && Empleado::where('empresa_id', $e->empresa_id)->where('activo', true)->where('digitador', true)
                ->where('area_id', $e->area_id)->where(fn ($q) => $e->proyecto_id === null ? $q->whereNull('proyecto_id') : $q->where('proyecto_id', $e->proyecto_id))->exists())
                || RequerimientoBorrador::paraRevisar($this)->where('estado', RequerimientoBorrador::BORRADOR)->exists(),
        ];
    }

    /**
     * Da acceso al sistema a un empleado:
     * - si ya hay una cuenta de su empresa con su correo (trabaja en otro
     *   lugar), lo une a esa cuenta: misma clave, ve los dos lugares;
     * - si no, crea la cuenta con una clave temporal.
     * En ambos casos se unen también sus OTROS registros de la empresa con
     * el mismo correo (sin contar el del gerente), para darlo una sola vez.
     * Devuelve [cuenta, clave temporal en texto plano o null si se usó una
     * cuenta que ya existía]. La clave solo se puede mostrar en ese momento.
     *
     * @return array{0: CuentaEmpleado, 1: ?string}
     */
    public static function darAccesoA(Empleado $empleado): array
    {
        $correo = mb_strtolower(trim((string) $empleado->email));

        return DB::transaction(function () use ($empleado, $correo) {
            $cuenta = static::where('email', $correo)->lockForUpdate()->first();

            if ($cuenta && $cuenta->empresa_id !== $empleado->empresa_id) {
                throw new DomainException("El correo {$correo} ya lo usa una cuenta de otra empresa. Registra otro correo para este empleado.");
            }

            $clave = null;
            if (! $cuenta) {
                $clave = Str::password(10, symbols: false);
                $cuenta = new static;
                $cuenta->empresa_id = $empleado->empresa_id;
                $cuenta->email = $correo;
                $cuenta->password = $clave;
                $cuenta->debe_cambiar_password = true;
                $cuenta->save();
            }

            $empleado->cuenta_empleado_id = $cuenta->id;
            $empleado->save();
            $cuenta->unirRegistrosSueltos();

            return [$cuenta, $clave];
        });
    }

    /**
     * Une a esta cuenta los registros de empleado de su empresa con el
     * mismo correo que todavía no tienen acceso (no el del gerente, que
     * entra con su usuario de la empresa). Devuelve cuántos unió.
     */
    public function unirRegistrosSueltos(): int
    {
        return Empleado::where('empresa_id', $this->empresa_id)
            ->whereNull('user_id')
            ->whereNull('cuenta_empleado_id')
            ->whereRaw('lower(email) = ?', [mb_strtolower($this->email)])
            ->update(['cuenta_empleado_id' => $this->id]);
    }

    /**
     * Al guardar la lista de empleados: si un registro sin acceso tiene el
     * correo de una cuenta de su empresa (la persona ya entra al sistema
     * por otro lugar), se une a ella.
     */
    public static function unirSiYaTieneCuenta(Empleado $empleado): void
    {
        if ($empleado->cuenta_empleado_id !== null || $empleado->user_id !== null || empty($empleado->email)) {
            return;
        }
        $cuenta = static::where('email', mb_strtolower(trim($empleado->email)))
            ->where('empresa_id', $empleado->empresa_id)
            ->first();
        if ($cuenta) {
            $empleado->cuenta_empleado_id = $cuenta->id;
            $empleado->save();
        }
    }

    /** Nueva clave temporal (olvido, o no se guardó la primera). Cierra sus sesiones. */
    public function restablecerClave(): string
    {
        $clave = Str::password(10, symbols: false);

        DB::transaction(function () use ($clave) {
            $this->password = $clave;
            $this->debe_cambiar_password = true;
            $this->save();
            $this->tokens()->delete();
        });

        return $clave;
    }

    /**
     * Quita el acceso a la persona en TODOS sus lugares: se sueltan sus
     * registros, se cierran sus sesiones y se elimina la cuenta. (Quitarlo
     * de un solo lugar no serviría: al guardar, el registro se volvería a
     * unir por tener el mismo correo.) Para que deje de entrar por un solo
     * lugar, basta pasarlo a Inactivo ahí.
     */
    public static function quitarAccesoA(Empleado $empleado): void
    {
        DB::transaction(function () use ($empleado) {
            $cuenta = $empleado->cuenta;
            if (! $cuenta) {
                return;
            }
            $cuenta->empleados()->update(['cuenta_empleado_id' => null]);
            $cuenta->tokens()->delete();
            $cuenta->delete();
        });
    }

    /**
     * Los lugares ACTIVOS donde entra con esta cuenta, en texto
     * («Oficina central», «CON001», «PO1 (adicional de CON001)»), para
     * los avisos. La oficina central va primero.
     *
     * @return list<string>
     */
    public function lugaresEnTexto(): array
    {
        return $this->empleadosActivos()
            ->with(['proyecto:id,codigo,proyecto_padre_id', 'proyecto.padre:id,codigo'])
            ->orderByRaw('proyecto_id IS NOT NULL')->orderBy('proyecto_id')->orderBy('id')
            ->get()
            ->map(fn (Empleado $e) => match (true) {
                $e->proyecto === null => 'Oficina central',
                $e->proyecto->padre !== null => "{$e->proyecto->codigo} (adicional de {$e->proyecto->padre->codigo})",
                default => $e->proyecto->codigo,
            })
            ->unique()->values()->all();
    }
}
