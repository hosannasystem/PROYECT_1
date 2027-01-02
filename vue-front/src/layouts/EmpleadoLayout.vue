<script setup>
import { ref, computed, onMounted } from 'vue'
import { useAppStore } from '@/stores/AppStore'
import { useAuthStore } from '@/stores/AuthStore'
import { useRouter, useRoute } from 'vue-router'
import { UserFilled, OfficeBuilding, Postcard, Sunny, Moon, SwitchButton, House, Fold, Expand, Menu, Lock, Box, Tickets, Message, Money, Memo, ShoppingCart, Odometer, Collection, Goods, Link, Suitcase, Document, Checked, Files, PriceTag, Sell, Notebook, DocumentCopy, DocumentChecked, Ticket, Van, Download, Histogram, Finished, Upload, Stamp, Switch, WarningFilled, Wallet, CreditCard, Share, User, Clock, Setting, Calendar, View, Timer, DataLine, FirstAidKit, ChatLineSquare, VideoPause, Tools, Operation, DataAnalysis, ForkSpoon, HomeFilled } from '@element-plus/icons-vue'
import { useStorage } from '@vueuse/core'
import { usePorAprobar } from '@/composables/usePorAprobar'

const appStore = useAppStore()
const authStore = useAuthStore()
const router = useRouter()
const route = useRoute()

const colapsado = useStorage('empleado-sidebar-colapsado', false)
const mobileAbierto = ref(false)
const empresa = computed(() => authStore.empleado?.empresa || null)

const iniciales = computed(() => {
  const nombre = authStore.empleado?.nombre_completo || ''
  return nombre.split(' ').map((p) => p[0]).slice(0, 2).join('').toUpperCase() || '··'
})

async function salir() {
  await authStore.logout()
  router.push({ name: 'login' })
}

// Menú: Inicio + las opciones de cada módulo que tienen sus áreas. Una
// pantalla puede ser de varios módulos (Tipo de cambio: Logística y
// Contabilidad): si tiene los dos, sale una sola vez.
const TIPO_CAMBIO = { to: '/empleado/tipos-cambio', label: 'Tipo de cambio', icon: Money }
const TIPOS_REQUERIMIENTO = { to: '/empleado/tipos-requerimiento', label: 'Tipos de requerimiento', icon: Memo }
const MATERIALES = { to: '/empleado/materiales', label: 'Catálogo de materiales', icon: Goods }
const PROVEEDORES = { to: '/empleado/proveedores', label: 'Relación de proveedores', icon: Suitcase }
const REQUERIMIENTOS = { to: '/empleado/requerimientos', label: 'Requerimientos', icon: Files }
const PRECIOS_PROVEEDOR = { to: '/empleado/precios-proveedor', label: 'Precios de proveedor', icon: Sell }
const EQUIPOS = { to: '/empleado/equipos', label: 'Equipos', icon: Van }
const ACTIVIDADES_CONTROL = { to: '/empleado/actividades-control', label: 'Actividades de control', icon: Memo }
const MODULOS_MENU = {
  almacen: [
    { to: '/empleado/requerimientos-almacen', label: 'Requerimientos del proyecto', icon: Files },
    { to: '/empleado/almacenes', label: 'Mis almacenes', icon: Box },
    { to: '/empleado/recepcion-almacen', label: 'Ingreso a almacén', icon: Download },
    { to: '/empleado/traslados-salida', label: 'Solicitudes de logístico', icon: Switch },
    { to: '/empleado/traslados-ingreso', label: 'Otros ingresos de material', icon: Download },
    { to: '/empleado/devoluciones-salida', label: 'Salida de material entre almacenes', icon: Upload },
    { to: '/empleado/devoluciones-ingreso', label: 'Entrada de material entre almacenes', icon: Download },
    { to: '/empleado/vales-despacho', label: 'Vales por despachar', icon: Tickets },
    { to: '/empleado/vales-recepcion', label: 'Vales de entrada por recibir', icon: Download },
    { to: '/empleado/almacen-por-devolver', label: 'Herramientas por devolver al almacén', icon: Clock },
    { to: '/empleado/salidas-robo', label: 'Salida por robo o extravío', icon: WarningFilled },
    { to: '/empleado/stock-almacen', label: 'Stock de materiales', icon: Histogram },
    { to: '/empleado/inventario-almacen', label: 'Inventario inicial', icon: Upload },
    { to: '/empleado/codificacion-almacen', label: 'Codificación de inventario', icon: PriceTag },
    { to: '/empleado/inventario-final', label: 'Inventario final', icon: Stamp },
    MATERIALES,
  ],
  logistica: [
    REQUERIMIENTOS,
    { to: '/empleado/cotizaciones', label: 'Cotizaciones', icon: PriceTag },
    PRECIOS_PROVEEDOR,
    { to: '/empleado/ordenes', label: 'Órdenes', icon: DocumentCopy },
    { to: '/empleado/envios-almacen', label: 'Envío a almacén', icon: Van },
    { to: '/empleado/traslados-almacen', label: 'Movimiento entre almacenes', icon: Switch },
    { to: '/empleado/terminos-orden', label: 'Términos y condiciones', icon: Notebook },
    { to: '/empleado/tipos-orden', label: 'Tipos de orden', icon: Tickets },
    { to: '/empleado/correos-recepcion', label: 'Correos de recepción', icon: Message },
    TIPO_CAMBIO,
    TIPOS_REQUERIMIENTO,
    { to: '/empleado/unidades-medida', label: 'Unidades de medida', icon: Odometer },
    { to: '/empleado/grupos-material', label: 'Grupos de material', icon: Collection },
    MATERIALES,
    { to: '/empleado/rubros-proveedor', label: 'Rubros de proveedores', icon: Collection },
    { to: '/empleado/enlaces-proveedor', label: 'Links para proveedores', icon: Link },
    PROVEEDORES,
  ],
  contabilidad: [TIPO_CAMBIO],
  tesoreria: [{ to: '/empleado/pagar-proveedores', label: 'Pagos por realizar', icon: Wallet }, TIPO_CAMBIO],
  recursos_humanos: [{ to: '/empleado/trabajadores', label: 'Trabajadores de obra', icon: User }, { to: '/empleado/ingreso-trabajadores', label: 'Ingreso de trabajadores', icon: UserFilled }, { to: '/empleado/tareo', label: 'Tareo', icon: Calendar }, { to: '/empleado/rooster', label: 'Rooster', icon: Timer }, { to: '/empleado/rrhh-configuracion', label: 'Configuración de RRHH', icon: Setting }],
  administracion: [REQUERIMIENTOS, { to: '/empleado/conformidad-almacen', label: 'Conformidad de almacén', icon: Finished }, TIPOS_REQUERIMIENTO, { to: '/empleado/tipos-compra', label: 'Tipos de compra', icon: ShoppingCart }, MATERIALES, PROVEEDORES],
  equipos: [EQUIPOS, ACTIVIDADES_CONTROL],
  equipos_asistente: [EQUIPOS, ACTIVIDADES_CONTROL],
  equipos_control: [EQUIPOS, ACTIVIDADES_CONTROL],
  control_proyecto: [ACTIVIDADES_CONTROL],
}
const { porAprobar, refrescar: refrescarPorAprobar } = usePorAprobar()
onMounted(() => refrescarPorAprobar('empleado'))
const NAV = computed(() => {
  const opciones = (authStore.empleado?.modulos || []).flatMap((m) => MODULOS_MENU[m.valor] || [])
  // El administrador corporativo aprueba los precios de proveedores.
  if (authStore.empleado?.aprueba_precios) opciones.unshift(PRECIOS_PROVEEDOR)
  // El administrador (de obra o corporativo) aprueba las órdenes.
  if (authStore.empleado?.aprueba_ordenes) opciones.unshift({ to: '/empleado/aprobacion-ordenes', label: 'Aprobar órdenes', icon: DocumentChecked })
  // «Comprobantes recibidos»: Logística, Contabilidad y administradores; va tras «Órdenes» si la tiene.
  if (authStore.empleado?.ve_comprobantes) {
    const i = opciones.findIndex((o) => o.to === '/empleado/ordenes')
    opciones.splice(i >= 0 ? i + 1 : opciones.length, 0, { to: '/empleado/comprobantes-recibidos', label: 'Comprobantes recibidos', icon: Ticket })
    // Solo Logística, que es quien tiene «Órdenes».
    if (i >= 0) opciones.splice(i + 2, 0, { to: '/empleado/programar-pagos', label: 'Programar pagos', icon: Money })
  }
  // «Cuentas de la empresa»: las crea el administrador corporativo; Tesorería registra sus movimientos.
  if (authStore.empleado?.ve_cuentas_empresa) {
    const i = opciones.findIndex((o) => ['/empleado/pagar-proveedores', '/empleado/comprobantes-recibidos'].includes(o.to))
    opciones.splice(i >= 0 ? i + 1 : opciones.length, 0, { to: '/empleado/cuentas-empresa', label: 'Cuentas de la empresa', icon: CreditCard })
    opciones.splice(opciones.findIndex((o) => o.to === '/empleado/cuentas-empresa') + 1, 0, { to: '/empleado/clientes', label: 'Clientes y prestamistas', icon: UserFilled }, { to: '/empleado/ingresos', label: 'Ingresos', icon: Money }, { to: '/empleado/prestamos', label: 'Préstamos', icon: Collection })
  }
  // «Reporte de pagos»: los mismos y Contabilidad.
  if (authStore.empleado?.ve_reporte_pagos) {
    const i = opciones.findIndex((o) => o.to === '/empleado/cuentas-empresa')
    const j = i >= 0 ? i : opciones.findIndex((o) => o.to === '/empleado/comprobantes-recibidos')
    opciones.splice(j >= 0 ? j + 1 : opciones.length, 0, { to: '/empleado/reporte-pagos', label: 'Reporte de pagos', icon: DataLine })
  }
  // «Stock de materiales» solo para ver (residente y administradores). Si
  // también es almacenero ya tiene una con ese nombre: esta se distingue.
  if (authStore.empleado?.ve_stock) {
    const almacenero = opciones.some((o) => o.to === '/empleado/stock-almacen')
    opciones.push({ to: '/empleado/stock-materiales', label: almacenero ? 'Stock de las obras' : 'Stock de materiales', icon: Histogram })
  }
  // «Inventario final» para revisar, recibir o ver (residente y administradores). El
  // almacenero ya tiene el suyo, que muestra lo mismo.
  if (authStore.empleado?.ve_stock && !opciones.some((o) => o.to === '/empleado/inventario-final')) {
    opciones.push({ to: '/empleado/inventarios-finales', label: 'Inventario final', icon: Stamp })
  }
  // «Movimiento entre almacenes» solo para ver (residente y administradores). El
  // logístico ya tiene el suyo, que muestra todo.
  if (authStore.empleado?.ve_stock && !opciones.some((o) => o.to === '/empleado/traslados-almacen')) {
    opciones.push({ to: '/empleado/traslados-consulta', label: 'Movimiento entre almacenes', icon: Switch })
  }
  // «Kardex de EPP»: lo llena el responsable del almacén de la obra; va tras las herramientas por devolver.
  if (authStore.empleado?.llena_kardex_epp) {
    const i = opciones.findIndex((o) => o.to === '/empleado/almacen-por-devolver')
    opciones.splice(i >= 0 ? i + 1 : opciones.length, 0, { to: '/empleado/kardex-epp', label: 'Kardex de EPP', icon: FirstAidKit })
  }
  // «Consulta de vales» solo para ver: residente, administradores y logístico.
  // «Trabajadores de obra» para los administradores (solo ver); Recursos Humanos ya lo tiene por su módulo.
  if (authStore.empleado?.ve_trabajadores && !opciones.some((o) => o.to === '/empleado/trabajadores')) {
    opciones.push({ to: '/empleado/trabajadores', label: 'Trabajadores de obra', icon: User }, { to: '/empleado/ingreso-trabajadores', label: 'Ingreso de trabajadores', icon: UserFilled })
  }
  // «Tareo corporativo»: el administrador corporativo llena y cierra el de la oficina central.
  if (authStore.empleado?.tareo_corporativo) opciones.push({ to: '/empleado/tareo-corporativo', label: 'Tareo corporativo', icon: Calendar })
  // «Ver tareo» (solo ver): residente, administradores, contador, planillero pagador y RRHH.
  if (authStore.empleado?.ve_tareo) opciones.push({ to: '/empleado/ver-tareo', label: 'Ver tareo', icon: View })
  // «Ver fuerza laboral» (solo ver): administrador corporativo, RRHH, residente, Producción y Control de proyecto.
  if (authStore.empleado?.ve_fuerza_laboral) opciones.push({ to: '/empleado/fuerza-laboral', label: 'Ver fuerza laboral', icon: DataLine })
  // «Ver estado de personal» (operadores y conductores): los mismos; solo RRHH corrige.
  if (authStore.empleado?.ve_fuerza_laboral) opciones.push({ to: '/empleado/estado-personal', label: 'Ver estado de personal', icon: Van })
  // «Operadores de equipos»: jefe de equipos, asistente y Producción asignan; el controlador mira.
  if (authStore.empleado?.ve_operadores_equipos) {
    const i = opciones.findIndex((o) => o.to === '/empleado/equipos')
    opciones.splice(i >= 0 ? i + 1 : opciones.length, 0, { to: '/empleado/operadores-equipos', label: 'Operadores de equipos', icon: UserFilled })
  }
  // «Actividades de control»: Producción marca si están realizadas (los demás la tienen por su módulo).
  if (authStore.empleado?.ve_actividades_control && !opciones.includes(ACTIVIDADES_CONTROL)) opciones.push(ACTIVIDADES_CONTROL)
  // «Mantenimiento de equipos» y «Puntos de engrase»: los mismos que «Equipos».
  if (opciones.includes(EQUIPOS)) opciones.splice(opciones.indexOf(EQUIPOS) + 1, 0, { to: '/empleado/mantenimiento-equipos', label: 'Mantenimiento', icon: Tools, pendientes: authStore.empleado.mantenimientos_pendientes }, { to: '/empleado/engrases-equipos', label: 'Puntos de engrase', icon: Operation, pendientes: authStore.empleado.engrases_pendientes })
  // «Actas de inspección» y «Consultas de equipos»: personal de equipos, administradores, Producción y Control de proyecto. El Residente, solo consultas.
  if (authStore.empleado?.ve_actas_equipos) {
    const i = opciones.findIndex((o) => o.to === '/empleado/engrases-equipos')
    opciones.splice(i >= 0 ? i + 1 : opciones.length, 0, { to: '/empleado/actas-equipos', label: 'Actas de inspección', icon: DocumentChecked, pendientes: authStore.empleado.actas_pendientes })
  }
  if (authStore.empleado?.ve_consultas_equipos) {
    const i = opciones.findIndex((o) => o.to === '/empleado/actas-equipos')
    opciones.splice(i >= 0 ? i + 1 : opciones.length, 0, { to: '/empleado/consultas-equipos', label: 'Consultas de equipos', icon: DataLine })
  }
  // «Partes de equipos» y «Paradas de equipos»: personal de equipos, Producción, Residente y Control de proyecto.
  if (authStore.empleado?.ve_partes_equipos) {
    const i = opciones.findIndex((o) => o.to === '/empleado/operadores-equipos')
    opciones.splice(i >= 0 ? i + 1 : opciones.length, 0, { to: '/empleado/partes-equipos', label: 'Partes de equipos', icon: Memo, pendientes: authStore.empleado.partes_por_aprobar }, { to: '/empleado/paradas-equipos', label: 'Paradas de equipos', icon: VideoPause, pendientes: authStore.empleado.paradas_por_aprobar })
  }
  // «Ver kardex de EPP» (solo ver): residente, Producción, RRHH y administrador corporativo.
  if (authStore.empleado?.ve_kardex_epp) opciones.push({ to: '/empleado/ver-kardex-epp', label: 'Ver kardex de EPP', icon: FirstAidKit })
  // «Acciones del trabajador»: las registra y concilia cada área de la obra.
  if (authStore.empleado?.registra_acciones) opciones.push({ to: '/empleado/acciones-trabajador', label: 'Acciones del trabajador', icon: ChatLineSquare })
  // «Historial del trabajador» (solo ver): RRHH, administrador corporativo y residente.
  if (authStore.empleado?.ve_historial) opciones.push({ to: '/empleado/historial-trabajador', label: 'Historial del trabajador', icon: Notebook })
  // «Revisar rooster»: las áreas de proyecto (menos RRHH) lo aceptan o lo modifican.
  if (authStore.empleado?.ve_rooster) opciones.push({ to: '/empleado/revisar-rooster', label: 'Revisar rooster', icon: Timer })
  if (authStore.empleado?.ve_vales) opciones.push({ to: '/empleado/vales-consulta', label: 'Consulta de vales', icon: Tickets })
  // «Presupuesto base»: Control de proyecto y administrador corporativo; el residente de obra, solo para ver.
  if (authStore.empleado?.ve_presupuesto) opciones.push({ to: '/empleado/presupuesto', label: 'Presupuesto base', icon: Wallet }, { to: '/empleado/cronograma', label: 'Cronograma', icon: Calendar, pendientes: authStore.empleado.cronogramas_por_conformar })
  if (authStore.empleado?.ve_reporte_diario) opciones.push({ to: '/empleado/reporte-diario', label: authStore.empleado.llena_reporte_diario ? 'Realizar reporte' : 'Reporte diario', icon: Notebook, pendientes: authStore.empleado.reportes_diarios_pendientes })
  if (authStore.empleado?.ve_presupuesto) opciones.push({ to: '/empleado/resumen-metrados', label: 'Resumen de metrados', icon: Histogram, pendientes: authStore.empleado.valorizaciones_pendientes }, { to: '/empleado/valorizacion', label: 'Valorización', icon: Money })
  if (authStore.empleado?.ve_reportes) opciones.push({ to: '/empleado/reportes', label: 'Reportes', icon: DataLine })
  // «Presupuestos corporativos»: los pequeños de la oficina central.
  if (authStore.empleado?.ve_presupuestos_corporativos) opciones.push({ to: '/empleado/presupuestos-corporativos', label: 'Presupuestos corporativos', icon: OfficeBuilding, pendientes: authStore.empleado.presupuestos_corporativos_pendientes })
  // «Control del gasto» y «Flujo de vales»: solo el administrador corporativo.
  if (authStore.empleado?.ve_control_gasto) opciones.push({ to: '/empleado/control-gasto', label: 'Control del gasto', icon: DataAnalysis }, { to: '/empleado/quien-pide', label: 'Quién puede pedir', icon: UserFilled }, { to: '/empleado/centros-adicionales', label: 'Centros de costo adicionales', icon: Collection }, { to: '/empleado/fuera-presupuesto', label: 'Fuera de presupuesto', icon: Wallet, pendientes: authStore.empleado.fuera_por_decidir })
  // «Contratos de alquiler» de equipos: los digita el administrador corporativo.
  if (authStore.empleado?.ve_contratos_alquiler) opciones.push({ to: '/empleado/contratos-alquiler', label: 'Contratos de alquiler', icon: Document })
  // «Valorización de equipos» (a proveedores): quien la elabora o la aprueba, según la opción del proyecto.
  if (authStore.empleado?.ve_valorizacion_equipos) opciones.push({ to: '/empleado/valorizacion-equipos', label: 'Valorización de equipos', icon: Money, pendientes: authStore.empleado.valorizaciones_equipos_pendientes })
  // «Planillas»: las sube el administrador corporativo; Recursos Humanos solo ve la quincenal.
  if (authStore.empleado?.ve_planillas) opciones.push({ to: '/empleado/planillas', label: 'Planillas', icon: Money })
  if (authStore.empleado?.configura_vales) opciones.push({ to: '/empleado/flujo-vales', label: 'Flujo de vales', icon: Share })
  // «Mis requerimientos» lo tienen todos los empleados.
  // «Por aprobar» solo para quien aprueba (su área está en un flujo o reemplaza a alguien).
  // «Stock de mi área»: cualquier empleado, solo si lo que pidió su área tiene stock.
  const stockArea = authStore.empleado?.stock_mi_area ? [{ to: '/empleado/stock-mi-area', label: 'Stock de mi área', icon: Box }] : []
  const aprobar = porAprobar.esAprobador ? [{ to: '/empleado/por-aprobar', label: 'Por aprobar', icon: Checked, badge: true }] : []
  // «Requerimientos guardados»: el DIGITADOR (los guarda) y el jefe de su área (los envía).
  const guardados = authStore.empleado?.es_digitador || authStore.empleado?.revisa_digitadores
    ? [{ to: '/empleado/requerimientos-guardados', label: 'Requerimientos guardados', icon: Notebook }]
    : []
  // «Mi tareo»: su propia asistencia (quien trabaja en una obra o ya sale en algún tareo).
  const miTareo = authStore.empleado?.mi_tareo ? [{ to: '/empleado/mi-tareo', label: 'Mi tareo', icon: Calendar }] : []
  // «Mis herramientas»: lo que tiene a su cargo con vales retornables.
  if (authStore.empleado?.mis_herramientas) miTareo.push({ to: '/empleado/mis-herramientas', label: 'Mis herramientas', icon: Suitcase })
  // «Vales de salida»: las áreas de una obra con almacén piden material del stock.
  const vales = authStore.empleado?.pide_vales
    ? [{ to: '/empleado/vales-salida', label: 'Vales de salida', icon: Tickets }, { to: '/empleado/vales-entrada', label: 'Vales de entrada', icon: Download }, { to: '/empleado/herramientas-por-devolver', label: 'Herramientas por devolver', icon: Clock }]
    : []
  // «Pedidos de alimentación»: pide el responsable que designa el gerente; residente y administradores ven.
  if (authStore.empleado?.ve_alimentacion) vales.push({ to: '/empleado/pedidos-alimentacion', label: 'Pedidos de alimentación', icon: ForkSpoon, pendientes: authStore.empleado.roles_comidas_pendientes + authStore.empleado.conformidades_comida_pendientes })
  if (authStore.empleado?.ve_valorizacion_alimentacion) vales.push({ to: '/empleado/valorizacion-alimentacion', label: 'Valorizar alimentación', icon: ForkSpoon, pendientes: authStore.empleado.valorizaciones_alimentacion_pendientes })
  // «Pedidos de hospedaje»: igual, con su propio responsable.
  if (authStore.empleado?.ve_hospedaje) vales.push({ to: '/empleado/pedidos-hospedaje', label: 'Pedidos de hospedaje', icon: HomeFilled, pendientes: authStore.empleado.conformidades_hospedaje_pendientes })
  if (authStore.empleado?.ve_valorizacion_hospedaje) vales.push({ to: '/empleado/valorizacion-hospedaje', label: 'Valorizar hospedaje', icon: HomeFilled, pendientes: authStore.empleado.valorizaciones_hospedaje_pendientes })
  // «Requerimientos de personal»: los piden el residente y los administradores; los aprueba el gerente o quien lo reemplaza.
  if (authStore.empleado?.ve_requerimiento_personal) vales.push({ to: '/empleado/requerimientos-personal', label: 'Requerimiento de personal', icon: Postcard, pendientes: authStore.empleado.requerimientos_personal_pendientes })
  if (authStore.empleado?.autoriza_vales) vales.push({ to: '/empleado/autorizar-vales', label: 'Autorizar vales', icon: Stamp })
  return [{ to: '/empleado', label: 'Inicio', icon: House }, { to: '/empleado/mis-requerimientos', label: 'Mis requerimientos', icon: Document }, ...miTareo, ...guardados, ...vales, ...stockArea, ...aprobar, ...new Set(opciones)]
})
</script>

<template>
  <div class="min-h-screen flex bg-gray-50 dark:bg-gray-950 text-gray-800 dark:text-gray-100">
    <div v-if="mobileAbierto" class="fixed inset-0 bg-black/50 z-30 md:hidden" @click="mobileAbierto = false" />

    <aside
      class="bg-brand-primary text-white flex flex-col fixed inset-y-0 left-0 z-40 w-60 transition-transform duration-200 md:relative md:translate-x-0 md:transition-all"
      :class="[mobileAbierto ? 'translate-x-0' : '-translate-x-full', colapsado ? 'md:w-16' : 'md:w-60']"
    >
      <div class="h-14 flex items-center gap-2 px-4 font-semibold border-b border-white/10">
        <!-- Logo y nombre de su empresa -->
        <div class="w-8 h-8 shrink-0 rounded-md bg-white flex items-center justify-center overflow-hidden">
          <img v-if="empresa?.logo_url" :src="empresa.logo_url" alt="" class="w-full h-full object-contain" />
          <span v-else class="text-brand-primary text-xs font-bold">{{ (empresa?.razon_social || '··').slice(0, 2).toUpperCase() }}</span>
        </div>
        <span v-if="!colapsado" class="truncate" :title="empresa?.razon_social">{{ empresa?.razon_social }}</span>
      </div>

      <div class="flex-1 overflow-y-auto overflow-x-hidden">
        <el-menu
          class="brand-menu border-none py-2"
          :default-active="route.meta.menu || route.path"
          :collapse="colapsado"
          :collapse-transition="false"
          router
          @select="mobileAbierto = false"
        >
          <el-menu-item v-for="item in NAV" :key="item.to" :index="item.to">
            <el-icon><component :is="item.icon" /></el-icon>
            <template #title>
              <span class="flex-1">{{ item.label }}</span>
              <span v-if="item.pendientes" class="ml-2 min-w-5 px-1.5 rounded-full bg-red-500 text-white text-xs leading-5 text-center" data-pendientes>{{ item.pendientes }}</span>
              <span v-if="item.badge && porAprobar.pendientes" class="ml-2 min-w-5 px-1.5 rounded-full bg-red-500 text-white text-xs leading-5 text-center">{{ porAprobar.pendientes }}</span>
            </template>
          </el-menu-item>
        </el-menu>

        <button
          class="w-full h-11 flex items-center gap-3 px-4 border-t border-white/10 text-red-300 hover:text-white hover:bg-red-500/20"
          @click="salir"
        >
          <el-icon><SwitchButton /></el-icon>
          <span v-if="!colapsado">Salir</span>
        </button>
      </div>

      <button
        class="h-12 hidden md:flex items-center justify-center border-t border-white/10 text-white/70 hover:text-white"
        @click="colapsado = !colapsado"
      >
        <el-icon><component :is="colapsado ? Expand : Fold" /></el-icon>
      </button>
    </aside>

    <div class="flex-1 flex flex-col min-w-0">
      <header class="h-14 flex items-center justify-between gap-3 px-5 border-b border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900">
        <el-button :icon="Menu" circle class="md:hidden" @click="mobileAbierto = true" />
        <div class="flex-1" />
        <el-button :icon="appStore.isDark ? Sunny : Moon" circle @click="appStore.toggleDarkMode" />
        <el-dropdown>
          <div class="w-8 h-8 rounded-full bg-brand-primary text-white flex items-center justify-center text-xs font-semibold cursor-pointer">
            {{ iniciales }}
          </div>
          <template #dropdown>
            <el-dropdown-menu>
              <el-dropdown-item disabled>{{ authStore.empleado?.nombre_completo }}</el-dropdown-item>
              <el-dropdown-item :icon="Lock" @click="router.push({ name: 'empleado-cambiar-password' })">Cambiar contraseña</el-dropdown-item>
              <el-dropdown-item :icon="SwitchButton" @click="salir">Cerrar sesión</el-dropdown-item>
            </el-dropdown-menu>
          </template>
        </el-dropdown>
      </header>

      <main class="flex-1 p-4 sm:p-6 overflow-auto">
        <slot />
      </main>
    </div>
  </div>
</template>

<style scoped>
.brand-menu {
  --el-menu-bg-color: transparent;
  --el-menu-text-color: rgba(255, 255, 255, 0.65);
  --el-menu-hover-bg-color: rgba(255, 255, 255, 0.08);
  --el-menu-hover-text-color: #fff;
  --el-menu-active-color: #fff;
  --el-menu-item-height: 44px;
}
.brand-menu :deep(.el-menu-item) {
  margin: 0 8px 2px;
  border-radius: 8px;
  width: auto;
}
.brand-menu :deep(.el-menu-item.is-active) {
  background-color: rgba(255, 255, 255, 0.12);
  font-weight: 500;
}
</style>
