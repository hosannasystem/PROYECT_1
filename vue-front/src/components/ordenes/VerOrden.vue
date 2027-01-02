<script setup>
import { computed } from 'vue'
import { fechaCorta, fechaHora, cantidad } from '@/utils/requerimiento'
import { ESTADO_TIPO, ESTADO_TEXTO, dinero, precio, cambioAcordado, VALORIZACION_DE } from '@/utils/orden'

/**
 * Una orden de compra o servicio con el modelo del usuario: datos de la
 * empresa (con logo), número y fecha; datos del proveedor; proyecto,
 * requerimiento, condición de pago y contrato; productos; subtotal, IGV,
 * total a facturar y monto en letras; firmas (elaborado y aprobado por) y
 * términos y condiciones.
 */
const props = defineProps({
  orden: { type: Object, required: true },
})

const o = computed(() => props.orden)
const simbolo = computed(() => o.value.moneda?.simbolo || '')
const firmaAdmin = computed(() => (o.value.firmas || []).find((f) => f.quien === 'administrador'))
const firmaGerente = computed(() => (o.value.firmas || []).find((f) => f.quien === 'gerente'))
// Qué firmas lleva: según el modo con que se mandó a aprobar (o la configuración de hoy si aún no se manda).
const modo = computed(() => o.value.modo_aprobacion || o.value.modo_firmas)
const llevaAdmin = computed(() => ['administrador', 'ambos'].includes(modo.value) || !!firmaAdmin.value)
const llevaGerente = computed(() => ['gerente', 'ambos'].includes(modo.value) || !!firmaGerente.value)
</script>

<template>
  <div class="orden text-[13px] text-gray-800 dark:text-gray-100" data-ver-orden>
    <!-- Cabecera: empresa y número -->
    <div class="flex flex-wrap justify-between gap-6 pb-3">
      <div>
        <div class="w-28 h-20 mb-2 flex items-center justify-center rounded bg-gray-100 dark:bg-gray-800 overflow-hidden">
          <img v-if="o.empresa?.logo_url" :src="o.empresa.logo_url" alt="" class="max-w-full max-h-full object-contain" />
          <span v-else class="text-gray-400 text-xs">Sin logo</span>
        </div>
        <table class="leading-6">
          <tbody>
            <tr><td class="etq">RAZÓN SOCIAL:</td><td class="font-semibold">{{ o.empresa?.razon_social }}</td></tr>
            <tr><td class="etq">RUC:</td><td>{{ o.empresa?.ruc }}</td></tr>
            <tr><td class="etq">DIRECCIÓN:</td><td>{{ o.empresa?.direccion }}</td></tr>
            <tr><td class="etq">CORREO:</td><td>{{ o.empresa?.correo }}</td></tr>
            <tr><td class="etq">TELÉFONO:</td><td>{{ o.empresa?.telefono }}</td></tr>
          </tbody>
        </table>
      </div>
      <div class="text-center self-start min-w-64 pt-4">
        <div class="text-2xl font-bold text-[#002060] dark:text-blue-300 tracking-wide" data-titulo>{{ o.titulo }}</div>
        <div class="text-xl font-bold text-[#002060] dark:text-blue-300 font-mono mt-1" data-numero>
          <span v-if="o.numero">{{ o.numero }}</span>
          <span v-else class="text-sm font-normal text-gray-400">(el número sale al generar)</span>
        </div>
        <div class="text-base font-semibold text-[#002060] dark:text-blue-300 mt-1">FECHA {{ fechaCorta(o.fecha) }}</div>
        <el-tag v-if="o.estado" class="mt-2" :type="ESTADO_TIPO[o.estado]" effect="dark" data-estado>{{ ESTADO_TEXTO[o.estado] }}</el-tag>
      </div>
    </div>

    <!-- Proveedor y datos de la orden -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 border-t border-gray-200 dark:border-gray-700 pt-3">
      <div class="space-y-0.5" data-proveedor>
        <div class="sub">RAZÓN SOCIAL DE PROVEEDOR</div>
        <div>{{ o.proveedor?.razon_social }}</div>
        <div class="sub">RUC</div>
        <div>{{ o.proveedor?.ruc }}</div>
        <div class="sub">DIRECCIÓN</div>
        <div>{{ o.proveedor?.direccion }}</div>
        <div class="sub">CELULAR</div>
        <div>{{ o.proveedor?.celular }}</div>
        <div class="sub">CORREO</div>
        <div>{{ o.proveedor?.correo }}</div>
        <div class="sub">CÓDIGO DE PROVEEDOR</div>
        <div>{{ o.proveedor?.codigo }}</div>
        <div class="sub">MONEDA</div>
        <div>{{ o.moneda?.codigo }}</div>
      </div>
      <div class="space-y-0.5" data-datos-orden>
        <div class="barra">{{ o.proyecto ? 'NOMBRE DEL PROYECTO' : 'REQUERIMIENTO CORPORATIVO' }}</div>
        <div v-if="o.proyecto" class="font-semibold text-center">{{ o.proyecto.nombre }}</div>
        <div v-else class="font-semibold text-center">{{ o.requerimiento?.area }}</div>
        <template v-if="o.valorizacion">
          <div class="sub">VALORIZACIÓN DE {{ VALORIZACION_DE[o.valorizacion.de][0].toUpperCase() }}</div>
          <div data-orden-valorizacion>N.º {{ String(o.valorizacion.numero).padStart(2, '0') }} · del {{ fechaCorta(o.valorizacion.desde) }} al {{ fechaCorta(o.valorizacion.hasta) }}</div>
          <template v-if="o.valorizacion.de !== 'hospedaje'">
            <div class="sub">{{ o.valorizacion.de === 'alimentacion' ? 'MES' : 'CONTRATO DE ALQUILER' }}</div>
            <div>{{ o.valorizacion.mes || o.valorizacion.contrato }}</div>
          </template>
        </template>
        <template v-else>
          <div class="sub">NÚMERO DE REQUERIMIENTO</div>
          <div>{{ o.requerimiento?.numero }}</div>
        </template>
        <template v-if="o.recepcion">
          <div class="sub">GUÍA DE REMISIÓN RECIBIDA</div>
          <div data-guia-recibida>{{ o.recepcion.guia }}</div>
        </template>
        <div class="sub">CONDICIÓN DE PAGO</div>
        <div>{{ o.condicion_pago }}</div>
        <template v-if="o.proyecto">
          <div class="sub">NÚMERO DE CONTRATO</div>
          <div>{{ o.proyecto.numero_contrato || '—' }}</div>
        </template>
      </div>
    </div>

    <!-- Productos -->
    <table class="w-full mt-4 border-t-2 border-[#002060] dark:border-blue-300" data-productos>
      <thead>
        <tr class="text-left">
          <th class="py-1.5 w-14 text-center">ÍTEM</th>
          <th class="py-1.5">DESCRIPCIÓN</th>
          <th class="py-1.5 w-28 text-center">U.M</th>
          <th class="py-1.5 w-24 text-right">CANTIDAD</th>
          <th class="py-1.5 w-28 text-right">PRECIO</th>
          <th class="py-1.5 w-28 text-right">TOTAL</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="i in o.items" :key="i.id || i.item" class="border-t border-gray-100 dark:border-gray-800">
          <td class="py-1 text-center">{{ i.item }}</td>
          <td class="py-1">{{ i.descripcion }}</td>
          <td class="py-1 text-center">{{ i.unidad }}</td>
          <td class="py-1 text-right">{{ cantidad(i.cantidad) }}</td>
          <td class="py-1 text-right">
            {{ precio(i.precio) }}
            <div v-if="cambioAcordado(i, o.moneda?.id, o.incluye_igv)" class="text-xs text-amber-600" data-acordado>Acordado: {{ precio(i.acordado.precio) }}</div>
          </td>
          <td class="py-1 text-right">{{ dinero(i.total) }}</td>
        </tr>
      </tbody>
    </table>

    <div class="flex flex-wrap justify-between items-end gap-4 mt-2" data-totales>
      <div class="font-semibold text-[#002060] dark:text-blue-300" data-letras>{{ o.total_letras }}</div>
      <table class="min-w-64">
        <tbody>
          <tr v-for="a in o.ajustes || []" :key="a.concepto" data-ajuste><td class="pr-6">{{ a.concepto }}</td><td class="text-right">{{ a.monto < 0 ? '-' : '' }}{{ simbolo }} {{ dinero(Math.abs(a.monto)) }}</td></tr>
          <tr><td class="pr-6 font-semibold">SUBTOTAL</td><td class="text-right">{{ simbolo }} {{ dinero(o.subtotal) }}</td></tr>
          <tr><td class="pr-6 font-semibold">IGV ({{ o.igv_pct ?? 18 }}%)</td><td class="text-right">{{ simbolo }} {{ dinero(o.igv) }}</td></tr>
          <tr class="border-t border-gray-300 dark:border-gray-600">
            <td class="pr-6 font-bold">TOTAL A FACTURAR</td><td class="text-right font-bold">{{ simbolo }} {{ dinero(o.total) }}</td>
          </tr>
        </tbody>
      </table>
    </div>
    <div class="text-xs text-gray-500 mt-1">
      Los precios {{ o.incluye_igv ? 'incluyen' : 'no incluyen' }} IGV.
    </div>

    <!-- Firmas -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mt-5 pt-3 border-t-2 border-[#002060] dark:border-blue-300 text-center" data-firmas>
      <div>
        <div class="font-semibold">ELABORADO POR:</div>
        <div class="text-[#002060] dark:text-blue-300 font-semibold">{{ o.elaborado?.nombre }}</div>
        <div class="text-[#002060] dark:text-blue-300">{{ o.elaborado?.cargo }}</div>
        <div class="text-xs">{{ o.elaborado?.fecha }} {{ o.elaborado?.hora }}</div>
      </div>
      <div v-if="llevaAdmin" data-firma-admin>
        <div class="font-semibold">APROBADO POR</div>
        <template v-if="firmaAdmin">
          <div class="text-[#002060] dark:text-blue-300 font-semibold">{{ firmaAdmin.nombre }}</div>
          <div class="text-[#002060] dark:text-blue-300">{{ firmaAdmin.cargo }}</div>
          <div class="text-xs">{{ firmaAdmin.fecha }} {{ firmaAdmin.hora }}</div>
        </template>
        <div v-else class="text-amber-600 text-xs mt-1">{{ o.ambito === 'proyecto' ? 'Administrador de obra' : 'Administrador corporativo' }}: pendiente</div>
      </div>
      <div v-if="llevaGerente" data-firma-gerente>
        <div class="font-semibold">APROBADO POR</div>
        <template v-if="firmaGerente">
          <div class="text-[#002060] dark:text-blue-300 font-semibold">{{ firmaGerente.nombre }}</div>
          <div class="text-[#002060] dark:text-blue-300">{{ firmaGerente.cargo }}</div>
          <div class="text-xs">{{ firmaGerente.fecha }} {{ firmaGerente.hora }}</div>
        </template>
        <div v-else class="text-amber-600 text-xs mt-1">Gerente general: pendiente</div>
      </div>
    </div>

    <!-- Términos y condiciones -->
    <div class="mt-5 border-t border-gray-300 dark:border-gray-600 pt-2" data-terminos-orden>
      <div class="font-bold">TÉRMINOS Y CONDICIONES</div>
      <ol v-if="o.terminos?.length" class="mt-1 space-y-0.5">
        <li v-for="(t, k) in o.terminos" :key="k">{{ k + 1 }}. {{ t }}</li>
      </ol>
      <div v-else class="text-gray-400 text-xs mt-1">Sin términos para este tipo de orden.</div>
    </div>

    <div v-if="o.estado === 'anulada'" class="mt-3 text-sm text-red-600">
      Anulada el {{ fechaHora(o.anulada_en).texto }}. Motivo: {{ o.motivo_anulacion }}
    </div>
  </div>
</template>

<style scoped>
.etq {
  font-weight: 600;
  padding-right: 1.25rem;
  white-space: nowrap;
}
.sub {
  font-weight: 700;
  font-size: 12px;
  margin-top: 6px;
}
.barra {
  background: #808080;
  color: #fff;
  font-weight: 600;
  font-size: 12px;
  padding: 2px 6px;
}
</style>
