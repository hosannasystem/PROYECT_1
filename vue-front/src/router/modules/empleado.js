export default [
  // Requerimientos: cualquier empleado con acceso (no depende de módulos).
  {
    path: '/empleado/mis-requerimientos',
    name: 'empleado-mis-requerimientos',
    component: () => import('@/views/empleado/MisRequerimientos.vue'),
    meta: { actor: 'empleado' },
  },
  {
    path: '/empleado/requerimientos',
    name: 'empleado-requerimientos',
    component: () => import('@/views/empleado/Requerimientos.vue'),
    // Logística (gestiona) o Administración (solo ve).
    meta: { actor: 'empleado', modulo: ['logistica', 'administracion'] },
  },
  {
    path: '/empleado/requerimientos/:id(\\d+)/enviar',
    name: 'empleado-enviar-requerimiento',
    component: () => import('@/views/empleado/EnviarRequerimiento.vue'),
    // Enviar a proveedores: solo Logística.
    meta: { actor: 'empleado', modulo: 'logistica', menu: '/empleado/requerimientos' },
  },
  {
    path: '/empleado/por-aprobar',
    name: 'empleado-por-aprobar',
    component: () => import('@/views/empleado/PorAprobar.vue'),
    meta: { actor: 'empleado' },
  },
  {
    path: '/empleado/cotizaciones',
    name: 'empleado-cotizaciones',
    component: () => import('@/views/empleado/Cotizaciones.vue'),
    // Listas para cotizar: solo Logística.
    meta: { actor: 'empleado', modulo: 'logistica' },
  },
  {
    path: '/empleado/precios-proveedor',
    name: 'empleado-precios-proveedor',
    component: () => import('@/views/empleado/PreciosProveedor.vue'),
    // Administrador corporativo (aprueba) y Logística (mira); el backend revisa quién es.
    meta: { actor: 'empleado', modulo: ['logistica', 'administracion'] },
  },
  {
    path: '/empleado/cotizaciones/nueva',
    name: 'empleado-cotizacion-nueva',
    component: () => import('@/views/empleado/Cotizacion.vue'),
    meta: { actor: 'empleado', modulo: 'logistica', menu: '/empleado/cotizaciones' },
  },
  {
    path: '/empleado/cotizaciones/:id(\\d+)',
    name: 'empleado-cotizacion',
    component: () => import('@/views/empleado/Cotizacion.vue'),
    meta: { actor: 'empleado', modulo: 'logistica', menu: '/empleado/cotizaciones' },
  },
  {
    path: '/empleado/mis-requerimientos/nuevo',
    name: 'empleado-nuevo-requerimiento',
    component: () => import('@/views/empleado/NuevoRequerimiento.vue'),
    meta: { actor: 'empleado' },
  },
  {
    path: '/empleado',
    name: 'empleado-home',
    component: () => import('@/views/empleado/Home.vue'),
    meta: { actor: 'empleado' },
  },
  {
    path: '/empleado/almacenes',
    name: 'empleado-almacenes',
    component: () => import('@/views/empleado/MisAlmacenes.vue'),
    // Solo si alguna de sus áreas tiene el módulo Almacén.
    meta: { actor: 'empleado', modulo: 'almacen' },
  },
  {
    // «Requerimientos del proyecto» (Almacén, paso 1.2): los de sus almacenes; ve y comenta.
    path: '/empleado/requerimientos-almacen',
    name: 'empleado-requerimientos-almacen',
    component: () => import('@/views/empleado/RequerimientosAlmacen.vue'),
    meta: { actor: 'empleado', modulo: 'almacen' },
  },
  {
    path: '/empleado/recepcion-almacen',
    name: 'empleado-recepcion-almacen',
    component: () => import('@/views/empleado/RecepcionAlmacen.vue'),
    meta: { actor: 'empleado', modulo: 'almacen' },
  },
  {
    path: '/empleado/recepcion-almacen/:id(\\d+)',
    name: 'empleado-recepcion',
    component: () => import('@/views/empleado/RecepcionEnvio.vue'),
    meta: { actor: 'empleado', modulo: 'almacen', menu: '/empleado/recepcion-almacen' },
  },
  {
    path: '/empleado/stock-almacen',
    name: 'empleado-stock-almacen',
    component: () => import('@/views/empleado/StockAlmacen.vue'),
    meta: { actor: 'empleado', modulo: 'almacen' },
  },
  {
    path: '/empleado/inventario-almacen',
    name: 'empleado-inventario-almacen',
    component: () => import('@/views/empleado/InventarioAlmacen.vue'),
    meta: { actor: 'empleado', modulo: 'almacen' },
  },
  {
    path: '/empleado/inventario-final',
    name: 'empleado-inventario-final',
    component: () => import('@/views/empleado/InventarioFinal.vue'),
    meta: { actor: 'empleado', modulo: 'almacen' },
  },
  {
    // El detalle lo abren también quien revisa y quien recibe: el backend decide qué ve cada uno.
    path: '/empleado/inventario-final/:id(\\d+)',
    name: 'empleado-inventario-final-ver',
    component: () => import('@/views/empleado/InventarioFinalVer.vue'),
    props: true,
    meta: { actor: 'empleado', menu: '/empleado/inventario-final' },
  },
  {
    // Revisar, recibir o solo ver: residente, administrador de obra y administrador corporativo.
    path: '/empleado/inventarios-finales',
    name: 'empleado-inventarios-finales',
    component: () => import('@/views/empleado/InventariosFinalesConsulta.vue'),
    meta: { actor: 'empleado', perfil: 've_stock' },
  },
  {
    path: '/empleado/codificacion-almacen',
    name: 'empleado-codificacion-almacen',
    component: () => import('@/views/empleado/CodificacionAlmacen.vue'),
    meta: { actor: 'empleado', modulo: 'almacen' },
  },
  {
    path: '/empleado/stock-materiales',
    name: 'empleado-stock-materiales',
    component: () => import('@/views/empleado/StockConsulta.vue'),
    // Solo ver: residente, administrador de obra y administrador corporativo.
    meta: { actor: 'empleado', perfil: 've_stock' },
  },
  {
    // Requerimientos guardados por un DIGITADOR: él y el jefe de su área.
    path: '/empleado/requerimientos-guardados',
    name: 'empleado-requerimientos-guardados',
    component: () => import('@/views/empleado/RequerimientosGuardados.vue'),
    meta: { actor: 'empleado' },
  },
  {
    // «Vales de salida»: las áreas de un proyecto con almacén (el servidor revisa).
    path: '/empleado/vales-salida',
    name: 'empleado-vales-salida',
    component: () => import('@/views/empleado/ValesSalida.vue'),
    meta: { actor: 'empleado', perfil: 'pide_vales' },
  },
  {
    path: '/empleado/vales-salida/nuevo',
    name: 'empleado-vale-salida-nuevo',
    component: () => import('@/views/empleado/ValeSalidaForm.vue'),
    meta: { actor: 'empleado', perfil: 'pide_vales', menu: '/empleado/vales-salida' },
  },
  {
    path: '/empleado/vales-salida/:id(\\d+)',
    name: 'empleado-vale-salida',
    component: () => import('@/views/empleado/ValeSalidaForm.vue'),
    meta: { actor: 'empleado', perfil: 'pide_vales', menu: '/empleado/vales-salida' },
  },
  {
    // «Vales de entrada»: el área devuelve lo que salió con un vale retornable (fase 11).
    path: '/empleado/vales-entrada',
    name: 'empleado-vales-entrada',
    component: () => import('@/views/empleado/ValesEntrada.vue'),
    meta: { actor: 'empleado', perfil: 'pide_vales' },
  },
  {
    path: '/empleado/vales-entrada/nuevo',
    name: 'empleado-vale-entrada-nuevo',
    component: () => import('@/views/empleado/ValeEntradaForm.vue'),
    meta: { actor: 'empleado', perfil: 'pide_vales', menu: '/empleado/vales-entrada' },
  },
  {
    path: '/empleado/vales-entrada/:id(\\d+)',
    name: 'empleado-vale-entrada',
    component: () => import('@/views/empleado/ValeEntradaForm.vue'),
    meta: { actor: 'empleado', perfil: 'pide_vales', menu: '/empleado/vales-entrada' },
  },
  {
    // «Consulta de vales» (fase 13): residente, administradores y logístico; solo ver.
    path: '/empleado/vales-consulta',
    name: 'empleado-vales-consulta',
    component: () => import('@/views/empleado/ConsultaVales.vue'),
    meta: { actor: 'empleado', perfil: 've_vales' },
  },
  {
    // «Herramientas por devolver» del área, por trabajador (fase 12).
    path: '/empleado/herramientas-por-devolver',
    name: 'empleado-herramientas-por-devolver',
    component: () => import('@/views/empleado/HerramientasPorDevolver.vue'),
    meta: { actor: 'empleado', perfil: 'pide_vales', quien: 'area' },
  },
  {
    // «Autorizar vales»: el área elegida en «Flujo de vales» (el servidor revisa).
    path: '/empleado/autorizar-vales',
    name: 'empleado-autorizar-vales',
    component: () => import('@/views/empleado/AutorizarVales.vue'),
    meta: { actor: 'empleado', perfil: 'autoriza_vales' },
  },
  {
    // «Trabajadores de obra» y sus fichas: Recursos Humanos (edita) y administradores (solo ven).
    path: '/empleado/trabajadores',
    name: 'empleado-trabajadores',
    component: () => import('@/views/empleado/Trabajadores.vue'),
    meta: { actor: 'empleado', perfil: 've_trabajadores' },
  },
  {
    // Links de registro y aprobación de los trabajadores (mismos permisos que «Trabajadores de obra»).
    path: '/empleado/ingreso-trabajadores',
    name: 'empleado-ingreso-trabajadores',
    component: () => import('@/views/empleado/IngresoTrabajadores.vue'),
    meta: { actor: 'empleado', perfil: 've_trabajadores' },
  },
  {
    // «Configuración de RRHH»: mensajes, requisitos y formatos (Recursos Humanos).
    path: '/empleado/rrhh-configuracion',
    name: 'empleado-rrhh-configuracion',
    component: () => import('@/views/empleado/ConfiguracionRrhh.vue'),
    meta: { actor: 'empleado', modulo: 'recursos_humanos' },
  },
  {
    // «Tareo» del mes por proyecto y régimen (Recursos Humanos).
    path: '/empleado/tareo',
    name: 'empleado-tareo',
    component: () => import('@/views/empleado/Tareo.vue'),
    meta: { actor: 'empleado', modulo: 'recursos_humanos' },
  },
  {
    // «Rooster» por proyecto, régimen y rango de fechas (Recursos Humanos).
    path: '/empleado/rooster',
    name: 'empleado-rooster',
    component: () => import('@/views/empleado/Rooster.vue'),
    meta: { actor: 'empleado', modulo: 'recursos_humanos' },
  },
  {
    // «Revisar rooster»: las áreas del proyecto aceptan o modifican; el residente aprueba.
    path: '/empleado/revisar-rooster',
    name: 'empleado-revisar-rooster',
    component: () => import('@/views/empleado/RevisarRooster.vue'),
    meta: { actor: 'empleado', perfil: 've_rooster' },
  },
  {
    // «Tareo corporativo»: el de la oficina central (administrador corporativo).
    path: '/empleado/tareo-corporativo',
    name: 'empleado-tareo-corporativo',
    component: () => import('@/views/empleado/TareoCorporativo.vue'),
    meta: { actor: 'empleado', perfil: 'tareo_corporativo' },
  },
  {
    // «Mis herramientas»: lo que tiene a su cargo (vales retornables).
    path: '/empleado/mis-herramientas',
    name: 'empleado-mis-herramientas',
    component: () => import('@/views/empleado/MisHerramientas.vue'),
    meta: { actor: 'empleado', perfil: 'mis_herramientas' },
  },
  {
    // «Mi tareo»: su propia fila de cada mes.
    path: '/empleado/mi-tareo',
    name: 'empleado-mi-tareo',
    component: () => import('@/views/empleado/MiTareo.vue'),
    meta: { actor: 'empleado', perfil: 'mi_tareo' },
  },
  {
    // «Ver tareo»: solo ver y descargar.
    path: '/empleado/ver-tareo',
    name: 'empleado-ver-tareo',
    component: () => import('@/views/empleado/VerTareo.vue'),
    meta: { actor: 'empleado', perfil: 've_tareo' },
  },
  {
    // «Ver fuerza laboral»: solo ver.
    path: '/empleado/fuerza-laboral',
    name: 'empleado-fuerza-laboral',
    component: () => import('@/views/empleado/FuerzaLaboral.vue'),
    meta: { actor: 'empleado', perfil: 've_fuerza_laboral' },
  },
  {
    // «Equipos»: datos, máster y accesorios (jefe de equipos, asistente y controlador).
    path: '/empleado/equipos',
    name: 'empleado-equipos',
    component: () => import('@/views/empleado/Equipos.vue'),
    meta: { actor: 'empleado', modulo: ['equipos', 'equipos_asistente', 'equipos_control'] },
  },
  {
    // «Partes de equipos»: aprobar, llenar por el operador y ver todos.
    path: '/empleado/partes-equipos',
    name: 'empleado-partes-equipos',
    component: () => import('@/views/empleado/PartesEquipos.vue'),
    meta: { actor: 'empleado', perfil: 've_partes_equipos' },
  },
  {
    path: '/empleado/partes-equipos/:id(\\d+)',
    name: 'empleado-parte-equipo',
    component: () => import('@/views/empleado/ParteEquipo.vue'),
    meta: { actor: 'empleado', perfil: 've_partes_equipos', menu: '/empleado/partes-equipos' },
  },
  {
    // «Mantenimiento de equipos»: cronogramas y reportes en trabajo.
    path: '/empleado/mantenimiento-equipos',
    name: 'empleado-mantenimiento-equipos',
    component: () => import('@/views/empleado/MantenimientoEquipos.vue'),
    meta: { actor: 'empleado', modulo: ['equipos', 'equipos_asistente', 'equipos_control'] },
  },
  {
    // «Puntos de engrase»: digitar, revisar y aprobar.
    path: '/empleado/engrases-equipos',
    name: 'empleado-engrases-equipos',
    component: () => import('@/views/empleado/EngrasesEquipos.vue'),
    meta: { actor: 'empleado', modulo: ['equipos', 'equipos_asistente', 'equipos_control'] },
  },
  {
    // «Consultas de equipos»: estado, combustible, horas, km e historial (los mismos que ven las actas) y resumen de horómetro (también el Residente).
    path: '/empleado/consultas-equipos',
    name: 'empleado-consultas-equipos',
    component: () => import('@/views/empleado/ConsultasEquipos.vue'),
    meta: { actor: 'empleado', perfil: 've_consultas_equipos' },
  },
  {
    // «Actas de inspección»: ingreso, mensual y salida.
    path: '/empleado/actas-equipos',
    name: 'empleado-actas-equipos',
    component: () => import('@/views/empleado/ActasEquipos.vue'),
    meta: { actor: 'empleado', perfil: 've_actas_equipos' },
  },
  {
    path: '/empleado/actas-equipos/:id(\\d+)',
    name: 'empleado-acta-equipo',
    component: () => import('@/views/empleado/ActaEquipo.vue'),
    meta: { actor: 'empleado', perfil: 've_actas_equipos' },
  },
  {
    // «Paradas de equipos»: aprobar, llenar por el operador, soluciones y ver todas.
    path: '/empleado/paradas-equipos',
    name: 'empleado-paradas-equipos',
    component: () => import('@/views/empleado/ParadasEquipos.vue'),
    meta: { actor: 'empleado', perfil: 've_partes_equipos' },
  },
  {
    path: '/empleado/paradas-equipos/:id(\\d+)',
    name: 'empleado-parada-equipo',
    component: () => import('@/views/empleado/ParadaEquipo.vue'),
    meta: { actor: 'empleado', perfil: 've_partes_equipos', menu: '/empleado/paradas-equipos' },
  },
  {
    // «Operadores de equipos»: asignar, y entregas y recepciones.
    path: '/empleado/operadores-equipos',
    name: 'empleado-operadores-equipos',
    component: () => import('@/views/empleado/OperadoresEquipos.vue'),
    meta: { actor: 'empleado', perfil: 've_operadores_equipos' },
  },
  {
    // «Actividades de control»: las cambia Control de proyecto, Producción marca su avance y el personal de equipos las ve.
    path: '/empleado/actividades-control',
    name: 'empleado-actividades-control',
    component: () => import('@/views/empleado/ActividadesControl.vue'),
    meta: { actor: 'empleado', perfil: 've_actividades_control' },
  },
  {
    // «Ver estado de personal»: los mismos que ven la fuerza laboral.
    path: '/empleado/estado-personal',
    name: 'empleado-estado-personal',
    component: () => import('@/views/empleado/EstadoPersonal.vue'),
    meta: { actor: 'empleado', perfil: 've_fuerza_laboral' },
  },
  {
    // «Flujo de vales»: solo el administrador corporativo.
    path: '/empleado/flujo-vales',
    name: 'empleado-flujo-vales',
    component: () => import('@/views/empleado/FlujoVales.vue'),
    meta: { actor: 'empleado', perfil: 'configura_vales' },
  },
  {
    // «Presupuesto base»: residente de obra, Control de proyecto y administrador corporativo.
    path: '/empleado/presupuesto',
    name: 'empleado-presupuesto',
    component: () => import('@/views/empleado/Presupuesto.vue'),
    meta: { actor: 'empleado', perfil: 've_presupuesto' },
  },
  {
    // «Reporte diario»: Producción lo llena, Control de proyecto lo revisa y el residente lo ve.
    path: '/empleado/reporte-diario',
    name: 'empleado-reporte-diario',
    component: () => import('@/views/empleado/ReporteDiario.vue'),
    meta: { actor: 'empleado', perfil: 've_reporte_diario' },
  },
  {
    // «Cronograma»: lo sube Control de proyecto y el residente le da su conformidad.
    path: '/empleado/cronograma',
    name: 'empleado-cronograma',
    component: () => import('@/views/empleado/Cronograma.vue'),
    meta: { actor: 'empleado', perfil: 've_presupuesto' },
  },
  {
    // «Resumen de metrados»: lo ejecutado en cada valorización; las abre Control de proyecto.
    path: '/empleado/resumen-metrados',
    name: 'empleado-resumen-metrados',
    component: () => import('@/views/empleado/ResumenMetrados.vue'),
    meta: { actor: 'empleado', perfil: 've_presupuesto' },
  },
  {
    // «Valorización»: cuánto se cobra en cada una.
    path: '/empleado/valorizacion',
    name: 'empleado-valorizacion',
    component: () => import('@/views/empleado/Valorizacion.vue'),
    meta: { actor: 'empleado', perfil: 've_presupuesto' },
  },
  {
    // «Reportes»: lo gastado, lo valorizado y el personal entre dos fechas (RRHH, solo el personal).
    path: '/empleado/reportes',
    name: 'empleado-reportes',
    component: () => import('@/views/empleado/Reportes.vue'),
    meta: { actor: 'empleado', perfil: 've_reportes' },
  },
  {
    // «Quién puede pedir» a cada grupo del presupuesto: el administrador corporativo lo ve; lo configura el gerente.
    path: '/empleado/quien-pide',
    name: 'empleado-quien-pide',
    component: () => import('@/views/empleado/QuienPide.vue'),
    meta: { actor: 'empleado', perfil: 've_control_gasto' },
  },
  {
    // «Control del gasto»: solo el administrador corporativo (muestra precios).
    path: '/empleado/control-gasto',
    name: 'empleado-control-gasto',
    component: () => import('@/views/empleado/ControlGasto.vue'),
    meta: { actor: 'empleado', perfil: 've_control_gasto' },
  },
  {
    // «Valorización de equipos»: lo que se paga a cada proveedor por sus equipos.
    path: '/empleado/valorizacion-equipos',
    name: 'empleado-valorizacion-equipos',
    component: () => import('@/views/empleado/ValorizacionEquipos.vue'),
    meta: { actor: 'empleado', perfil: 've_valorizacion_equipos' },
  },
  {
    // «Contratos de alquiler»: horas máquina y tarifa acordadas con el proveedor de equipos.
    path: '/empleado/contratos-alquiler',
    name: 'empleado-contratos-alquiler',
    component: () => import('@/views/empleado/ContratosAlquiler.vue'),
    meta: { actor: 'empleado', perfil: 've_contratos_alquiler' },
  },
  {
    // «Planillas»: lo que costó cada persona.
    path: '/empleado/planillas',
    name: 'empleado-planillas',
    component: () => import('@/views/empleado/Planillas.vue'),
    meta: { actor: 'empleado', perfil: 've_planillas' },
  },
  {
    // «Centros de costo adicionales»: los escribe el administrador corporativo.
    path: '/empleado/centros-adicionales',
    name: 'empleado-centros-adicionales',
    component: () => import('@/views/empleado/CentrosAdicionales.vue'),
    meta: { actor: 'empleado', perfil: 've_control_gasto' },
  },
  {
    // «Fuera de presupuesto»: el administrador corporativo decide de dónde sale cada compra.
    path: '/empleado/fuera-presupuesto',
    name: 'empleado-fuera-presupuesto',
    component: () => import('@/views/empleado/FueraPresupuesto.vue'),
    meta: { actor: 'empleado', perfil: 've_control_gasto' },
  },
  {
    // «Movimiento entre almacenes» solo para ver (residente y administradores).
    path: '/empleado/traslados-consulta',
    name: 'empleado-traslados-consulta',
    component: () => import('@/views/empleado/TrasladosConsulta.vue'),
    meta: { actor: 'empleado', perfil: 've_stock' },
  },
  {
    path: '/empleado/stock-mi-area',
    name: 'empleado-stock-mi-area',
    component: () => import('@/views/empleado/StockMiArea.vue'),
    // Cualquier empleado, si lo que pidió su área tiene stock.
    meta: { actor: 'empleado', perfil: 'stock_mi_area' },
  },
  {
    path: '/empleado/tipos-orden',
    name: 'empleado-tipos-orden',
    component: () => import('@/views/empleado/TiposOrden.vue'),
    // Solo si alguna de sus áreas tiene el módulo Logística.
    meta: { actor: 'empleado', modulo: 'logistica' },
  },
  {
    path: '/empleado/conformidad-almacen',
    name: 'empleado-conformidad-almacen',
    component: () => import('@/views/empleado/ConformidadAlmacen.vue'),
    meta: { actor: 'empleado', modulo: 'administracion' },
  },
  {
    path: '/empleado/correos-recepcion',
    name: 'empleado-correos-recepcion',
    component: () => import('@/views/empleado/CorreosRecepcion.vue'),
    // Solo si alguna de sus áreas tiene el módulo Logística.
    meta: { actor: 'empleado', modulo: 'logistica' },
  },
  {
    path: '/empleado/tipos-cambio',
    name: 'empleado-tipos-cambio',
    component: () => import('@/views/empleado/TiposCambio.vue'),
    // Si alguna de sus áreas tiene Logística, Contabilidad o Tesorería (basta una).
    meta: { actor: 'empleado', modulo: ['logistica', 'contabilidad', 'tesoreria'] },
  },
  {
    path: '/empleado/tipos-requerimiento',
    name: 'empleado-tipos-requerimiento',
    component: () => import('@/views/empleado/TiposRequerimiento.vue'),
    // Si alguna de sus áreas tiene Logística o Administración (basta una).
    meta: { actor: 'empleado', modulo: ['logistica', 'administracion'] },
  },
  {
    path: '/empleado/rubros-proveedor',
    name: 'empleado-rubros-proveedor',
    component: () => import('@/views/empleado/RubrosProveedor.vue'),
    meta: { actor: 'empleado', modulo: 'logistica' },
  },
  {
    path: '/empleado/enlaces-proveedor',
    name: 'empleado-enlaces-proveedor',
    component: () => import('@/views/empleado/EnlacesProveedor.vue'),
    // Solo Logística crea los links.
    meta: { actor: 'empleado', modulo: 'logistica' },
  },
  {
    path: '/empleado/proveedores',
    name: 'empleado-proveedores',
    component: () => import('@/views/empleado/Proveedores.vue'),
    // Logística aprueba; Administración solo ve.
    meta: { actor: 'empleado', modulo: ['logistica', 'administracion'] },
  },
  {
    path: '/empleado/tipos-compra',
    name: 'empleado-tipos-compra',
    component: () => import('@/views/empleado/TiposCompra.vue'),
    // Solo si alguna de sus áreas tiene Administración.
    meta: { actor: 'empleado', modulo: 'administracion' },
  },
  {
    path: '/empleado/ordenes',
    name: 'empleado-ordenes',
    component: () => import('@/views/empleado/Ordenes.vue'),
    meta: { actor: 'empleado', modulo: 'logistica' },
  },
  {
    path: '/empleado/ordenes/nueva/:envio(\\d+)',
    name: 'empleado-orden-nueva',
    component: () => import('@/views/empleado/Orden.vue'),
    meta: { actor: 'empleado', modulo: 'logistica', menu: '/empleado/ordenes' },
  },
  {
    path: '/empleado/ordenes/nueva-recibida/:recibido(\\d+)',
    name: 'empleado-orden-recibida',
    component: () => import('@/views/empleado/Orden.vue'),
    meta: { actor: 'empleado', modulo: 'logistica', menu: '/empleado/ordenes' },
  },
  {
    path: '/empleado/ordenes/nueva-valorizacion/:valorizacion(\\d+)',
    name: 'empleado-orden-valorizacion',
    component: () => import('@/views/empleado/OrdenValorizacion.vue'),
    meta: { actor: 'empleado', modulo: 'logistica', menu: '/empleado/ordenes' },
  },
  {
    path: '/empleado/ordenes/nueva-hospedaje/:valorizacion(\\d+)',
    name: 'empleado-orden-hospedaje',
    component: () => import('@/views/empleado/OrdenValorizacion.vue'),
    meta: { actor: 'empleado', modulo: 'logistica', menu: '/empleado/ordenes' },
  },
  {
    path: '/empleado/ordenes/nueva-alimentacion/:valorizacion(\\d+)',
    name: 'empleado-orden-alimentacion',
    component: () => import('@/views/empleado/OrdenValorizacion.vue'),
    meta: { actor: 'empleado', modulo: 'logistica', menu: '/empleado/ordenes' },
  },
  {
    path: '/empleado/ordenes/:id(\\d+)',
    name: 'empleado-orden',
    component: () => import('@/views/empleado/Orden.vue'),
    meta: { actor: 'empleado', modulo: 'logistica', menu: '/empleado/ordenes' },
  },
  {
    path: '/empleado/envios-almacen',
    name: 'empleado-envios-almacen',
    component: () => import('@/views/empleado/EnviosAlmacen.vue'),
    meta: { actor: 'empleado', modulo: 'logistica' },
  },
  {
    path: '/empleado/envios-almacen/nuevo/:orden(\\d+)',
    name: 'empleado-envio-almacen-nuevo',
    component: () => import('@/views/empleado/EnvioAlmacen.vue'),
    meta: { actor: 'empleado', modulo: 'logistica', menu: '/empleado/envios-almacen' },
  },
  {
    path: '/empleado/envios-almacen/nuevo-sin-orden/:reqEnvio(\\d+)',
    name: 'empleado-envio-almacen-sin-orden',
    component: () => import('@/views/empleado/EnvioAlmacen.vue'),
    meta: { actor: 'empleado', modulo: 'logistica', menu: '/empleado/envios-almacen' },
  },
  {
    path: '/empleado/envios-almacen/:id(\\d+)',
    name: 'empleado-envio-almacen',
    component: () => import('@/views/empleado/EnvioAlmacen.vue'),
    meta: { actor: 'empleado', modulo: 'logistica', menu: '/empleado/envios-almacen' },
  },
  {
    path: '/empleado/traslados-almacen',
    name: 'empleado-traslados-almacen',
    component: () => import('@/views/empleado/TrasladosAlmacen.vue'),
    meta: { actor: 'empleado', modulo: 'logistica' },
  },
  {
    path: '/empleado/traslados-almacen/nuevo',
    name: 'empleado-traslado-nuevo',
    component: () => import('@/views/empleado/TrasladoNuevo.vue'),
    meta: { actor: 'empleado', modulo: 'logistica', menu: '/empleado/traslados-almacen' },
  },
  {
    path: '/empleado/traslados-salida',
    name: 'empleado-traslados-salida',
    component: () => import('@/views/empleado/TrasladosSalida.vue'),
    meta: { actor: 'empleado', modulo: 'almacen' },
  },
  {
    path: '/empleado/traslados-ingreso',
    name: 'empleado-traslados-ingreso',
    component: () => import('@/views/empleado/TrasladosIngreso.vue'),
    meta: { actor: 'empleado', modulo: 'almacen' },
  },
  {
    path: '/empleado/devoluciones-salida',
    name: 'empleado-devoluciones-salida',
    component: () => import('@/views/empleado/DevolucionesSalida.vue'),
    meta: { actor: 'empleado', modulo: 'almacen' },
  },
  {
    path: '/empleado/devoluciones-ingreso',
    name: 'empleado-devoluciones-ingreso',
    component: () => import('@/views/empleado/DevolucionesIngreso.vue'),
    meta: { actor: 'empleado', modulo: 'almacen' },
  },
  {
    // «Vales por despachar»: el almacenero entrega los vales de salida (fase 9).
    path: '/empleado/vales-despacho',
    name: 'empleado-vales-despacho',
    component: () => import('@/views/empleado/DespacharVales.vue'),
    meta: { actor: 'empleado', modulo: 'almacen' },
  },
  {
    // «Vales de entrada por recibir»: el almacenero recibe las devoluciones y repone (fase 11).
    path: '/empleado/vales-recepcion',
    name: 'empleado-vales-recepcion',
    component: () => import('@/views/empleado/RecibirValesEntrada.vue'),
    meta: { actor: 'empleado', modulo: 'almacen' },
  },
  {
    // «Herramientas por devolver» de sus almacenes, por trabajador (fase 12).
    path: '/empleado/almacen-por-devolver',
    name: 'empleado-almacen-por-devolver',
    component: () => import('@/views/empleado/HerramientasPorDevolver.vue'),
    meta: { actor: 'empleado', modulo: 'almacen', quien: 'almacen' },
  },
  {
    path: '/empleado/salidas-robo',
    name: 'empleado-salidas-robo',
    component: () => import('@/views/empleado/SalidasRobo.vue'),
    meta: { actor: 'empleado', modulo: 'almacen' },
  },
  {
    path: '/empleado/comprobantes-recibidos',
    name: 'empleado-comprobantes-recibidos',
    component: () => import('@/views/empleado/ComprobantesRecibidos.vue'),
    // Logística, Contabilidad o Administración; el backend limita al administrador de obra a sus proyectos.
    meta: { actor: 'empleado', modulo: ['logistica', 'contabilidad', 'administracion'] },
  },
  {
    path: '/empleado/programar-pagos',
    name: 'empleado-programar-pagos',
    component: () => import('@/views/empleado/ProgramarPagos.vue'),
    meta: { actor: 'empleado', modulo: 'logistica' },
  },
  {
    path: '/empleado/pagar-proveedores',
    name: 'empleado-pagar-proveedores',
    component: () => import('@/views/empleado/PagarProveedores.vue'),
    meta: { actor: 'empleado', modulo: 'tesoreria' },
  },
  {
    path: '/empleado/cuentas-empresa',
    name: 'empleado-cuentas-empresa',
    component: () => import('@/views/empleado/CuentasEmpresa.vue'),
    meta: { actor: 'empleado', perfil: 've_cuentas_empresa' },
  },
  {
    path: '/empleado/valorizacion-alimentacion',
    name: 'empleado-valorizacion-alimentacion',
    component: () => import('@/views/empleado/ValorizacionAlimentacion.vue'),
    meta: { actor: 'empleado', perfil: 've_valorizacion_alimentacion' },
  },
  {
    path: '/empleado/valorizacion-hospedaje',
    name: 'empleado-valorizacion-hospedaje',
    component: () => import('@/views/empleado/ValorizacionHospedaje.vue'),
    meta: { actor: 'empleado', perfil: 've_valorizacion_hospedaje' },
  },
  {
    path: '/empleado/presupuestos-corporativos',
    name: 'empleado-presupuestos-corporativos',
    component: () => import('@/views/empleado/PresupuestosCorporativos.vue'),
    meta: { actor: 'empleado', perfil: 've_presupuestos_corporativos' },
  },
  {
    path: '/empleado/requerimientos-personal',
    name: 'empleado-requerimientos-personal',
    component: () => import('@/views/empleado/RequerimientosPersonal.vue'),
    meta: { actor: 'empleado', perfil: 've_requerimiento_personal' },
  },
  {
    path: '/empleado/pedidos-hospedaje',
    name: 'empleado-pedidos-hospedaje',
    component: () => import('@/views/empleado/PedidosHospedaje.vue'),
    meta: { actor: 'empleado', perfil: 've_hospedaje' },
  },
  {
    path: '/empleado/pedidos-alimentacion',
    name: 'empleado-pedidos-alimentacion',
    component: () => import('@/views/empleado/PedidosAlimentacion.vue'),
    meta: { actor: 'empleado', perfil: 've_alimentacion' },
  },
  {
    path: '/empleado/clientes',
    name: 'empleado-clientes',
    component: () => import('@/views/empleado/Clientes.vue'),
    // Los mismos de «Cuentas de la empresa».
    meta: { actor: 'empleado', perfil: 've_cuentas_empresa' },
  },
  {
    path: '/empleado/ingresos',
    name: 'empleado-ingresos',
    component: () => import('@/views/empleado/Ingresos.vue'),
    meta: { actor: 'empleado', perfil: 've_cuentas_empresa' },
  },
  {
    path: '/empleado/prestamos',
    name: 'empleado-prestamos',
    component: () => import('@/views/empleado/Prestamos.vue'),
    meta: { actor: 'empleado', perfil: 've_cuentas_empresa' },
  },
  {
    path: '/empleado/reporte-pagos',
    name: 'empleado-reporte-pagos',
    component: () => import('@/views/empleado/ReportePagos.vue'),
    meta: { actor: 'empleado', perfil: 've_reporte_pagos' },
  },
  {
    path: '/empleado/aprobacion-ordenes',
    name: 'empleado-aprobacion-ordenes',
    component: () => import('@/views/empleado/AprobacionOrdenes.vue'),
    // Administrador de obra o corporativo; el backend revisa de qué órdenes.
    meta: { actor: 'empleado', modulo: 'administracion' },
  },
  {
    path: '/empleado/terminos-orden',
    name: 'empleado-terminos-orden',
    component: () => import('@/views/empleado/TerminosOrden.vue'),
    // Solo si alguna de sus áreas tiene el módulo Logística.
    meta: { actor: 'empleado', modulo: 'logistica' },
  },
  {
    path: '/empleado/unidades-medida',
    name: 'empleado-unidades-medida',
    component: () => import('@/views/empleado/UnidadesMedida.vue'),
    // Solo si alguna de sus áreas tiene el módulo Logística.
    meta: { actor: 'empleado', modulo: 'logistica' },
  },
  {
    path: '/empleado/grupos-material',
    name: 'empleado-grupos-material',
    component: () => import('@/views/empleado/GruposMaterial.vue'),
    // Solo si alguna de sus áreas tiene el módulo Logística.
    meta: { actor: 'empleado', modulo: 'logistica' },
  },
  {
    path: '/empleado/materiales',
    name: 'empleado-materiales',
    component: () => import('@/views/empleado/Materiales.vue'),
    // Logística lo edita; Administración y Almacén solo lo ven y lo descargan.
    meta: { actor: 'empleado', modulo: ['logistica', 'administracion', 'almacen'] },
  },
  {
    path: '/empleado/kardex-epp',
    name: 'empleado-kardex-epp',
    component: () => import('@/views/empleado/KardexEpp.vue'),
    // Responsable del almacén de la obra; el backend revisa de cuál.
    meta: { actor: 'empleado', modulo: 'almacen' },
  },
  {
    path: '/empleado/ver-kardex-epp',
    name: 'empleado-ver-kardex-epp',
    component: () => import('@/views/empleado/VerKardexEpp.vue'),
    // Residente, Producción, RRHH y administrador corporativo; el backend revisa de qué obras.
    meta: { actor: 'empleado' },
  },
  {
    path: '/empleado/acciones-trabajador',
    name: 'empleado-acciones-trabajador',
    component: () => import('@/views/empleado/AccionesTrabajador.vue'),
    // Todas las áreas de obra, RRHH y administrador corporativo; el backend revisa de qué obras.
    meta: { actor: 'empleado' },
  },
  {
    path: '/empleado/historial-trabajador',
    name: 'empleado-historial-trabajador',
    component: () => import('@/views/empleado/HistorialTrabajador.vue'),
    // RRHH, administrador corporativo y residente; el backend revisa de qué obras.
    meta: { actor: 'empleado' },
  },
  {
    path: '/empleado/cambiar-password',
    name: 'empleado-cambiar-password',
    component: () => import('@/views/empleado/CambiarPassword.vue'),
    meta: { actor: 'empleado' },
  },
]
