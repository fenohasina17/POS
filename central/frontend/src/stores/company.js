import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import api from '@/utils/api'

const KEY = 'central_company'

/**
 * Société affichée par le dashboard : '' = toutes celles autorisées,
 * 'none' = ventes sans société, sinon son identifiant. Le Central vérifie les
 * droits ; ici on ne fait que transmettre le choix.
 */
export const useCompanyStore = defineStore('company', () => {
  const options    = ref([])
  const restricted = ref(false)
  const ready      = ref(false)
  const selected   = ref(localStorage.getItem(KEY) ?? '')

  // Lecteur limité à une seule société : rien à choisir.
  const canChoose = computed(() => options.value.length > (restricted.value ? 1 : 0))

  // Canaux temps réel ouverts à cet utilisateur pour ce choix
  const channels = computed(() => {
    if (selected.value && selected.value !== 'none') return [`company.${selected.value}`]
    return restricted.value ? options.value.map(c => `company.${c.id}`) : ['central-dashboard']
  })

  // Tous les écrans et exports passent par ici : aucun ne peut oublier le filtre.
  api.interceptors.request.use(cfg => {
    if (selected.value && cfg.method === 'get' && cfg.url !== '/company-options') {
      cfg.params = { ...cfg.params, company_id: selected.value }
    }
    return cfg
  })

  function select(value) {
    selected.value = value
    value ? localStorage.setItem(KEY, value) : localStorage.removeItem(KEY)
  }

  async function load() {
    try {
      const { data } = await api.get('/company-options')
      options.value    = data.companies
      restricted.value = data.restricted
      // Choix gardé d'une autre session, ou société retirée depuis
      const known = data.companies.some(c => String(c.id) === selected.value)
      if (selected.value && !known && (data.restricted || !data.companies.length || selected.value !== 'none')) select('')
    } finally {
      ready.value = true
    }
  }

  return { options, restricted, ready, selected, canChoose, channels, select, load }
})
