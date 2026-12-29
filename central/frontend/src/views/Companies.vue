<template>
  <div class="space-y-6">

    <!-- En-tête -->
    <div class="flex items-center justify-between gap-4">
      <div>
        <h1 class="text-xl font-black text-slate-900">Sociétés</h1>
        <p class="text-xs text-slate-400">Nom, logo et couleur affichés par les caisses de chaque société (mise à jour en 5 minutes environ)</p>
      </div>
      <button @click="openModal(null)" class="flex shrink-0 items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 transition">
        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
        Nouvelle société
      </button>
    </div>

    <p v-if="loadError" class="rounded-lg bg-red-50 px-4 py-2.5 text-sm text-red-600">{{ loadError }}</p>

    <!-- Liste -->
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
      <article v-for="c in companies" :key="c.id" class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="h-1.5" :style="{ backgroundColor: rgb(c.palette, 600) }"></div>
        <div class="space-y-4 p-5">
          <div class="flex items-center gap-4">
            <img :src="c.logo" :alt="`Logo ${c.name}`" class="h-14 w-20 shrink-0 object-contain" />
            <h2 class="min-w-0 break-words text-base font-black text-slate-900">
              {{ c.name }}
              <span v-if="c.archived" class="ml-1 rounded-full bg-slate-100 px-2 py-0.5 align-middle text-[10px] font-black uppercase tracking-wide text-slate-500">Archivée</span>
            </h2>
          </div>
          <div>
            <p class="mb-1.5 text-[10px] font-black uppercase tracking-wide text-slate-400">Points de vente</p>
            <div class="flex flex-wrap gap-1.5">
              <span v-for="r in c.restaurants" :key="r" class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">{{ r }}</span>
              <span v-if="c.archived" class="text-xs text-slate-400">Ses ventes restent dans les rapports.</span>
              <span v-else-if="!c.restaurants.length" class="text-xs text-amber-600">Aucun : cette identité n'est encore affichée nulle part</span>
            </div>
          </div>
          <div v-if="c.archived" class="flex justify-end">
            <button @click="restore(c)" :disabled="busy" class="rounded-lg border border-slate-200 px-3 py-1 text-xs font-semibold text-slate-600 hover:border-indigo-300 hover:text-indigo-600 disabled:opacity-50 transition">Réactiver</button>
          </div>
          <div v-else class="flex justify-end gap-2">
            <button @click="openModal(c)" class="rounded-lg border border-slate-200 px-3 py-1 text-xs font-semibold text-slate-600 hover:border-indigo-300 hover:text-indigo-600 transition">Modifier</button>
            <button @click="askDelete(c)" class="rounded-lg border border-red-100 px-3 py-1 text-xs font-semibold text-red-500 hover:bg-red-50 transition">{{ c.has_activity ? 'Archiver' : 'Supprimer' }}</button>
          </div>
        </div>
      </article>
    </div>

    <div v-if="!loading && !companies.length && !loadError" class="rounded-2xl border border-slate-200 bg-white px-5 py-10 text-center text-sm text-slate-400 shadow-sm">
      Aucune société : toutes les caisses affichent l'identité d'origine (IGP / La Gastronomie Pizza).
    </div>
    <p v-else-if="unassigned.length" class="text-xs text-slate-400">
      Sans société, avec l'identité d'origine (IGP / La Gastronomie Pizza) : {{ unassigned.join(', ') }}
    </p>

    <!-- Modal créer / modifier -->
    <div v-if="modal" class="fixed inset-0 z-50 !mt-0 flex items-center justify-center bg-slate-900/50 p-4">
      <form @submit.prevent="save" class="flex max-h-full w-full max-w-4xl flex-col rounded-2xl bg-white shadow-xl">
        <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
          <h2 class="text-base font-black text-slate-900">{{ editing ? 'Modifier la société' : 'Nouvelle société' }}</h2>
          <button type="button" @click="modal = false" aria-label="Fermer" class="text-slate-400 hover:text-slate-600">
            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
          </button>
        </div>

        <div class="grid gap-6 overflow-y-auto px-6 py-5 md:grid-cols-2">
          <!-- Réglages -->
          <div class="space-y-5">
            <div>
              <label for="company-name" class="mb-1 block text-xs font-semibold text-slate-600">Nom de la société</label>
              <input id="company-name" v-model="form.name" required maxlength="60" type="text" placeholder="La Gastronomie Pizza"
                     class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm focus:border-indigo-400 focus:outline-none" />
            </div>

            <div>
              <p class="mb-1 text-xs font-semibold text-slate-600">Logo</p>
              <input ref="logoInput" type="file" accept=".jpg,.jpeg,.png,.webp" class="hidden" @change="pickLogo" />
              <button type="button" @click="logoInput.click()" :disabled="busy" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 hover:border-indigo-300 hover:text-indigo-600 disabled:opacity-50 transition">
                {{ view.logo ? 'Remplacer le logo' : 'Choisir le logo' }}
              </button>
              <p class="mt-1 text-[11px] text-slate-400">JPG, PNG ou WebP. Un PNG à fond transparent donne le meilleur résultat.</p>
            </div>

            <div>
              <label for="company-color" class="mb-1 block text-xs font-semibold text-slate-600">Couleur principale</label>
              <div class="flex items-center gap-2">
                <input id="company-color" v-model="form.primary_color" type="color" class="h-9 w-14 cursor-pointer rounded-lg border border-slate-200 bg-white p-1" />
                <input v-model="form.primary_color" type="text" aria-label="Code de la couleur" required pattern="#[0-9a-fA-F]{6}" title="Exemple : #d81f33"
                       class="w-28 rounded-lg border border-slate-200 px-3 py-2 font-mono text-sm focus:border-indigo-400 focus:outline-none" />
                <button v-if="suggested && suggested !== form.primary_color.toLowerCase()" type="button" @click="form.primary_color = suggested"
                        class="flex items-center gap-1.5 rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:border-indigo-300 transition">
                  <span class="h-3.5 w-3.5 rounded-full" :style="{ backgroundColor: suggested }"></span>
                  Couleur du logo
                </button>
              </div>
              <p v-if="isDarkened" class="mt-1 text-[11px] text-amber-600">Couleur trop claire pour du texte blanc : les boutons utiliseront une teinte plus foncée (voir l'aperçu).</p>
            </div>

            <div>
              <p class="mb-1 text-xs font-semibold text-slate-600">Logo du ticket <span class="font-normal text-slate-400">(facultatif)</span></p>
              <input ref="ticketInput" type="file" accept=".jpg,.jpeg,.png,.webp" class="hidden" @change="pickTicketLogo" />
              <div class="flex flex-wrap gap-2">
                <button type="button" @click="ticketInput.click()" :disabled="busy" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 hover:border-indigo-300 hover:text-indigo-600 disabled:opacity-50 transition">
                  Choisir un logo séparé
                </button>
                <button v-if="ticketIsCustom" type="button" @click="resetTicketLogo" :disabled="busy" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 hover:border-indigo-300 hover:text-indigo-600 disabled:opacity-50 transition">
                  Reprendre le logo principal
                </button>
              </div>
              <p class="mt-1 text-[11px] text-slate-400">Sans logo séparé, le logo principal est converti en noir et blanc.</p>
            </div>

            <fieldset>
              <legend class="mb-1 text-xs font-semibold text-slate-600">Points de vente de cette société</legend>
              <div class="max-h-44 space-y-1 overflow-y-auto rounded-lg border border-slate-200 p-2">
                <div v-for="r in restaurants" :key="r.restaurant_id">
                  <label class="flex cursor-pointer items-center gap-2 rounded px-2 py-1 text-sm hover:bg-slate-50">
                    <input v-model="form.restaurants" type="checkbox" :value="r.restaurant_id" class="h-4 w-4 accent-indigo-600" />
                    <span class="font-semibold text-slate-700">{{ r.restaurant_id }}</span>
                    <span v-if="otherCompany(r)" class="text-xs text-amber-600">actuellement : {{ otherCompany(r) }}</span>
                  </label>
                  <label v-if="joinsWithHistory(r)" class="ml-8 flex cursor-pointer items-start gap-2 pb-1 text-xs text-slate-500">
                    <input v-model="form.corrections" type="checkbox" :value="r.restaurant_id" class="mt-0.5 accent-indigo-600" />
                    <span>Le rattachement actuel était une erreur : reprendre aussi ses ventes</span>
                  </label>
                </div>
                <p v-if="!restaurants.length" class="px-2 py-1 text-xs text-slate-400">Aucune caisse ne s'est encore connectée au Central.</p>
              </div>
              <p class="mt-1 text-[11px] text-slate-400">Un point de vente qui change de société laisse ses ventes passées à l'ancienne. Le premier rattachement reprend toutes ses ventes.</p>
            </fieldset>
          </div>

          <!-- Aperçu -->
          <div class="space-y-4">
            <div>
              <p class="mb-1 text-xs font-semibold text-slate-600">Aperçu de la caisse</p>
              <div class="overflow-hidden rounded-xl border border-slate-200 bg-slate-100">
                <div class="flex items-center gap-3 border-b border-slate-200 bg-white px-4 py-3">
                  <img v-if="view.logo" :src="view.logo" alt="" class="h-9 max-w-[5rem] object-contain" />
                  <span class="min-w-0 truncate text-sm font-semibold text-slate-900">{{ form.name || 'Nom de la société' }}</span>
                </div>
                <div class="space-y-3 p-4">
                  <span class="inline-block rounded-lg px-3 py-1.5 text-xs font-semibold" :style="{ backgroundColor: rgb(view.palette, 50), color: rgb(view.palette, 600) }">Vente directe</span>
                  <div class="flex gap-2">
                    <span class="rounded-xl px-4 py-2 text-sm font-semibold text-white" :style="{ backgroundColor: rgb(view.palette, 600) }">Encaisser</span>
                    <span class="rounded-xl px-4 py-2 text-sm font-semibold text-white" :style="{ backgroundColor: rgb(view.palette, 700) }">Au survol</span>
                  </div>
                </div>
              </div>
            </div>
            <div>
              <p class="mb-1 text-xs font-semibold text-slate-600">Aperçu du ticket</p>
              <div class="rounded-xl border border-slate-200 bg-white p-4 text-black">
                <p class="mb-3 break-words text-center text-sm font-black uppercase">{{ form.name || 'Nom de la société' }}</p>
                <div class="flex items-center justify-between gap-3">
                  <img v-if="view.ticket_logo" :src="view.ticket_logo" alt="" class="h-24 w-36 object-contain object-left" />
                  <span v-else class="text-xs text-slate-400">Choisissez un logo</span>
                  <span class="text-center text-xs">Ticket N°<br /><strong class="text-2xl">1024</strong></span>
                </div>
              </div>
            </div>
            <p v-for="w in warnings" :key="w" class="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-700">{{ w }}</p>
          </div>
        </div>

        <div class="space-y-3 border-t border-slate-100 px-6 py-4">
          <p v-if="error" role="alert" class="rounded-lg bg-red-50 px-3 py-2 text-xs text-red-600">{{ error }}</p>
          <div class="flex justify-end gap-2">
            <button type="button" @click="modal = false" class="rounded-lg border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-50 transition">Annuler</button>
            <button type="submit" :disabled="busy" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-50 transition">
              {{ editing ? 'Enregistrer' : 'Créer' }}
            </button>
          </div>
        </div>
      </form>
    </div>

    <!-- Confirmation suppression -->
    <div v-if="deleteTarget" class="fixed inset-0 z-50 !mt-0 flex items-center justify-center bg-slate-900/50 p-4">
      <div class="w-full max-w-sm space-y-4 rounded-2xl bg-white p-6 shadow-xl">
        <h2 class="text-base font-black text-slate-900">{{ deleteTarget.has_activity ? 'Archiver' : 'Supprimer' }} la société ?</h2>
        <p class="text-sm text-slate-500">
          Les caisses de <strong>{{ deleteTarget.name }}</strong> reprendront l'identité d'origine.
          {{ deleteTarget.has_activity ? 'Ses ventes restent dans les rapports, et vous pourrez la réactiver.' : 'Elle n\'a aucune vente.' }}
        </p>
        <p v-if="error" class="rounded-lg bg-red-50 px-3 py-2 text-xs text-red-600">{{ error }}</p>
        <div class="flex justify-end gap-2">
          <button @click="deleteTarget = null" class="rounded-lg border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-50 transition">Annuler</button>
          <button @click="doDelete" :disabled="busy" class="rounded-lg bg-red-500 px-4 py-2 text-sm font-semibold text-white hover:bg-red-600 disabled:opacity-50 transition">{{ deleteTarget.has_activity ? 'Archiver' : 'Supprimer' }}</button>
        </div>
      </div>
    </div>

  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import api from '@/utils/api'
import { useCompanyStore } from '@/stores/company'

const companyStore = useCompanyStore()

const companies    = ref([])
const restaurants  = ref([])
const loading      = ref(true)
const loadError    = ref('')
const modal        = ref(false)
const editing      = ref(null)
const deleteTarget = ref(null)
const busy         = ref(false)
const error        = ref('')

const logoInput   = ref(null)
const ticketInput = ref(null)

const form = ref({ name: '', primary_color: '#d81f33', restaurants: [], corrections: [] })
// Fichiers choisis, pas encore enregistrés
const files = reactive({ logo: null, ticket_logo: null, ticket_reset: false })
// Ce que montre l'aperçu : calculé par le Central, comme sur les caisses
const view = reactive({ logo: null, ticket_logo: null, palette: null })
const suggested      = ref(null)
const logoWarnings   = ref([])
const ticketWarnings = ref([])
const warnings = computed(() => [...new Set([...logoWarnings.value, ...ticketWarnings.value])])

const HEX = /^#[0-9a-f]{6}$/i
const rgb = (palette, shade) => (palette ? `rgb(${palette[shade]})` : 'transparent')

const unassigned = computed(() => restaurants.value.filter(r => !r.company_id).map(r => r.restaurant_id))
const ticketIsCustom = computed(() => !!files.ticket_logo || (!!editing.value?.ticket_logo_custom && !files.ticket_reset))
const isDarkened = computed(() => {
  if (!view.palette || !HEX.test(form.value.primary_color)) return false
  const chosen = [1, 3, 5].map(i => parseInt(form.value.primary_color.slice(i, i + 2), 16))
  return view.palette[600].split(' ').some((v, i) => Math.abs(v - chosen[i]) > 6)
})

function otherCompany(r) {
  if (!r.company_id || r.company_id === editing.value?.id) return null
  return companies.value.find(c => c.id === r.company_id)?.name
}

// Point de vente ajouté ici alors qu'il a déjà eu une société
const joinsWithHistory = (r) => r.has_history
  && r.company_id !== editing.value?.id
  && form.value.restaurants.includes(r.restaurant_id)

function message(e) {
  if (e.response?.status === 413) return 'Image trop lourde.'
  const errs = e.response?.data?.errors
  return errs ? Object.values(errs).flat().join(' ') : (e.response?.data?.message ?? 'Le Central ne répond pas.')
}

async function load() {
  loading.value = true
  loadError.value = ''
  try {
    const { data } = await api.get('/companies')
    companies.value   = data.companies
    restaurants.value = data.restaurants
  } catch (e) {
    loadError.value = message(e)
  } finally {
    loading.value = false
  }
}

// La liste, et le sélecteur en haut de l'écran
const refresh = () => Promise.all([load(), companyStore.load().catch(() => {})])

async function restore(company) {
  busy.value = true
  loadError.value = ''
  try {
    await api.post(`/companies/${company.id}/restore`)
    await refresh()
  } catch (e) {
    loadError.value = message(e)
  } finally {
    busy.value = false
  }
}

function openModal(company) {
  editing.value = company
  form.value = {
    name: company?.name ?? '',
    primary_color: company?.primary_color ?? '#d81f33',
    restaurants: [...(company?.restaurants ?? [])],
    corrections: [],
  }
  Object.assign(files, { logo: null, ticket_logo: null, ticket_reset: false })
  Object.assign(view, { logo: company?.logo ?? null, ticket_logo: company?.ticket_logo ?? null, palette: company?.palette ?? null })
  suggested.value = null
  logoWarnings.value = []
  ticketWarnings.value = []
  error.value = ''
  modal.value = true
  if (!company) refreshPalette()
}

/**
 * Réduit l'image avant l'envoi : une photo de téléphone dépasserait la taille
 * acceptée. Le serveur revérifie tout de son côté.
 */
async function shrink(file) {
  if (!['image/png', 'image/jpeg', 'image/webp'].includes(file.type)) {
    throw new Error('Image JPG, PNG ou WebP attendue (le SVG n\'est pas accepté).')
  }
  const bitmap = await createImageBitmap(file).catch(() => { throw new Error('Image illisible.') })
  const scale = Math.min(1, 1200 / Math.max(bitmap.width, bitmap.height))
  // Logo et logo de ticket partent ensemble : nginx refuse au-delà de 1 Mo au total.
  if (scale === 1 && file.size < 450 * 1024) return file

  const canvas = document.createElement('canvas')
  canvas.width = Math.round(bitmap.width * scale)
  canvas.height = Math.round(bitmap.height * scale)
  canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height)
  const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/webp', 0.92))
  return new File([blob], blob.type === 'image/webp' ? 'logo.webp' : 'logo.png', { type: blob.type })
}

async function preview(fields) {
  const body = new FormData()
  for (const [key, value] of Object.entries(fields)) body.append(key, value)
  return (await api.post('/companies/preview', body, { headers: { 'Content-Type': 'multipart/form-data' } })).data
}

async function pick(event, action) {
  const file = event.target.files[0]
  event.target.value = ''
  if (!file) return
  busy.value = true
  error.value = ''
  try {
    await action(await shrink(file))
  } catch (e) {
    error.value = e.response || !e.message ? message(e) : e.message
  } finally {
    busy.value = false
  }
}

const pickLogo = (event) => pick(event, async (file) => {
  const data = await preview({ logo: file })
  files.logo = file
  view.logo = data.logo
  suggested.value = data.suggested_color
  if (data.suggested_color) form.value.primary_color = data.suggested_color
  logoWarnings.value = data.warnings
  if (!ticketIsCustom.value) view.ticket_logo = data.ticket_logo
})

const pickTicketLogo = (event) => pick(event, async (file) => {
  const data = await preview({ ticket_logo: file })
  files.ticket_logo = file
  files.ticket_reset = false
  view.ticket_logo = data.ticket_logo
  ticketWarnings.value = data.warnings
})

async function resetTicketLogo() {
  busy.value = true
  error.value = ''
  try {
    const logo = files.logo ?? await (await fetch(view.logo)).blob()
    view.ticket_logo = (await preview({ logo })).ticket_logo
    files.ticket_logo = null
    files.ticket_reset = true
    ticketWarnings.value = []
  } catch (e) {
    error.value = message(e)
  } finally {
    busy.value = false
  }
}

// Nuances recalculées pendant le choix de la couleur
let paletteTimer = null
async function refreshPalette() {
  const color = form.value.primary_color
  if (!HEX.test(color)) return
  try {
    const { palette } = await preview({ primary_color: color })
    if (color === form.value.primary_color) view.palette = palette
  } catch {
    // aperçu seulement : l'enregistrement signalera le problème
  }
}
watch(() => form.value.primary_color, () => {
  clearTimeout(paletteTimer)
  paletteTimer = setTimeout(refreshPalette, 200)
})

async function save() {
  if (!editing.value && !files.logo) {
    error.value = 'Choisissez un logo.'
    return
  }
  busy.value = true
  error.value = ''
  try {
    const body = new FormData()
    body.append('name', form.value.name)
    body.append('primary_color', form.value.primary_color)
    form.value.restaurants.forEach(r => body.append('restaurants[]', r))
    form.value.corrections
      .filter(r => form.value.restaurants.includes(r))
      .forEach(r => body.append('corrections[]', r))
    if (files.logo) body.append('logo', files.logo)
    if (files.ticket_logo) body.append('ticket_logo', files.ticket_logo)
    if (files.ticket_reset) body.append('ticket_logo_reset', '1')
    if (editing.value) body.append('_method', 'PUT')
    await api.post(editing.value ? `/companies/${editing.value.id}` : '/companies', body, {
      headers: { 'Content-Type': 'multipart/form-data' },
    })
    modal.value = false
    await refresh()
  } catch (e) {
    error.value = message(e)
  } finally {
    busy.value = false
  }
}

function askDelete(company) {
  error.value = ''
  deleteTarget.value = company
}

async function doDelete() {
  busy.value = true
  error.value = ''
  try {
    await api.delete(`/companies/${deleteTarget.value.id}`)
    deleteTarget.value = null
    await refresh()
  } catch (e) {
    error.value = message(e)
  } finally {
    busy.value = false
  }
}

onMounted(load)
</script>
