<template>
  <div class="flex min-h-screen bg-slate-100 text-slate-900">
    <!-- Overlay mobile -->
    <div
      class="fixed inset-0 z-30 bg-slate-900/40 transition-opacity duration-200 lg:hidden"
      :class="sidebarOpen ? 'opacity-100 pointer-events-auto' : 'opacity-0 pointer-events-none'"
      @click="closeSidebar"
    ></div>

    <!-- Sidebar -->
    <aside
      :class="[
        'fixed inset-y-0 left-0 z-40 border-r border-slate-200 bg-white shadow-sm transition-all duration-200 ease-in-out',
        sidebarOpen ? 'translate-x-0' : '-translate-x-full',
        'lg:translate-x-0',
        sidebarCollapsed ? 'lg:w-16' : 'lg:w-56',
      ]"
    >
      <div class="flex h-full flex-col">
        <div
          class="flex items-center gap-2 px-4 pt-4 shrink-0"
          :class="isSidebarCollapsed ? 'lg:px-2 lg:justify-center' : ''"
        >
          <img
            :src="brand.logo"
            :alt="`Logo ${brand.name}`"
            class="h-9 w-auto rounded-lg"
            :class="[
              brand.isCustom ? 'max-w-[5rem] object-contain' : 'object-cover',
              isSidebarCollapsed ? (brand.isCustom ? 'lg:h-8 lg:max-w-full' : 'lg:h-8') : '',
            ]"
          />
          <div v-if="!isSidebarCollapsed" class="hidden lg:block">
            <p class="text-sm font-semibold text-slate-900" :class="brand.isCustom ? 'leading-tight' : ''">{{ brand.appName }}</p>
            <p class="text-[10px] text-slate-400">Dashboard restaurants</p>
          </div>
        </div>

        <nav :class="['mt-12 h-12', isSidebarCollapsed ? 'px-1' : 'px-3']">
          <div v-for="section in navigationSections" :key="section.title" class="mb-6">
            <!-- En-tête de section cliquable (seulement si non réduite) -->
            <div
              v-if="!isSidebarCollapsed"
              class="mb-2 flex cursor-pointer items-center justify-between px-2"
              @click="toggleSection(section.title)"
            >
              <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">
                {{ section.title }}
              </p>
              <FontAwesomeIcon
                :icon="faChevronDown"
                class="text-[10px] text-slate-400 transition-transform"
                :class="{ 'rotate-180': isSectionExpanded(section.title) }"
              />
            </div>
            <!-- Version réduite : afficher uniquement le titre (non cliquable) -->
            <p
              v-else
              class="mb-2 px-2 text-[10px] font-semibold uppercase tracking-wide text-slate-400 lg:hidden"
            >
              {{ section.title }}
            </p>

            <!-- Contenu de la section (pliable) -->
            <ul v-if="isSectionExpanded(section.title)" class="space-y-1">
              <li v-for="item in section.items" :key="item.label" class="space-y-1">
                <button
                  type="button"
                  :class="[
                    'flex w-full items-center gap-2 rounded-lg px-2 py-1.5 text-sm font-medium transition',
                    isActive(item)
                      ? 'bg-primary-50 text-primary-600'
                      : 'text-slate-600 hover:bg-slate-100',
                    isSidebarCollapsed ? 'lg:justify-center lg:gap-0 lg:px-0 lg:py-2' : '',
                  ]"
                  @click="handleNavigation(item)"
                >
                  <span
                    class="flex h-8 w-8 items-center justify-center rounded-lg"
                    :class="
                      isActive(item)
                        ? 'bg-white text-primary-600 shadow-sm'
                        : 'bg-slate-100 text-slate-500'
                    "
                  >
                    <FontAwesomeIcon :icon="item.icon" class="text-sm" />
                  </span>
                  <span
                    :class="['flex-1 text-left text-xs', isSidebarCollapsed ? 'lg:hidden' : '']"
                    >{{ item.label }}</span
                  >
                  <FontAwesomeIcon
                    v-if="item.children && !isSidebarCollapsed"
                    :icon="faChevronDown"
                    :class="[
                      'text-[10px] text-slate-400 transition-transform',
                      isMenuExpanded(item) ? 'rotate-180 text-primary-500' : '',
                    ]"
                  />
                </button>

                <transition name="fade">
                  <ul
                    v-if="item.children && isMenuExpanded(item) && !isSidebarCollapsed"
                    class="space-y-1 pl-10"
                  >
                    <li v-for="child in item.children" :key="child.label">
                      <button
                        type="button"
                        :class="[
                          'flex w-full items-center gap-2 rounded-lg px-2 py-1.5 text-xs transition',
                          isActive(child)
                            ? 'bg-primary-50 text-primary-600'
                            : 'text-slate-600 hover:bg-slate-100',
                        ]"
                        @click="handleNavigation(child)"
                      >
                        <span
                          class="flex h-7 w-7 items-center justify-center rounded-md"
                          :class="
                            isActive(child)
                              ? 'bg-white text-primary-600 shadow-sm'
                              : 'bg-slate-100 text-slate-500'
                          "
                        >
                          <FontAwesomeIcon :icon="child.icon" class="text-xs" />
                        </span>
                        <span class="flex-1 text-left">{{ child.label }}</span>
                      </button>
                    </li>
                  </ul>
                </transition>
              </li>
            </ul>
          </div>
        </nav>
      </div>
    </aside>

    <!-- Main content area -->
    <div :class="['flex min-h-screen flex-1 flex-col', contentPaddingClass]">
      <header
        :class="[
          'fixed top-0 right-0 left-0 z-40 border-b border-slate-200 bg-white/95 backdrop-blur',
          headerOffsetClass,
        ]"
      >
        <div class="flex w-full flex-wrap items-center gap-3 px-3 py-1 sm:px-4 lg:px-6">
          <!-- LEFT: Bouton toggle + loading indicator -->
          <div class="flex items-center gap-2">
            <button
              @click="toggleSidebar"
              class="relative flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 text-slate-500 transition hover:border-primary-200 hover:text-primary-600"
              aria-label="Menu principal"
            >
              <FontAwesomeIcon :icon="faBars" class="text-sm" />
            </button>

            <transition name="fade">
              <div
                v-if="globalLoading"
                class="flex items-center gap-1.5 rounded-full bg-primary-50/50 px-2 py-1"
              >
                <div class="h-1.5 w-1.5 animate-bounce rounded-full bg-primary-500"></div>
                <div
                  class="h-1.5 w-1.5 animate-bounce rounded-full bg-primary-500 [animation-delay:-0.15s]"
                ></div>
                <div
                  class="h-1.5 w-1.5 animate-bounce rounded-full bg-primary-500 [animation-delay:-0.3s]"
                ></div>
              </div>
            </transition>
          </div>

          <!-- RIGHT: Notifications + User menu -->
          <div class="flex flex-1 items-center justify-end gap-2">
            <!-- Badge Site Actif -->
            <div v-if="activePos" class="hidden sm:flex items-center gap-2 px-3 py-1 bg-primary-50 border border-primary-100 rounded-full mr-2">
              <span class="flex h-2 w-2 rounded-full bg-primary-500 animate-pulse"></span>
              <span class="text-[10px] font-black text-primary-700 uppercase tracking-tight">{{ activePos.name }}</span>
            </div>

            <div ref="notifRef" class="relative">
              <button
                type="button"
                class="relative flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 text-slate-500 transition hover:border-primary-200 hover:text-primary-600"
                aria-label="Notifications"
                aria-haspopup="true"
                :aria-expanded="notifOpen"
                @click="toggleNotifications"
              >
                <FontAwesomeIcon :icon="faBell" class="text-sm" />
                <span
                  v-if="unreadCount > 0"
                  class="absolute right-1.5 top-1.5 h-1.5 w-1.5 rounded-full bg-orange-400"
                ></span>
              </button>

              <div
                v-if="notifOpen"
                class="absolute right-0 top-full mt-2 w-72 rounded-lg border border-slate-200 bg-white py-1 shadow-lg z-50"
              >
                <div class="border-b border-slate-100 px-4 py-2">
                  <p class="text-xs font-semibold text-slate-800">Catalogue produits</p>
                </div>
                <div v-if="!notifications.length" class="px-4 py-6 text-center text-xs text-slate-400">
                  Aucune mise à jour du catalogue pour l'instant
                </div>
                <div v-else class="max-h-72 overflow-y-auto">
                  <div
                    v-for="n in notifications"
                    :key="n.id"
                    class="border-b border-slate-50 px-4 py-2.5 last:border-0"
                  >
                    <p class="text-xs text-slate-700">
                      <span v-if="n.created > 0">{{ n.created }} nouveau{{ n.created > 1 ? 'x' : '' }} produit{{ n.created > 1 ? 's' : '' }}</span>
                      <span v-if="n.created > 0 && n.updated > 0"> · </span>
                      <span v-if="n.updated > 0">{{ n.updated }} modifié{{ n.updated > 1 ? 's' : '' }}</span>
                      <span v-if="n.removed > 0 && (n.created > 0 || n.updated > 0)"> · </span>
                      <span v-if="n.removed > 0">{{ n.removed }} retiré{{ n.removed > 1 ? 's' : '' }} de la vente</span>
                    </p>
                    <p class="mt-0.5 text-[10px] text-slate-400">{{ formatNotifTime(n.at) }}</p>
                  </div>
                </div>
              </div>
            </div>
            <div ref="userMenuRef" class="relative flex items-center">
              <button
                type="button"
                class="inline-flex items-center gap-2 rounded-full border border-slate-200 bg-white px-2 py-1 text-left text-sm font-medium text-slate-600 shadow-sm transition hover:border-primary-200 hover:text-primary-600"
                @click="toggleUserMenu"
                aria-haspopup="true"
                :aria-expanded="userMenuOpen"
              >
                <img
                  src="../assets/avatar.png"
                  alt="User avatar"
                  class="h-7 w-7 rounded-full object-cover"
                />
                <span class="hidden text-xs font-semibold text-slate-700 sm:inline">{{
                  userDisplayName
                }}</span>
                <FontAwesomeIcon
                  :icon="faChevronDown"
                  class="hidden text-[10px] text-slate-400 sm:inline"
                />
              </button>

              <div
                v-if="userMenuOpen"
                class="absolute right-0 top-full mt-2 w-48 rounded-lg border border-slate-200 bg-white py-1 shadow-lg z-50"
              >
                <div class="border-b border-slate-100 px-4 py-2">
                  <p class="text-xs font-medium text-slate-800">{{ userDisplayName }}</p>
                  <p class="text-[10px] text-slate-500">{{ userEmail }}</p>
                </div>
                <button
                  @click="logout"
                  class="w-full px-4 py-2 text-left text-xs text-slate-600 hover:bg-slate-50 hover:text-primary-600"
                >
                  Déconnexion
                </button>
              </div>
            </div>
          </div>
        </div>
      </header>

      <main class="flex-1 pb-6 pt-[3.5rem] sm:px-4 lg:px-5 lg:pt-[4rem]">
        <router-view v-slot="{ Component }">
          <transition name="page-fade" mode="out-in">
            <div
              v-if="globalLoading"
              class="flex h-[60vh] flex-col items-center justify-center space-y-6"
            >
              <div class="relative flex h-20 w-20 items-center justify-center">
                <div
                  class="absolute inset-0 animate-spin rounded-full border-4 border-slate-100 border-t-primary-600"
                ></div>
                <img
                  :src="brand.logo"
                  alt="Loading"
                  class="h-10 w-10 rounded-full shadow-sm"
                  :class="brand.isCustom ? 'bg-white object-contain p-1' : ''"
                />
              </div>
              <div class="flex flex-col items-center gap-2">
                <p class="animate-pulse text-base font-semibold text-slate-700">
                  Préparation de votre session...
                </p>
                <p class="text-xs text-slate-400">Chargement des données en cours</p>
              </div>
            </div>
            <component v-else :is="Component" />
          </transition>
        </router-view>
      </main>
    </div>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter, RouterView } from 'vue-router'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { library } from '@fortawesome/fontawesome-svg-core'
import { brand } from '@/services/branding'
import {
  faArrowRotateLeft,
  faPrint,
  faBars,
  faBell,
  faBoxesStacked,
  faCashRegister,
  faClipboardList,
  faChevronDown,
  faGaugeHigh,
  faMoon,
  faReceipt,
  faStore,
  faTableCellsLarge,
  faUsersGear,
  faKey,
  faUserGroup,
  faChartLine,
  faLayerGroup,
  faListCheck,
  faHistory,
  faChartPie,
  } from '@fortawesome/free-solid-svg-icons'
  import { useAuth } from '@/composables/useAuth'
  import { useCategories } from '@/composables/useCategories'
  import { useCatalogNotifications } from '@/composables/useCatalogNotifications'
  import { storage } from '@/utils/storage'

  // Ajout des icônes à la bibliothèque FontAwesome
  library.add(
  faArrowRotateLeft,
  faBars,
  faBell,
  faBoxesStacked,
  faCashRegister,
  faClipboardList,
  faChevronDown,
  faGaugeHigh,
  faMoon,
  faReceipt,
  faStore,
  faTableCellsLarge,
  faUsersGear,
  faKey,
  faUserGroup,
  faChartLine,
  faLayerGroup,
  faListCheck,
  faHistory,
  faChartPie
  )

defineOptions({ name: 'DashboardLayout' })

const router = useRouter()
const route = useRoute()

// États UI
const sidebarOpen = ref(false)
const sidebarCollapsed = ref(false)
const searchQuery = ref('')
const userMenuOpen = ref(false)
const userMenuRef = ref(null)
const notifOpen = ref(false)
const notifRef = ref(null)
const { notifications, unreadCount, subscribe: subscribeCatalogNotifications, unsubscribe: unsubscribeCatalogNotifications, markAllRead: markCatalogNotificationsRead } = useCatalogNotifications()
const expandedMenus = ref(new Set())
const globalLoading = ref(true)
const isDesktop = ref(false)

// État pour les sections pliables (par défaut toutes ouvertes)
const expandedSections = ref({})

// Auth et données
const { user, isAdmin, hasRole, loadUserData, activePos } = useAuth()
const { loadCategories } = useCategories()

// Computed
const canViewStats = computed(() => isAdmin.value || hasRole('gérant'))
const isSidebarCollapsed = computed(() => sidebarCollapsed.value && isDesktop.value)

const headerOffsetClass = computed(() => {
  if (!isDesktop.value) return ''
  return sidebarCollapsed.value ? 'lg:left-16' : 'lg:left-56'
})

const contentPaddingClass = computed(() => {
  if (!isDesktop.value) return ''
  return sidebarCollapsed.value ? 'lg:pl-16' : 'lg:pl-56'
})

const userDisplayName = computed(() => user.value?.name || 'Utilisateur')
const userEmail = computed(() => user.value?.email || 'user@example.com')

// Gestion des sections pliables
const toggleSection = (sectionTitle) => {
  expandedSections.value[sectionTitle] = !(expandedSections.value[sectionTitle] ?? true)
}

const isSectionExpanded = (sectionTitle) => {
  return expandedSections.value[sectionTitle] ?? true // par défaut ouvert
}

// Initialisation de la sidebar selon la taille de l'écran
const setInitialSidebarState = () => {
  if (typeof window === 'undefined') return
  isDesktop.value = window.innerWidth >= 1024
  sidebarOpen.value = isDesktop.value
  sidebarCollapsed.value = false
}

const toggleSidebar = () => {
  if (!isDesktop.value) {
    sidebarOpen.value = !sidebarOpen.value
    return
  }
  sidebarCollapsed.value = !sidebarCollapsed.value
}

const closeSidebar = () => {
  if (isDesktop.value) return
  sidebarOpen.value = false
}

const closeUserMenu = () => {
  userMenuOpen.value = false
}

const toggleUserMenu = () => {
  userMenuOpen.value = !userMenuOpen.value
}

const toggleNotifications = () => {
  notifOpen.value = !notifOpen.value
  if (notifOpen.value) markCatalogNotificationsRead()
}

const formatNotifTime = (date) => {
  const diffMin = Math.round((Date.now() - date.getTime()) / 60000)
  if (diffMin < 1) return "à l'instant"
  if (diffMin < 60) return `il y a ${diffMin} min`
  const diffH = Math.round(diffMin / 60)
  if (diffH < 24) return `il y a ${diffH} h`
  return date.toLocaleDateString('fr-FR')
}

// Gestion des sous-menus
const toggleMenu = (item) => {
  if (!item?.name) return
  const updated = new Set(expandedMenus.value)
  if (updated.has(item.name)) {
    updated.delete(item.name)
  } else {
    updated.add(item.name)
  }
  expandedMenus.value = updated
}

const isMenuExpanded = (item) => {
  if (!item?.name) return false
  return expandedMenus.value.has(item.name)
}

// Navigation
const navigateTo = (name) => {
  closeSidebar()
  closeUserMenu()
  router.push({ name })
}

const handleNavigation = (item) => {
  if (item?.children?.length) {
    toggleMenu(item)
    return
  }
  closeSidebar()
  closeUserMenu()
  if (item?.name) {
    router.push({ name: item.name })
  }
}

// Vérification de l'item actif dans le menu
const isActive = (item) => {
  const currentName = route.name ? route.name.toString() : ''
  if (item.children?.length) {
    return item.children.some((child) => isActive(child))
  }
  if (item.matchPrefix) {
    return currentName.startsWith(item.matchPrefix)
  }
  if (Array.isArray(item.names)) {
    return item.names.includes(currentName)
  }
  if (item.name) {
    return currentName === item.name
  }
  return false
}

// Déplier automatiquement le menu correspondant à la route courante
const expandMenuForRoute = () => {
  const currentName = route.name ? route.name.toString() : ''
  const updated = new Set(expandedMenus.value)

  navigationSections.value.forEach((section) => {
    section.items.forEach((item) => {
      if (!item.children?.length || !item.name) return
      const matches = item.children.some((child) => {
        if (child.matchPrefix) return currentName.startsWith(child.matchPrefix)
        if (Array.isArray(child.names)) return child.names.includes(currentName)
        return child.name === currentName
      })
      if (matches) updated.add(item.name)
    })
  })

  expandedMenus.value = updated
}

// Filtrage des éléments de menu selon les droits
const filterAdminItems = (items) => {
  return items
    .filter((item) => {
      if (item.adminOnly && !isAdmin.value) return false

      const isCaissier = hasRole('caissier')
      const isGerant = hasRole('gérant')
      const isAdminUser = isAdmin.value

      // Item réservé uniquement aux caissiers
      if (item.caissierOnly) {
        return isCaissier || isAdminUser
      }

      // Item accessible par Gérant + Admin
      if (item.gerantOrAdmin) {
        return isGerant || isAdminUser
      }

      // Item accessible par Gérant + Caissier
      if (item.gerantOrCaissier) {
        return isGerant || isCaissier || isAdminUser
      }

      // Par défaut : tout le monde peut voir
      return true
    })
    .map((item) => {
      if (item.children) {
        return {
          ...item,
          children: item.children.filter((child) => {
            if (child.adminOnly && !isAdmin.value) return false

            const isCaissier = hasRole('caissier')
            const isGerant = hasRole('gérant')

            if (child.caissierOnly) {
              return isCaissier || isAdmin.value
            }

            if (child.gerantOrAdmin) {
              return isGerant || isAdmin.value
            }

            if (child.gerantOrCaissier) {
              return isGerant || isCaissier || isAdmin.value
            }

            return true
          })
        }
      }
      return item
    })
}

// Définition des sections de navigation
const navigationSections = computed(() => {
const menuItems = filterAdminItems([
  { label: 'Dashboard', name: 'dashboard-overview', icon: faGaugeHigh },

  { label: 'Vente directe', name: 'dashboard-direct', icon: faCashRegister, caissierOnly: true },

  {
    label: 'Service Salle',
    name: 'service-salle',
    icon: faTableCellsLarge,
    caissierOnly: true,
    children: [
      { label: 'Salle', name: 'dashboard-table', icon: faTableCellsLarge, caissierOnly: true },
      { label: 'Gestion des tables', name: 'dashboard-table-manage', icon: faListCheck, caissierOnly: true },
    ],
  },

  { label: 'Produits', name: 'dashboard-product', icon: faBoxesStacked, gerantOrAdmin: true },
  { label: 'Catégories', name: 'dashboard-categories', icon: faLayerGroup, adminOnly: true },
  { label: 'Ventes', name: 'dashboard-ventes', icon: faChartLine, gerantOrAdminOrCaissier: true },
  {
    label: 'Remise à zéro',
    name: 'dashboard-retour',
    icon: faArrowRotateLeft,
    gerantOrCaissier: true
  },
])

  const toolItems = filterAdminItems([
    { label: 'Point de vente', name: 'dashboard-point-of-sale', icon: faStore, adminOnly: true },
    {
      label: 'Caisse',
      name: 'dashboard-cash-register-sessions',
      icon: faClipboardList,
      adminOnly: true,
    },
    {
      label: 'Sessions',
      name: 'dashboard-sessions-history',
      icon: faHistory,
      adminOnly: true,
    },
    {
      label: 'Monitoring',
      name: 'dashboard-monitoring',
      icon: faChartPie,
      adminOnly: true,
    },
    // Poste (cuisine, bar…) -> imprimante de cette caisse : admin et gérant
    { label: 'Imprimantes', name: 'dashboard-printer-routing', icon: faPrint, gerantOrAdmin: true },
    { label: 'Utilisateurs', name: 'dashboard-users', icon: faUserGroup, adminOnly: true },
    ...(isAdmin.value
      ? [
          {
            label: 'Rôles',
            name: 'dashboard-roles',
            icon: faUsersGear,
            names: ['dashboard-roles', 'dashboard-roles-create', 'dashboard-roles-edit'],
          },
          {
            label: 'Permissions',
            name: 'dashboard-permissions',
            icon: faKey,
            names: ['dashboard-permissions', 'dashboard-permissions-create'],
          },
        ]
      : []),
  ])

  const sections = [
    { title: 'Menu', items: menuItems },
    { title: 'Outils', items: toolItems },
  ]

  return sections.filter((section) => section.items.length > 0)
})

// Déconnexion
const logout = () => {
  closeUserMenu()
  storage.clearAuth()
  storage.clearSession()
  router.push({ name: 'login' })
}

// Gestion des clics en dehors du menu utilisateur / des notifications
const handleDocumentClick = (event) => {
  if (userMenuRef.value && !userMenuRef.value.contains(event.target)) {
    userMenuOpen.value = false
  }
  if (notifRef.value && !notifRef.value.contains(event.target)) {
    notifOpen.value = false
  }
}

// Gestion du redimensionnement de la fenêtre
const handleResize = () => {
  if (typeof window === 'undefined') return
  const width = window.innerWidth
  isDesktop.value = width >= 1024
  if (isDesktop.value) {
    sidebarOpen.value = true
  } else {
    sidebarOpen.value = false
  }
}

// Cycle de vie
onMounted(async () => {
  setInitialSidebarState()

  try {
    await Promise.all([loadUserData(), loadCategories()])
  } catch (error) {
    console.error('Initialisation Dashboard échouée:', error)
  } finally {
    globalLoading.value = false
  }

  document.addEventListener('click', handleDocumentClick)
  if (typeof window !== 'undefined') {
    window.addEventListener('resize', handleResize)
  }
  subscribeCatalogNotifications()

  // Optionnel : sauvegarder l'état des sections pliées dans localStorage
  const savedSections = localStorage.getItem('sidebar_sections')
  if (savedSections) {
    try {
      expandedSections.value = JSON.parse(savedSections)
    } catch (e) {}
  }
})

onBeforeUnmount(() => {
  document.removeEventListener('click', handleDocumentClick)
  if (typeof window !== 'undefined') {
    window.removeEventListener('resize', handleResize)
  }
  unsubscribeCatalogNotifications()
})

watch(
  () => route.name,
  () => {
    expandMenuForRoute()
  },
  { immediate: true },
)

// Sauvegarde automatique de l'état des sections pliées dans localStorage
watch(
  expandedSections,
  (newVal) => {
    localStorage.setItem('sidebar_sections', JSON.stringify(newVal))
  },
  { deep: true },
)
</script>

<style scoped>
aside::-webkit-scrollbar {
  width: 4px;
}
aside::-webkit-scrollbar-thumb {
  border-radius: 9999px;
  background-color: rgba(148, 163, 184, 0.5);
}
.fade-enter-active,
.fade-leave-active {
  transition:
    opacity 0.15s ease,
    transform 0.15s ease;
}
.fade-enter-from,
.fade-leave-to {
  opacity: 0;
  transform: translateY(4px);
}
.page-fade-enter-active,
.page-fade-leave-active {
  transition: opacity 0.4s ease;
}
.page-fade-enter-from,
.page-fade-leave-to {
  opacity: 0;
}
</style>
