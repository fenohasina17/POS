import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest'

const shades = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950]
const societe = {
  version: 'v1',
  name: 'Burger du Port',
  palette: Object.fromEntries(shades.map((s) => [s, '20 120 60'])),
  logo: 'data:image/png;base64,LOGO',
  ticket_logo: 'data:image/png;base64,TICKET',
}
const cssVar = (name) => document.documentElement.style.getPropertyValue(name)
const respond = (branding) => vi.fn().mockResolvedValue({ ok: true, json: async () => ({ branding }) })

// Module rechargé à chaque test = nouvelle ouverture de la caisse
const open = async () => {
  vi.resetModules()
  return import('../branding')
}

describe('branding', () => {
  beforeEach(() => {
    localStorage.clear()
    document.documentElement.removeAttribute('style')
    document.head.innerHTML = '<link rel="icon" href="/favicon.ico"><title>POS</title>'
  })
  afterEach(() => vi.unstubAllGlobals())

  it("garde l'identité d'origine sans société", async () => {
    vi.stubGlobal('fetch', respond(null))
    const { brand, restoreBranding, refreshBranding, DEFAULT_BRAND } = await open()
    restoreBranding()
    await refreshBranding()
    expect(brand.value).toEqual(DEFAULT_BRAND)
    expect(cssVar('--color-primary-600')).toBe('')
    expect(document.title).toBe('POS')
  })

  it('applique nom, logo et couleurs reçus', async () => {
    vi.stubGlobal('fetch', respond(societe))
    const { brand, refreshBranding } = await open()
    await refreshBranding()
    expect(brand.value).toMatchObject({ isCustom: true, ticketTitle: 'Burger du Port', ticketLogo: societe.ticket_logo })
    expect(cssVar('--color-primary-600')).toBe('20 120 60')
    expect(document.title).toBe('Burger du Port – POS')
    expect(document.querySelector('link[rel="icon"]').getAttribute('href')).toBe(societe.logo)
  })

  it("garde l'identité hors connexion", async () => {
    vi.stubGlobal('fetch', respond(societe))
    await (await open()).refreshBranding()

    vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new TypeError('Failed to fetch')))
    document.documentElement.removeAttribute('style')
    const { brand, restoreBranding, refreshBranding } = await open()
    restoreBranding()
    await refreshBranding()
    expect(brand.value.name).toBe('Burger du Port')
    expect(cssVar('--color-primary-600')).toBe('20 120 60')
  })

  it("revient à l'identité d'origine quand la société est retirée", async () => {
    vi.stubGlobal('fetch', respond(societe))
    const { brand, refreshBranding } = await open()
    await refreshBranding()
    vi.stubGlobal('fetch', respond(null))
    await refreshBranding()
    expect(brand.value.isCustom).toBe(false)
    expect(cssVar('--color-primary-600')).toBe('')
    expect(cssVar('--brand-accent')).toBe('')
    expect(localStorage.getItem('pos_branding')).toBeNull()
  })

  it('ignore une couleur au format inattendu', async () => {
    vi.stubGlobal('fetch', respond({ ...societe, palette: { ...societe.palette, 600: 'red;}' } }))
    const { refreshBranding } = await open()
    await refreshBranding()
    expect(cssVar('--color-primary-600')).toBe('')
  })
})
