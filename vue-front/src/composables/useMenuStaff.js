import { computed } from 'vue'
import { useAuthStore } from '@/stores/AuthStore'
import { Lock, House, OfficeBuilding, User, UserFilled, Avatar, Folder, FolderAdd, Grid, Box, Shop, Van, Tickets, Document, Coin, Message, Flag, Money, Memo, ShoppingCart, Goods, Suitcase, Stamp, Switch, Checked, PriceTag, Files, Sell, Promotion, DocumentChecked, DocumentCopy, Finished, Histogram, Postcard, Wallet, Share, Printer, Setting, Calendar, DataLine, FirstAidKit, ChatLineSquare, Notebook, DataAnalysis, Collection, ForkSpoon, HomeFilled } from '@element-plus/icons-vue'

// Menú del staff (menú lateral e Inicio) — sumar cada módulo nuevo en su carpeta (`items`), con su
// `permission` si corresponde (string o array = OR). Lo que no lleva `items`
// queda suelto. Una carpeta sin opciones permitidas no se muestra.
const NAV = [
  { to: '/staff', label: 'Inicio', icon: House },
  { to: '/staff/empresas', label: 'Empresas', icon: OfficeBuilding, permission: 'empresas.administrar' },
  { to: '/staff/por-aprobar', label: 'Por aprobar', icon: Checked, permission: 'requerimientos.aprobar', badge: true },
  {
    grupo: 'proyectos', label: 'Proyectos', icon: Folder,
    descripcion: 'Obras, adicionales y su presupuesto',
    items: [
      { to: '/staff/proyectos', label: 'Proyectos', icon: Folder, permission: 'proyectos.administrar' },
      { to: '/staff/adicionales', label: 'Adicionales', icon: FolderAdd, permission: 'proyectos.administrar' },
      { to: '/staff/presupuesto', label: 'Presupuesto base', icon: Wallet, permission: 'proyectos.administrar' },
      { to: '/staff/presupuestos-corporativos', label: 'Presupuestos corporativos', icon: OfficeBuilding, permission: 'proyectos.administrar', numero: 'corporativos' },
      { to: '/staff/cronograma', label: 'Cronograma', icon: Calendar, permission: 'proyectos.administrar' },
      { to: '/staff/reporte-diario', label: 'Reporte diario', icon: Notebook, permission: 'proyectos.administrar' },
      { to: '/staff/resumen-metrados', label: 'Resumen de metrados', icon: Histogram, permission: 'proyectos.administrar' },
      { to: '/staff/valorizacion', label: 'Valorización', icon: Money, permission: 'proyectos.administrar' },
      { to: '/staff/control-gasto', label: 'Control del gasto', icon: DataAnalysis, permission: 'proyectos.administrar' },
      { to: '/staff/reportes', label: 'Reportes', icon: DataLine, permission: 'proyectos.administrar' },
      { to: '/staff/fases-proyecto', label: 'Fases de proyecto', icon: Flag, permission: 'fases_proyecto.administrar' },
    ],
  },
  {
    grupo: 'personal', label: 'Personal', icon: User,
    descripcion: 'Áreas, empleados y trabajadores',
    items: [
      { to: '/staff/areas', label: 'Áreas', icon: Grid, permission: 'areas.administrar' },
      { to: '/staff/empleados', label: 'Empleados corporativos', icon: UserFilled, permission: 'empleados.administrar' },
      { to: '/staff/empleados-proyecto', label: 'Empleados por proyecto', icon: Avatar, permission: 'empleados.administrar' },
      { to: '/staff/trabajadores', label: 'Trabajadores de obra', icon: User, permission: 'empleados.administrar' },
      { to: '/staff/ingreso-trabajadores', label: 'Ingreso de trabajadores', icon: UserFilled, permission: 'empleados.administrar' },
      { to: '/staff/requerimientos-personal', label: 'Requerimiento de personal', icon: Postcard, permission: 'requerimientos.aprobar', numero: 'personal' },
      { to: '/staff/planillas', label: 'Planillas', icon: Money, permission: 'empleados.administrar' },
      { to: '/staff/acciones-trabajador', label: 'Acciones del trabajador', icon: ChatLineSquare, permission: 'empleados.administrar' },
      { to: '/staff/historial-trabajador', label: 'Historial del trabajador', icon: Notebook, permission: 'empleados.administrar' },
      { to: '/staff/ver-kardex-epp', label: 'Ver kardex de EPP', icon: FirstAidKit, permission: 'empleados.administrar' },
    ],
  },
  {
    grupo: 'asistencia', label: 'Asistencia y equipos', icon: Calendar,
    descripcion: 'Tareo, estado del personal y equipos',
    items: [
      { to: '/staff/ver-tareo', label: 'Ver tareo', icon: Calendar, permission: 'empleados.administrar' },
      { to: '/staff/fuerza-laboral', label: 'Ver fuerza laboral', icon: DataLine, permission: 'empleados.administrar' },
      { to: '/staff/estado-personal', label: 'Ver estado de personal', icon: Van, permission: 'empleados.administrar' },
      { to: '/staff/actas-equipos', label: 'Actas de inspección', icon: DocumentChecked, permission: 'empleados.administrar' },
      { to: '/staff/consultas-equipos', label: 'Consultas de equipos', icon: DataLine, permission: 'empleados.administrar' },
      { to: '/staff/contratos-alquiler', label: 'Contratos de alquiler', icon: Document, permission: 'proyectos.administrar' },
      { to: '/staff/valorizacion-equipos', label: 'Valorización de equipos', icon: Money, permission: 'proyectos.administrar', numero: 'valorizaciones' },
    ],
  },
  {
    grupo: 'almacen', label: 'Almacén', icon: Box,
    descripcion: 'Almacenes, stock y vales',
    items: [
      { to: '/staff/almacenes-proyecto', label: 'Almacén de proyecto', icon: Box, permission: 'almacenes.administrar' },
      { to: '/staff/almacenes-sede-central', label: 'Almacén sede central', icon: Shop, permission: 'almacenes.administrar' },
      { to: '/staff/almacenes-transito', label: 'Almacén de tránsito', icon: Van, permission: 'almacenes.administrar' },
      { to: '/staff/conformidad-almacen', label: 'Conformidad de almacén', icon: Finished, permission: 'almacenes.administrar' },
      { to: '/staff/stock-materiales', label: 'Stock de materiales', icon: Histogram, permission: 'almacenes.administrar' },
      { to: '/staff/inventario-final', label: 'Inventario final', icon: Postcard, permission: 'almacenes.administrar' },
      { to: '/staff/traslados-consulta', label: 'Movimiento entre almacenes', icon: Switch, permission: 'almacenes.administrar' },
      { to: '/staff/flujo-vales', label: 'Flujo de vales', icon: Share, permission: 'almacenes.administrar' },
      { to: '/staff/vales-consulta', label: 'Consulta de vales', icon: Tickets, permission: 'almacenes.administrar' },
    ],
  },
  {
    grupo: 'compras', label: 'Compras', icon: ShoppingCart,
    descripcion: 'Requerimientos, órdenes y proveedores',
    items: [
      { to: '/staff/mis-requerimientos', label: 'Mis requerimientos', icon: Files, permission: 'requerimientos.aprobar' },
      { to: '/staff/requerimientos', label: 'Requerimientos', icon: Files, permission: 'requerimientos.ver' },
      { to: '/staff/precios-proveedor', label: 'Precios de proveedor', icon: Sell, permission: 'precios.aprobar' },
      { to: '/staff/ordenes', label: 'Órdenes', icon: DocumentCopy, permission: 'ordenes.aprobar' },
      { to: '/staff/pedidos-alimentacion', label: 'Pedidos de alimentación', icon: ForkSpoon, permission: 'proyectos.administrar', numero: 'roles' },
      { to: '/staff/valorizacion-alimentacion', label: 'Valorizar alimentación', icon: ForkSpoon, permission: 'proyectos.administrar', numero: 'valorizacionesComida' },
      { to: '/staff/pedidos-hospedaje', label: 'Pedidos de hospedaje', icon: HomeFilled, permission: 'proyectos.administrar' },
      { to: '/staff/valorizacion-hospedaje', label: 'Valorizar hospedaje', icon: HomeFilled, permission: 'proyectos.administrar', numero: 'valorizacionesHospedaje' },
      { to: '/staff/proveedores', label: 'Relación de proveedores', icon: Suitcase, permission: 'proveedores.ver' },
      { to: '/staff/materiales', label: 'Catálogo de materiales', icon: Goods, permission: 'materiales.ver' },
    ],
  },
  {
    grupo: 'tesoreria', label: 'Tesorería', icon: Wallet,
    descripcion: 'Cuentas bancarias, clientes y prestamistas, ingresos, préstamos y pagos',
    items: [
      { to: '/staff/cuentas-empresa', label: 'Cuentas de la empresa', icon: Wallet, permission: 'proyectos.administrar' },
      { to: '/staff/clientes', label: 'Clientes y prestamistas', icon: UserFilled, permission: 'proyectos.administrar' },
      { to: '/staff/ingresos', label: 'Ingresos', icon: Money, permission: 'proyectos.administrar' },
      { to: '/staff/prestamos', label: 'Préstamos', icon: Collection, permission: 'proyectos.administrar' },
      { to: '/staff/reporte-pagos', label: 'Reporte de pagos', icon: DataLine, permission: 'proyectos.administrar' },
    ],
  },
  {
    grupo: 'aprueba', label: 'Quién aprueba', icon: Stamp,
    descripcion: 'Personas que dan el visto bueno',
    items: [
      { to: '/staff/quien-pide', label: 'Quién puede pedir', icon: UserFilled, permission: 'aprobaciones.administrar' },
      { to: '/staff/flujo-aprobacion', label: 'Flujo de aprobación', icon: Stamp, permission: 'aprobaciones.administrar' },
      { to: '/staff/reemplazos-aprobacion', label: 'Reemplazos por ausencia', icon: Switch, permission: 'aprobaciones.administrar' },
      { to: '/staff/aprobacion-precios', label: 'Aprobación de precios', icon: PriceTag, permission: 'aprobaciones.administrar' },
      { to: '/staff/aprobacion-ordenes', label: 'Aprobación de órdenes', icon: DocumentChecked, permission: 'aprobaciones.administrar' },
      { to: '/staff/aprobacion-equipos', label: 'Aprobación de equipos', icon: Van, permission: 'aprobaciones.administrar' },
      { to: '/staff/flujo-valorizacion-proveedor', label: 'Valorización a proveedores', icon: Money, permission: 'aprobaciones.administrar' },
      { to: '/staff/responsables-alimentacion', label: 'Responsables de alimentación', icon: ForkSpoon, permission: 'aprobaciones.administrar' },
      { to: '/staff/responsables-hospedaje', label: 'Responsables de hospedaje', icon: HomeFilled, permission: 'aprobaciones.administrar' },
    ],
  },
  {
    grupo: 'configuracion', label: 'Configuración', icon: Setting,
    descripcion: 'Listas y ajustes de la empresa',
    items: [
      { to: '/staff/rubros-proveedor', label: 'Rubros de proveedores', icon: Suitcase, permission: 'tipos_orden.administrar' },
      { to: '/staff/tipos-orden', label: 'Tipos de orden', icon: Tickets, permission: 'tipos_orden.administrar' },
      { to: '/staff/tipos-comprobante', label: 'Tipos de comprobante', icon: Document, permission: 'tipos_comprobante.administrar' },
      { to: '/staff/tipos-requerimiento', label: 'Tipos de requerimiento', icon: Memo, permission: 'tipos_requerimiento.administrar' },
      { to: '/staff/tipos-compra', label: 'Tipos de compra', icon: ShoppingCart, permission: 'tipos_compra.administrar' },
      { to: '/staff/monedas', label: 'Monedas', icon: Coin, permission: 'monedas.administrar' },
      { to: '/staff/tipos-cambio', label: 'Tipo de cambio', icon: Money, permission: 'tipos_cambio.administrar' },
      { to: '/staff/correos-recepcion', label: 'Correos de recepción', icon: Message, permission: 'correos_recepcion.administrar' },
      { to: '/staff/correo-envio', label: 'Correo de envío', icon: Promotion, permission: 'correo_envio.administrar' },
      { to: '/staff/rrhh-configuracion', label: 'Configuración de RRHH', icon: Setting, permission: 'empleados.administrar' },
      { to: '/staff/formato-vales', label: 'Formato de vales', icon: Printer, permission: 'almacenes.administrar' },
    ],
  },
  { to: '/staff/roles', label: 'Roles y permisos', icon: Lock, permission: 'roles.administrar' },
]

/** El menú de quien entró: solo lo que su permiso le deja ver. */
export function useMenuStaff() {
  const authStore = useAuthStore()
  function puedeVer(item) {
    if (!item.permission) return true
    const permisos = Array.isArray(item.permission) ? item.permission : [item.permission]
    return permisos.some((p) => authStore.hasPermission(p))
  }
  const menu = computed(() =>
    NAV.map((n) => (n.items ? { ...n, items: n.items.filter(puedeVer) } : n))
      .filter((n) => (n.items ? n.items.length : puedeVer(n))),
  )
  return { menu, puedeVer }
}
