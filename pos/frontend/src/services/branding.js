/**
 * Identité de la société affichée par la caisse : nom, logo, couleurs.
 *
 * Réglée au Central, reçue par la synchro de la caisse et lue ici sur
 * /api/branding. La dernière identité connue est gardée dans le navigateur :
 * elle s'applique dès l'ouverture, même si l'API ne répond pas.
 *
 * Sans société (aucun réglage au Central), `DEFAULT_BRAND` s'applique et
 * l'interface garde exactement son aspect d'origine.
 */
import { computed, ref } from 'vue'
import { API_BASE_URL } from '@/utils/api'
import defaultLogo from '@/assets/logoigp.jpg'
import defaultTicketLogo from '@/assets/logo-ticket-nb.png' // noir et blanc, pour l'imprimante thermique

const STORAGE_KEY = 'pos_branding'
const RGB = /^\d{1,3} \d{1,3} \d{1,3}$/

export const DEFAULT_BRAND = Object.freeze({
  isCustom: false,
  name: 'International Gastronomy Pizza',
  appName: 'IGP POS',
  ticketTitle: 'LA GASTRONOMIE PIZZA',
  footerName: 'Gastronomie Pizza',
  logo: defaultLogo,
  ticketLogo: defaultTicketLogo,
})

const custom = ref(null)

export const brand = computed(() =>
  custom.value
    ? {
        isCustom: true,
        name: custom.value.name,
        appName: custom.value.name,
        ticketTitle: custom.value.name,
        footerName: custom.value.name,
        logo: custom.value.logo,
        ticketLogo: custom.value.ticket_logo,
      }
    : DEFAULT_BRAND,
)

/** Pose les nuances sur <html>, ou les retire pour revenir à celles de main.css. */
function applyColors(palette) {
  const style = document.documentElement.style
  for (const shade of [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950]) {
    const value = palette?.[shade]
    if (value && RGB.test(value)) style.setProperty(`--color-primary-${shade}`, value)
    else style.removeProperty(`--color-primary-${shade}`)
  }
  // Accents encore bleus d'origine dans quelques écrans : ils suivent aussi la société.
  const accents = { '--brand-accent': 600, '--brand-accent-soft': 100, '--brand-accent-dark': 800 }
  for (const [name, shade] of Object.entries(accents)) {
    const value = palette?.[shade]
    if (value && RGB.test(value)) style.setProperty(name, value)
    else style.removeProperty(name)
  }
}

function applyBranding(branding) {
  custom.value = branding
  applyColors(branding?.palette)
  document.title = branding ? `${branding.name} – POS` : 'POS'
  document.querySelector('link[rel="icon"]')?.setAttribute('href', branding?.logo ?? '/favicon.ico')
}

/** Identité gardée dans le navigateur, appliquée avant le premier affichage. */
export function restoreBranding() {
  let cached = null
  try {
    cached = JSON.parse(localStorage.getItem(STORAGE_KEY))
  } catch {
    // contenu abîmé : identité d'origine en attendant l'API
  }
  if (cached?.name && cached?.logo) applyBranding(cached)
}

/** Relit l'identité auprès de la caisse. Hors connexion : rien ne change. */
export async function refreshBranding() {
  let branding
  try {
    const response = await fetch(`${API_BASE_URL}/branding`, { headers: { Accept: 'application/json' } })
    if (!response.ok) return
    branding = (await response.json()).branding
  } catch {
    return
  }
  if (branding === undefined || (branding?.version ?? null) === (custom.value?.version ?? null)) return

  applyBranding(branding)
  try {
    if (branding) localStorage.setItem(STORAGE_KEY, JSON.stringify(branding))
    else localStorage.removeItem(STORAGE_KEY)
  } catch (e) {
    console.warn('[IDENTITÉ] Non gardée dans le navigateur :', e)
  }
}
