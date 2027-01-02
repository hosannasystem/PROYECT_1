<?php

use App\Http\Controllers\AccesoEmpleadoController;
use App\Http\Controllers\AccionTrabajadorController;
use App\Http\Controllers\ActaEquipoController;
use App\Http\Controllers\ActividadControlController;
use App\Http\Controllers\AlmacenController;
use App\Http\Controllers\AprobacionOrdenController;
use App\Http\Controllers\AprobacionOrdenesController;
use App\Http\Controllers\AprobacionPreciosController;
use App\Http\Controllers\AprobacionRequerimientoController;
use App\Http\Controllers\AreaController;
use App\Http\Controllers\Auth\EmpleadoAuthController;
use App\Http\Controllers\Auth\ProveedorAuthController;
use App\Http\Controllers\Auth\StaffAuthController;
use App\Http\Controllers\Auth\TrabajadorAuthController;
use App\Http\Controllers\CentroAdicionalController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\ClientesController;
use App\Http\Controllers\CodificacionAlmacenController;
use App\Http\Controllers\ComprobantesProveedorController;
use App\Http\Controllers\ComprobantesRecibidosController;
use App\Http\Controllers\CondicionPagoController;
use App\Http\Controllers\ConfiguracionRrhhController;
use App\Http\Controllers\ConformidadAlmacenController;
use App\Http\Controllers\ConformidadProveedorController;
use App\Http\Controllers\ConsultaEquipoController;
use App\Http\Controllers\ContratoAlquilerController;
use App\Http\Controllers\ControlGastoController;
use App\Http\Controllers\CorreoEnvioController;
use App\Http\Controllers\CorreoRecepcionController;
use App\Http\Controllers\CotizacionController;
use App\Http\Controllers\CotizacionExcelController;
use App\Http\Controllers\CronogramaController;
use App\Http\Controllers\CuadroHabitacionesController;
use App\Http\Controllers\CuentasEmpresaController;
use App\Http\Controllers\DevolucionConsultaController;
use App\Http\Controllers\DevolucionIngresoController;
use App\Http\Controllers\DevolucionSalidaController;
use App\Http\Controllers\EmpleadoController;
use App\Http\Controllers\EmpresaController;
use App\Http\Controllers\EngraseEquipoController;
use App\Http\Controllers\EnlaceProveedorController;
use App\Http\Controllers\EnvioAlmacenController;
use App\Http\Controllers\EnvioRequerimientoController;
use App\Http\Controllers\EquipoController;
use App\Http\Controllers\EquipoFlujoController;
use App\Http\Controllers\EstadoPersonalController;
use App\Http\Controllers\FaseProyectoController;
use App\Http\Controllers\FichaTrabajadorController;
use App\Http\Controllers\FlujoAprobacionController;
use App\Http\Controllers\FueraPresupuestoController;
use App\Http\Controllers\FuerzaLaboralController;
use App\Http\Controllers\GastoGeneralController;
use App\Http\Controllers\GrupoMaterialController;
use App\Http\Controllers\HistorialTrabajadorController;
use App\Http\Controllers\IngresosController;
use App\Http\Controllers\IngresoTrabajadoresController;
use App\Http\Controllers\InventarioAlmacenController;
use App\Http\Controllers\InventarioFinalController;
use App\Http\Controllers\KardexEppController;
use App\Http\Controllers\MantenimientoEquipoController;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\MaterialExcelController;
use App\Http\Controllers\MiEstadoController;
use App\Http\Controllers\MiFichaTrabajadorController;
use App\Http\Controllers\MiMantenimientoController;
use App\Http\Controllers\MiRoosterController;
use App\Http\Controllers\MisAlmacenesController;
use App\Http\Controllers\MisDatosProveedorController;
use App\Http\Controllers\MisEquiposController;
use App\Http\Controllers\MisHerramientasController;
use App\Http\Controllers\MisParadasController;
use App\Http\Controllers\MisPartesController;
use App\Http\Controllers\MisRequerimientosController;
use App\Http\Controllers\MiTareoController;
use App\Http\Controllers\MonedaController;
use App\Http\Controllers\OperadorEquipoController;
use App\Http\Controllers\OrdenController;
use App\Http\Controllers\OrdenesProveedorController;
use App\Http\Controllers\PagosTesoreriaController;
use App\Http\Controllers\ParadaEquipoController;
use App\Http\Controllers\ParteEquipoController;
use App\Http\Controllers\PedidosAlimentacionController;
use App\Http\Controllers\PedidosHospedajeController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\PlanillaController;
use App\Http\Controllers\PlanillaMensualController;
use App\Http\Controllers\PreciosCotizarController;
use App\Http\Controllers\PreciosProveedorController;
use App\Http\Controllers\PrestamosController;
use App\Http\Controllers\PresupuestoController;
use App\Http\Controllers\PresupuestoCorporativoController;
use App\Http\Controllers\ProgramarPagosController;
use App\Http\Controllers\ProveedorController;
use App\Http\Controllers\ProyectoController;
use App\Http\Controllers\QuienPideController;
use App\Http\Controllers\RecepcionAlmacenController;
use App\Http\Controllers\ReemplazoAprobacionController;
use App\Http\Controllers\RegistroProveedorController;
use App\Http\Controllers\RegistroTrabajadorController;
use App\Http\Controllers\ReporteDiarioController;
use App\Http\Controllers\ReporteObraController;
use App\Http\Controllers\ReportePagosController;
use App\Http\Controllers\RequerimientoAlmacenController;
use App\Http\Controllers\RequerimientoBorradorController;
use App\Http\Controllers\RequerimientoController;
use App\Http\Controllers\RequerimientoPersonalController;
use App\Http\Controllers\RequerimientosProveedorController;
use App\Http\Controllers\ResponsablesAlimentacionController;
use App\Http\Controllers\ResponsablesHospedajeController;
use App\Http\Controllers\RevisionRoosterController;
use App\Http\Controllers\RoboConsultaController;
use App\Http\Controllers\RolComidasController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\RoosterController;
use App\Http\Controllers\RubroProveedorController;
use App\Http\Controllers\SalidaRoboController;
use App\Http\Controllers\StockMaterialesController;
use App\Http\Controllers\TareoController;
use App\Http\Controllers\TerminoOrdenController;
use App\Http\Controllers\TipoCambioController;
use App\Http\Controllers\TipoCompraController;
use App\Http\Controllers\TipoComprobanteController;
use App\Http\Controllers\TipoOrdenController;
use App\Http\Controllers\TipoRequerimientoController;
use App\Http\Controllers\TrabajadorController;
use App\Http\Controllers\TrasladoAlmacenController;
use App\Http\Controllers\TrasladoConsultaController;
use App\Http\Controllers\TrasladoIngresoController;
use App\Http\Controllers\TrasladoSalidaController;
use App\Http\Controllers\UbigeoController;
use App\Http\Controllers\UnidadMedidaController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\ValeAutorizacionController;
use App\Http\Controllers\ValeConfigController;
use App\Http\Controllers\ValeConsultaController;
use App\Http\Controllers\ValeDespachoController;
use App\Http\Controllers\ValeEntradaAutorizacionController;
use App\Http\Controllers\ValeEntradaController;
use App\Http\Controllers\ValeRecepcionController;
use App\Http\Controllers\ValeSalidaController;
use App\Http\Controllers\ValorizacionAlimentacionController;
use App\Http\Controllers\ValorizacionController;
use App\Http\Controllers\ValorizacionesDelProveedorController;
use App\Http\Controllers\ValorizacionHospedajeController;
use App\Http\Controllers\ValorizacionProveedorController;
use App\Http\Controllers\ValorizacionProveedorFlujoController;
use App\Http\Controllers\VerKardexEppController;
use App\Http\Controllers\VerTareoController;
use Illuminate\Support\Facades\Route;

Route::get('/ping', fn () => response()->json(['data' => 'pong']));

Route::prefix('auth/staff')->group(function () {
    Route::post('/login', [StaffAuthController::class, 'login']);

    Route::middleware(['auth:sanctum', 'actor:staff'])->group(function () {
        Route::get('/user', [StaffAuthController::class, 'user']);
        Route::post('/logout', [StaffAuthController::class, 'logout']);
        Route::put('/perfil', [StaffAuthController::class, 'actualizarPerfil']);
    });
});

Route::prefix('auth/empleado')->group(function () {
    Route::post('/login', [EmpleadoAuthController::class, 'login']);

    Route::middleware(['auth:sanctum', 'actor:empleado'])->group(function () {
        Route::get('/empleado', [EmpleadoAuthController::class, 'empleado']);
        Route::post('/logout', [EmpleadoAuthController::class, 'logout']);
        Route::put('/password', [EmpleadoAuthController::class, 'cambiarPassword']);
    });
});

// Registro del proveedor con el link de Logística: público (sin usuario),
// solo con el token del link. Con límite de intentos por minuto.
Route::get('/registro-proveedor/{token}', [RegistroProveedorController::class, 'ver'])->middleware('throttle:ver-registro-proveedor');
Route::post('/registro-proveedor/{token}', [RegistroProveedorController::class, 'registrar'])->middleware('throttle:registro-proveedor');

// Registro del trabajador con el link de Recursos Humanos: público (sin usuario).
Route::get('/registro-trabajador/{token}', [RegistroTrabajadorController::class, 'ver'])->middleware('throttle:ver-registro-trabajador');
Route::post('/registro-trabajador/{token}', [RegistroTrabajadorController::class, 'registrar'])->middleware('throttle:registro-trabajador');

// Trabajadores: entran con DNI + clave (cuenta aprobada por Recursos
// Humanos). Antes de seguir cambian la clave temporal (si RRHH les dio una)
// y aceptan los mensajes de condiciones (actor:trabajador lo revisa).
Route::prefix('auth/trabajador')->group(function () {
    Route::post('/login', [TrabajadorAuthController::class, 'login'])->middleware('throttle:login-trabajador');

    Route::middleware(['auth:sanctum', 'actor:trabajador'])->group(function () {
        Route::get('/trabajador', [TrabajadorAuthController::class, 'trabajador']);
        Route::post('/logout', [TrabajadorAuthController::class, 'logout']);
        Route::put('/password', [TrabajadorAuthController::class, 'cambiarPassword']);
    });
});
Route::middleware(['auth:sanctum', 'actor:trabajador'])->prefix('trabajador')->group(function () {
    Route::get('/mensajes', [TrabajadorAuthController::class, 'mensajes']);
    Route::post('/mensajes/aceptar', [TrabajadorAuthController::class, 'aceptarMensajes']);
    // «Mi ficha»: la llena hasta la conformidad de RRHH; PDF solo con la ficha completa.
    Route::get('/ficha', [MiFichaTrabajadorController::class, 'ver']);
    Route::put('/ficha', [MiFichaTrabajadorController::class, 'guardar']);
    Route::get('/requisitos', [MiFichaTrabajadorController::class, 'requisitos']);
    // «Mi tareo»: ve su fila de cada mes y justifica sus faltas dentro del plazo.
    Route::get('/tareo', [MiTareoController::class, 'index']);
    Route::get('/tareo/{tareo}', [MiTareoController::class, 'ver'])->whereNumber('tareo');
    Route::post('/tareo/{tareo}/justificar', [MiTareoController::class, 'justificar'])->whereNumber('tareo');
    Route::post('/justificaciones/{justificacion}/mensajes', [MiTareoController::class, 'escribir'])->whereNumber('justificacion');
    // «Mis herramientas»: lo que tiene a su cargo y lo que ya devolvió, solo ver.
    Route::get('/herramientas', [MisHerramientasController::class, 'index']);
    // «Mi estado»: operadores y conductores anotan cuándo están parados.
    Route::get('/estado', [MiEstadoController::class, 'index']);
    Route::post('/estado', [MiEstadoController::class, 'store']);
    Route::put('/estado/{estado}/fin', [MiEstadoController::class, 'finalizar'])->whereNumber('estado');
    Route::put('/estado/{estado}/varios-dias', [MiEstadoController::class, 'variosDias'])->whereNumber('estado');
    // «Mis equipos»: el operador recibe y entrega los que tiene asignados.
    Route::get('/equipos', [MisEquiposController::class, 'index']);
    Route::post('/equipos/{asignacion}/recibir', [MisEquiposController::class, 'recibir'])->whereNumber('asignacion');
    Route::post('/equipos/recepcion/{recepcion}/entregar', [MisEquiposController::class, 'entregar'])->whereNumber('recepcion');
    // «Partes diarios» del equipo que maneja.
    Route::get('/partes', [MisPartesController::class, 'index']);
    Route::post('/partes', [MisPartesController::class, 'empezar']);
    Route::get('/partes/{parte}', [MisPartesController::class, 'ver'])->whereNumber('parte');
    Route::get('/partes/{parte}/pdf', [MisPartesController::class, 'pdf'])->whereNumber('parte');
    Route::put('/partes/{parte}', [MisPartesController::class, 'guardar'])->whereNumber('parte');
    Route::post('/partes/{parte}/aceptar', [MisPartesController::class, 'aceptar'])->whereNumber('parte');
    Route::delete('/partes/{parte}', [MisPartesController::class, 'borrar'])->whereNumber('parte');
    // «Mantenimiento»: cronograma de su equipo y reporte en trabajo.
    Route::get('/mantenimiento', [MiMantenimientoController::class, 'index']);
    Route::post('/mantenimiento/reportes', [MiMantenimientoController::class, 'reportar']);
    Route::put('/mantenimiento/reportes/{reporte}', [MiMantenimientoController::class, 'corregir'])->whereNumber('reporte');
    Route::delete('/mantenimiento/reportes/{reporte}', [MiMantenimientoController::class, 'borrar'])->whereNumber('reporte');
    // «Paradas de equipo»: la hoja de parada del equipo que maneja.
    Route::get('/paradas', [MisParadasController::class, 'index']);
    Route::post('/paradas', [MisParadasController::class, 'empezar']);
    Route::get('/paradas/{parada}', [MisParadasController::class, 'ver'])->whereNumber('parada');
    Route::put('/paradas/{parada}', [MisParadasController::class, 'guardar'])->whereNumber('parada');
    Route::post('/paradas/{parada}/aceptar', [MisParadasController::class, 'aceptar'])->whereNumber('parada');
    Route::delete('/paradas/{parada}', [MisParadasController::class, 'borrar'])->whereNumber('parada');
    // «Mi rooster»: ve su fila de cada rooster (cualquier estado), solo ver.
    Route::get('/rooster', [MiRoosterController::class, 'index']);
    Route::get('/rooster/{rooster}', [MiRoosterController::class, 'ver'])->whereNumber('rooster');
    Route::get('/ficha/pdf/{tipo}', [MiFichaTrabajadorController::class, 'pdf'])->whereIn('tipo', ['ficha', 'induccion', 'pensionario', 'domicilio', 'quinta', 'todos']);
});

// Proveedores: entran con RUC + clave (una cuenta por empresa) y ven y
// corrigen sus datos generales y sus cuentas bancarias.
Route::prefix('auth/proveedor')->group(function () {
    Route::post('/login', [ProveedorAuthController::class, 'login'])->middleware('throttle:login-proveedor');

    Route::middleware(['auth:sanctum', 'actor:proveedor'])->group(function () {
        Route::get('/proveedor', [ProveedorAuthController::class, 'proveedor']);
        Route::post('/logout', [ProveedorAuthController::class, 'logout']);
        Route::put('/password', [ProveedorAuthController::class, 'cambiarPassword']);
    });
});
Route::middleware(['auth:sanctum', 'actor:proveedor'])->prefix('proveedor')->group(function () {
    Route::get('/mis-datos', [MisDatosProveedorController::class, 'ver']);
    Route::put('/mis-datos', [MisDatosProveedorController::class, 'guardarDatos']);
    Route::put('/mis-cuentas', [MisDatosProveedorController::class, 'guardarCuentas']);
    // «Pedidos de alimentación»: escribe el rol de alimentación y lo envía para aprobación.
    Route::get('/alimentacion', [RolComidasController::class, 'index']);
    Route::put('/alimentacion/{pedido}/rol', [RolComidasController::class, 'guardar'])->whereNumber('pedido');
    Route::get('/alimentacion/{pedido}/pdf', [RolComidasController::class, 'pdf'])->whereNumber('pedido');
    // «Pedidos de hospedaje»: escribe el número de cada habitación y quién duerme en ella.
    Route::get('/hospedaje', [CuadroHabitacionesController::class, 'index']);
    Route::get('/hospedaje/cuadro', [CuadroHabitacionesController::class, 'periodo']);
    Route::put('/hospedaje/{pedido}/cuadro', [CuadroHabitacionesController::class, 'guardar'])->whereNumber('pedido');
    Route::get('/hospedaje/{pedido}/pdf', [CuadroHabitacionesController::class, 'pdf'])->whereNumber('pedido');
    Route::get('/hospedaje/valorizaciones', [CuadroHabitacionesController::class, 'valorizaciones']);
    Route::post('/hospedaje/valorizaciones/{valorizacion}/responder', [CuadroHabitacionesController::class, 'responder'])->whereNumber('valorizacion');
    Route::get('/hospedaje/valorizaciones/{valorizacion}/{formato}', [CuadroHabitacionesController::class, 'valorizacionDocumento'])->whereNumber('valorizacion')->whereIn('formato', ['pdf', 'excel']);
    Route::get('/alimentacion/valorizaciones', [RolComidasController::class, 'valorizaciones']);
    Route::post('/alimentacion/valorizaciones/{valorizacion}/responder', [RolComidasController::class, 'responder'])->whereNumber('valorizacion');
    Route::get('/alimentacion/valorizaciones/{valorizacion}/pdf', [RolComidasController::class, 'valorizacionPdf'])->whereNumber('valorizacion');
    // «Precios a cotizar» (Bloque D): listas que Logística le envió.
    Route::get('/cotizaciones', [PreciosCotizarController::class, 'index']);
    Route::get('/cotizaciones/{cotizacion}', [PreciosCotizarController::class, 'show'])->whereNumber('cotizacion');
    Route::put('/cotizaciones/{cotizacion}/precios', [PreciosCotizarController::class, 'guardar'])->whereNumber('cotizacion');
    Route::get('/cotizaciones/{cotizacion}/excel', [PreciosCotizarController::class, 'excel'])->whereNumber('cotizacion');
    Route::post('/cotizaciones/{cotizacion}/importar', [PreciosCotizarController::class, 'importar'])->whereNumber('cotizacion');
    // «Requerimientos pendientes por atender» (Bloque E1): solo sus productos.
    Route::get('/requerimientos', [RequerimientosProveedorController::class, 'index']);
    Route::get('/requerimientos/{requerimiento}', [RequerimientosProveedorController::class, 'show'])->whereNumber('requerimiento');
    Route::post('/requerimientos/{requerimiento}/atender', [RequerimientosProveedorController::class, 'atender'])->whereNumber('requerimiento');
    Route::post('/requerimientos/{requerimiento}/observar', [RequerimientosProveedorController::class, 'observar'])->whereNumber('requerimiento');
    Route::get('/requerimientos/{requerimiento}/pdf', [RequerimientosProveedorController::class, 'pdf'])->whereNumber('requerimiento');
    // «Mis órdenes» (Bloque E2): las órdenes que Logística le envió.
    Route::get('/ordenes', [OrdenesProveedorController::class, 'index']);
    Route::get('/ordenes/{orden}', [OrdenesProveedorController::class, 'show'])->whereNumber('orden');
    Route::get('/ordenes/{orden}/pdf', [OrdenesProveedorController::class, 'pdf'])->whereNumber('orden');
    // «Mis comprobantes» (Bloque E3): registrar, corregir, enviar (correo con PDF/XML a Correos de recepción) y anular.
    // Valorizaciones de sus equipos que le envió el logístico: las aprueba o las observa.
    Route::get('/valorizaciones', [ValorizacionesDelProveedorController::class, 'index']);
    Route::get('/valorizaciones/{valorizacion}', [ValorizacionesDelProveedorController::class, 'show'])->whereNumber('valorizacion');
    Route::get('/valorizaciones/{valorizacion}/pdf', [ValorizacionesDelProveedorController::class, 'pdf'])->whereNumber('valorizacion');
    Route::post('/valorizaciones/{valorizacion}/responder', [ValorizacionesDelProveedorController::class, 'responder'])->whereNumber('valorizacion');

    Route::get('/comprobantes/opciones', [ComprobantesProveedorController::class, 'opciones']);
    Route::get('/comprobantes/ordenes', [ComprobantesProveedorController::class, 'ordenes']);
    Route::get('/comprobantes', [ComprobantesProveedorController::class, 'index']);
    Route::post('/comprobantes', [ComprobantesProveedorController::class, 'store']);
    Route::get('/comprobantes/{comprobante}', [ComprobantesProveedorController::class, 'show'])->whereNumber('comprobante');
    Route::put('/comprobantes/{comprobante}', [ComprobantesProveedorController::class, 'update'])->whereNumber('comprobante');
    Route::delete('/comprobantes/{comprobante}', [ComprobantesProveedorController::class, 'destroy'])->whereNumber('comprobante');
    Route::post('/comprobantes/{comprobante}/enviar', [ComprobantesProveedorController::class, 'enviar'])->whereNumber('comprobante');
    Route::post('/comprobantes/{comprobante}/anular', [ComprobantesProveedorController::class, 'anular'])->whereNumber('comprobante');
    // «Conformidad de material recepcionado en almacén» (Bloque F): lo que vio el almacén y los reingresos.
    Route::get('/conformidad/opciones', [ConformidadProveedorController::class, 'opciones']);
    Route::get('/conformidad', [ConformidadProveedorController::class, 'index']);
    Route::put('/conformidad/{item}/reingreso', [ConformidadProveedorController::class, 'guardar'])->whereNumber('item');
    Route::delete('/conformidad/{item}/reingreso', [ConformidadProveedorController::class, 'borrar'])->whereNumber('item');
    Route::post('/conformidad/{item}/reingreso/enviar', [ConformidadProveedorController::class, 'enviar'])->whereNumber('item');
});

// A partir de acá: el dominio real del sistema va bajo /empleado (actor
// "empleado", self-service) y /staff (actor "staff", gestión/aprobación),
// con permisos puntuales via Spatie, igual al patrón usado en usuarios/roles.

// Empleado: almacenes de los que es responsable (su área debe tener el
// módulo Almacén; si no, 403).
Route::middleware(['auth:sanctum', 'actor:empleado'])->group(function () {
    Route::get('/empleado/almacenes', [MisAlmacenesController::class, 'index']);
});

Route::middleware(['auth:sanctum', 'actor:staff', 'permission:usuarios.administrar'])->group(function () {
    Route::post('/staff/usuarios', [UserController::class, 'store']);
    Route::put('/staff/usuarios/{user}', [UserController::class, 'update']);
    Route::delete('/staff/usuarios/{user}', [UserController::class, 'destroy']);
    Route::get('/staff/usuarios', [UserController::class, 'index']);
});

Route::middleware(['auth:sanctum', 'actor:staff', 'permission:usuarios.administrar|roles.administrar'])->group(function () {
    Route::get('/staff/roles', [RoleController::class, 'index']);
});

Route::middleware(['auth:sanctum', 'actor:staff', 'permission:roles.administrar'])->group(function () {
    Route::post('/staff/roles', [RoleController::class, 'store']);
    Route::put('/staff/roles/{role}', [RoleController::class, 'update']);
    Route::delete('/staff/roles/{role}', [RoleController::class, 'destroy']);
    Route::get('/staff/permisos', [PermissionController::class, 'index']);
});

// Empresas: solo el Super Admin (empresas.administrar es exclusivo suyo).
// No hay DELETE a propósito: las empresas se desactivan, no se borran.
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:empresas.administrar'])->group(function () {
    Route::get('/staff/empresas', [EmpresaController::class, 'index']);
    Route::post('/staff/empresas', [EmpresaController::class, 'store']);
    Route::get('/staff/empresas/{empresa}', [EmpresaController::class, 'show']);
    Route::put('/staff/empresas/{empresa}', [EmpresaController::class, 'update']);
    Route::post('/staff/empresas/{empresa}/logo', [EmpresaController::class, 'actualizarLogo']);
    Route::delete('/staff/empresas/{empresa}/logo', [EmpresaController::class, 'eliminarLogo']);
    Route::patch('/staff/empresas/{empresa}/estado', [EmpresaController::class, 'cambiarEstado']);
    Route::post('/staff/empresas/{empresa}/gerente/restablecer-password', [EmpresaController::class, 'restablecerPasswordGerente']);
});

// Proyectos y adicionales de la empresa del usuario (gerente).
// Se guardan por lote (pantalla tipo Excel). No hay DELETE a propósito.
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:proyectos.administrar'])->group(function () {
    Route::get('/staff/proyectos/modalidades', [ProyectoController::class, 'modalidades']);
    Route::get('/staff/proyectos/estados', [ProyectoController::class, 'estados']);
    Route::get('/staff/proyectos', [ProyectoController::class, 'index']);
    Route::get('/staff/proyectos/pdf', [ProyectoController::class, 'pdf']);
    Route::get('/staff/proyectos/{proyecto}/adicionales/pdf', [ProyectoController::class, 'adicionalesPdf']);
    Route::put('/staff/proyectos/lote', [ProyectoController::class, 'guardarLote']);
    Route::get('/staff/proyectos/{proyecto}/adicionales', [ProyectoController::class, 'adicionales']);
});

// Áreas de la empresa (dos listas: corporativo / proyecto). La lista la
// ve también quien carga empleados; cambiarla, solo areas.administrar.
// No hay DELETE a propósito: las áreas se desactivan.
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:areas.administrar|empleados.administrar'])->group(function () {
    Route::get('/staff/areas', [AreaController::class, 'index']);
});
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:areas.administrar'])->group(function () {
    Route::post('/staff/areas', [AreaController::class, 'store']);
    Route::put('/staff/areas/{area}', [AreaController::class, 'update']);
    Route::patch('/staff/areas/{area}/estado', [AreaController::class, 'cambiarEstado']);
    Route::put('/staff/areas/{area}/modulos', [AreaController::class, 'cambiarModulos']);
    Route::put('/staff/areas/{area}/codigo', [AreaController::class, 'cambiarCodigo']);
});

// Empleados de la empresa: corporativos (sin ?proyecto) o de un proyecto
// o adicional (?proyecto=ID). Se guardan por lote. No hay DELETE a
// propósito: quien sale queda Inactivo y guarda su historia.
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:empleados.administrar'])->group(function () {
    Route::get('/staff/empleados', [EmpleadoController::class, 'index']);
    Route::get('/staff/empleados/lugares', [EmpleadoController::class, 'lugares']);
    Route::get('/staff/empleados/pdf', [EmpleadoController::class, 'pdf']);
    Route::put('/staff/empleados/lote', [EmpleadoController::class, 'guardarLote']);
    // Acceso al sistema (cuenta con correo + clave temporal).
    Route::post('/staff/empleados/{empleado}/acceso', [AccesoEmpleadoController::class, 'dar']);
    Route::post('/staff/empleados/{empleado}/acceso/restablecer', [AccesoEmpleadoController::class, 'restablecer']);
    Route::delete('/staff/empleados/{empleado}/acceso', [AccesoEmpleadoController::class, 'quitar']);
});

// Almacenes de la empresa: de proyecto (obra), sede central y tránsito
// (?tipo=...). Se guardan por lote. No hay DELETE a propósito: un
// almacén que ya no se usa se pasa a «Cerrado».
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:almacenes.administrar'])->group(function () {
    Route::get('/staff/almacenes/estados', [AlmacenController::class, 'estados']);
    Route::get('/staff/almacenes/proyectos', [AlmacenController::class, 'proyectos']);
    Route::get('/staff/almacenes/responsables', [AlmacenController::class, 'responsables']);
    Route::get('/staff/almacenes', [AlmacenController::class, 'index']);
    Route::put('/staff/almacenes/lote', [AlmacenController::class, 'guardarLote']);
    Route::get('/staff/almacenes/{almacen}/historial-responsables', [AlmacenController::class, 'historialResponsables'])->whereNumber('almacen');
});

// Tipos de orden de la empresa (COMPRA, SERVICIO, MANTENIMIENTO...). Se
// guardan por lote. No hay DELETE a propósito: se desactivan.
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:tipos_orden.administrar'])->group(function () {
    Route::get('/staff/tipos-orden', [TipoOrdenController::class, 'index']);
    Route::put('/staff/tipos-orden/lote', [TipoOrdenController::class, 'guardarLote']);
    Route::get('/staff/rubros-proveedor', [RubroProveedorController::class, 'index']);
    Route::put('/staff/rubros-proveedor/lote', [RubroProveedorController::class, 'guardarLote']);
});

// Lo mismo para los empleados cuya área tiene el módulo Logística: misma
// lógica y misma empresa (la de su cuenta).
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:logistica'])->group(function () {
    Route::get('/empleado/tipos-orden', [TipoOrdenController::class, 'index']);
    Route::put('/empleado/tipos-orden/lote', [TipoOrdenController::class, 'guardarLote']);
    Route::get('/empleado/rubros-proveedor', [RubroProveedorController::class, 'index']);
    Route::put('/empleado/rubros-proveedor/lote', [RubroProveedorController::class, 'guardarLote']);
});

// Tipos de comprobante de la empresa (FACTURA, BOLETA, RECIBO POR
// HONORARIOS, OTROS...). Por ahora solo el gerente; más adelante los
// usarán Contabilidad y Logística. Se guardan por lote. No hay DELETE a
// propósito: se desactivan.
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:tipos_comprobante.administrar'])->group(function () {
    Route::get('/staff/tipos-comprobante', [TipoComprobanteController::class, 'index']);
    Route::put('/staff/tipos-comprobante/lote', [TipoComprobanteController::class, 'guardarLote']);
});

// Monedas de la empresa (PEN, USD...). Por ahora solo el gerente; más
// adelante las usarán Contabilidad y Logística. Se guardan por lote. No
// hay DELETE a propósito: se desactivan.
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:monedas.administrar'])->group(function () {
    Route::get('/staff/monedas', [MonedaController::class, 'index']);
    Route::put('/staff/monedas/lote', [MonedaController::class, 'guardarLote']);
});

// Correos que reciben las facturas y guías de los proveedores (más
// adelante Logística les enviará el XML y el PDF). Los administran el
// gerente y los empleados con el módulo Logística, con la misma lógica.
// Se guardan por lote. No hay DELETE a propósito: se desactivan.
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:correos_recepcion.administrar'])->group(function () {
    Route::get('/staff/correos-recepcion', [CorreoRecepcionController::class, 'index']);
    Route::put('/staff/correos-recepcion/lote', [CorreoRecepcionController::class, 'guardarLote']);
});
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:logistica'])->group(function () {
    Route::get('/empleado/correos-recepcion', [CorreoRecepcionController::class, 'index']);
    Route::put('/empleado/correos-recepcion/lote', [CorreoRecepcionController::class, 'guardarLote']);
});

// «Conformidad de almacén» de solo lectura (Bloque F): el gerente y los
// empleados con el módulo Administración ven cómo llegó cada producto.
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:almacenes.administrar'])->group(function () {
    Route::get('/staff/conformidad-almacen', [ConformidadAlmacenController::class, 'index']);
});
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:administracion'])->group(function () {
    Route::get('/empleado/conformidad-almacen', [ConformidadAlmacenController::class, 'index']);
});

// «Correo de envío» (Bloque E1): la cuenta Gmail de la empresa con la que
// el sistema envía los requerimientos a los proveedores. Solo el gerente.
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:correo_envio.administrar'])->prefix('staff/correo-envio')->group(function () {
    Route::get('/', [CorreoEnvioController::class, 'show']);
    Route::put('/', [CorreoEnvioController::class, 'guardar']);
    Route::delete('/', [CorreoEnvioController::class, 'quitar']);
    Route::post('/probar', [CorreoEnvioController::class, 'probar'])->middleware('throttle:5,1');
});

// Fases de proyecto de la empresa (ESTUDIO, EJECUCIÓN, LIQUIDACIÓN...).
// Por ahora solo el gerente; más adelante también Residencia y
// Administración. Se guardan por lote. No hay DELETE a propósito: se
// desactivan.
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:fases_proyecto.administrar'])->group(function () {
    Route::get('/staff/fases-proyecto', [FaseProyectoController::class, 'index']);
    Route::put('/staff/fases-proyecto/lote', [FaseProyectoController::class, 'guardarLote']);
});

// Tipo de cambio de la empresa (soles por 1 dólar, uno por día), por
// mes (?mes=AAAA-MM). Se guarda por lote. No hay DELETE a propósito: se
// corrige.
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:tipos_cambio.administrar'])->group(function () {
    Route::get('/staff/tipos-cambio', [TipoCambioController::class, 'index']);
    Route::put('/staff/tipos-cambio/lote', [TipoCambioController::class, 'guardarLote']);
});
// Lo mismo para los empleados cuya área tiene Logística, Contabilidad o Tesorería:
// misma lógica y misma empresa (la de su cuenta).
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:logistica,contabilidad,tesoreria'])->group(function () {
    Route::get('/empleado/tipos-cambio', [TipoCambioController::class, 'index']);
    Route::put('/empleado/tipos-cambio/lote', [TipoCambioController::class, 'guardarLote']);
});

// Tipos de requerimiento de la empresa (SERVICIOS, MATERIALES...), cada
// uno con el tipo de orden que genera. Se guardan por lote. No hay
// DELETE a propósito: se desactivan.
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:tipos_requerimiento.administrar'])->group(function () {
    Route::get('/staff/tipos-requerimiento', [TipoRequerimientoController::class, 'index']);
    Route::put('/staff/tipos-requerimiento/lote', [TipoRequerimientoController::class, 'guardarLote']);
});
// Lo mismo para los empleados cuya área tiene Logística o Administración.
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:logistica,administracion'])->group(function () {
    Route::get('/empleado/tipos-requerimiento', [TipoRequerimientoController::class, 'index']);
    Route::put('/empleado/tipos-requerimiento/lote', [TipoRequerimientoController::class, 'guardarLote']);
});

// Tipos de compra de la empresa (ACTIVOS FIJOS, MERCADERÍAS, BIENES
// INMUEBLES...). Se guardan por lote. No hay DELETE a propósito: se
// desactivan.
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:tipos_compra.administrar'])->group(function () {
    Route::get('/staff/tipos-compra', [TipoCompraController::class, 'index']);
    Route::put('/staff/tipos-compra/lote', [TipoCompraController::class, 'guardarLote']);
});
// Lo mismo para los empleados cuya área tiene Administración.
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:administracion'])->group(function () {
    Route::get('/empleado/tipos-compra', [TipoCompraController::class, 'index']);
    Route::put('/empleado/tipos-compra/lote', [TipoCompraController::class, 'guardarLote']);
});

// Listas de apoyo del catálogo de materiales: unidades de medida y grupos
// de material. Solo las administran los empleados con Logística. Se
// guardan por lote. No hay DELETE a propósito: se desactivan.
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:logistica'])->group(function () {
    Route::get('/empleado/unidades-medida', [UnidadMedidaController::class, 'index']);
    Route::put('/empleado/unidades-medida/lote', [UnidadMedidaController::class, 'guardarLote']);
    Route::get('/empleado/grupos-material', [GrupoMaterialController::class, 'index']);
    Route::put('/empleado/grupos-material/lote', [GrupoMaterialController::class, 'guardarLote']);
});

// Catálogo de materiales. Logística lo administra (guardar por lote y
// eliminar mientras no se haya usado); el gerente (materiales.ver),
// Administración y Almacén (paso 8 «ver catálogo») solo lo ven y lo descargan.
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:materiales.ver'])->group(function () {
    Route::get('/staff/materiales', [MaterialController::class, 'index']);
    Route::get('/staff/materiales/excel', [MaterialController::class, 'excel']);
});
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:logistica,administracion,almacen'])->group(function () {
    Route::get('/empleado/materiales', [MaterialController::class, 'index']);
    Route::get('/empleado/materiales/excel', [MaterialController::class, 'excel']);
});
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:logistica'])->group(function () {
    Route::put('/empleado/materiales/lote', [MaterialController::class, 'guardarLote']);
    Route::delete('/empleado/materiales/{id}', [MaterialController::class, 'eliminar'])->whereNumber('id');
    // Subir desde Excel (hoja 1.2): plantilla y revisión/guardado del archivo.
    Route::get('/empleado/materiales/modelo', [MaterialExcelController::class, 'modelo']);
    Route::post('/empleado/materiales/importar', [MaterialExcelController::class, 'importar']);
});

// Proveedores (Bloque B de Logística). Logística crea los links para que
// cada proveedor se registre, ve la relación y cambia su estado (aprobar,
// inactivo); el gerente (proveedores.ver) y Administración solo ven y
// descargan en Excel.
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:proveedores.ver'])->group(function () {
    Route::get('/staff/proveedores', [ProveedorController::class, 'index']);
    Route::get('/staff/proveedores/excel', [ProveedorController::class, 'excel']);
});
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:logistica,administracion'])->group(function () {
    Route::get('/empleado/proveedores', [ProveedorController::class, 'index']);
    Route::get('/empleado/proveedores/excel', [ProveedorController::class, 'excel']);
});
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:logistica'])->group(function () {
    Route::patch('/empleado/proveedores/{id}/estado', [ProveedorController::class, 'cambiarEstado'])->whereNumber('id');
    Route::put('/empleado/proveedores/{id}/rubros', [ProveedorController::class, 'guardarRubros'])->whereNumber('id');

    Route::get('/empleado/enlaces-proveedor', [EnlaceProveedorController::class, 'index']);
    Route::post('/empleado/enlaces-proveedor', [EnlaceProveedorController::class, 'crear']);
    Route::patch('/empleado/enlaces-proveedor/{id}', [EnlaceProveedorController::class, 'actualizar'])->whereNumber('id');
    Route::delete('/empleado/enlaces-proveedor/{id}', [EnlaceProveedorController::class, 'eliminar'])->whereNumber('id');
});

// Listas de ubicación (ubigeo INEI) para los desplegables de cualquier formulario.
foreach (['staff' => 'ubigeo', 'empleado' => 'empleado/ubigeo', 'trabajador' => 'trabajador/ubigeo'] as $actor => $prefijo) {
    Route::middleware(['auth:sanctum', "actor:$actor"])->prefix($prefijo)->group(function () {
        Route::get('/departamentos', [UbigeoController::class, 'departamentos']);
        Route::get('/departamentos/{departamento}/provincias', [UbigeoController::class, 'provincias']);
        Route::get('/provincias/{provincia}/distritos', [UbigeoController::class, 'distritos']);
    });
}

// Aprobación de requerimientos (Bloque C): el gerente configura quién
// aprueba (flujo de 1 a 3 niveles) y los reemplazos por ausencia.
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:aprobaciones.administrar'])->group(function () {
    Route::get('/staff/flujos-aprobacion', [FlujoAprobacionController::class, 'index']);
    Route::put('/staff/flujos-aprobacion', [FlujoAprobacionController::class, 'guardar']);
    Route::delete('/staff/flujos-aprobacion/{flujo}', [FlujoAprobacionController::class, 'eliminar']);
    // Precios de proveedores (Bloque D): quién los aprueba.
    Route::get('/staff/aprobacion-precios', [AprobacionPreciosController::class, 'index']);
    Route::put('/staff/aprobacion-precios', [AprobacionPreciosController::class, 'guardar']);
    // Órdenes de compra y servicio (Bloque E2): quién las aprueba.
    Route::get('/staff/aprobacion-ordenes', [AprobacionOrdenesController::class, 'index']);
    Route::put('/staff/aprobacion-ordenes', [AprobacionOrdenesController::class, 'guardar']);
    // Equipos: quién aprueba los partes diarios y las hojas de parada de cada proyecto (A, B o C).
    Route::get('/staff/aprobacion-equipos', [EquipoFlujoController::class, 'index']);
    Route::put('/staff/aprobacion-equipos/{proyecto}', [EquipoFlujoController::class, 'guardar'])->whereNumber('proyecto');
    Route::put('/staff/aprobacion-equipos/{proyecto}/correo', [EquipoFlujoController::class, 'guardarCorreo'])->whereNumber('proyecto');
    // Valorización a proveedores: quién la elabora y quién la aprueba en cada proyecto (A a E).
    Route::get('/staff/flujo-valorizacion-proveedor', [ValorizacionProveedorFlujoController::class, 'index']);
    Route::put('/staff/flujo-valorizacion-proveedor/{proyecto}', [ValorizacionProveedorFlujoController::class, 'guardar'])->whereNumber('proyecto');
    // Responsable de alimentación: quién pide la comida del personal de cada obra y quién aprueba el rol.
    Route::get('/staff/responsables-alimentacion', [ResponsablesAlimentacionController::class, 'index']);
    Route::put('/staff/responsables-alimentacion/{proyecto}/{cual}', [ResponsablesAlimentacionController::class, 'guardarFlujo'])->whereNumber('proyecto')->whereIn('cual', ['rol', 'valorizacion']);
    Route::put('/staff/responsables-alimentacion/{proyecto}', [ResponsablesAlimentacionController::class, 'guardar'])->whereNumber('proyecto');
    // Responsable de hospedaje: quién pide las habitaciones del personal de cada obra.
    Route::get('/staff/responsables-hospedaje', [ResponsablesHospedajeController::class, 'index']);
    Route::put('/staff/responsables-hospedaje/{proyecto}/valorizacion', [ResponsablesHospedajeController::class, 'guardarFlujo'])->whereNumber('proyecto');
    Route::put('/staff/responsables-hospedaje/{proyecto}', [ResponsablesHospedajeController::class, 'guardar'])->whereNumber('proyecto');
    Route::get('/staff/reemplazos-aprobacion', [ReemplazoAprobacionController::class, 'index']);
    Route::post('/staff/reemplazos-aprobacion', [ReemplazoAprobacionController::class, 'store']);
    Route::put('/staff/reemplazos-aprobacion/{reemplazo}', [ReemplazoAprobacionController::class, 'update']);
    Route::delete('/staff/reemplazos-aprobacion/{reemplazo}', [ReemplazoAprobacionController::class, 'destroy']);
});

// Requerimientos del empleado (Bloque C): cualquier empleado con acceso
// pide desde uno de sus lugares de trabajo; ve los suyos y los anula
// mientras estén pendientes de aprobación.
// El gerente, desde /staff, pide lo que dejó para él en «Quién puede pedir».
foreach (['empleado' => ['actor:empleado'], 'staff' => ['actor:staff', 'permission:requerimientos.aprobar']] as $quien => $permisos) {
    Route::middleware(['auth:sanctum', ...$permisos])->prefix("$quien/mis-requerimientos")->group(function () {
        Route::get('/opciones', [MisRequerimientosController::class, 'opciones']);
        Route::get('/materiales', [MisRequerimientosController::class, 'materiales']);
        Route::get('/partidas', [MisRequerimientosController::class, 'partidas']);
        Route::get('/gastos', [MisRequerimientosController::class, 'gastos']);
        Route::get('/centros', [MisRequerimientosController::class, 'centros']);
        Route::get('/corporativos', [MisRequerimientosController::class, 'corporativos']);
        Route::get('/partidas/{partida}', [MisRequerimientosController::class, 'insumos'])->whereNumber('partida');
        Route::get('/', [MisRequerimientosController::class, 'index']);
        Route::post('/', [MisRequerimientosController::class, 'store']);
        Route::get('/{requerimiento}', [MisRequerimientosController::class, 'show'])->whereNumber('requerimiento');
        Route::post('/{requerimiento}/anular', [MisRequerimientosController::class, 'anular'])->whereNumber('requerimiento');
        Route::get('/{requerimiento}/pdf', [MisRequerimientosController::class, 'pdf'])->whereNumber('requerimiento');
    });
}

// Bandeja «Por aprobar» (Bloque C): el gerente y los empleados a los que
// les toca un nivel (o lo reemplazan). Qué ve cada uno lo decide
// App\Services\AprobacionRequerimientos.
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:requerimientos.aprobar'])->prefix('staff/por-aprobar')->group(function () {
    Route::get('/resumen', [AprobacionRequerimientoController::class, 'resumen']);
    Route::get('/', [AprobacionRequerimientoController::class, 'index']);
    Route::get('/{requerimiento}', [AprobacionRequerimientoController::class, 'show'])->whereNumber('requerimiento');
    Route::post('/{requerimiento}/aprobar', [AprobacionRequerimientoController::class, 'aprobar'])->whereNumber('requerimiento');
    Route::post('/{requerimiento}/rechazar', [AprobacionRequerimientoController::class, 'rechazar'])->whereNumber('requerimiento');
    Route::get('/{requerimiento}/pdf', [AprobacionRequerimientoController::class, 'pdf'])->whereNumber('requerimiento');
});
Route::middleware(['auth:sanctum', 'actor:empleado'])->prefix('empleado/por-aprobar')->group(function () {
    Route::get('/resumen', [AprobacionRequerimientoController::class, 'resumen']);
    Route::get('/', [AprobacionRequerimientoController::class, 'index']);
    Route::get('/{requerimiento}', [AprobacionRequerimientoController::class, 'show'])->whereNumber('requerimiento');
    Route::post('/{requerimiento}/aprobar', [AprobacionRequerimientoController::class, 'aprobar'])->whereNumber('requerimiento');
    Route::post('/{requerimiento}/rechazar', [AprobacionRequerimientoController::class, 'rechazar'])->whereNumber('requerimiento');
    Route::get('/{requerimiento}/pdf', [AprobacionRequerimientoController::class, 'pdf'])->whereNumber('requerimiento');
});

// Todos los requerimientos de la empresa (Bloque C): el gerente
// (requerimientos.ver) y Administración ven; el gerente y el administrador
// corporativo comentan; Logística además los envía a proveedores.
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:requerimientos.ver'])->prefix('staff/requerimientos')->group(function () {
    Route::get('/opciones', [RequerimientoController::class, 'opciones']);
    Route::get('/', [RequerimientoController::class, 'index']);
    Route::get('/{requerimiento}', [RequerimientoController::class, 'show'])->whereNumber('requerimiento');
    Route::get('/{requerimiento}/pdf', [RequerimientoController::class, 'pdf'])->whereNumber('requerimiento');
    // Bloque E1: comentario del gerente o del administrador corporativo.
    Route::post('/{requerimiento}/comentarios', [RequerimientoController::class, 'comentar'])->whereNumber('requerimiento');
});
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:logistica,administracion'])->prefix('empleado/requerimientos')->group(function () {
    Route::get('/opciones', [RequerimientoController::class, 'opciones']);
    Route::get('/', [RequerimientoController::class, 'index']);
    Route::get('/{requerimiento}', [RequerimientoController::class, 'show'])->whereNumber('requerimiento');
    Route::get('/{requerimiento}/pdf', [RequerimientoController::class, 'pdf'])->whereNumber('requerimiento');
    // Bloque E1: comentario del gerente o del administrador corporativo.
    Route::post('/{requerimiento}/comentarios', [RequerimientoController::class, 'comentar'])->whereNumber('requerimiento');
});
// «Requerimientos del proyecto» del almacenero (Almacén, paso 1.2): ve los
// de las áreas del proyecto de su almacén de obra, los corporativos si tiene
// el de sede central y los que le mandaron a sus almacenes; ve y comenta.
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:almacen'])->prefix('empleado/requerimientos-almacen')->group(function () {
    Route::get('/opciones', [RequerimientoAlmacenController::class, 'opciones']);
    Route::get('/', [RequerimientoAlmacenController::class, 'index']);
    Route::get('/{requerimiento}', [RequerimientoAlmacenController::class, 'show'])->whereNumber('requerimiento');
    Route::get('/{requerimiento}/pdf', [RequerimientoAlmacenController::class, 'pdf'])->whereNumber('requerimiento');
    Route::post('/{requerimiento}/comentarios', [RequerimientoAlmacenController::class, 'comentar'])->whereNumber('requerimiento');
});
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:logistica'])->prefix('empleado/requerimientos')->group(function () {
    // Bloque E1: enviar a proveedores (el seguimiento lo calcula el sistema).
    Route::get('/proveedores', [EnvioRequerimientoController::class, 'proveedores']);
    Route::get('/{requerimiento}/envio', [EnvioRequerimientoController::class, 'show'])->whereNumber('requerimiento');
    Route::post('/{requerimiento}/enviar', [EnvioRequerimientoController::class, 'enviar'])->whereNumber('requerimiento');
    Route::put('/{requerimiento}/orden-momento', [EnvioRequerimientoController::class, 'ordenMomento'])->whereNumber('requerimiento');
    Route::post('/{requerimiento}/envios/{envio}/whatsapp', [EnvioRequerimientoController::class, 'whatsapp'])->whereNumber(['requerimiento', 'envio']);
    Route::post('/{requerimiento}/envios/{envio}/correo', [EnvioRequerimientoController::class, 'correo'])->whereNumber(['requerimiento', 'envio']);
});

// Listas para cotizar (Bloque D): Logística arma la lista, la guarda y la
// envía a proveedores aprobados.
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:logistica'])->prefix('empleado/cotizaciones')->group(function () {
    Route::get('/opciones', [CotizacionController::class, 'opciones']);
    Route::get('/materiales', [CotizacionController::class, 'materiales']);
    Route::get('/pendientes', [CotizacionController::class, 'pendientes']);
    Route::get('/plantilla', [CotizacionExcelController::class, 'plantilla']);
    Route::post('/importar', [CotizacionExcelController::class, 'importar']);
    Route::get('/', [CotizacionController::class, 'index']);
    Route::post('/', [CotizacionController::class, 'store']);
    Route::get('/{cotizacion}', [CotizacionController::class, 'show'])->whereNumber('cotizacion');
    Route::put('/{cotizacion}', [CotizacionController::class, 'update'])->whereNumber('cotizacion');
    Route::delete('/{cotizacion}', [CotizacionController::class, 'destroy'])->whereNumber('cotizacion');
    Route::post('/{cotizacion}/enviar', [CotizacionController::class, 'enviar'])->whereNumber('cotizacion');
    Route::post('/{cotizacion}/anular', [CotizacionController::class, 'anular'])->whereNumber('cotizacion');
});

// «Precios de proveedor»: el gerente (permiso precios.aprobar), el
// administrador corporativo y Logística (el controlador revisa quién es).
foreach ([
    ['staff/precios-proveedor', ['auth:sanctum', 'actor:staff', 'permission:precios.aprobar']],
    ['empleado/precios-proveedor', ['auth:sanctum', 'actor:empleado']],
] as [$prefijo, $middleware]) {
    Route::middleware($middleware)->prefix($prefijo)->group(function () {
        Route::get('/resumen', [PreciosProveedorController::class, 'resumen']);
        Route::get('/proveedores', [PreciosProveedorController::class, 'proveedores']);
        Route::get('/proveedores/{proveedor}/listas', [PreciosProveedorController::class, 'listasDeProveedor'])->whereNumber('proveedor');
        Route::get('/listas', [PreciosProveedorController::class, 'listas']);
        Route::get('/listas/{cotizacion}/proveedores/{proveedor}', [PreciosProveedorController::class, 'detalle'])->whereNumber(['cotizacion', 'proveedor']);
        Route::get('/listas/{cotizacion}/comparativo', [PreciosProveedorController::class, 'comparativo'])->whereNumber('cotizacion');
        Route::get('/historial', [PreciosProveedorController::class, 'historial']);
        Route::post('/decidir', [PreciosProveedorController::class, 'decidir']);
    });
}

// Órdenes de compra y servicio (Bloque E2): Logística escribe los términos y
// condiciones de cada tipo de orden y la lista de condiciones de pago.
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:logistica'])->group(function () {
    Route::get('/empleado/terminos-orden', [TerminoOrdenController::class, 'index']);
    Route::put('/empleado/terminos-orden/{tipoOrden}', [TerminoOrdenController::class, 'guardar'])->whereNumber('tipoOrden');
    Route::get('/empleado/condiciones-pago', [CondicionPagoController::class, 'index']);
    Route::put('/empleado/condiciones-pago/lote', [CondicionPagoController::class, 'guardarLote']);
    Route::delete('/empleado/condiciones-pago/{id}', [CondicionPagoController::class, 'eliminar'])->whereNumber('id');
});

// «Elaborar orden» (Bloque E2): Logística genera las órdenes con los
// productos que el proveedor atendió, las corrige, las manda a aprobar y
// las anula.
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:logistica'])->prefix('empleado/ordenes')->group(function () {
    Route::get('/opciones', [OrdenController::class, 'opciones']);
    Route::get('/por-generar', [OrdenController::class, 'porGenerar']);
    Route::get('/preparar/{envio}', [OrdenController::class, 'preparar'])->whereNumber('envio');
    Route::get('/preparar-valorizacion/{valorizacion}', [OrdenController::class, 'prepararValorizacion'])->whereNumber('valorizacion');
    Route::post('/valorizacion/{valorizacion}', [OrdenController::class, 'storeValorizacion'])->whereNumber('valorizacion');
    Route::get('/preparar-alimentacion/{valorizacion}', [OrdenController::class, 'prepararAlimentacion'])->whereNumber('valorizacion');
    Route::post('/alimentacion/{valorizacion}', [OrdenController::class, 'storeAlimentacion'])->whereNumber('valorizacion');
    Route::get('/preparar-hospedaje/{valorizacion}', [OrdenController::class, 'prepararHospedaje'])->whereNumber('valorizacion');
    Route::post('/hospedaje/{valorizacion}', [OrdenController::class, 'storeHospedaje'])->whereNumber('valorizacion');
    Route::get('/preparar-recibido/{envioAlmacen}', [OrdenController::class, 'prepararRecibido'])->whereNumber('envioAlmacen');
    Route::get('/', [OrdenController::class, 'index']);
    Route::post('/', [OrdenController::class, 'store']);
    Route::get('/{orden}', [OrdenController::class, 'show'])->whereNumber('orden');
    Route::put('/{orden}', [OrdenController::class, 'update'])->whereNumber('orden');
    Route::post('/{orden}/enviar-aprobacion', [OrdenController::class, 'enviarAprobacion'])->whereNumber('orden');
    Route::post('/{orden}/anular', [OrdenController::class, 'anular'])->whereNumber('orden');
    Route::get('/{orden}/pdf', [OrdenController::class, 'pdf'])->whereNumber('orden');
    Route::post('/{orden}/enviar-proveedor', [OrdenController::class, 'enviarProveedor'])->whereNumber('orden');
    Route::post('/{orden}/correo', [OrdenController::class, 'correo'])->whereNumber('orden');
    Route::post('/{orden}/whatsapp', [OrdenController::class, 'whatsapp'])->whereNumber('orden');
});

// «Envío a almacén» (Bloque F): Logística manda al almacén el material de
// una orden enviada al proveedor, con la guía (PDF por correo, no se guarda).
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:logistica'])->prefix('empleado/envios-almacen')->group(function () {
    Route::get('/opciones', [EnvioAlmacenController::class, 'opciones']);
    Route::get('/ordenes', [EnvioAlmacenController::class, 'ordenes']);
    Route::get('/preparar/{orden}', [EnvioAlmacenController::class, 'preparar'])->whereNumber('orden');
    // Requerimientos con la orden «después de recibir».
    Route::get('/sin-orden', [EnvioAlmacenController::class, 'sinOrden']);
    Route::get('/preparar-sin-orden/{requerimientoEnvio}', [EnvioAlmacenController::class, 'prepararSinOrden'])->whereNumber('requerimientoEnvio');
    Route::post('/', [EnvioAlmacenController::class, 'store']);
    Route::get('/{envio}', [EnvioAlmacenController::class, 'show'])->whereNumber('envio');
    Route::put('/{envio}', [EnvioAlmacenController::class, 'update'])->whereNumber('envio');
    Route::delete('/{envio}', [EnvioAlmacenController::class, 'destroy'])->whereNumber('envio');
    Route::post('/{envio}/enviar', [EnvioAlmacenController::class, 'enviar'])->whereNumber('envio');
    Route::post('/{envio}/anular', [EnvioAlmacenController::class, 'anular'])->whereNumber('envio');
    Route::post('/{envio}/items/{item}/cerrar-faltante', [EnvioAlmacenController::class, 'cerrarFaltante'])->whereNumber(['envio', 'item']);
});

// «Movimiento entre almacenes», parte del logístico: pide llevar material del
// stock de un almacén a otro (con requerimiento de referencia), ve el estado
// y anula mientras no salió.
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:logistica'])->prefix('empleado/traslados-almacen')->group(function () {
    Route::get('/opciones', [TrasladoAlmacenController::class, 'opciones']);
    Route::get('/stock', [TrasladoAlmacenController::class, 'stock']);
    Route::get('/requerimientos', [TrasladoAlmacenController::class, 'requerimientos']);
    Route::get('/', [TrasladoAlmacenController::class, 'index']);
    Route::get('/excel', [TrasladoAlmacenController::class, 'excel']);
    Route::get('/devoluciones', [DevolucionConsultaController::class, 'index']);
    Route::get('/devoluciones/excel', [DevolucionConsultaController::class, 'excel']);
    Route::get('/robos', [RoboConsultaController::class, 'index']);
    Route::get('/robos/excel', [RoboConsultaController::class, 'excel']);
    Route::post('/', [TrasladoAlmacenController::class, 'store']);
    Route::post('/items/{item}/anular', [TrasladoAlmacenController::class, 'anular'])->whereNumber('item');
});

// «Movimiento entre almacenes», parte del responsable del almacén de origen:
// aprueba o rechaza lo que pidió el logístico, digita la guía y envía (elige
// de qué filas del stock sale). Solo los almacenes a su cargo.
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:almacen'])->prefix('empleado/traslados-salida')->group(function () {
    Route::get('/opciones', [TrasladoSalidaController::class, 'opciones']);
    Route::get('/', [TrasladoSalidaController::class, 'index']);
    Route::post('/{item}/aprobar', [TrasladoSalidaController::class, 'aprobar'])->whereNumber('item');
    Route::post('/{item}/rechazar', [TrasladoSalidaController::class, 'rechazar'])->whereNumber('item');
    Route::get('/{item}/filas', [TrasladoSalidaController::class, 'filas'])->whereNumber('item');
    Route::post('/{item}/enviar', [TrasladoSalidaController::class, 'enviar'])->whereNumber('item');
});

// «Otros ingresos de material»: el responsable del almacén de destino recibe lo
// que llega de otro almacén (cantidad, ubicación, conforme, agregar almacén).
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:almacen'])->prefix('empleado/traslados-ingreso')->group(function () {
    Route::get('/opciones', [TrasladoIngresoController::class, 'opciones']);
    Route::get('/', [TrasladoIngresoController::class, 'index']);
    Route::post('/recibir', [TrasladoIngresoController::class, 'recibir']);
});

// «Salida de material entre almacenes»: el responsable del almacén de obra
// devuelve lo prestado al almacén que lo prestó (elige cuánto, de qué fila, guía
// de salida) y anula mientras está en ruta. Solo los almacenes a su cargo.
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:almacen'])->prefix('empleado/devoluciones-salida')->group(function () {
    Route::get('/opciones', [DevolucionSalidaController::class, 'opciones']);
    Route::get('/prestamos', [DevolucionSalidaController::class, 'prestamos']);
    Route::get('/', [DevolucionSalidaController::class, 'index']);
    Route::post('/', [DevolucionSalidaController::class, 'store']);
    Route::post('/{item}/anular', [DevolucionSalidaController::class, 'anular'])->whereNumber('item');
});

// «Salida de material de almacén por caso de robo o extravío»: el responsable
// del almacén (obra o sede) elige una fila de su stock y da SALIDA (baja al
// instante, sin aprobación); anula con motivo. Solo los almacenes a su cargo.
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:almacen'])->prefix('empleado/salidas-robo')->group(function () {
    Route::get('/opciones', [SalidaRoboController::class, 'opciones']);
    Route::get('/stock', [SalidaRoboController::class, 'stock']);
    Route::get('/', [SalidaRoboController::class, 'index']);
    Route::post('/', [SalidaRoboController::class, 'store']);
    Route::post('/{salida}/anular', [SalidaRoboController::class, 'anular'])->whereNumber('salida');
});

// «Entrada de material entre almacenes»: el responsable del almacén que prestó
// recibe lo devuelto (guía de entrada, ubicación en almacén de sede, conforme,
// agregar almacén, comentario).
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:almacen'])->prefix('empleado/devoluciones-ingreso')->group(function () {
    Route::get('/opciones', [DevolucionIngresoController::class, 'opciones']);
    Route::get('/', [DevolucionIngresoController::class, 'index']);
    Route::post('/recibir', [DevolucionIngresoController::class, 'recibir']);
});

// «Movimiento entre almacenes» solo para ver, con Excel: residente y
// administradores (los almacenes de su proyecto; el corporativo, todos) y el
// gerente (todos). El controlador decide qué ve cada uno.
Route::middleware(['auth:sanctum', 'actor:empleado'])->prefix('empleado/traslados-consulta')->group(function () {
    Route::get('/opciones', [TrasladoConsultaController::class, 'opciones']);
    Route::get('/', [TrasladoConsultaController::class, 'index']);
    Route::get('/excel', [TrasladoConsultaController::class, 'excel']);
    Route::get('/devoluciones', [DevolucionConsultaController::class, 'index']);
    Route::get('/devoluciones/excel', [DevolucionConsultaController::class, 'excel']);
    Route::get('/robos', [RoboConsultaController::class, 'index']);
    Route::get('/robos/excel', [RoboConsultaController::class, 'excel']);
});
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:almacenes.administrar'])->prefix('staff/traslados-consulta')->group(function () {
    Route::get('/opciones', [TrasladoConsultaController::class, 'opciones']);
    Route::get('/', [TrasladoConsultaController::class, 'index']);
    Route::get('/excel', [TrasladoConsultaController::class, 'excel']);
    Route::get('/devoluciones', [DevolucionConsultaController::class, 'index']);
    Route::get('/devoluciones/excel', [DevolucionConsultaController::class, 'excel']);
    Route::get('/robos', [RoboConsultaController::class, 'index']);
    Route::get('/robos/excel', [RoboConsultaController::class, 'excel']);
});

// «Agregar requerimiento a almacén» (Bloque F): el responsable del almacén
// recibe lo que mandó el logístico (cantidad, estado, ubicación, OK/FALTANTE)
// y ve el stock. El controlador limita a los almacenes a su cargo.
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:almacen'])->prefix('empleado/recepcion-almacen')->group(function () {
    Route::get('/almacenes', [RecepcionAlmacenController::class, 'almacenes']);
    Route::get('/stock', [RecepcionAlmacenController::class, 'stock']);
    Route::get('/', [RecepcionAlmacenController::class, 'index']);
    Route::get('/{envio}', [RecepcionAlmacenController::class, 'show'])->whereNumber('envio');
    Route::post('/{envio}/recibir', [RecepcionAlmacenController::class, 'recibir'])->whereNumber('envio');
    Route::post('/{envio}/reingresos/{reingreso}/recibir', [RecepcionAlmacenController::class, 'recibirReingreso'])->whereNumber(['envio', 'reingreso']);
});

// «Ver stock de materiales» (Almacén, paso 3): material + área + ubicación.
// Empleados: ?vista=almacen (responsable: además actualiza la ubicación),
// consulta (residente y administradores) o area («Stock de mi área»); el
// controlador decide qué ve cada uno. El gerente: todo, solo ver.
Route::middleware(['auth:sanctum', 'actor:empleado'])->prefix('empleado/stock-materiales')->group(function () {
    Route::get('/opciones', [StockMaterialesController::class, 'opciones']);
    Route::get('/', [StockMaterialesController::class, 'index']);
    Route::get('/historial', [StockMaterialesController::class, 'historial']);
    Route::post('/ubicaciones', [StockMaterialesController::class, 'ubicaciones']);
});
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:almacenes.administrar'])->prefix('staff/stock-materiales')->group(function () {
    Route::get('/opciones', [StockMaterialesController::class, 'opciones']);
    Route::get('/', [StockMaterialesController::class, 'index']);
    Route::get('/historial', [StockMaterialesController::class, 'historial']);
});

// Inventario inicial desde Excel (Almacén, pasos 4-5-6). Empleados: ?vista=almacen
// (responsable: modelo, importar y anular) o consulta (solo ver). El gerente: solo ver.
Route::middleware(['auth:sanctum', 'actor:empleado'])->prefix('empleado/inventario-almacen')->group(function () {
    Route::get('/opciones', [InventarioAlmacenController::class, 'opciones']);
    Route::get('/modelo', [InventarioAlmacenController::class, 'modelo']);
    Route::post('/importar', [InventarioAlmacenController::class, 'importar']);
    Route::get('/', [InventarioAlmacenController::class, 'index']);
    Route::get('/{id}', [InventarioAlmacenController::class, 'show'])->whereNumber('id');
    Route::post('/{id}/anular', [InventarioAlmacenController::class, 'anular'])->whereNumber('id');
});
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:almacenes.administrar'])->prefix('staff/inventario-almacen')->group(function () {
    Route::get('/opciones', [InventarioAlmacenController::class, 'opciones']);
    Route::get('/', [InventarioAlmacenController::class, 'index']);
    Route::get('/{id}', [InventarioAlmacenController::class, 'show'])->whereNumber('id');
});

// Codificación para inventario (Almacén, paso 4). Empleados: ?vista=almacen (responsable:
// codifica, corrige y quita) o consulta (solo ver). El gerente: solo ver.
Route::middleware(['auth:sanctum', 'actor:empleado'])->prefix('empleado/codificacion-almacen')->group(function () {
    Route::get('/opciones', [CodificacionAlmacenController::class, 'opciones']);
    Route::get('/requerimientos', [CodificacionAlmacenController::class, 'requerimientos']);
    Route::get('/pendientes', [CodificacionAlmacenController::class, 'pendientes']);
    Route::post('/', [CodificacionAlmacenController::class, 'codificar']);
    Route::get('/', [CodificacionAlmacenController::class, 'index']);
    Route::put('/{id}', [CodificacionAlmacenController::class, 'corregir'])->whereNumber('id');
    Route::post('/{id}/quitar', [CodificacionAlmacenController::class, 'quitar'])->whereNumber('id');
});
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:almacenes.administrar'])->prefix('staff/codificacion-almacen')->group(function () {
    Route::get('/opciones', [CodificacionAlmacenController::class, 'opciones']);
    Route::get('/', [CodificacionAlmacenController::class, 'index']);
});

// Inventario final (Almacén, paso 7). Empleados: el responsable del almacén lo elabora;
// el residente lo revisa; el administrador corporativo (y el nuevo almacenero en la
// transferencia) lo recibe; todos los que lo ven lo descargan. El controlador revisa quién es.
Route::middleware(['auth:sanctum', 'actor:empleado'])->prefix('empleado/inventario-final')->group(function () {
    Route::get('/opciones', [InventarioFinalController::class, 'opciones']);
    Route::get('/', [InventarioFinalController::class, 'index']);
    Route::post('/', [InventarioFinalController::class, 'store']);
    Route::get('/{id}', [InventarioFinalController::class, 'show'])->whereNumber('id');
    Route::get('/{id}/excel', [InventarioFinalController::class, 'excel'])->whereNumber('id');
    Route::get('/{id}/pdf', [InventarioFinalController::class, 'pdf'])->whereNumber('id');
    Route::put('/{id}/items', [InventarioFinalController::class, 'guardarItems'])->whereNumber('id');
    Route::post('/{id}/actualizar-stock', [InventarioFinalController::class, 'actualizarStock'])->whereNumber('id');
    Route::post('/{id}/enviar', [InventarioFinalController::class, 'enviar'])->whereNumber('id');
    Route::post('/{id}/anular', [InventarioFinalController::class, 'anular'])->whereNumber('id');
    Route::post('/{id}/revisar', [InventarioFinalController::class, 'revisar'])->whereNumber('id');
    Route::post('/{id}/recibir', [InventarioFinalController::class, 'recibir'])->whereNumber('id');
    Route::post('/{id}/devolver', [InventarioFinalController::class, 'devolver'])->whereNumber('id');
});
// Gerente: ve y descarga todos; revisa o devuelve solo si el proyecto no tiene residente.
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:almacenes.administrar'])->prefix('staff/inventario-final')->group(function () {
    Route::get('/', [InventarioFinalController::class, 'index']);
    Route::get('/{id}', [InventarioFinalController::class, 'show'])->whereNumber('id');
    Route::get('/{id}/excel', [InventarioFinalController::class, 'excel'])->whereNumber('id');
    Route::get('/{id}/pdf', [InventarioFinalController::class, 'pdf'])->whereNumber('id');
    Route::post('/{id}/revisar', [InventarioFinalController::class, 'revisar'])->whereNumber('id');
    Route::post('/{id}/devolver', [InventarioFinalController::class, 'devolver'])->whereNumber('id');
});

// Aprobación de órdenes (Bloque E2): el gerente (permiso ordenes.aprobar) y
// el administrador de obra o corporativo (el controlador revisa quién es).
foreach ([
    ['staff/ordenes', ['auth:sanctum', 'actor:staff', 'permission:ordenes.aprobar']],
    ['empleado/aprobacion-ordenes', ['auth:sanctum', 'actor:empleado']],
] as [$prefijo, $middleware]) {
    Route::middleware($middleware)->prefix($prefijo)->group(function () {
        Route::get('/resumen', [AprobacionOrdenController::class, 'resumen']);
        Route::get('/', [AprobacionOrdenController::class, 'index']);
        Route::get('/{orden}', [AprobacionOrdenController::class, 'show'])->whereNumber('orden');
        Route::get('/{orden}/requerimiento-pdf', [AprobacionOrdenController::class, 'requerimientoPdf'])->whereNumber('orden');
        Route::get('/{orden}/pdf', [AprobacionOrdenController::class, 'pdf'])->whereNumber('orden');
        Route::post('/{orden}/aprobar', [AprobacionOrdenController::class, 'aprobar'])->whereNumber('orden');
        Route::post('/{orden}/rechazar', [AprobacionOrdenController::class, 'rechazar'])->whereNumber('orden');
    });
}

// Comprobantes recibidos (Bloque E3): los que enviaron los proveedores.
// Logística, Contabilidad y Administración (el controlador limita al
// administrador de obra a sus proyectos). El gerente no.
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:logistica,contabilidad,administracion'])
    ->prefix('empleado/comprobantes-recibidos')->group(function () {
        Route::get('/', [ComprobantesRecibidosController::class, 'index']);
        Route::get('/{comprobante}', [ComprobantesRecibidosController::class, 'show'])->whereNumber('comprobante');
        Route::get('/{comprobante}/orden-pdf', [ComprobantesRecibidosController::class, 'ordenPdf'])->whereNumber('comprobante');
        Route::post('/{comprobante}/revisar', [ComprobantesRecibidosController::class, 'revisar'])->whereNumber('comprobante');
    });

// «Programar pagos»: Logística pone fecha de pago a los comprobantes que aprobó el administrador.
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:logistica'])->prefix('empleado/programar-pagos')->group(function () {
    Route::get('/', [ProgramarPagosController::class, 'index']);
    Route::put('/{comprobante}', [ProgramarPagosController::class, 'programar'])->whereNumber('comprobante');
    Route::delete('/{comprobante}', [ProgramarPagosController::class, 'quitar'])->whereNumber('comprobante');
    Route::put('/{comprobante}/glosa', [ProgramarPagosController::class, 'glosa'])->whereNumber('comprobante');
});
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:logistica,tesoreria'])->prefix('empleado/programar-pagos')->group(function () {
    Route::get('/{comprobante}/orden-pdf', [ProgramarPagosController::class, 'ordenPdf'])->whereNumber('comprobante');
    Route::get('/{comprobante}/origen-pdf', [ProgramarPagosController::class, 'origenPdf'])->whereNumber('comprobante');
});

// «Cuentas de la empresa»: las crean el gerente y el administrador corporativo; Tesorería las ve y registra movimientos (lo revisa el controlador).
foreach (['empleado' => ['auth:sanctum', 'actor:empleado'], 'staff' => ['auth:sanctum', 'actor:staff', 'permission:proyectos.administrar']] as $actor => $mw) {
    Route::middleware($mw)->prefix("$actor/cuentas-empresa")->group(function () {
        Route::get('/', [CuentasEmpresaController::class, 'index']);
        Route::post('/', [CuentasEmpresaController::class, 'store']);
        Route::put('/{cuenta}', [CuentasEmpresaController::class, 'update'])->whereNumber('cuenta');
        Route::get('/{cuenta}/movimientos', [CuentasEmpresaController::class, 'movimientos'])->whereNumber('cuenta');
        Route::get('/{cuenta}/movimientos/excel', [CuentasEmpresaController::class, 'excel'])->whereNumber('cuenta');
        // Quién puede pasar dinero (y anularlo) lo dice la configuración de la empresa.
        Route::get('/tipo-cambio', [CuentasEmpresaController::class, 'tipoCambio']);
        Route::post('/transferencias', [CuentasEmpresaController::class, 'pasar']);
        Route::post('/movimientos/{movimiento}/anular', [CuentasEmpresaController::class, 'anular'])->whereNumber('movimiento');
    });
    // «Pedidos de alimentación»: pide el responsable que designa el gerente en cada obra; los demás solo ven.
    Route::middleware($mw)->prefix("$actor/pedidos-alimentacion")->group(function () {
        Route::get('/', [PedidosAlimentacionController::class, 'index']);
        Route::get('/opciones', [PedidosAlimentacionController::class, 'opciones']);
        Route::get('/pendientes', [PedidosAlimentacionController::class, 'pendientes']);
        Route::post('/', [PedidosAlimentacionController::class, 'store']);
        Route::put('/{pedido}', [PedidosAlimentacionController::class, 'update'])->whereNumber('pedido');
        Route::post('/{pedido}/anular', [PedidosAlimentacionController::class, 'anular'])->whereNumber('pedido');
        Route::get('/{pedido}/pdf', [PedidosAlimentacionController::class, 'pdf'])->whereNumber('pedido');
        Route::put('/{pedido}/conformidad', [PedidosAlimentacionController::class, 'conformidad'])->whereNumber('pedido');
        Route::post('/{pedido}/rol/aprobar', [PedidosAlimentacionController::class, 'aprobarRol'])->whereNumber('pedido');
        Route::post('/{pedido}/rol/observar', [PedidosAlimentacionController::class, 'observarRol'])->whereNumber('pedido');
    });
    // «Pedidos de hospedaje»: pide el responsable que designa el gerente en cada obra; los demás solo ven.
    Route::middleware($mw)->prefix("$actor/pedidos-hospedaje")->group(function () {
        Route::get('/', [PedidosHospedajeController::class, 'index']);
        Route::get('/opciones', [PedidosHospedajeController::class, 'opciones']);
        Route::post('/', [PedidosHospedajeController::class, 'store']);
        Route::put('/{pedido}', [PedidosHospedajeController::class, 'update'])->whereNumber('pedido');
        Route::post('/{pedido}/anular', [PedidosHospedajeController::class, 'anular'])->whereNumber('pedido');
        Route::get('/{pedido}/pdf', [PedidosHospedajeController::class, 'pdf'])->whereNumber('pedido');
        Route::put('/{pedido}/conformidad', [PedidosHospedajeController::class, 'conformidad'])->whereNumber('pedido');
    });
    // «Valorización de hospedaje»: quién elabora y aprueba lo revisa el servicio; el precio sale de «Precios de proveedor».
    Route::middleware($mw)->prefix("$actor/valorizacion-hospedaje")->group(function () {
        Route::get('/', [ValorizacionHospedajeController::class, 'index']);
        Route::get('/pendientes', [ValorizacionHospedajeController::class, 'pendientes']);
        Route::post('/calcular', [ValorizacionHospedajeController::class, 'calcular']);
        Route::post('/', [ValorizacionHospedajeController::class, 'enviar']);
        Route::get('/{valorizacion}', [ValorizacionHospedajeController::class, 'show'])->whereNumber('valorizacion');
        Route::get('/{valorizacion}/{formato}', [ValorizacionHospedajeController::class, 'documento'])->whereNumber('valorizacion')->whereIn('formato', ['pdf', 'excel']);
        Route::post('/{valorizacion}/{accion}', [ValorizacionHospedajeController::class, 'accion'])->whereNumber('valorizacion')->whereIn('accion', ['reenviar', 'aprobar', 'devolver', 'anular']);
    });
    // «Valorización de alimentación» y sus precios: quién elabora, aprueba y registra lo revisa el servicio.
    Route::middleware($mw)->prefix("$actor/valorizacion-alimentacion")->group(function () {
        Route::get('/', [ValorizacionAlimentacionController::class, 'index']);
        Route::get('/pendientes', [ValorizacionAlimentacionController::class, 'pendientes']);
        Route::get('/precios', [ValorizacionAlimentacionController::class, 'precios']);
        Route::post('/precios', [ValorizacionAlimentacionController::class, 'guardarPrecio']);
        Route::put('/precios/{precio}', [ValorizacionAlimentacionController::class, 'guardarPrecio'])->whereNumber('precio');
        Route::delete('/precios/{precio}', [ValorizacionAlimentacionController::class, 'quitarPrecio'])->whereNumber('precio');
        Route::post('/calcular', [ValorizacionAlimentacionController::class, 'calcular']);
        Route::post('/', [ValorizacionAlimentacionController::class, 'enviar']);
        Route::get('/{valorizacion}', [ValorizacionAlimentacionController::class, 'show'])->whereNumber('valorizacion');
        Route::get('/{valorizacion}/{formato}', [ValorizacionAlimentacionController::class, 'documento'])->whereNumber('valorizacion')->whereIn('formato', ['pdf', 'excel']);
        Route::post('/{valorizacion}/{accion}', [ValorizacionAlimentacionController::class, 'accion'])->whereNumber('valorizacion')->whereIn('accion', ['reenviar', 'aprobar', 'devolver', 'anular']);
    });
    // «Clientes», «Ingresos» y «Préstamos»: quién los registra lo dice la configuración de ingresos (lo revisa el controlador).
    Route::middleware($mw)->prefix("$actor/clientes")->group(function () {
        Route::get('/', [ClientesController::class, 'index']);
        Route::post('/', [ClientesController::class, 'store']);
        Route::put('/{cliente}', [ClientesController::class, 'update'])->whereNumber('cliente');
    });
    Route::middleware($mw)->prefix("$actor/ingresos")->group(function () {
        Route::get('/', [IngresosController::class, 'index']);
        Route::get('/excel', [IngresosController::class, 'excel']);
        Route::get('/clientes', [IngresosController::class, 'clientes']);
        Route::post('/', [IngresosController::class, 'store']);
        Route::put('/{ingreso}', [IngresosController::class, 'update'])->whereNumber('ingreso');
        Route::post('/{ingreso}/anular', [IngresosController::class, 'anular'])->whereNumber('ingreso');
        Route::get('/{ingreso}/pagos', [IngresosController::class, 'pagos'])->whereNumber('ingreso');
        Route::post('/{ingreso}/pagos', [IngresosController::class, 'pagar'])->whereNumber('ingreso');
        Route::post('/{ingreso}/pagos/{pago}/anular', [IngresosController::class, 'anularPago'])->whereNumber(['ingreso', 'pago']);
    });
    Route::middleware($mw)->prefix("$actor/prestamos")->group(function () {
        Route::get('/', [PrestamosController::class, 'index']);
        Route::get('/excel', [PrestamosController::class, 'excel']);
        Route::get('/opciones', [PrestamosController::class, 'opciones']);
        // «Deuda a prestamistas», en «Pagos por realizar».
        Route::get('/cuotas', [PrestamosController::class, 'cuotas']);
        Route::get('/cuotas/excel', [PrestamosController::class, 'cuotasExcel']);
        Route::get('/cuotas/pdf', [PrestamosController::class, 'cuotasPdf']);
        Route::post('/', [PrestamosController::class, 'store']);
        Route::get('/{prestamo}', [PrestamosController::class, 'show'])->whereNumber('prestamo');
        Route::put('/{prestamo}', [PrestamosController::class, 'update'])->whereNumber('prestamo');
        Route::post('/{prestamo}/anular', [PrestamosController::class, 'anular'])->whereNumber('prestamo');
        Route::post('/{prestamo}/cuotas/{numero}/pagar', [PrestamosController::class, 'pagar'])->whereNumber(['prestamo', 'numero']);
        Route::post('/{prestamo}/cuotas/{numero}/anular', [PrestamosController::class, 'anularPago'])->whereNumber(['prestamo', 'numero']);
    });
    // «Reporte de pagos»: también Contabilidad (lo revisa el controlador).
    Route::middleware($mw)->prefix("$actor/reporte-pagos")->group(function () {
        Route::get('/', [ReportePagosController::class, 'index']);
        Route::get('/pdf', [ReportePagosController::class, 'pdf']);
        Route::get('/excel', [ReportePagosController::class, 'excel']);
    });
}
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:tesoreria'])->prefix('empleado/cuentas-empresa')->group(function () {
    Route::post('/{cuenta}/movimientos', [CuentasEmpresaController::class, 'mover'])->whereNumber('cuenta');
    Route::post('/{cuenta}/movimientos/importar', [CuentasEmpresaController::class, 'importar'])->whereNumber('cuenta');
    Route::put('/movimientos/{clase}/{movimiento}', [CuentasEmpresaController::class, 'completar'])->whereIn('clase', ['mano', 'pago'])->whereNumber('movimiento');
});
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:proyectos.administrar'])->group(function () {
    Route::put('staff/cuentas-empresa/transferencias/quien', [CuentasEmpresaController::class, 'configurar']);
    Route::put('staff/clientes/quien', [ClientesController::class, 'configurar']);
});

// «Pagos por realizar»: Tesorería paga lo programado o lo reprograma.
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:tesoreria'])->prefix('empleado/tesoreria/pagos')->group(function () {
    Route::get('/', [PagosTesoreriaController::class, 'index']);
    Route::get('/pdf', [PagosTesoreriaController::class, 'pdf']);
    Route::get('/excel', [PagosTesoreriaController::class, 'excel']);
    Route::get('/pagados/excel', [PagosTesoreriaController::class, 'excelPagados']);
    Route::get('/{comprobante}/cuentas', [PagosTesoreriaController::class, 'cuentas'])->whereNumber('comprobante');
    Route::post('/{comprobante}/reprogramar', [PagosTesoreriaController::class, 'reprogramar'])->whereNumber('comprobante');
    Route::post('/{comprobante}/pagar', [PagosTesoreriaController::class, 'pagar'])->whereNumber('comprobante');
    Route::post('/{comprobante}/anular/{tipo}', [PagosTesoreriaController::class, 'anular'])->whereNumber('comprobante')->whereIn('tipo', ['proveedor', 'detraccion']);
});

// «Presupuesto base» (formato S10) de cada proyecto y adicional. Empleados:
// Control de proyecto (su proyecto y sus adicionales), el Control de proyecto
// corporativo y el administrador corporativo (todos) lo importan desde Excel, lo modifican y lo descargan;
// el controlador revisa quién puede. El residente de obra y el gerente solo ven y descargan.
Route::middleware(['auth:sanctum', 'actor:empleado'])->prefix('empleado/cronogramas')->group(function () {
    Route::get('/{proyecto}', [CronogramaController::class, 'show'])->whereNumber('proyecto');
    Route::get('/{proyecto}/modelo', [CronogramaController::class, 'modelo'])->whereNumber('proyecto');
    Route::post('/{proyecto}/importar', [CronogramaController::class, 'importar'])->whereNumber('proyecto');
    Route::post('/{proyecto}/modificar', [CronogramaController::class, 'modificar'])->whereNumber('proyecto');
    Route::post('/{proyecto}/conformidad', [CronogramaController::class, 'conformar'])->whereNumber('proyecto');
    Route::delete('/{proyecto}', [CronogramaController::class, 'eliminar'])->whereNumber('proyecto');
});
Route::middleware(['auth:sanctum', 'actor:empleado'])->prefix('empleado/valorizaciones')->group(function () {
    Route::get('/{proyecto}', [ValorizacionController::class, 'show'])->whereNumber('proyecto');
    Route::post('/{proyecto}', [ValorizacionController::class, 'guardar'])->whereNumber('proyecto');
    Route::put('/{proyecto}/{valorizacion}', [ValorizacionController::class, 'guardar'])->whereNumber(['proyecto', 'valorizacion']);
    Route::delete('/{proyecto}/{valorizacion}', [ValorizacionController::class, 'quitar'])->whereNumber(['proyecto', 'valorizacion']);
    Route::get('/{proyecto}/{valorizacion}/{formato}', [ValorizacionController::class, 'documento'])->whereNumber(['proyecto', 'valorizacion'])->whereIn('formato', ['excel', 'pdf']);
    Route::get('/{proyecto}/montos', [ValorizacionController::class, 'montos'])->whereNumber('proyecto');
    Route::get('/{proyecto}/{valorizacion}/montos/{formato}', [ValorizacionController::class, 'documentoMontos'])->whereNumber(['proyecto', 'valorizacion'])->whereIn('formato', ['excel', 'pdf']);
    Route::post('/{proyecto}/condiciones', [ValorizacionController::class, 'condiciones'])->whereNumber('proyecto');
    foreach (['ajustar', 'otros', 'pago', 'cerrar', 'reabrir', 'revisar', 'retirar'] as $accion) {
        Route::post("/{proyecto}/{valorizacion}/$accion", [ValorizacionController::class, $accion])->whereNumber(['proyecto', 'valorizacion']);
    }
});

// «Contratos de alquiler» de equipos: los digitan el administrador corporativo y el gerente (el controlador revisa quién).
foreach (['empleado' => ['auth:sanctum', 'actor:empleado'], 'staff' => ['auth:sanctum', 'actor:staff', 'permission:proyectos.administrar']] as $actor => $mw) {
    Route::middleware($mw)->prefix("$actor/contratos-alquiler")->group(function () {
        Route::get('/opciones', [ContratoAlquilerController::class, 'opciones']);
        Route::get('/{proyecto}', [ContratoAlquilerController::class, 'ver'])->whereNumber('proyecto');
        Route::post('/{proyecto}', [ContratoAlquilerController::class, 'guardar'])->whereNumber('proyecto');
        Route::put('/{proyecto}/{contrato}', [ContratoAlquilerController::class, 'guardar'])->whereNumber(['proyecto', 'contrato']);
        Route::delete('/{proyecto}/{contrato}', [ContratoAlquilerController::class, 'quitar'])->whereNumber(['proyecto', 'contrato']);
    });
}

// «Valorización de equipos» (a proveedores): quién la elabora y aprueba lo dice la opción A a E del proyecto (el servicio lo revisa).
foreach (['empleado' => ['auth:sanctum', 'actor:empleado'], 'staff' => ['auth:sanctum', 'actor:staff', 'permission:proyectos.administrar']] as $actor => $mw) {
    Route::middleware($mw)->prefix("$actor/valorizaciones-equipos")->group(function () {
        Route::get('/opciones', [ValorizacionProveedorController::class, 'opciones']);
        Route::get('/{proyecto}', [ValorizacionProveedorController::class, 'lista'])->whereNumber('proyecto');
        Route::get('/{proyecto}/nueva/{contrato}', [ValorizacionProveedorController::class, 'nueva'])->whereNumber(['proyecto', 'contrato']);
        Route::post('/{proyecto}/calcular', [ValorizacionProveedorController::class, 'calcular'])->whereNumber('proyecto');
        Route::post('/{proyecto}', [ValorizacionProveedorController::class, 'guardar'])->whereNumber('proyecto');
        Route::get('/{proyecto}/{valorizacion}', [ValorizacionProveedorController::class, 'ver'])->whereNumber(['proyecto', 'valorizacion']);
        Route::put('/{proyecto}/{valorizacion}', [ValorizacionProveedorController::class, 'guardar'])->whereNumber(['proyecto', 'valorizacion']);
        Route::delete('/{proyecto}/{valorizacion}', [ValorizacionProveedorController::class, 'quitar'])->whereNumber(['proyecto', 'valorizacion']);
        Route::get('/{proyecto}/{valorizacion}/{formato}', [ValorizacionProveedorController::class, 'archivo'])->whereNumber(['proyecto', 'valorizacion'])->whereIn('formato', ['pdf', 'excel']);
        Route::post('/{proyecto}/{valorizacion}/proveedor', [ValorizacionProveedorController::class, 'proveedor'])->whereNumber(['proyecto', 'valorizacion']);
        Route::post('/{proyecto}/{valorizacion}/{accion}', [ValorizacionProveedorController::class, 'accion'])->whereNumber(['proyecto', 'valorizacion'])->whereIn('accion', ['enviar', 'aprobar', 'devolver', 'anular']);
    });
}

// «Planillas»: las sube el administrador corporativo; el gerente solo ve, y Recursos Humanos solo la quincenal.
foreach (['empleado' => ['auth:sanctum', 'actor:empleado'], 'staff' => ['auth:sanctum', 'actor:staff', 'permission:empleados.administrar']] as $actor => $mw) {
    Route::middleware($mw)->prefix("$actor/planillas")->group(function () {
        Route::get('/opciones', [PlanillaController::class, 'opciones']);
        Route::get('/{proyecto}', [PlanillaController::class, 'show'])->whereNumber('proyecto');
        Route::get('/{proyecto}/horas', [PlanillaController::class, 'horas'])->whereNumber('proyecto');
        Route::get('/{proyecto}/mensual', [PlanillaMensualController::class, 'show'])->whereNumber('proyecto');
    });
}
Route::middleware(['auth:sanctum', 'actor:empleado'])->prefix('empleado/planillas')->group(function () {
    Route::get('/{proyecto}/modelo', [PlanillaController::class, 'modelo'])->whereNumber('proyecto');
    Route::post('/{proyecto}/importar', [PlanillaController::class, 'importar'])->whereNumber('proyecto');
    Route::delete('/{proyecto}/{planilla}', [PlanillaController::class, 'quitar'])->whereNumber(['proyecto', 'planilla']);
    Route::get('/{proyecto}/mensual/modelo', [PlanillaMensualController::class, 'modelo'])->whereNumber('proyecto');
    Route::post('/{proyecto}/mensual/importar', [PlanillaMensualController::class, 'importar'])->whereNumber('proyecto');
    Route::put('/{proyecto}/mensual/personal', [PlanillaMensualController::class, 'personal'])->whereNumber('proyecto');
    Route::delete('/{proyecto}/mensual/{planilla}', [PlanillaMensualController::class, 'quitar'])->whereNumber(['proyecto', 'planilla']);
});

// «Reporte diario»: Producción lo llena, Control de proyecto lo revisa; el residente y el gerente solo ven.
Route::middleware(['auth:sanctum', 'actor:empleado'])->prefix('empleado/reportes-diarios')->group(function () {
    Route::get('/{proyecto}/regularizacion/excel', [ReporteDiarioController::class, 'excelRegularizacion'])->whereNumber('proyecto');
    Route::post('/{proyecto}/regularizacion/excel', [ReporteDiarioController::class, 'subirRegularizacion'])->whereNumber('proyecto');
    Route::post('/{proyecto}/regularizacion', [ReporteDiarioController::class, 'regularizar'])->whereNumber('proyecto');
    Route::post('/{proyecto}/regularizacion/{regularizacion}/terminar', [ReporteDiarioController::class, 'terminarRegularizacion'])->whereNumber(['proyecto', 'regularizacion']);
    Route::get('/opciones', [ReporteDiarioController::class, 'opciones']);
    Route::get('/{proyecto}', [ReporteDiarioController::class, 'mes'])->whereNumber('proyecto');
    Route::get('/{proyecto}/{fecha}', [ReporteDiarioController::class, 'show'])->whereNumber('proyecto')->where('fecha', '\d{4}-\d{2}-\d{2}');
    Route::get('/{proyecto}/{fecha}/pdf', [ReporteDiarioController::class, 'pdf'])->whereNumber('proyecto')->where('fecha', '\d{4}-\d{2}-\d{2}');
    Route::get('/{proyecto}/{fecha}/excel', [ReporteDiarioController::class, 'excel'])->whereNumber('proyecto')->where('fecha', '\d{4}-\d{2}-\d{2}');
    Route::get('/{proyecto}/resumen/excel', [ReporteDiarioController::class, 'excelMes'])->whereNumber('proyecto');
    Route::get('/{proyecto}/{fecha}/fotos/{foto}', [ReporteDiarioController::class, 'foto'])->whereNumber('proyecto')->where('fecha', '\d{4}-\d{2}-\d{2}')->whereNumber('foto');
    Route::put('/{proyecto}/{fecha}', [ReporteDiarioController::class, 'guardar'])->whereNumber('proyecto')->where('fecha', '\d{4}-\d{2}-\d{2}');
    Route::delete('/{proyecto}/{fecha}', [ReporteDiarioController::class, 'eliminar'])->whereNumber('proyecto')->where('fecha', '\d{4}-\d{2}-\d{2}');
    Route::post('/{proyecto}/{fecha}/revision', [ReporteDiarioController::class, 'revisar'])->whereNumber('proyecto')->where('fecha', '\d{4}-\d{2}-\d{2}');
    Route::post('/{proyecto}/{fecha}/fotos', [ReporteDiarioController::class, 'subirFoto'])->whereNumber('proyecto')->where('fecha', '\d{4}-\d{2}-\d{2}');
    Route::put('/{proyecto}/{fecha}/fotos/{foto}', [ReporteDiarioController::class, 'titularFoto'])->whereNumber('proyecto')->where('fecha', '\d{4}-\d{2}-\d{2}')->whereNumber('foto');
    Route::delete('/{proyecto}/{fecha}/fotos/{foto}', [ReporteDiarioController::class, 'quitarFoto'])->whereNumber('proyecto')->where('fecha', '\d{4}-\d{2}-\d{2}')->whereNumber('foto');
    Route::put('/{proyecto}/{fecha}/comentarios', [ReporteDiarioController::class, 'comentar'])->whereNumber('proyecto')->where('fecha', '\d{4}-\d{2}-\d{2}');
});
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:proyectos.administrar'])->prefix('staff/reportes-diarios')->group(function () {
    Route::get('/opciones', [ReporteDiarioController::class, 'opciones']);
    Route::get('/{proyecto}', [ReporteDiarioController::class, 'mes'])->whereNumber('proyecto');
    Route::get('/{proyecto}/{fecha}', [ReporteDiarioController::class, 'show'])->whereNumber('proyecto')->where('fecha', '\d{4}-\d{2}-\d{2}');
    Route::get('/{proyecto}/{fecha}/pdf', [ReporteDiarioController::class, 'pdf'])->whereNumber('proyecto')->where('fecha', '\d{4}-\d{2}-\d{2}');
    Route::get('/{proyecto}/{fecha}/excel', [ReporteDiarioController::class, 'excel'])->whereNumber('proyecto')->where('fecha', '\d{4}-\d{2}-\d{2}');
    Route::get('/{proyecto}/resumen/excel', [ReporteDiarioController::class, 'excelMes'])->whereNumber('proyecto');
    Route::get('/{proyecto}/{fecha}/fotos/{foto}', [ReporteDiarioController::class, 'foto'])->whereNumber('proyecto')->where('fecha', '\d{4}-\d{2}-\d{2}')->whereNumber('foto');
    Route::get('/{proyecto}/correos', [ReporteDiarioController::class, 'correos'])->whereNumber('proyecto');
    Route::put('/{proyecto}/correos', [ReporteDiarioController::class, 'guardarCorreos'])->whereNumber('proyecto');
});

Route::middleware(['auth:sanctum', 'actor:empleado'])->prefix('empleado/presupuestos')->group(function () {
    Route::get('/opciones', [PresupuestoController::class, 'opciones']);
    Route::get('/modelo', [PresupuestoController::class, 'modelo']);
    Route::get('/{proyecto}', [PresupuestoController::class, 'show'])->whereNumber('proyecto');
    Route::put('/{proyecto}', [PresupuestoController::class, 'update'])->whereNumber('proyecto');
    Route::delete('/{proyecto}', [PresupuestoController::class, 'eliminar'])->whereNumber('proyecto');
    Route::get('/{proyecto}/excel', [PresupuestoController::class, 'excel'])->whereNumber('proyecto');
    Route::get('/{proyecto}/apus/excel', [PresupuestoController::class, 'excelApus'])->whereNumber('proyecto');
    Route::get('/{proyecto}/apus/modelo', [PresupuestoController::class, 'modeloApus'])->whereNumber('proyecto');
    Route::get('/{proyecto}/partidas/{partida}/apu', [PresupuestoController::class, 'apu'])->whereNumber(['proyecto', 'partida']);
    Route::get('/{proyecto}/cambios', [PresupuestoController::class, 'cambios'])->whereNumber('proyecto');
    Route::get('/{proyecto}/horas', [PresupuestoController::class, 'horas'])->whereNumber('proyecto');
    Route::get('/{proyecto}/insumos', [PresupuestoController::class, 'insumos'])->whereNumber('proyecto');
    Route::get('/{proyecto}/insumos/compras', [PresupuestoController::class, 'comprasInsumos'])->whereNumber('proyecto');
    Route::get('/{proyecto}/insumos/excel', [PresupuestoController::class, 'excelInsumos'])->whereNumber('proyecto');
    Route::put('/{proyecto}/horas', [PresupuestoController::class, 'enlazarHoras'])->whereNumber('proyecto');
    Route::get('/{proyecto}/gastos', [GastoGeneralController::class, 'show'])->whereNumber('proyecto');
    Route::get('/{proyecto}/gastos/cambios', [GastoGeneralController::class, 'cambios'])->whereNumber('proyecto');
    Route::get('/{proyecto}/gastos/excel', [GastoGeneralController::class, 'excel'])->whereNumber('proyecto');
    Route::post('/{proyecto}/gastos', [GastoGeneralController::class, 'guardar'])->whereNumber('proyecto');
    Route::put('/{proyecto}/gastos/{gasto}', [GastoGeneralController::class, 'guardar'])->whereNumber(['proyecto', 'gasto']);
    Route::put('/{proyecto}/gastos/{gasto}/compra', [GastoGeneralController::class, 'compra'])->whereNumber(['proyecto', 'gasto']);
    Route::delete('/{proyecto}/gastos/{gasto}', [GastoGeneralController::class, 'eliminar'])->whereNumber(['proyecto', 'gasto']);
    Route::post('/{proyecto}/gastos/base', [GastoGeneralController::class, 'fijar'])->whereNumber('proyecto');
    Route::delete('/{proyecto}/gastos/base', [GastoGeneralController::class, 'abrir'])->whereNumber('proyecto');
    Route::post('/{proyecto}/gastos/importar', [GastoGeneralController::class, 'importar'])->whereNumber('proyecto');
    Route::put('/{proyecto}/gastos/resumen', [GastoGeneralController::class, 'resumen'])->whereNumber('proyecto');
    Route::post('/{proyecto}/importar', [PresupuestoController::class, 'importar'])->whereNumber('proyecto');
    Route::post('/{proyecto}/apus/importar', [PresupuestoController::class, 'importarApus'])->whereNumber('proyecto');
    Route::put('/{proyecto}/partidas/{partida}/apu', [PresupuestoController::class, 'guardarApu'])->whereNumber(['proyecto', 'partida']);
    Route::put('/{proyecto}/partidas/{partida}/compra', [PresupuestoController::class, 'compra'])->whereNumber(['proyecto', 'partida']);
    Route::put('/{proyecto}/partidas/{partida}/complemento', [PresupuestoController::class, 'guardarComplemento'])->whereNumber(['proyecto', 'partida']);
    Route::get('/{proyecto}/equivalencias', [PresupuestoController::class, 'equivalencias'])->whereNumber('proyecto');
    Route::post('/{proyecto}/base', [PresupuestoController::class, 'fijarBase'])->whereNumber('proyecto');
    Route::delete('/{proyecto}/base', [PresupuestoController::class, 'abrirBase'])->whereNumber('proyecto');
    Route::post('/{proyecto}/partidas', [PresupuestoController::class, 'guardarPartida'])->whereNumber('proyecto');
    Route::put('/{proyecto}/partidas/{partida}', [PresupuestoController::class, 'guardarPartida'])->whereNumber(['proyecto', 'partida']);
});
// «Quién puede pedir» a cada grupo del presupuesto: lo configura el gerente; el administrador corporativo lo ve.
foreach (['staff' => ['actor:staff', 'permission:aprobaciones.administrar'], 'empleado' => ['actor:empleado']] as $quien => $permisos) {
    Route::middleware(['auth:sanctum', ...$permisos])->prefix("$quien/quien-pide")->group(function () {
        Route::get('/opciones', [QuienPideController::class, 'opciones']);
        Route::get('/{proyecto}', [QuienPideController::class, 'show'])->whereNumber('proyecto');
    });
}
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:aprobaciones.administrar'])->put('staff/quien-pide/{proyecto}', [QuienPideController::class, 'guardar'])->whereNumber('proyecto');
// «Control del gasto»: solo el gerente y el administrador corporativo (lo revisa el controlador).
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:proyectos.administrar'])->prefix('staff/control-gasto')->group(function () {
    Route::get('/opciones', [ControlGastoController::class, 'opciones']);
    Route::get('/{proyecto}', [ControlGastoController::class, 'show'])->whereNumber('proyecto');
    Route::get('/{proyecto}/partidas/{partida}', [ControlGastoController::class, 'partida'])->whereNumber(['proyecto', 'partida']);
    Route::get('/{proyecto}/horas', [ControlGastoController::class, 'horas'])->whereNumber('proyecto');
});
Route::middleware(['auth:sanctum', 'actor:empleado'])->prefix('empleado/centros-adicionales')->group(function () {
    Route::get('/', [CentroAdicionalController::class, 'obras']);
    Route::get('/{presupuesto}', [CentroAdicionalController::class, 'index'])->whereNumber('presupuesto');
    Route::post('/{presupuesto}', [CentroAdicionalController::class, 'guardar'])->whereNumber('presupuesto');
    Route::put('/{presupuesto}/{centro}', [CentroAdicionalController::class, 'guardar'])->whereNumber(['presupuesto', 'centro']);
    Route::put('/{presupuesto}/{centro}/destino', [CentroAdicionalController::class, 'decidir'])->whereNumber(['presupuesto', 'centro']);
    Route::delete('/{presupuesto}/{centro}', [CentroAdicionalController::class, 'eliminar'])->whereNumber(['presupuesto', 'centro']);
});
Route::middleware(['auth:sanctum', 'actor:empleado'])->prefix('empleado/fuera-presupuesto')->group(function () {
    Route::get('/', [FueraPresupuestoController::class, 'index']);
    Route::get('/{presupuesto}/destinos', [FueraPresupuestoController::class, 'destinos'])->whereNumber('presupuesto');
    Route::post('/{presupuesto}/decidir', [FueraPresupuestoController::class, 'decidir'])->whereNumber('presupuesto');
});
// «Reportes»: los mismos que ven el presupuesto de la obra y, solo el de personal, Recursos Humanos; el gerente, desde /staff.
foreach (['empleado' => ['actor:empleado'], 'staff' => ['actor:staff', 'permission:proyectos.administrar']] as $quien => $permisos) {
    Route::middleware(['auth:sanctum', ...$permisos])->prefix("$quien/reportes")->group(function () {
        Route::get('/opciones', [ReporteObraController::class, 'opciones']);
        Route::get('/{proyecto}/gastos', [ReporteObraController::class, 'gastos'])->whereNumber('proyecto');
        Route::get('/{proyecto}/gastos/{formato}', [ReporteObraController::class, 'documentoGastos'])->whereNumber('proyecto')->whereIn('formato', ['excel', 'pdf']);
        Route::get('/{proyecto}/personal', [ReporteObraController::class, 'personal'])->whereNumber('proyecto');
        Route::get('/{proyecto}/personal/{formato}', [ReporteObraController::class, 'documentoPersonal'])->whereNumber('proyecto')->whereIn('formato', ['excel', 'pdf']);
        Route::get('/{proyecto}/valorizado', [ReporteObraController::class, 'valorizado'])->whereNumber('proyecto');
        Route::get('/{proyecto}/valorizado/{formato}', [ReporteObraController::class, 'documentoValorizado'])->whereNumber('proyecto')->whereIn('formato', ['excel', 'pdf']);
    });
}

Route::middleware(['auth:sanctum', 'actor:empleado'])->prefix('empleado/control-gasto')->group(function () {
    Route::put('/{proyecto}/horas', [ControlGastoController::class, 'guardarHoras'])->whereNumber('proyecto');
    Route::put('/{proyecto}/{servicio}', [ControlGastoController::class, 'guardarServicio'])->whereNumber('proyecto')->whereIn('servicio', ['alimentacion', 'hospedaje']);
    Route::get('/opciones', [ControlGastoController::class, 'opciones']);
    Route::get('/{proyecto}', [ControlGastoController::class, 'show'])->whereNumber('proyecto');
    Route::get('/{proyecto}/partidas/{partida}', [ControlGastoController::class, 'partida'])->whereNumber(['proyecto', 'partida']);
    Route::get('/{proyecto}/horas', [ControlGastoController::class, 'horas'])->whereNumber('proyecto');
});
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:proyectos.administrar'])->get('staff/cronogramas/{proyecto}', [CronogramaController::class, 'show'])->whereNumber('proyecto');
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:proyectos.administrar'])->get('staff/valorizaciones/{proyecto}', [ValorizacionController::class, 'show'])->whereNumber('proyecto');
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:proyectos.administrar'])->get('staff/valorizaciones/{proyecto}/montos', [ValorizacionController::class, 'montos'])->whereNumber('proyecto');
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:proyectos.administrar'])->get('staff/valorizaciones/{proyecto}/{valorizacion}/montos/{formato}', [ValorizacionController::class, 'documentoMontos'])->whereNumber(['proyecto', 'valorizacion'])->whereIn('formato', ['excel', 'pdf']);
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:proyectos.administrar'])->get('staff/valorizaciones/{proyecto}/{valorizacion}/{formato}', [ValorizacionController::class, 'documento'])->whereNumber(['proyecto', 'valorizacion'])->whereIn('formato', ['excel', 'pdf']);

Route::middleware(['auth:sanctum', 'actor:staff', 'permission:proyectos.administrar'])->prefix('staff/presupuestos')->group(function () {
    Route::get('/opciones', [PresupuestoController::class, 'opciones']);
    Route::get('/{proyecto}', [PresupuestoController::class, 'show'])->whereNumber('proyecto');
    Route::get('/{proyecto}/excel', [PresupuestoController::class, 'excel'])->whereNumber('proyecto');
    Route::get('/{proyecto}/apus/excel', [PresupuestoController::class, 'excelApus'])->whereNumber('proyecto');
    Route::get('/{proyecto}/partidas/{partida}/apu', [PresupuestoController::class, 'apu'])->whereNumber(['proyecto', 'partida']);
    Route::get('/{proyecto}/cambios', [PresupuestoController::class, 'cambios'])->whereNumber('proyecto');
    Route::get('/{proyecto}/horas', [PresupuestoController::class, 'horas'])->whereNumber('proyecto');
    Route::get('/{proyecto}/insumos', [PresupuestoController::class, 'insumos'])->whereNumber('proyecto');
    Route::get('/{proyecto}/insumos/compras', [PresupuestoController::class, 'comprasInsumos'])->whereNumber('proyecto');
    Route::get('/{proyecto}/insumos/excel', [PresupuestoController::class, 'excelInsumos'])->whereNumber('proyecto');
    Route::get('/{proyecto}/gastos', [GastoGeneralController::class, 'show'])->whereNumber('proyecto');
    Route::get('/{proyecto}/gastos/cambios', [GastoGeneralController::class, 'cambios'])->whereNumber('proyecto');
    Route::get('/{proyecto}/gastos/excel', [GastoGeneralController::class, 'excel'])->whereNumber('proyecto');
});

// «Vales de salida» que pide cada área de un proyecto al almacén de ese
// proyecto (el modelo ValeSalida revisa quién y qué puede pedir).
Route::middleware(['auth:sanctum', 'actor:empleado'])->prefix('empleado/vales-salida')->group(function () {
    Route::get('/opciones', [ValeSalidaController::class, 'opciones']);
    Route::get('/disponibles', [ValeSalidaController::class, 'disponibles']);
    Route::get('/por-devolver', [ValeSalidaController::class, 'porDevolver']);
    Route::get('/', [ValeSalidaController::class, 'index']);
    Route::post('/', [ValeSalidaController::class, 'store']);
    Route::get('/{vale}', [ValeSalidaController::class, 'show'])->whereNumber('vale');
    Route::put('/{vale}', [ValeSalidaController::class, 'update'])->whereNumber('vale');
    Route::delete('/{vale}', [ValeSalidaController::class, 'destroy'])->whereNumber('vale');
    Route::post('/{vale}/anular', [ValeSalidaController::class, 'anular'])->whereNumber('vale');
    Route::get('/{vale}/pdf', [ValeSalidaController::class, 'pdfPedido'])->whereNumber('vale');
    Route::get('/{vale}/salidas/{numero}/pdf', [ValeSalidaController::class, 'pdf'])->whereNumber(['vale', 'numero']);
});

// «Consulta de vales» (fase 13), solo ver con Excel y PDF: residente y
// administradores (los almacenes de su proyecto; el corporativo, todos), el
// logístico (todos los de su empresa) y el gerente. El controlador decide qué ve cada uno.
foreach ([['empleado/vales-consulta', ['auth:sanctum', 'actor:empleado']], ['staff/vales-consulta', ['auth:sanctum', 'actor:staff', 'permission:almacenes.administrar']]] as [$prefijo, $middleware]) {
    Route::middleware($middleware)->prefix($prefijo)->group(function () {
        Route::get('/opciones', [ValeConsultaController::class, 'opciones']);
        Route::get('/salidas', [ValeConsultaController::class, 'salidas']);
        Route::get('/salidas/excel', [ValeConsultaController::class, 'salidasExcel']);
        Route::get('/salidas/{vale}/pdf', [ValeConsultaController::class, 'pedidoPdf'])->whereNumber('vale');
        Route::get('/salidas/{vale}/salidas/{numero}/pdf', [ValeConsultaController::class, 'salidaPdf'])->whereNumber(['vale', 'numero']);
        Route::get('/entradas', [ValeConsultaController::class, 'entradas']);
        Route::get('/entradas/excel', [ValeConsultaController::class, 'entradasExcel']);
        Route::get('/entradas/{vale}/pdf', [ValeConsultaController::class, 'entradaPdf'])->whereNumber('vale');
        Route::get('/por-devolver', [ValeConsultaController::class, 'porDevolver']);
        Route::get('/por-devolver/excel', [ValeConsultaController::class, 'porDevolverExcel']);
    });
}

// «Vales por despachar»: el almacenero de obra entrega los vales de salida (fase 9).
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:almacen'])->prefix('empleado/vales-despacho')->group(function () {
    Route::get('/opciones', [ValeDespachoController::class, 'opciones']);
    Route::get('/por-devolver', [ValeDespachoController::class, 'porDevolver']);
    Route::get('/', [ValeDespachoController::class, 'index']);
    Route::get('/{vale}', [ValeDespachoController::class, 'show'])->whereNumber('vale');
    Route::post('/{vale}/despachar', [ValeDespachoController::class, 'despachar'])->whereNumber('vale');
    Route::post('/{vale}/rechazar', [ValeDespachoController::class, 'rechazar'])->whereNumber('vale');
    Route::post('/{vale}/cerrar', [ValeDespachoController::class, 'cerrar'])->whereNumber('vale');
    Route::get('/{vale}/pdf', [ValeDespachoController::class, 'pdfPedido'])->whereNumber('vale');
    Route::get('/{vale}/salidas/{numero}/pdf', [ValeDespachoController::class, 'pdf'])->whereNumber(['vale', 'numero']);
});
// «Kardex de EPP»: lo llena el responsable del almacén de la obra (AccesoKardexEpp).
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:almacen'])->prefix('empleado/kardex-epp')->group(function () {
    Route::get('/opciones', [KardexEppController::class, 'opciones']);
    Route::get('/personas', [KardexEppController::class, 'personas']);
    Route::get('/personas/{dni}', [KardexEppController::class, 'ver'])->where('dni', '[A-Za-z0-9\-]+');
    Route::get('/personas/{dni}/pdf', [KardexEppController::class, 'pdf'])->where('dni', '[A-Za-z0-9\-]+');
    Route::post('/personas/{dni}/folios', [KardexEppController::class, 'guardar'])->where('dni', '[A-Za-z0-9\-]+');
    Route::put('/personas/{dni}/folios/{folio}', [KardexEppController::class, 'guardar'])->where('dni', '[A-Za-z0-9\-]+')->whereNumber('folio');
    Route::delete('/personas/{dni}/folios/{folio}', [KardexEppController::class, 'borrar'])->where('dni', '[A-Za-z0-9\-]+')->whereNumber('folio');
});
// «Acciones del trabajador» (conducta): la registra y concilia cada área de la obra; el
// gerente, el administrador corporativo y Recursos Humanos, en todas (AccesoAcciones).
foreach (['empleado' => ['auth:sanctum', 'actor:empleado'], 'staff' => ['auth:sanctum', 'actor:staff', 'permission:empleados.administrar']] as $actor => $mw) {
    Route::middleware($mw)->prefix("$actor/acciones-trabajador")->group(function () {
        Route::get('/', [AccionTrabajadorController::class, 'index']);
        Route::get('/opciones', [AccionTrabajadorController::class, 'opciones']);
        Route::get('/personas', [AccionTrabajadorController::class, 'personas']);
        Route::post('/', [AccionTrabajadorController::class, 'registrar']);
        Route::put('/{id}', [AccionTrabajadorController::class, 'corregir'])->whereNumber('id');
        Route::put('/{id}/conciliar', [AccionTrabajadorController::class, 'conciliar'])->whereNumber('id');
        Route::delete('/{id}', [AccionTrabajadorController::class, 'borrar'])->whereNumber('id');
        Route::get('/{id}/cambios', [AccionTrabajadorController::class, 'cambios'])->whereNumber('id');
    });
}
// «Historial del trabajador» (hoja de vida): Recursos Humanos, administrador corporativo,
// residente (los activos de su obra) y el gerente (AccesoHistorial).
foreach (['empleado' => ['auth:sanctum', 'actor:empleado'], 'staff' => ['auth:sanctum', 'actor:staff', 'permission:empleados.administrar']] as $actor => $mw) {
    Route::middleware($mw)->prefix("$actor/historial-trabajador")->group(function () {
        Route::get('/', [HistorialTrabajadorController::class, 'index']);
        Route::get('/opciones', [HistorialTrabajadorController::class, 'opciones']);
        Route::get('/excel', [HistorialTrabajadorController::class, 'excel']);
        Route::get('/{dni}', [HistorialTrabajadorController::class, 'ver'])->where('dni', '[A-Za-z0-9\-]+');
        Route::get('/{dni}/pdf', [HistorialTrabajadorController::class, 'pdf'])->where('dni', '[A-Za-z0-9\-]+');
        Route::post('/{dni}/recomendacion', [HistorialTrabajadorController::class, 'recomendar'])->where('dni', '[A-Za-z0-9\-]+');
    });
}
// «Ver kardex de EPP» (solo ver e imprimir): residente, Producción, Recursos Humanos,
// administrador corporativo (el controlador revisa) y el gerente.
foreach (['empleado' => ['auth:sanctum', 'actor:empleado'], 'staff' => ['auth:sanctum', 'actor:staff', 'permission:empleados.administrar']] as $actor => $mw) {
    Route::middleware($mw)->prefix("$actor/ver-kardex-epp")->group(function () {
        Route::get('/opciones', [VerKardexEppController::class, 'opciones']);
        Route::get('/personas', [VerKardexEppController::class, 'personas']);
        Route::get('/personas/{dni}', [VerKardexEppController::class, 'ver'])->where('dni', '[A-Za-z0-9\-]+');
        Route::get('/personas/{dni}/pdf', [VerKardexEppController::class, 'pdf'])->where('dni', '[A-Za-z0-9\-]+');
    });
}
// «Autorizar vales»: el área elegida en «Flujo de vales» (el modelo revisa quién).
Route::middleware(['auth:sanctum', 'actor:empleado'])->prefix('empleado/autorizar-vales')->group(function () {
    Route::get('/', [ValeAutorizacionController::class, 'bandeja']);
    Route::get('/{vale}', [ValeAutorizacionController::class, 'ver'])->whereNumber('vale');
    Route::post('/{vale}/autorizar', [ValeAutorizacionController::class, 'autorizar'])->whereNumber('vale');
    Route::post('/{vale}/rechazar', [ValeAutorizacionController::class, 'rechazar'])->whereNumber('vale');
});

// «Vales de entrada» (fase 11): el área devuelve lo que salió con un vale
// retornable; el área de «Flujo de vales» (entrada) lo autoriza y el
// almacenero de obra lo recibe y repone lo que volvió malogrado.
Route::middleware(['auth:sanctum', 'actor:empleado'])->prefix('empleado/vales-entrada')->group(function () {
    Route::get('/opciones', [ValeEntradaController::class, 'opciones']);
    Route::get('/pendientes', [ValeEntradaController::class, 'pendientes']);
    Route::get('/', [ValeEntradaController::class, 'index']);
    Route::post('/', [ValeEntradaController::class, 'store']);
    Route::get('/{vale}', [ValeEntradaController::class, 'show'])->whereNumber('vale');
    Route::put('/{vale}', [ValeEntradaController::class, 'update'])->whereNumber('vale');
    Route::delete('/{vale}', [ValeEntradaController::class, 'destroy'])->whereNumber('vale');
    Route::post('/{vale}/anular', [ValeEntradaController::class, 'anular'])->whereNumber('vale');
    Route::get('/{vale}/pdf', [ValeEntradaController::class, 'pdf'])->whereNumber('vale');
});
Route::middleware(['auth:sanctum', 'actor:empleado'])->prefix('empleado/autorizar-vales/entradas')->group(function () {
    Route::get('/', [ValeEntradaAutorizacionController::class, 'bandeja']);
    Route::get('/{vale}', [ValeEntradaAutorizacionController::class, 'ver'])->whereNumber('vale');
    Route::post('/{vale}/autorizar', [ValeEntradaAutorizacionController::class, 'autorizar'])->whereNumber('vale');
    Route::post('/{vale}/rechazar', [ValeEntradaAutorizacionController::class, 'rechazar'])->whereNumber('vale');
});
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:almacen'])->prefix('empleado/vales-recepcion')->group(function () {
    Route::get('/opciones', [ValeRecepcionController::class, 'opciones']);
    Route::get('/', [ValeRecepcionController::class, 'index']);
    Route::get('/{vale}', [ValeRecepcionController::class, 'show'])->whereNumber('vale');
    Route::post('/{vale}/recibir', [ValeRecepcionController::class, 'recibir'])->whereNumber('vale');
    Route::post('/{vale}/rechazar', [ValeRecepcionController::class, 'rechazar'])->whereNumber('vale');
    Route::get('/{vale}/pdf', [ValeRecepcionController::class, 'pdf'])->whereNumber('vale');
    Route::get('/{vale}/items/{item}/reponer', [ValeRecepcionController::class, 'filasReponer'])->whereNumber(['vale', 'item']);
    Route::post('/{vale}/items/{item}/reponer', [ValeRecepcionController::class, 'reponer'])->whereNumber(['vale', 'item']);
});

// «Trabajadores de obra» (obreros) de cada proyecto y su FICHA: los registra
// el área con el módulo Recursos Humanos (la de ese proyecto, o una
// corporativa: todos); los administradores (de obra: su proyecto;
// corporativo: todos) y el gerente solo los ven (AccesoTrabajadores). Los
// adicionales usan la lista de su proyecto.
Route::middleware(['auth:sanctum', 'actor:empleado'])->prefix('empleado/trabajadores')->group(function () {
    Route::get('/{trabajador}/ficha', [FichaTrabajadorController::class, 'ver'])->whereNumber('trabajador');
    Route::put('/{trabajador}/ficha', [FichaTrabajadorController::class, 'guardar'])->whereNumber('trabajador');
    Route::get('/{trabajador}/ficha/pdf/{tipo}', [FichaTrabajadorController::class, 'pdf'])->whereNumber('trabajador')->whereIn('tipo', ['ficha', 'induccion', 'pensionario', 'domicilio', 'quinta', 'todos']);
    Route::get('/{trabajador}/requisitos', [FichaTrabajadorController::class, 'requisitos'])->whereNumber('trabajador');
    Route::put('/{trabajador}/requisitos/{requisito}', [FichaTrabajadorController::class, 'marcarRequisito'])->whereNumber(['trabajador', 'requisito']);
    Route::post('/{trabajador}/observar', [FichaTrabajadorController::class, 'observar'])->whereNumber('trabajador');
    Route::post('/{trabajador}/conformidad', [FichaTrabajadorController::class, 'darConformidad'])->whereNumber('trabajador');
    Route::post('/{trabajador}/quitar-conformidad', [FichaTrabajadorController::class, 'quitarConformidad'])->whereNumber('trabajador');
    Route::get('/{trabajador}/induccion', [FichaTrabajadorController::class, 'induccion'])->whereNumber('trabajador');
    Route::put('/{trabajador}/induccion', [FichaTrabajadorController::class, 'guardarInduccion'])->whereNumber('trabajador');
    Route::get('/opciones', [TrabajadorController::class, 'opciones']);
    Route::get('/modelo', [TrabajadorController::class, 'modelo']);
    Route::get('/excel', [TrabajadorController::class, 'excel']);
    Route::post('/importar', [TrabajadorController::class, 'importar']);
    Route::get('/', [TrabajadorController::class, 'index']);
    Route::post('/', [TrabajadorController::class, 'store']);
    Route::put('/{trabajador}', [TrabajadorController::class, 'update'])->whereNumber('trabajador');
    Route::get('/{trabajador}/por-devolver', [TrabajadorController::class, 'porDevolver'])->whereNumber('trabajador');
    Route::delete('/{trabajador}', [TrabajadorController::class, 'destroy'])->whereNumber('trabajador');
});
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:empleados.administrar'])->prefix('staff/trabajadores')->group(function () {
    Route::get('/opciones', [TrabajadorController::class, 'opciones']);
    Route::get('/excel', [TrabajadorController::class, 'excel']);
    Route::get('/', [TrabajadorController::class, 'index']);
    Route::get('/{trabajador}/por-devolver', [TrabajadorController::class, 'porDevolver'])->whereNumber('trabajador');
    Route::get('/{trabajador}/ficha', [FichaTrabajadorController::class, 'ver'])->whereNumber('trabajador');
    Route::get('/{trabajador}/ficha/pdf/{tipo}', [FichaTrabajadorController::class, 'pdf'])->whereNumber('trabajador')->whereIn('tipo', ['ficha', 'induccion', 'pensionario', 'domicilio', 'quinta', 'todos']);
    Route::get('/{trabajador}/requisitos', [FichaTrabajadorController::class, 'requisitos'])->whereNumber('trabajador');
    Route::get('/{trabajador}/induccion', [FichaTrabajadorController::class, 'induccion'])->whereNumber('trabajador');
});

// «Presupuestos corporativos»: los pequeños de la oficina central
// (App\Services\PresupuestosCorporativos).
foreach (['empleado' => ['actor:empleado'], 'staff' => ['actor:staff', 'permission:proyectos.administrar']] as $quien => $permisos) {
    Route::middleware(['auth:sanctum', ...$permisos])->prefix("$quien/presupuestos-corporativos")->group(function () {
        Route::get('/', [PresupuestoCorporativoController::class, 'index']);
        Route::get('/resumen', [PresupuestoCorporativoController::class, 'resumen']);
        Route::post('/', [PresupuestoCorporativoController::class, 'store']);
        Route::get('/{id}', [PresupuestoCorporativoController::class, 'show'])->whereNumber('id');
        Route::put('/{id}', [PresupuestoCorporativoController::class, 'update'])->whereNumber('id');
        Route::delete('/{id}', [PresupuestoCorporativoController::class, 'destroy'])->whereNumber('id');
        Route::get('/{id}/control', [PresupuestoCorporativoController::class, 'control'])->whereNumber('id');
        Route::get('/{id}/pdf', [PresupuestoCorporativoController::class, 'pdf'])->whereNumber('id');
        Route::get('/{id}/excel', [PresupuestoCorporativoController::class, 'excel'])->whereNumber('id');
        Route::post('/{id}/aprobar', [PresupuestoCorporativoController::class, 'aprobar'])->whereNumber('id');
        Route::post('/{id}/devolver', [PresupuestoCorporativoController::class, 'devolver'])->whereNumber('id');
        Route::post('/{id}/reabrir', [PresupuestoCorporativoController::class, 'reabrir'])->whereNumber('id');
    });
}

// «Requerimientos de personal»: los piden el residente, los administradores y el
// gerente; los aprueba el gerente (App\Services\RequerimientosPersonal).
foreach (['empleado' => ['actor:empleado'], 'staff' => ['actor:staff', 'permission:requerimientos.aprobar']] as $quien => $permisos) {
    Route::middleware(['auth:sanctum', ...$permisos])->prefix("$quien/requerimientos-personal")->group(function () {
        Route::get('/opciones', [RequerimientoPersonalController::class, 'opciones']);
        Route::get('/resumen', [RequerimientoPersonalController::class, 'resumen']);
        Route::get('/', [RequerimientoPersonalController::class, 'index']);
        Route::post('/', [RequerimientoPersonalController::class, 'store']);
        Route::get('/{id}', [RequerimientoPersonalController::class, 'show'])->whereNumber('id');
        Route::get('/{id}/pdf', [RequerimientoPersonalController::class, 'pdf'])->whereNumber('id');
        Route::post('/{id}/aprobar', [RequerimientoPersonalController::class, 'aprobar'])->whereNumber('id');
        Route::post('/{id}/rechazar', [RequerimientoPersonalController::class, 'rechazar'])->whereNumber('id');
        Route::post('/{id}/anular', [RequerimientoPersonalController::class, 'anular'])->whereNumber('id');
    });
}

// «Ingreso de trabajadores»: links de registro por proyecto y aprobación de
// los registros. Recursos Humanos (de ese proyecto o corporativo) maneja; los
// administradores y el gerente solo ven (AccesoTrabajadores).
Route::middleware(['auth:sanctum', 'actor:empleado'])->prefix('empleado/ingreso-trabajadores')->group(function () {
    Route::get('/', [IngresoTrabajadoresController::class, 'index']);
    Route::post('/enlaces', [IngresoTrabajadoresController::class, 'crearEnlace']);
    Route::patch('/enlaces/{enlace}', [IngresoTrabajadoresController::class, 'actualizarEnlace'])->whereNumber('enlace');
    Route::delete('/enlaces/{enlace}', [IngresoTrabajadoresController::class, 'eliminarEnlace'])->whereNumber('enlace');
    Route::post('/cuentas/{cuenta}/aprobar', [IngresoTrabajadoresController::class, 'aprobar'])->whereNumber('cuenta');
    Route::post('/cuentas/{cuenta}/rechazar', [IngresoTrabajadoresController::class, 'rechazar'])->whereNumber('cuenta');
    Route::patch('/cuentas/{cuenta}/activo', [IngresoTrabajadoresController::class, 'cambiarActivo'])->whereNumber('cuenta');
    Route::post('/cuentas/{cuenta}/clave', [IngresoTrabajadoresController::class, 'darClave'])->whereNumber('cuenta');
});
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:empleados.administrar'])->get('/staff/ingreso-trabajadores', [IngresoTrabajadoresController::class, 'index']);

// «Configuración de RRHH» (mensajes de condiciones, requisitos de ingreso y
// formatos impresos): la edita Recursos Humanos; el gerente solo la ve.
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:recursos_humanos'])->prefix('empleado/rrhh-configuracion')->group(function () {
    Route::get('/', [ConfiguracionRrhhController::class, 'index']);
    Route::put('/mensajes', [ConfiguracionRrhhController::class, 'guardarMensajes']);
    Route::put('/requisitos', [ConfiguracionRrhhController::class, 'guardarRequisitos']);
    Route::put('/formatos', [ConfiguracionRrhhController::class, 'guardarFormatos']);
    Route::put('/leyenda', [ConfiguracionRrhhController::class, 'guardarLeyenda']);
    Route::put('/leyenda-rooster', [ConfiguracionRrhhController::class, 'guardarLeyendaRooster']);
    Route::put('/categorias', [ConfiguracionRrhhController::class, 'guardarCategorias']);
    Route::put('/cargos', [ConfiguracionRrhhController::class, 'guardarCargos']);
    Route::put('/indicadores', [ConfiguracionRrhhController::class, 'guardarIndicadores']);
    Route::put('/leyenda-estado', [ConfiguracionRrhhController::class, 'guardarLeyendaEstado']);
    Route::put('/roosters', [ConfiguracionRrhhController::class, 'guardarRoosters']);
    Route::put('/plazo', [ConfiguracionRrhhController::class, 'guardarPlazo']);
    Route::get('/turnos', [ConfiguracionRrhhController::class, 'turnos']);
    Route::put('/turnos', [ConfiguracionRrhhController::class, 'guardarTurnos']);
});
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:empleados.administrar'])->group(function () {
    Route::get('/staff/rrhh-configuracion', [ConfiguracionRrhhController::class, 'index']);
    Route::get('/staff/rrhh-configuracion/turnos', [ConfiguracionRrhhController::class, 'turnos']);
});

// «Rooster» de Recursos Humanos: proyecto + régimen + rango DESDE-HASTA. Lo
// crea y llena el RRHH que maneja la lista de trabajadores de ese proyecto.
Route::middleware(['auth:sanctum', 'actor:empleado'])->prefix('empleado/roosters')->group(function () {
    Route::get('/opciones', [RoosterController::class, 'opciones']);
    Route::get('/', [RoosterController::class, 'lista']);
    Route::post('/', [RoosterController::class, 'crear']);
    Route::get('/{rooster}', [RoosterController::class, 'ver'])->whereNumber('rooster');
    Route::put('/{rooster}/dias', [RoosterController::class, 'guardar'])->whereNumber('rooster');
    Route::post('/{rooster}/ciclo', [RoosterController::class, 'ciclo'])->whereNumber('rooster');
    Route::post('/{rooster}/enviar', [RoosterController::class, 'enviar'])->whereNumber('rooster');
    Route::post('/{rooster}/cerrar', [RoosterController::class, 'cerrar'])->whereNumber('rooster');
    Route::get('/{rooster}/excel', [RoosterController::class, 'excel'])->whereNumber('rooster');
    Route::post('/{rooster}/importar', [RoosterController::class, 'importar'])->whereNumber('rooster');
    Route::delete('/{rooster}', [RoosterController::class, 'eliminar'])->whereNumber('rooster');
});

// «Revisar rooster»: las áreas del proyecto aceptan o modifican el rooster
// enviado; solo el Residente de obra aprueba los cambios (el controlador revisa).
Route::middleware(['auth:sanctum', 'actor:empleado'])->prefix('empleado/revisar-rooster')->group(function () {
    Route::get('/opciones', [RevisionRoosterController::class, 'opciones']);
    Route::get('/', [RevisionRoosterController::class, 'lista']);
    Route::get('/{rooster}', [RevisionRoosterController::class, 'ver'])->whereNumber('rooster');
    Route::put('/{rooster}/dias', [RevisionRoosterController::class, 'guardar'])->whereNumber('rooster');
    Route::post('/{rooster}/aceptar', [RevisionRoosterController::class, 'aceptar'])->whereNumber('rooster');
    Route::post('/{rooster}/aprobar', [RevisionRoosterController::class, 'aprobar'])->whereNumber('rooster');
    Route::get('/{rooster}/excel', [RevisionRoosterController::class, 'excel'])->whereNumber('rooster');
});

// «Tareo» de Recursos Humanos: uno por proyecto + mes + régimen. Lo llena el
// RRHH que maneja la lista de trabajadores de ese proyecto (el controlador revisa).
Route::middleware(['auth:sanctum', 'actor:empleado'])->prefix('empleado/tareos')->group(function () {
    Route::get('/opciones', [TareoController::class, 'opciones']);
    Route::post('/abrir', [TareoController::class, 'abrir']);
    Route::get('/{tareo}', [TareoController::class, 'ver'])->whereNumber('tareo');
    Route::put('/{tareo}/dias', [TareoController::class, 'guardar'])->whereNumber('tareo');
    Route::post('/{tareo}/rooster', [TareoController::class, 'rooster'])->whereNumber('tareo');
    Route::post('/{tareo}/importar', [TareoController::class, 'importar'])->whereNumber('tareo');
    Route::post('/{tareo}/enviar', [TareoController::class, 'enviar'])->whereNumber('tareo');
    Route::post('/{tareo}/cerrar', [TareoController::class, 'cerrar'])->whereNumber('tareo');
    Route::get('/{tareo}/justificaciones', [TareoController::class, 'justificaciones'])->whereNumber('tareo');
    Route::post('/{tareo}/justificaciones/{justificacion}', [TareoController::class, 'responder'])->whereNumber(['tareo', 'justificacion']);
});

// «Mis herramientas» del staff: lo que tiene a su cargo con vales retornables, solo ver.
Route::middleware(['auth:sanctum', 'actor:empleado'])->get('empleado/mis-herramientas', [MisHerramientasController::class, 'index']);

// «Mi tareo» del empleado: solo su fila de cada mes; justifica sus faltas como el trabajador.
Route::middleware(['auth:sanctum', 'actor:empleado'])->prefix('empleado/mi-tareo')->group(function () {
    Route::get('/', [MiTareoController::class, 'index']);
    Route::get('/{tareo}', [MiTareoController::class, 'ver'])->whereNumber('tareo');
    Route::post('/{tareo}/justificar', [MiTareoController::class, 'justificar'])->whereNumber('tareo');
    Route::post('/justificaciones/{justificacion}/mensajes', [MiTareoController::class, 'escribir'])->whereNumber('justificacion');
});

// «Ver tareo»: solo ver y descargar (residente, administradores, contador,
// planillero pagador y Recursos Humanos; el controlador revisa) y el gerente.
foreach (['empleado' => ['auth:sanctum', 'actor:empleado'], 'staff' => ['auth:sanctum', 'actor:staff', 'permission:empleados.administrar']] as $actor => $mw) {
    Route::middleware($mw)->prefix("$actor/ver-tareo")->group(function () {
        Route::get('/opciones', [VerTareoController::class, 'opciones']);
        Route::get('/buscar', [VerTareoController::class, 'buscar']);
        Route::get('/{tareo}', [VerTareoController::class, 'ver'])->whereNumber('tareo');
        Route::get('/{tareo}/excel', [VerTareoController::class, 'excel'])->whereNumber('tareo');
        Route::get('/{tareo}/pdf', [VerTareoController::class, 'pdf'])->whereNumber('tareo');
    });
}

// «Equipos»: datos, máster y accesorios de cada proyecto (jefe de equipos, su
// asistente y el controlador; el controlador de la API revisa quién digita).
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:equipos,equipos_asistente,equipos_control'])->prefix('empleado/equipos')->group(function () {
    Route::get('/opciones', [EquipoController::class, 'opciones']);
    Route::get('/{proyecto}', [EquipoController::class, 'ver'])->whereNumber('proyecto');
    Route::get('/{proyecto}/excel', [EquipoController::class, 'excel'])->whereNumber('proyecto');
    Route::put('/{proyecto}/datos', [EquipoController::class, 'guardarDatos'])->whereNumber('proyecto');
    Route::put('/{proyecto}/master', [EquipoController::class, 'guardarMaster'])->whereNumber('proyecto');
    Route::put('/{proyecto}/master/{equipo}/accesorios', [EquipoController::class, 'guardarAccesorios'])->whereNumber(['proyecto', 'equipo']);
});

// «Mantenimiento de equipos»: cronogramas y reportes en trabajo.
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:equipos,equipos_asistente,equipos_control'])->prefix('empleado/mantenimiento-equipos')->group(function () {
    Route::get('/{proyecto}', [MantenimientoEquipoController::class, 'ver'])->whereNumber('proyecto');
    Route::put('/equipo/{equipo}', [MantenimientoEquipoController::class, 'guardar'])->whereNumber('equipo');
    Route::post('/equipo/{equipo}/enviar', [MantenimientoEquipoController::class, 'enviar'])->whereNumber('equipo');
    Route::post('/reporte/{reporte}/atender', [MantenimientoEquipoController::class, 'atender'])->whereNumber('reporte');
});

// «Puntos de engrase»: digitar, revisar y aprobar.
Route::middleware(['auth:sanctum', 'actor:empleado', 'modulo:equipos,equipos_asistente,equipos_control'])->prefix('empleado/engrases-equipos')->group(function () {
    Route::get('/{proyecto}', [EngraseEquipoController::class, 'ver'])->whereNumber('proyecto');
    Route::post('/{proyecto}', [EngraseEquipoController::class, 'crear'])->whereNumber('proyecto');
    Route::put('/{proyecto}/avisos', [EngraseEquipoController::class, 'guardarAvisos'])->whereNumber('proyecto');
    Route::put('/hoja/{engrase}', [EngraseEquipoController::class, 'guardar'])->whereNumber('engrase');
    Route::delete('/hoja/{engrase}', [EngraseEquipoController::class, 'borrar'])->whereNumber('engrase');
    Route::post('/hoja/{engrase}/aprobar', [EngraseEquipoController::class, 'aprobar'])->whereNumber('engrase');
});

// «Actas de inspección»: ingreso, mensual y salida, y sus listas modelo. El
// gerente solo mira; el controlador de la API revisa a los demás.
foreach (['empleado' => ['auth:sanctum', 'actor:empleado'], 'staff' => ['auth:sanctum', 'actor:staff', 'permission:empleados.administrar']] as $actor => $mw) {
    Route::middleware($mw)->prefix("$actor/actas-equipos")->group(function () use ($actor) {
        Route::get('/opciones', [ActaEquipoController::class, 'opciones']);
        Route::get('/proyecto/{proyecto}', [ActaEquipoController::class, 'lista'])->whereNumber('proyecto');
        Route::get('/{acta}', [ActaEquipoController::class, 'ver'])->whereNumber('acta');
        Route::get('/{acta}/pdf', [ActaEquipoController::class, 'pdf'])->whereNumber('acta');
        Route::get('/{acta}/excel', [ActaEquipoController::class, 'excel'])->whereNumber('acta');
        if ($actor === 'empleado') {
            Route::post('/proyecto/{proyecto}', [ActaEquipoController::class, 'crear'])->whereNumber('proyecto');
            Route::put('/proyecto/{proyecto}/modelo/{tipo}', [ActaEquipoController::class, 'guardarModelo'])->whereNumber('proyecto');
            Route::put('/{acta}', [ActaEquipoController::class, 'guardar'])->whereNumber('acta');
            Route::delete('/{acta}', [ActaEquipoController::class, 'borrar'])->whereNumber('acta');
            Route::post('/{acta}/enviar', [ActaEquipoController::class, 'enviar'])->whereNumber('acta');
            Route::post('/{acta}/aprobar', [ActaEquipoController::class, 'aprobar'])->whereNumber('acta');
            Route::post('/{acta}/devolver', [ActaEquipoController::class, 'devolver'])->whereNumber('acta');
        }
    });
}

// «Consultas de equipos» (solo ver): estado, combustible, horas, km e historial (los mismos que ven las actas) y resumen de horómetro (también el Residente).
foreach (['empleado' => ['auth:sanctum', 'actor:empleado'], 'staff' => ['auth:sanctum', 'actor:staff', 'permission:empleados.administrar']] as $actor => $mw) {
    Route::middleware($mw)->prefix("$actor/consultas-equipos")->group(function () {
        Route::get('/opciones', [ConsultaEquipoController::class, 'opciones']);
        Route::get('/proyecto/{proyecto}/horometro', [ConsultaEquipoController::class, 'horometro'])->whereNumber('proyecto');
        Route::get('/proyecto/{proyecto}/horometro/{formato}', [ConsultaEquipoController::class, 'horometroArchivo'])->whereNumber('proyecto')->whereIn('formato', ['pdf', 'excel']);
        Route::get('/proyecto/{proyecto}/{reporte}', [ConsultaEquipoController::class, 'ver'])->whereNumber('proyecto');
        Route::get('/proyecto/{proyecto}/{reporte}/pdf', [ConsultaEquipoController::class, 'pdf'])->whereNumber('proyecto');
        Route::get('/proyecto/{proyecto}/{reporte}/excel', [ConsultaEquipoController::class, 'excel'])->whereNumber('proyecto');
    });
}

// «Partes de equipos» del personal de la obra (el controlador de la API revisa quién).
Route::middleware(['auth:sanctum', 'actor:empleado'])->prefix('empleado/partes-equipos')->group(function () {
    Route::get('/opciones', [ParteEquipoController::class, 'opciones']);
    Route::get('/por-aprobar', [ParteEquipoController::class, 'porAprobar']);
    Route::get('/proyecto/{proyecto}', [ParteEquipoController::class, 'lista'])->whereNumber('proyecto');
    Route::get('/proyecto/{proyecto}/por-llenar', [ParteEquipoController::class, 'porLlenar'])->whereNumber('proyecto');
    Route::post('/proyecto/{proyecto}', [ParteEquipoController::class, 'empezar'])->whereNumber('proyecto');
    Route::get('/{parte}', [ParteEquipoController::class, 'ver'])->whereNumber('parte');
    Route::get('/{parte}/pdf', [ParteEquipoController::class, 'pdf'])->whereNumber('parte');
    Route::put('/{parte}', [ParteEquipoController::class, 'guardar'])->whereNumber('parte');
    Route::delete('/{parte}', [ParteEquipoController::class, 'borrar'])->whereNumber('parte');
    Route::post('/{parte}/aceptar', [ParteEquipoController::class, 'aceptar'])->whereNumber('parte');
    Route::post('/{parte}/aprobar', [ParteEquipoController::class, 'aprobar'])->whereNumber('parte');
    Route::post('/{parte}/devolver', [ParteEquipoController::class, 'devolver'])->whereNumber('parte');
});

// «Paradas de equipos» del personal de la obra (el controlador de la API revisa quién).
Route::middleware(['auth:sanctum', 'actor:empleado'])->prefix('empleado/paradas-equipos')->group(function () {
    Route::get('/opciones', [ParadaEquipoController::class, 'opciones']);
    Route::get('/por-aprobar', [ParadaEquipoController::class, 'porAprobar']);
    Route::get('/proyecto/{proyecto}', [ParadaEquipoController::class, 'lista'])->whereNumber('proyecto');
    Route::get('/proyecto/{proyecto}/por-parar', [ParadaEquipoController::class, 'porParar'])->whereNumber('proyecto');
    Route::post('/proyecto/{proyecto}', [ParadaEquipoController::class, 'empezar'])->whereNumber('proyecto');
    Route::get('/{parada}', [ParadaEquipoController::class, 'ver'])->whereNumber('parada');
    Route::put('/{parada}', [ParadaEquipoController::class, 'guardar'])->whereNumber('parada');
    Route::delete('/{parada}', [ParadaEquipoController::class, 'borrar'])->whereNumber('parada');
    Route::post('/{parada}/aceptar', [ParadaEquipoController::class, 'aceptar'])->whereNumber('parada');
    Route::post('/{parada}/aprobar', [ParadaEquipoController::class, 'aprobar'])->whereNumber('parada');
    Route::post('/{parada}/devolver', [ParadaEquipoController::class, 'devolver'])->whereNumber('parada');
    Route::put('/{parada}/soluciones', [ParadaEquipoController::class, 'solucionar'])->whereNumber('parada');
});

// «Operadores de equipos»: asignar, y entregas y recepciones (el controlador de la API revisa quién).
Route::middleware(['auth:sanctum', 'actor:empleado'])->prefix('empleado/operadores-equipos')->group(function () {
    Route::get('/opciones', [OperadorEquipoController::class, 'opciones']);
    Route::get('/{proyecto}', [OperadorEquipoController::class, 'ver'])->whereNumber('proyecto');
    Route::get('/equipo/{equipo}/historial', [OperadorEquipoController::class, 'historial'])->whereNumber('equipo');
    Route::post('/equipo/{equipo}/asignar', [OperadorEquipoController::class, 'asignar'])->whereNumber('equipo');
    Route::post('/asignacion/{asignacion}/frente', [OperadorEquipoController::class, 'frente'])->whereNumber('asignacion');
    Route::post('/asignacion/{asignacion}/terminar', [OperadorEquipoController::class, 'terminar'])->whereNumber('asignacion');
    Route::post('/recepcion/{recepcion}/entregar', [OperadorEquipoController::class, 'entregar'])->whereNumber('recepcion');
    Route::post('/recepcion/{recepcion}/confirmar', [OperadorEquipoController::class, 'confirmar'])->whereNumber('recepcion');
});

// «Actividades de control»: las cambia Control de proyecto, Producción marca si están
// realizadas y el personal de equipos las ve (el controlador de la API revisa quién).
Route::middleware(['auth:sanctum', 'actor:empleado'])->prefix('empleado/actividades-control')->group(function () {
    Route::get('/opciones', [ActividadControlController::class, 'opciones']);
    Route::get('/{proyecto}', [ActividadControlController::class, 'ver'])->whereNumber('proyecto');
    Route::put('/{proyecto}', [ActividadControlController::class, 'guardar'])->whereNumber('proyecto');
    Route::get('/{proyecto}/presupuesto', [ActividadControlController::class, 'presupuesto'])->whereNumber('proyecto');
    Route::get('/{proyecto}/horas', [ActividadControlController::class, 'trabajadas'])->whereNumber('proyecto');
    Route::get('/{proyecto}/tiempos', [ActividadControlController::class, 'tiempos'])->whereNumber('proyecto');
    Route::put('/{proyecto}/tiempos', [ActividadControlController::class, 'guardarTiempos'])->whereNumber('proyecto');
    Route::get('/{proyecto}/equipos', [ActividadControlController::class, 'equipos'])->whereNumber('proyecto');
    Route::put('/{proyecto}/equipos/{equipo}', [ActividadControlController::class, 'asignar'])->whereNumber(['proyecto', 'equipo']);
    Route::put('/{proyecto}/equipos/{equipo}/horas', [ActividadControlController::class, 'horas'])->whereNumber(['proyecto', 'equipo']);
    Route::post('/{proyecto}/{actividad}/marcar', [ActividadControlController::class, 'marcar'])->whereNumber(['proyecto', 'actividad']);
    Route::post('/{proyecto}/{actividad}/terminar', [ActividadControlController::class, 'terminar'])->whereNumber(['proyecto', 'actividad']);
    Route::post('/{proyecto}/{actividad}/reactivar', [ActividadControlController::class, 'reactivar'])->whereNumber(['proyecto', 'actividad']);
});

// «Ver estado de personal»: la ven los mismos que la fuerza laboral; solo
// Recursos Humanos de la obra corrige o anula.
foreach (['empleado' => ['auth:sanctum', 'actor:empleado'], 'staff' => ['auth:sanctum', 'actor:staff', 'permission:empleados.administrar']] as $actor => $mw) {
    Route::middleware($mw)->prefix("$actor/estado-personal")->group(function () use ($actor) {
        Route::get('/opciones', [EstadoPersonalController::class, 'opciones']);
        Route::get('/', [EstadoPersonalController::class, 'ver']);
        Route::get('/excel', [EstadoPersonalController::class, 'excel']);
        Route::get('/{estado}/cambios', [EstadoPersonalController::class, 'cambios'])->whereNumber('estado');
        if ($actor === 'empleado') {
            Route::put('/{estado}', [EstadoPersonalController::class, 'corregir'])->whereNumber('estado');
            Route::post('/{estado}/anular', [EstadoPersonalController::class, 'anular'])->whereNumber('estado');
        }
    });
}

// «Ver fuerza laboral» (solo ver): gerente, administrador corporativo, RRHH,
// residente, Producción y Control de proyecto (el controlador revisa).
foreach (['empleado' => ['auth:sanctum', 'actor:empleado'], 'staff' => ['auth:sanctum', 'actor:staff', 'permission:empleados.administrar']] as $actor => $mw) {
    Route::middleware($mw)->prefix("$actor/fuerza-laboral")->group(function () {
        Route::get('/opciones', [FuerzaLaboralController::class, 'opciones']);
        Route::get('/', [FuerzaLaboralController::class, 'ver']);
        Route::get('/excel', [FuerzaLaboralController::class, 'excel']);
    });
}
// El Residente aprueba o devuelve; Producción y el Residente comentan (el controlador revisa).
Route::middleware(['auth:sanctum', 'actor:empleado'])->prefix('empleado/ver-tareo')->group(function () {
    Route::post('/{tareo}/aprobar', [VerTareoController::class, 'aprobar'])->whereNumber('tareo');
    Route::post('/{tareo}/devolver', [VerTareoController::class, 'devolver'])->whereNumber('tareo');
    Route::put('/{tareo}/comentarios', [VerTareoController::class, 'comentar'])->whereNumber('tareo');
});

// Configuración de los vales de almacén. «Flujo de vales»: el administrador
// corporativo decide por proyecto si cada tipo de vale necesita autorización
// y de qué área (el controlador revisa que lo sea); el gerente solo lo ve.
// «Formato de vales» (versión y fecha de aprobación del impreso): el gerente.
Route::middleware(['auth:sanctum', 'actor:empleado'])->prefix('empleado/flujo-vales')->group(function () {
    Route::get('/', [ValeConfigController::class, 'flujos']);
    Route::put('/{proyecto}', [ValeConfigController::class, 'guardarFlujo'])->whereNumber('proyecto');
});
Route::middleware(['auth:sanctum', 'actor:staff', 'permission:almacenes.administrar'])->group(function () {
    Route::get('/staff/flujo-vales', [ValeConfigController::class, 'flujos']);
    Route::get('/staff/formato-vales', [ValeConfigController::class, 'formatos']);
    Route::put('/staff/formato-vales', [ValeConfigController::class, 'guardarFormatos']);
});

// Requerimientos GUARDADOS por un DIGITADOR (lo envía el jefe de su área desde
// «Nuevo requerimiento» con borrador_id). ?vista=mios (digitador) | revisar (jefe).
Route::middleware(['auth:sanctum', 'actor:empleado'])->prefix('empleado/borradores-requerimiento')->group(function () {
    Route::get('/', [RequerimientoBorradorController::class, 'index']);
    Route::post('/', [RequerimientoBorradorController::class, 'store']);
    Route::get('/{borrador}', [RequerimientoBorradorController::class, 'show'])->whereNumber('borrador');
    Route::put('/{borrador}', [RequerimientoBorradorController::class, 'update'])->whereNumber('borrador');
    Route::delete('/{borrador}', [RequerimientoBorradorController::class, 'destroy'])->whereNumber('borrador');
    Route::post('/{borrador}/descartar', [RequerimientoBorradorController::class, 'descartar'])->whereNumber('borrador');
});

// Chat (botón flotante): empleados, gerente y proveedores. Los trabajadores de obra
// no tienen. Services\Chats decide quién habla con quién.
foreach (['empleado', 'staff', 'proveedor'] as $actor) {
    Route::middleware(['auth:sanctum', "actor:$actor"])->prefix("$actor/chat")->group(function () {
        Route::get('/opciones', [ChatController::class, 'opciones']);
        Route::get('/sin-leer', [ChatController::class, 'sinLeer']);
        Route::get('/contactos', [ChatController::class, 'contactos']);
        Route::get('/conversacion', [ChatController::class, 'conversacion']);
        Route::post('/conversacion', [ChatController::class, 'escribir'])->middleware('throttle:60,1');
        Route::post('/leido', [ChatController::class, 'leer']);
    });
}
