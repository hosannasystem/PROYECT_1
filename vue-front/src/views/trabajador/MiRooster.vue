<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { Timer } from '@element-plus/icons-vue'
import TrabajadorLayout from '@/layouts/TrabajadorLayout.vue'
import { misRoosters, verMiRooster } from '@/api/miRooster'
import { estiloLetra, fechaCorta, TIPO_ESTADO } from '@/utils/rooster'
import { MESES } from '@/utils/tareo'
import { errorDe } from '@/utils/trasladoAlmacen'

/**
 * «Mi rooster»: el trabajador ve sus días de guardia y libres de cada
 * rooster donde aparece, como un calendario con los colores de la leyenda.
 * Lo ve en cualquier estado (con el estado a la vista); solo ver.
 */
const cargando = ref(true)
const lista = ref(null)
const roosterId = ref(null)
const d = ref(null)
const cargandoUno = ref(false)

onMounted(async () => {
  try {
    lista.value = await misRoosters()
    if (lista.value.roosters.length) await abrir(lista.value.roosters[0].rooster_id)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cargar tu rooster.'))
  } finally {
    cargando.value = false
  }
})

async function abrir(id) {
  roosterId.value = id
  cargandoUno.value = true
  try {
    d.value = await verMiRooster(id)
  } catch (e) {
    ElMessage.error(errorDe(e, 'No se pudo cargar ese rooster.'))
  } finally {
    cargandoUno.value = false
  }
}

const etiqueta = (r) => `Del ${fechaCorta(r.desde)} al ${fechaCorta(r.hasta)} · ${r.proyecto} · ${r.regimen_texto} · ${r.estado_texto}`
const ESTADO_AVISO = {
  borrador: 'Recursos Humanos todavía lo está preparando: puede cambiar.',
  revision: 'Las áreas del proyecto lo están revisando: puede cambiar.',
  cerrado: 'Rooster cerrado: ya no cambia.',
}

/** Semanas (lunes a domingo) del rango DESDE-HASTA, con cada día en su lugar. */
const semanas = computed(() => {
  if (!d.value) return []
  const celdas = []
  const dia = (f) => new Date(Date.UTC(Number(f.slice(0, 4)), Number(f.slice(5, 7)) - 1, Number(f.slice(8, 10)))).getUTCDay()
  const vacias = (dia(d.value.fechas[0]) + 6) % 7 // lunes = 0
  for (let i = 0; i < vacias; i++) celdas.push(null)
  for (const f of d.value.fechas) {
    const n = Number(f.slice(8, 10))
    celdas.push({ fecha: f, dia: n, mes: n === 1 || f === d.value.fechas[0] ? MESES[Number(f.slice(5, 7)) - 1].slice(0, 3) : '', hoy: f === d.value.hoy, ...(d.value.dias[f] || {}) })
  }
  while (celdas.length % 7) celdas.push(null)
  const r = []
  for (let i = 0; i < celdas.length; i += 7) r.push(celdas.slice(i, i + 7))
  return r
})
</script>

<template>
  <TrabajadorLayout>
    <div class="bg-white dark:bg-gray-900 rounded-2xl ring-1 ring-gray-200/70 dark:ring-gray-800/70 p-5 sm:p-7" v-loading="cargando">
      <div class="flex items-center gap-2 text-brand-primary dark:text-white mb-1">
        <el-icon :size="20"><Timer /></el-icon>
        <h1 class="text-lg font-semibold">Mi rooster</h1>
      </div>
      <p class="text-sm text-gray-500 mb-4">Tus días de guardia y tus días libres. Solo para ver: si algo no está bien, avisa a Recursos Humanos.</p>

      <template v-if="lista">
        <el-empty v-if="!lista.roosters.length" description="Todavía no apareces en ningún rooster." :image-size="70" data-sin-rooster />
        <template v-else>
          <el-select :model-value="roosterId" class="w-full mb-4" data-campo="mi-rooster" @update:model-value="abrir">
            <el-option v-for="r in lista.roosters" :key="r.rooster_id" :value="r.rooster_id" :label="etiqueta(r)" />
          </el-select>

          <div v-if="d" v-loading="cargandoUno">
            <div class="flex flex-wrap items-center gap-2 text-sm mb-2">
              <span class="font-semibold" data-titulo-mi-rooster>{{ d.trabajador.codigo }} · {{ d.trabajador.nombre_completo }}</span>
              <el-tag size="small" :type="TIPO_ESTADO[d.estado]" data-estado-mi-rooster>{{ d.estado_texto }}</el-tag>
            </div>
            <p class="text-xs text-gray-500 mb-3" data-aviso-estado>Del {{ fechaCorta(d.desde) }} al {{ fechaCorta(d.hasta) }} · {{ d.proyecto }}. {{ ESTADO_AVISO[d.estado] }}</p>

            <!-- Calendario -->
            <div class="grid grid-cols-7 gap-1 text-center text-xs max-w-md" data-calendario-rooster>
              <div v-for="(s, i) in ['L', 'M', 'M', 'J', 'V', 'S', 'D']" :key="i" class="font-semibold text-gray-500 py-1">{{ s }}</div>
              <template v-for="(semana, i) in semanas" :key="i">
                <div v-for="(c, k) in semana" :key="k" class="dia-rooster" :class="{ vacia: !c, hoy: c?.hoy }"
                  :style="c?.abreviatura ? estiloLetra(c) : null" :title="c?.descripcion || ''" :data-dia-rooster="c?.fecha">
                  <template v-if="c">
                    <span class="num">{{ c.dia }}<span v-if="c.mes" class="mes"> {{ c.mes }}</span></span>
                    <span class="letra">{{ c.abreviatura || '' }}</span>
                  </template>
                </div>
              </template>
            </div>

            <div class="flex flex-wrap gap-4 text-sm mt-4" data-conteo-mi-rooster>
              <span>Días de guardia: <b data-conteo="guardia">{{ d.conteo.guardia }}</b></span>
              <span>Días libres: <b data-conteo="libres">{{ d.conteo.libres }}</b></span>
            </div>
            <div class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-600 dark:text-gray-300 mt-3" data-leyenda-mi-rooster>
              <span v-for="l in d.leyenda" :key="l.abreviatura" class="inline-flex items-center gap-1">
                <span class="inline-block px-1.5 rounded font-bold" :style="estiloLetra(l)">{{ l.abreviatura }}</span>{{ l.descripcion }}
              </span>
            </div>
          </div>
        </template>
      </template>
    </div>
  </TrabajadorLayout>
</template>

<style scoped>
.dia-rooster { position: relative; aspect-ratio: 1 / 1; border-radius: 8px; border: 1px solid #e5e7eb; display: flex; flex-direction: column; align-items: center; justify-content: center; background: #fff; color: #9ca3af; }
.dia-rooster.vacia { border: none; background: transparent; }
.dia-rooster.hoy { outline: 3px solid #4f46e5; outline-offset: 1px; }
.dia-rooster .num { position: absolute; top: 2px; left: 4px; font-size: 9px; opacity: 0.8; }
.dia-rooster .mes { text-transform: lowercase; }
.dia-rooster .letra { font-weight: 700; font-size: 13px; }
</style>
