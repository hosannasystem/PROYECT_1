<script setup>
import { ref, computed, onMounted } from 'vue'
import { Postcard, CreditCard, CircleCheckFilled, Clock, PriceTag, Tickets, DocumentCopy, Ticket, Money, ForkSpoon, HomeFilled } from '@element-plus/icons-vue'
import { listarRequerimientosProveedor } from '@/api/requerimientosProveedor'
import { listarOrdenesProveedor } from '@/api/ordenes'
import { listarMisComprobantes } from '@/api/comprobantes'
import { listarMisValorizaciones } from '@/api/misValorizaciones'
import { listarAlimentacionProveedor } from '@/api/pedidosAlimentacion'
import { listarHospedajeProveedor } from '@/api/pedidosHospedaje'
import { misValorizacionesAlimentacion } from '@/api/valorizacionAlimentacion'
import { misValorizacionesHospedaje } from '@/api/valorizacionHospedaje'
import ProveedorLayout from '@/layouts/ProveedorLayout.vue'
import { useAuthStore } from '@/stores/AuthStore'

/** Inicio del proveedor: en qué estado está y accesos a sus datos. */
const authStore = useAuthStore()
const p = computed(() => authStore.proveedor)

// Cuántos requerimientos tiene por atender (aviso en el acceso).
const pendientes = ref(0)
// Cuántas órdenes nuevas (aún sin abrir) tiene.
const ordenesNuevas = ref(0)
// Valorizaciones de sus equipos que aún no responde.
const porResponder = ref(0)
// Pedidos de alimentación que esperan su rol de comidas (0 y sin pedidos: no se muestra el acceso).
const comidas = ref({ por_llenar: 0, todos: 0 })
// Valorizaciones de alimentación que aún no responde.
const comidasPorResponder = ref(0)
// Pedidos de hospedaje que esperan sus números de habitación (sin pedidos: no se muestra el acceso).
const hospedaje = ref({ por_llenar: 0, todos: 0 })
const hospedajePorResponder = ref(0)
// Comprobantes que la empresa rechazó: hay que anularlos y registrar otro.
const rechazados = ref(0)

// El estado puede haber cambiado (Logística lo aprobó): se pide al día.
onMounted(() => {
  authStore.fetchUser().catch(() => {})
  listarRequerimientosProveedor({ estado: 'pendientes', por_pagina: 5 })
    .then((r) => (pendientes.value = r.resumen.pendientes))
    .catch(() => {})
  listarOrdenesProveedor({ vista: 'nuevas', por_pagina: 5 })
    .then((r) => (ordenesNuevas.value = r.resumen.nuevas))
    .catch(() => {})
  listarMisValorizaciones({ por_pagina: 5 })
    .then((r) => (porResponder.value = r.resumen.por_responder))
    .catch(() => {})
  listarAlimentacionProveedor({ vista: 'por_llenar' })
    .then((r) => (comidas.value = r.resumen))
    .catch(() => {})
  listarHospedajeProveedor({ vista: 'por_llenar' })
    .then((r) => (hospedaje.value = r.resumen))
    .catch(() => {})
  misValorizacionesHospedaje()
    .then((r) => (hospedajePorResponder.value = r.por_responder))
    .catch(() => {})
  misValorizacionesAlimentacion()
    .then((r) => (comidasPorResponder.value = r.por_responder))
    .catch(() => {})
  listarMisComprobantes({ por_pagina: 5 })
    .then((r) => (rechazados.value = r.rechazados.length))
    .catch(() => {})
})
</script>

<template>
  <ProveedorLayout>
    <h2 class="text-lg font-semibold text-brand-primary dark:text-white">Hola, {{ p?.razon_social }}</h2>
    <p class="text-sm text-gray-500 mb-5">Eres proveedor de {{ p?.empresa?.razon_social }}.</p>

    <div v-if="p?.estado === 'aprobado'" class="aviso aviso-ok">
      <el-icon :size="28" color="#00b050"><CircleCheckFilled /></el-icon>
      <div>
        <div class="font-semibold">Estás aprobado</div>
        <div class="text-sm">Logística ya revisó tus datos. Mantén al día tus datos generales y tus cuentas bancarias.</div>
      </div>
    </div>
    <div v-else class="aviso aviso-pendiente">
      <el-icon :size="28" color="#e6a23c"><Clock /></el-icon>
      <div>
        <div class="font-semibold">Pendiente de aprobación</div>
        <div class="text-sm">El área de Logística está revisando tus datos. Mientras tanto puedes revisarlos y corregirlos.</div>
      </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mt-5 max-w-3xl">
      <router-link to="/proveedor/requerimientos" class="acceso sm:col-span-2" data-acceso-requerimientos>
        <el-icon :size="26"><Tickets /></el-icon>
        <div class="flex-1">
          <div class="font-semibold">Requerimientos por atender</div>
          <div class="text-sm text-gray-500">Lo que te envió Logística: dale OK a cada producto o comenta si no puedes atenderlo.</div>
        </div>
        <el-tag v-if="pendientes" type="warning" data-pendientes>{{ pendientes }} {{ pendientes === 1 ? 'pendiente' : 'pendientes' }}</el-tag>
      </router-link>
      <router-link to="/proveedor/ordenes" class="acceso sm:col-span-2" data-acceso-ordenes>
        <el-icon :size="26"><DocumentCopy /></el-icon>
        <div class="flex-1">
          <div class="font-semibold">Mis órdenes</div>
          <div class="text-sm text-gray-500">Las órdenes de compra y de servicio que te envió Logística: míralas y descárgalas en PDF.</div>
        </div>
        <el-tag v-if="ordenesNuevas" type="danger" data-ordenes-nuevas>{{ ordenesNuevas }} {{ ordenesNuevas === 1 ? 'nueva' : 'nuevas' }}</el-tag>
      </router-link>
      <router-link v-if="comidas.todos" to="/proveedor/alimentacion" class="acceso sm:col-span-2" data-acceso-alimentacion>
        <el-icon :size="26"><ForkSpoon /></el-icon>
        <div class="flex-1">
          <div class="font-semibold">Pedidos de alimentación</div>
          <div class="text-sm text-gray-500">Los platos que te piden para las obras: escribe qué darás cada día y envíalo para aprobación. Ahí también están tus valorizaciones de cada mes.</div>
        </div>
        <el-tag v-if="comidasPorResponder" type="danger" data-comidas-por-responder>{{ comidasPorResponder }} {{ comidasPorResponder === 1 ? 'valorización' : 'valorizaciones' }} por responder</el-tag>
        <el-tag v-if="comidas.por_llenar" type="warning">{{ comidas.por_llenar }} por escribir</el-tag>
      </router-link>
      <router-link v-if="hospedaje.todos" to="/proveedor/hospedaje" class="acceso sm:col-span-2" data-acceso-hospedaje>
        <el-icon :size="26"><HomeFilled /></el-icon>
        <div class="flex-1">
          <div class="font-semibold">Pedidos de hospedaje</div>
          <div class="text-sm text-gray-500">Las habitaciones que te piden para las obras: escribe el número de cada una y quién duerme en ella.</div>
        </div>
        <el-tag v-if="hospedajePorResponder" type="danger" data-hospedaje-por-responder>{{ hospedajePorResponder }} {{ hospedajePorResponder === 1 ? 'valorización' : 'valorizaciones' }} por responder</el-tag>
        <el-tag v-if="hospedaje.por_llenar" type="warning">{{ hospedaje.por_llenar }} por llenar</el-tag>
      </router-link>
      <router-link to="/proveedor/valorizaciones" class="acceso sm:col-span-2" data-acceso-valorizaciones>
        <el-icon :size="26"><Money /></el-icon>
        <div class="flex-1">
          <div class="font-semibold">Mis valorizaciones</div>
          <div class="text-sm text-gray-500">Las valorizaciones de tus equipos alquilados: revísalas y apruébalas, u observa lo que no te cuadre.</div>
        </div>
        <el-tag v-if="porResponder" type="warning" data-por-responder>{{ porResponder }} por responder</el-tag>
      </router-link>
      <router-link to="/proveedor/comprobantes" class="acceso sm:col-span-2" data-acceso-comprobantes>
        <el-icon :size="26"><Ticket /></el-icon>
        <div class="flex-1">
          <div class="font-semibold">Mis comprobantes</div>
          <div class="text-sm text-gray-500">Registra la factura de cada orden (con detracción y guía) y envíala con su PDF y XML.</div>
        </div>
        <el-tag v-if="rechazados" type="danger" data-rechazados>{{ rechazados }} {{ rechazados === 1 ? 'rechazado' : 'rechazados' }}</el-tag>
      </router-link>
      <router-link to="/proveedor/precios-cotizar" class="acceso sm:col-span-2">
        <el-icon :size="26"><PriceTag /></el-icon>
        <div>
          <div class="font-semibold">Precios a cotizar</div>
          <div class="text-sm text-gray-500">Las listas de materiales que te envió Logística: pon tus precios.</div>
        </div>
      </router-link>
      <router-link to="/proveedor/datos-generales" class="acceso">
        <el-icon :size="26"><Postcard /></el-icon>
        <div>
          <div class="font-semibold">Datos generales</div>
          <div class="text-sm text-gray-500">RUC, razón social, dirección, actividades SUNAT…</div>
        </div>
      </router-link>
      <router-link to="/proveedor/cuentas-bancarias" class="acceso">
        <el-icon :size="26"><CreditCard /></el-icon>
        <div>
          <div class="font-semibold">Cuentas bancarias</div>
          <div class="text-sm text-gray-500">Donde la empresa te paga.</div>
        </div>
      </router-link>
    </div>
  </ProveedorLayout>
</template>

<style scoped>
.aviso {
  display: flex;
  gap: 12px;
  align-items: center;
  padding: 14px 16px;
  border-radius: 12px;
  max-width: 48rem;
}
.aviso-ok {
  background: #e8f7ee;
  border: 1px solid #b7e4c7;
  color: #1d5e37;
}
.aviso-pendiente {
  background: #fdf6ec;
  border: 1px solid #f5dab1;
  color: #7a4d0b;
}
.acceso {
  display: flex;
  gap: 12px;
  align-items: center;
  padding: 16px;
  border-radius: 12px;
  background: var(--el-bg-color);
  border: 1px solid var(--el-border-color-lighter);
  color: var(--el-text-color-primary);
}
.acceso:hover {
  border-color: var(--el-color-primary);
}
</style>
