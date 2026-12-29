<template>
  <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur">
    <!-- 🔒 OVERLAY DE VERROUILLAGE GLOBAL (Incontournable) -->
    <div v-if="isSessionBilleted" class="absolute inset-0 z-[100] flex items-center justify-center bg-slate-900/90 backdrop-blur-xl rounded-3xl">
      <div class="flex flex-col items-center gap-6 p-10 bg-white rounded-[2.5rem] shadow-2xl border-4 border-danger-500 scale-90 sm:scale-105">
        <div class="h-24 w-24 rounded-full bg-danger-500 flex items-center justify-center text-white shadow-2xl animate-bounce">
          <i class="fas fa-lock text-5xl"></i>
        </div>
        <div class="text-center">
          <h2 class="text-3xl font-black text-slate-900 uppercase tracking-tighter">Clôture Requise</h2>
          <p class="text-lg font-bold text-danger-600 mt-2">Votre billetage a été validé.</p>
          <p class="text-sm font-medium text-slate-500 mt-1 italic">Vous devez clôturer cette session avant toute autre action.</p>
        </div>
        <div class="flex flex-col w-full gap-3 mt-2">
          <button @click="router.push({ name: 'dashboard-direct' })" class="w-full px-8 py-4 bg-primary-600 text-white rounded-2xl font-black shadow-xl hover:bg-primary-700 transition-all transform active:scale-95">
            RETOURNER À MA SESSION
          </button>
          <button @click="closeModal" class="w-full px-8 py-3 bg-slate-100 text-slate-500 rounded-2xl font-bold hover:bg-slate-200 transition-all">
            Fermer l'application
          </button>
        </div>
      </div>
    </div>

    <div class="relative mx-4 w-full max-w-4xl rounded-3xl border border-slate-200 bg-white shadow-2xl flex flex-col max-h-[90vh]">

      <!-- Header -->
      <header class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-100 px-6 py-5 flex-shrink-0">
        <div>
          <p class="ui-page-eyebrow">Connexion caisse</p>
          <h1 class="mt-2 text-2xl font-semibold text-slate-900">Choisir une caisse</h1>
          <p class="mt-1 text-sm text-slate-500">Sélectionnez la caisse que vous souhaitez utiliser</p>
        </div>
        <div class="flex gap-2">
          <button
            v-if="debugMode"
            type="button"
            class="inline-flex items-center gap-1 rounded-2xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100"
            @click="refreshAllStatuses"
          >
            <i class="fas fa-sync-alt"></i> Rafraîchir
          </button>
          <button
            type="button"
            class="inline-flex items-center gap-2 rounded-2xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-600 transition hover:border-danger-200 hover:text-danger-600"
            @click="closeModal"
          >
            <i class="fas fa-xmark"></i> Fermer
          </button>
        </div>
      </header>

      <!-- Contenu scrollable du modal -->
      <div class="px-6 py-6 overflow-y-auto flex-grow">

        <!-- Message machine détectée -->
        <div v-if="machineIdentifier" class="mb-6 rounded-2xl border border-primary-100 bg-primary-50 px-4 py-3 text-sm text-primary-600">
          <i class="fas fa-microchip mr-2"></i>
          Machine détectée : <strong>{{ machineIdentifier }}</strong>
          <span v-if="machineRegister"> → Caisse associée : {{ machineRegister.name }}</span>
          <span v-else> → Aucune caisse ne porte ce nom. Vous pouvez en créer une ci-dessous.</span>
        </div>

        <!-- Message admin -->
        <div v-if="isAdmin && !hasActiveSession" class="mb-6 rounded-2xl border border-warning-200 bg-warning-50 px-4 py-3 text-sm text-warning-700">
          <i class="fas fa-shield-alt mr-2"></i>
          Mode Administrateur : Vous pouvez superviser une caisse existante ou en créer une nouvelle.
        </div>

        <!-- Conteneur des caisses -->
        <div class="rounded-2xl border border-slate-200 bg-slate-50 p-6">
          <div class="flex justify-between items-center mb-4">
            <p class="text-sm font-semibold text-slate-700">Caisses disponibles</p>
            <button
              v-if="debugMode"
              type="button"
              class="text-xs text-primary-500 underline"
              @click="refreshAllStatuses"
            >
              🔄 Rafraîchir les statuts
            </button>
          </div>

          <div v-if="loadingRegisters" class="py-8 text-center text-slate-500">
            <div class="flex flex-col items-center gap-3">
              <i class="fas fa-circle-notch animate-spin text-2xl text-primary-500"></i>
              <p class="text-sm font-medium">Chargement des caisses...</p>
            </div>
          </div>

          <div v-else class="space-y-6">
            <!-- Barre de recherche moderne -->
            <div class="relative group">
              <div class="absolute inset-y-0 left-0 flex items-center pl-4 pointer-events-none">
                <i class="fas fa-search text-slate-400 group-focus-within:text-primary-500 transition-colors"></i>
              </div>
              <input
                v-model="searchRegister"
                type="text"
                placeholder="Rechercher une caisse..."
                class="w-full rounded-2xl border border-slate-200 bg-white pl-11 pr-4 py-3.5 text-sm transition-all focus:border-primary-500 focus:ring-4 focus:ring-primary-500/10 focus:outline-none shadow-sm"
              />
            </div>

            <!-- Conteneur Flex en 2 colonnes -->
            <div class="flex flex-wrap gap-5 max-h-[600px] overflow-y-auto p-1 custom-scrollbar">
              <!-- État vide -->
              <div v-if="filteredRegisters.length === 0" class="w-full py-12 flex flex-col items-center justify-center bg-slate-50 rounded-3xl border-2 border-dashed border-slate-200">
                <i class="fas fa-desktop text-3xl text-slate-200 mb-3"></i>
                <p class="text-slate-500 font-medium text-sm">Aucune caisse trouvée.</p>
              </div>

              <!-- Carte de Caisse (Largeur 50% moins le gap) -->
              <button
                v-for="register in filteredRegisters"
                :key="register.id"
                type="button"
                class="group relative flex flex-col p-5 bg-white rounded-[24px] border transition-all duration-300 shadow-sm hover:shadow-md active:scale-[0.98] w-[calc(50%-10px)]"
                :class="[
                  selectedCashRegister === register.id 
                    ? 'border-primary-500 ring-2 ring-primary-500/15 bg-primary-50/30' 
                    : 'border-slate-200 hover:border-primary-200',
                  (isRegisterLocked(register.id) && !isAdmin)
                    ? 'grayscale opacity-60 cursor-not-allowed bg-slate-50'
                    : 'cursor-pointer'
                ]"
                :disabled="isRegisterLocked(register.id) && !isAdmin"
                @click="selectCashRegister(register.id)"
              >
                <!-- Statut & Icône -->
                <div class="flex items-center justify-between w-full mb-3">
                  <div 
                    class="size-10 flex items-center justify-center rounded-xl transition-colors"
                    :class="selectedCashRegister === register.id ? 'bg-primary-600 text-white' : 'bg-slate-100 text-slate-500'"
                  >
                    <i class="fas fa-desktop text-base"></i>
                  </div>
                  
                  <span
                    v-if="statusBadgeText(register.id)"
                    :class="['px-2 py-0.5 rounded-lg text-[9px] font-bold uppercase tracking-wider', statusBadgeClass(register.id)]"
                  >
                    {{ statusBadgeText(register.id) }}
                  </span>
                </div>

                <!-- Textes -->
                <div class="space-y-0.5 mb-3">
                  <h3 class="font-bold text-slate-900 text-sm truncate">
                    {{ register.name }}
                  </h3>
                  <p class="text-[11px] text-slate-400 truncate flex items-center">
                    <i class="fas fa-store mr-1 text-[10px]"></i>
                    {{ register.point_of_sale?.name || 'Standard' }}
                  </p>
                </div>

                <!-- Badge Utilisateur (Style Compact Figma) -->
                <div v-if="register.current_session?.user?.name" class="mt-auto pt-3 border-t border-slate-100 w-full">
                  <div class="flex items-center gap-2">
                    <div class="size-5 rounded-full bg-primary-100 flex items-center justify-center text-[9px] text-primary-600 font-bold border border-primary-200">
                      {{ register.current_session.user.name.charAt(0) }}
                    </div>
                    <p class="text-[10px] font-medium text-slate-600 truncate">
                      {{ register.current_session.user.name }}
                    </p>
                  </div>
                </div>

                <!-- Lock Icon -->
                <div v-if="isRegisterLocked(register.id) && !isAdmin" class="absolute top-2 right-2 text-slate-300">
                  <i class="fas fa-lock text-[10px]"></i>
                </div>

                <!-- Debug -->
                <div v-if="debugMode" class="mt-2 text-[8px] font-mono text-slate-300 uppercase tracking-tighter">
                  ID: {{ register.id }} | L: {{ isRegisterLocked(register.id) }} | Owner: {{ registerOwners[register.id] || '-' }}
                </div>
              </button>
            </div>
          </div>
        </div>

        <p v-if="isSelfConnected" class="mt-4 rounded-2xl border border-success-200 bg-success-50 px-4 py-3 text-sm font-semibold text-success-600">
          ✅ Caisse connectée : {{ activeSession?.cash_register?.name || connectedCashRegisterName }}
        </p>

        <p v-if="isAdminVirtualSession" class="mt-4 rounded-2xl border border-primary-200 bg-primary-50 px-4 py-3 text-sm font-semibold text-primary-600">
          👑 Mode supervision Admin - Session virtuelle active
        </p>
      </div>

      <!-- Footer (Bouton principal et message d'erreur) -->
      <div class="px-6 py-6 flex-shrink-0 border-t border-slate-100">
        <button
          type="button"
          class="ui-btn ui-btn-primary w-full px-6 py-3.5"
          :disabled="connectButtonDisabled"
          @click="onConnectButtonClick"
        >
          <i class="fas fa-link"></i> {{ connectButtonText }}
        </button>

        <div v-if="errorMessage" class="mt-4 rounded-2xl border border-danger-200 bg-danger-50 px-4 py-3 text-sm font-semibold text-danger-600">
          {{ errorMessage }}
        </div>
      </div>
    </div>
  </div>

  <AmountModal
    :is-open="isAmountModalOpen"
    @close="closeAmountModal"
    @send="handleAmountModalSend"
  />

  <!-- Modal résumé session (une seule fois) -->
  <div v-if="isSummaryModalOpen" class="summary-overlay" @click.self="closeSummaryModal">
    <div class="summary-modal">
      <div class="summary-modal-head">
        <div>
          <p class="summary-kicker">RÉSUMÉ DE SESSION</p>
          <h3 class="summary-modal-title">Session caisse</h3>
        </div>
        <button type="button" class="summary-close-button" @click="closeSummaryModal">
          <i class="fas fa-xmark"></i> Fermer
        </button>
      </div>
      <div class="summary-modal-body">
        <div v-if="summaryLoading" class="text-center py-8 text-slate-500">
          <i class="fas fa-spinner fa-spin mr-2"></i> Chargement...
        </div>
        <div v-else-if="summaryError" class="text-center py-8 text-danger-500">
          {{ summaryError }}
        </div>
        <div v-else-if="sessionSummary" class="summary-content">
          <div class="summary-grid">
            <div class="summary-row">
              <span class="summary-label">Caissier</span>
              <span class="summary-value">{{ sessionSummary.user_name || sessionSummary.user?.name || '—' }}</span>
            </div>
            <div class="summary-row">
              <span class="summary-label">Date d'ouverture</span>
              <span class="summary-value">{{ formatDate(sessionSummary.started_at) }}</span>
            </div>
            <div class="summary-row">
              <span class="summary-label">Fond de caisse</span>
              <span class="summary-value">{{ formatCurrency(sessionSummary.starting_amount) }}</span>
            </div>
            <div class="summary-row">
              <span class="summary-label">Ventes totales</span>
              <span class="summary-value">{{ formatCurrency(sessionSummary.total_sales) }}</span>
            </div>
            <div class="summary-row">
              <span class="summary-label">Espèces encaissées</span>
              <span class="summary-value">{{ formatCurrency(sessionSummary.cash_collected) }}</span>
            </div>
            <div class="summary-row">
              <span class="summary-label">Fermeture prévue</span>
              <span class="summary-value">{{ formatDate(sessionSummary.expected_close_date) || 'Non définie' }}</span>
            </div>
          </div>
        </div>
        <div v-else class="text-center py-8 text-slate-500">
          Aucune donnée disponible
        </div>
      </div>
      <div class="summary-modal-foot">
        <button type="button" class="summary-action summary-action-secondary" @click="closeSummaryModal">
          Annuler
        </button>
        <button type="button" class="summary-action summary-action-primary" @click="continueAfterSummary">
          Continuer
        </button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted, computed } from 'vue'
import apiClient from '@/services/apiClient'
import { useRouter } from 'vue-router'
import AmountModal from './AmountModal.vue'
import { useAuth } from '@/composables/useAuth'

const router = useRouter()
const auth = useAuth()
const { isAdmin, user: currentUser, hasRole, loadUserData } = auth
const activePos = auth.activePos

// ========== ÉTATS ==========
const debugMode = ref(window.location.search.includes('debug=true'))
const isAmountModalOpen = ref(false)
const isProcessing = ref(false)
const loadingRegisters = ref(false)
const searchRegister = ref('')

const filteredRegisters = computed(() => {
  const posId = activePos.value?.id
  if (!posId) return []

  let filtered = cashRegisters.value

  // 🔒 CAISSIER DÉJÀ CONNECTÉ : Ne voit que SA caisse
  if (!isAdmin.value && isSelfConnected.value && activeRegisterId.value) {
    return filtered.filter(r => r.id === activeRegisterId.value)
  }

  if (searchRegister.value) {
    const query = searchRegister.value.toLowerCase()
    filtered = filtered.filter(r => r.name.toLowerCase().includes(query))
  }

  return filtered.filter(r => (r.point_of_sale_id || r.point_of_sale?.id) === posId)
})

const cashRegisters = ref([])
const registerStatuses = ref({})
const registerOwners = ref({})
const selectedCashRegister = ref(null)

const getStoredSession = () => {
  try {
    const s = localStorage.getItem('cashRegisterSession') || localStorage.getItem('cash_register_session')
    return s ? JSON.parse(s) : null
  } catch { return null }
}

const activeSession = ref(getStoredSession())
const errorMessage = ref('')
const machineIdentifier = ref('')
const connectedCashRegisterName = ref('')
const isSummaryModalOpen = ref(false)
const summaryLoading = ref(false)
const summaryError = ref('')
const sessionSummary = ref(null)

// ========== COMPUTED ==========
const canAccessCashActions = computed(() => isAdmin.value || hasRole('caissier'))
const currentUserId = computed(() => currentUser?.value?.id ?? null)
const currentUserName = computed(() => currentUser?.value?.name ?? null)

const isAdminVirtualSession = computed(() => {
  const session = activeSession.value
  return session?.is_admin_session === true
})

const machineRegister = computed(() => {
  const registers = Array.isArray(cashRegisters.value) ? cashRegisters.value : []
  return findRegisterForMachine(registers)
})

const isSessionOpen = (session) => {
  if (!session) return false
  const value = session.is_closed
  return value === false || value === null || value === undefined || value === 0 || value === '0'
}

const hasActiveSession = computed(() => isSessionOpen(activeSession.value))
const activeRegisterId = computed(() => hasActiveSession.value ? activeSession.value.cash_register_id : null)
const isSelfConnected = computed(() => hasActiveSession.value && activeSession.value?.user_id === currentUserId.value)

const isSessionBilleted = computed(() => {
  const session = activeSession.value
  if (!session) return false
  const val = session.is_bill_checked
  return val === true || val === 1 || val === '1'
})

const connectButtonText = computed(() => {
  if (isAdmin.value && !hasActiveSession.value) {
    return 'Accéder au tableau de bord (Supervision)'
  }

  const currentSel = String(selectedCashRegister.value)
  const myReg = String(activeRegisterId.value)

  if (isSelfConnected.value && currentSel === myReg) {
    return 'Continuer ma session'
  }

  const status = registerStatuses.value[selectedCashRegister.value]
  if (status === 'connected') return 'Voir le résumé'
  return 'Connecter'
})

const connectButtonDisabled = computed(() => {
  if (isProcessing.value) return true
  if (isSelfConnected.value) return false
  if (isAdmin.value) return false
  if (!selectedCashRegister.value) return true
  return false
})

// ========== FONCTIONS UTILITAIRES ==========

const statusBadgeClass = (registerId) => {
  const text = statusBadgeText(registerId)
  if (text?.includes('Erreur')) return 'bg-danger-100 text-danger-700'
  if (text?.includes('Occupée (vous)')) return 'bg-primary-50 text-primary-700'
  if (text?.includes('Occupée')) return 'bg-warning-100 text-warning-700'
  return 'bg-green-100 text-green-700'
}

const isRegisterLocked = (registerId) => {
  if (!registerId) return true
  if (isAdmin.value) return false
  if (isSelfConnected.value && registerId === activeRegisterId.value) return false

  const status = registerStatuses.value[registerId]
  const owner = registerOwners.value[registerId]

  if (status !== 'connected') return false
  if (!owner) return true

  const userId = currentUserId.value
  const userName = currentUserName.value

  if (typeof owner === 'number') return owner !== userId
  return owner !== userName
}

const statusBadgeText = (registerId) => {
  if (!registerId) return ''

  if (isSelfConnected.value && registerId === activeRegisterId.value) {
    return 'Occupée (vous)'
  }

  const status = registerStatuses.value[registerId]
  if (status === 'connected' || (isRegisterLocked(registerId) && !isAdmin.value)) {
    return 'Occupée'
  }

  if (status === 'error') return 'Erreur'
  return 'Disponible'
}

const formatCurrency = (value) => {
  const number = Number(value)
  if (!Number.isFinite(number)) return '0,00 Ar'
  return new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' }).format(number)
}

const formatDate = (date) => {
  if (!date) return '—'
  const parsed = new Date(date)
  if (isNaN(parsed.getTime())) return '—'
  return parsed.toLocaleString('fr-FR')
}

function normalizeName(name) {
  return (name || '').toString().trim().toLowerCase()
}

function findRegisterForMachine(registers) {
  if (!machineIdentifier.value) return null
  const normalizedMachineName = normalizeName(machineIdentifier.value)
  return registers.find(register => normalizeName(register.name) === normalizedMachineName) || null
}

// ========== API CALLS ==========
const fetchCashRegisters = async () => {
  loadingRegisters.value = true
  errorMessage.value = ''
  try {
    const { data } = await apiClient.get('/cash-registers')
    let registers = []
    if (Array.isArray(data)) registers = data
    else if (data?.data && Array.isArray(data.data)) registers = data.data
    else if (data?.items && Array.isArray(data.items)) registers = data.items
    else if (data?.results && Array.isArray(data.results)) registers = data.results
    else if (data?.cash_registers && Array.isArray(data.cash_registers)) registers = data.cash_registers
    else {
      for (const key in data) {
        if (Array.isArray(data[key])) {
          registers = data[key]
          break
        }
      }
    }

    cashRegisters.value = registers

    const newStatuses = {}
    const newOwners = {}
    registers.forEach(register => {
      const isOccupied = register.is_occupied === true
      const currentSession = register.current_session
      if (isOccupied && currentSession) {
        newStatuses[register.id] = 'connected'
        const ownerId = currentSession.user_id || currentSession.user?.id || null
        const ownerName = currentSession.user?.name || null
        newOwners[register.id] = ownerId || ownerName || 'unknown'
      } else {
        newStatuses[register.id] = 'available'
        newOwners[register.id] = null
      }
    })
    registerStatuses.value = newStatuses
    registerOwners.value = newOwners

    // Auto-select first available
    const firstAvailable = registers.find(r => newStatuses[r.id] === 'available')
    if (firstAvailable) {
        selectedCashRegister.value = firstAvailable.id
    }

  } catch (error) {
    console.error('Erreur chargement caisses:', error)
    errorMessage.value = error.response?.data?.message || 'Impossible de charger les caisses'
    cashRegisters.value = []
  } finally {
    loadingRegisters.value = false
  }
}
const fetchMyActiveSession = async () => {
  try {
    const { data } = await apiClient.get('/my-active-session')

    if (data?.has_active_session === false || !data?.data) {
      activeSession.value = null
      const existingSession = localStorage.getItem('cashRegisterSession')
      if (existingSession) {
        try {
          const parsed = JSON.parse(existingSession)
          if (parsed.is_admin_session !== true) {
            localStorage.removeItem('cashRegisterSession')
            localStorage.removeItem('cash_register_session')
          }
        } catch {
          localStorage.removeItem('cashRegisterSession')
          localStorage.removeItem('cash_register_session')
        }
      }
      return
    }

    const session = data?.data
    if (session && isSessionOpen(session)) {
      activeSession.value = session
      selectedCashRegister.value = session.cash_register_id
      connectedCashRegisterName.value = session.cash_register?.name || ''
      localStorage.setItem('cashRegisterSession', JSON.stringify(session))
      localStorage.setItem('cash_register_session', JSON.stringify(session))
      registerStatuses.value = { ...registerStatuses.value, [session.cash_register_id]: 'connected' }
      registerOwners.value = { ...registerOwners.value, [session.cash_register_id]: currentUserId.value || session.user_id }
    } else {
      activeSession.value = null
    }
  } catch (error) {
    if (error.response?.status !== 404) {
      console.error('Erreur récupération session active:', error)
    }
    activeSession.value = null
  }
}

const getCurrentSessionForRegister = async (registerId) => {
  try {
    const { data } = await apiClient.get(`/cash-registers/${registerId}/current-session`)
    return data?.data || null
  } catch (error) {
    console.error('Erreur récupération session:', error)
    return null
  }
}

const fetchSessionSummary = async (sessionId) => {
  try {
    const { data } = await apiClient.get(`/cash-register-sessions/${sessionId}/summary`)
    return data?.data || data || null
  } catch (error) {
    if (error.response?.status === 409) {
      return error.response?.data?.data || error.response?.data || null
    }
    throw error
  }
}

// ========== GESTION DES SESSIONS ADMIN ==========
const createAdminSupervisionSession = (registerId, occupantSession, selectedRegister) => {
  const occupantId = occupantSession.user_id || occupantSession.user?.id
  const occupantName = occupantSession.user?.name || occupantSession.user_name
  const realSessionId = occupantSession.id

  console.log('👤 Session supervision - Détails:', {
    real_session_id: realSessionId,
    occupant_user_id: occupantId,
    occupant_name: occupantName
  })

  const adminSession = {
    id: realSessionId,
    cash_register_id: registerId,
    admin_user_id: currentUserId.value,
    original_user_id: occupantId,
    original_session_id: realSessionId,
    user_name: currentUserName.value,
    occupant_name: occupantName,
    is_closed: false,
    is_admin_session: true,
    is_supervision_mode: true,
    started_at: new Date().toISOString(),
    cash_register: selectedRegister
  }

  localStorage.setItem('cashRegisterSession', JSON.stringify(adminSession))
  localStorage.setItem('cash_register_session', JSON.stringify(adminSession))

  console.log('✅ Session supervision créée:', {
    cash_register_session_id: adminSession.id,
    admin_id: adminSession.admin_user_id,
    occupant_id: adminSession.original_user_id
  })

  return adminSession
}

const createAdminNormalSession = (registerId, selectedRegister) => {
  const adminSession = {
    id: currentUserId.value,
    cash_register_id: registerId,
    user_id: currentUserId.value,
    user_name: currentUserName.value,
    is_closed: false,
    is_admin_session: true,
    is_supervision_mode: false,
    started_at: new Date().toISOString(),
    cash_register: selectedRegister
  }

  localStorage.setItem('cashRegisterSession', JSON.stringify(adminSession))
  localStorage.setItem('cash_register_session', JSON.stringify(adminSession))

  console.log('✅ Session normale admin créée:', adminSession)
  return adminSession
}

// ========== GESTION DES SESSIONS CAISSIER ==========
const sendFondDeCaisse = async ({ amount, ticketNumber, note }) => {
  if (!selectedCashRegister.value) {
    alert('Sélectionnez une caisse')
    return
  }

  isProcessing.value = true
  try {
    const user = currentUser?.value || JSON.parse(localStorage.getItem('user') || '{}')
    if (!user?.id) throw new Error('Utilisateur non authentifié')

    const payload = {
      cash_register_id: selectedCashRegister.value,
      user_id: user.id,
      starting_amount: amount,
      note: note,
      expected_cash_amount: 0,
      start_ticket_number: ticketNumber ?? null
    }

    const { data } = await apiClient.post('/cash-register-sessions', payload)

    const createdSession = data?.data || data || null
    if (createdSession) {
      localStorage.setItem('cashRegisterSession', JSON.stringify(createdSession))
      localStorage.setItem('cash_register_session', JSON.stringify(createdSession))
      if (ticketNumber) localStorage.setItem('currentTicketNumber', ticketNumber.toString())
      await fetchMyActiveSession()
      await fetchCashRegisters()
      router.push({ name: 'dashboard-direct' })
    }
  } catch (error) {
    console.error('Erreur connexion caisse:', error)
    alert(error.response?.data?.message || error.message || 'Erreur de connexion à la caisse')
  } finally {
    isProcessing.value = false
    closeAmountModal()
  }
}

// ========== ACTIONS UI ==========
const selectCashRegister = (registerId) => {
  if (loadingRegisters.value || isProcessing.value) return
  if (isRegisterLocked(registerId) && !isAdmin.value) return
  selectedCashRegister.value = registerId
}

const goToMachineManagement = () => {
  router.push({ name: 'dashboard-cash-register-sessions' })
}

const refreshAllStatuses = async () => {
  await fetchCashRegisters()
  if (debugMode.value) console.log('Statuts rafraîchis', registerStatuses.value)
}

const closeModal = () => router.push({ name: 'dashboard-overview' })
const closeAmountModal = () => { isAmountModalOpen.value = false }
const openAmountModal = () => { if (!isProcessing.value) isAmountModalOpen.value = true }
const handleAmountModalSend = (payload) => { if (!isProcessing.value) sendFondDeCaisse(payload) }

const openSummaryModalForSession = async (sessionId) => {
  summaryError.value = ''
  sessionSummary.value = null
  isSummaryModalOpen.value = true
  summaryLoading.value = true

  try {
    const summary = await fetchSessionSummary(sessionId)
    if (!summary) throw new Error("Aucune donnée disponible pour cette session.")
    sessionSummary.value = summary
  } catch (error) {
    summaryError.value = error.message || 'Impossible de récupérer le résumé.'
    console.error('Erreur modal résumé:', error)
  } finally {
    summaryLoading.value = false
  }
}

const continueAfterSummary = () => {
  if (activeSession.value?.id) {
    localStorage.setItem('cashRegisterSession', JSON.stringify(activeSession.value))
    localStorage.setItem('cash_register_session', JSON.stringify(activeSession.value))
  }
  closeSummaryModal()
  router.push({ name: 'dashboard-direct' })
}

const closeSummaryModal = () => {
  isSummaryModalOpen.value = false
}

const resolveMachineIdentifier = () => {
  try {
    const storedIdentifiers = [
      localStorage.getItem('cashRegisterMachineName'),
      localStorage.getItem('cashPrinterName'),
      localStorage.getItem('cash_printer_name'),
      localStorage.getItem('machineIdentifier')
    ]
    const envIdentifier = import.meta.env?.VITE_CASH_PRINTER_NAME
    const resolved = [...storedIdentifiers, envIdentifier]
      .map(v => typeof v === 'string' ? v.trim() : '')
      .find(v => v)

    machineIdentifier.value = resolved || ''
  } catch (error) {
    console.error('Erreur récupération identifiant machine:', error)
    machineIdentifier.value = ''
  }
}

const initializeSessions = async () => {
  const registers = Array.isArray(cashRegisters.value) ? cashRegisters.value : []

  if (isAdmin.value) {
    if (machineRegister.value) {
      selectedCashRegister.value = machineRegister.value.id
    } else if (registers.length > 0) {
      selectedCashRegister.value = registers[0].id
    } else {
      selectedCashRegister.value = null
    }
    return
  }

  if (hasActiveSession.value && activeRegisterId.value) {
    selectedCashRegister.value = activeRegisterId.value
    return
  }

  if (!selectedCashRegister.value) {
    if (machineRegister.value && !isRegisterLocked(machineRegister.value.id)) {
      selectedCashRegister.value = machineRegister.value.id
      return
    }

    const unlockedRegister = registers.find(r => !isRegisterLocked(r.id))
    if (unlockedRegister) {
      selectedCashRegister.value = unlockedRegister.id
    } else if (registers.length > 0) {
      selectedCashRegister.value = registers[0].id
    } else {
      selectedCashRegister.value = null
    }
  }
}

// ========== ACTION PRINCIPALE ==========
const onConnectButtonClick = async () => {
  if (isProcessing.value) return

  if (isAdmin.value) {
    if (!selectedCashRegister.value) {
      alert('Veuillez sélectionner une caisse')
      return
    }

    const registerId = selectedCashRegister.value
    const selectedRegister = cashRegisters.value.find(r => r.id === registerId)
    const isOccupied = selectedRegister?.is_occupied === true

    if (isOccupied) {
      const occupantSession = await getCurrentSessionForRegister(registerId)
      if (occupantSession) {
        createAdminSupervisionSession(registerId, occupantSession, selectedRegister)
      } else {
        console.warn('⚠️ Impossible de récupérer la session, création normale')
        createAdminNormalSession(registerId, selectedRegister)
      }
    } else {
      createAdminNormalSession(registerId, selectedRegister)
    }

    router.push({ name: 'dashboard-direct' })
    return
  }

  if (!selectedCashRegister.value) {
    alert('Sélectionnez une caisse')
    return
  }

  const registerId = selectedCashRegister.value
  const status = registerStatuses.value[registerId]
  const isSelf = isSelfConnected.value && registerId === activeRegisterId.value

  if (isSelf) {
    router.push({ name: 'dashboard-direct' })
    return
  }

  if (status === 'connected') {
    try {
      const { data } = await apiClient.get(`/cash-registers/${registerId}/current-session`)
      const session = data?.data

      if (session && session.id) {
        await openSummaryModalForSession(session.id)
      } else {
        alert('Impossible de récupérer la session active.')
      }
    } catch (error) {
      console.error('Erreur accès session:', error)
      alert('Impossible d\'accéder à la session de cette caisse.')
    }
  } else {
    openAmountModal()
  }
}

// ========== INIT ==========
onMounted(async () => {
  try {
    await loadUserData()
  } catch (error) {
    console.error('Erreur chargement utilisateur:', error)
  }

  resolveMachineIdentifier()
  await fetchCashRegisters()
  await fetchMyActiveSession()
  await initializeSessions()
})
</script>

<style scoped>
/* ========== STYLES POUR LA CARTE SELECTIONNÉE ========== */
.cash-register-card {
  transition: all 0.2s ease-in-out;
  cursor: pointer;
  border: 2px solid transparent;
}

.cash-register-card.selected {
  border-color: theme('colors.primary.600') !important;
  background: linear-gradient(135deg, theme('colors.primary.50') 0%, theme('colors.primary.100') 100%) !important;
  box-shadow: 0 4px 12px rgb(var(--brand-accent, 79 70 229) / 0.25), 0 0 0 2px rgb(var(--brand-accent, 79 70 229) / 0.1);
  transform: scale(1.02);
}

.cash-register-card.selected .text-slate-900 {
  color: theme('colors.primary.950') !important;
}

.cash-register-card.selected .bg-slate-100 {
  background-color: theme('colors.primary.600') !important;
  color: white !important;
}

.cash-register-card.selected .fas {
  color: white !important;
}

/* Hover effect */
.cash-register-card:hover:not(.selected):not(.opacity-60) {
  border-color: theme('colors.primary.200');
  background-color: #f8fafc;
  transform: translateY(-2px);
  box-shadow: 0 8px 20px -12px rgba(0, 0, 0, 0.15);
}

/* Scrollbar pour la liste des caisses */
.custom-scrollbar::-webkit-scrollbar {
  width: 6px;
}

.custom-scrollbar::-webkit-scrollbar-track {
  background: transparent;
  border-radius: 10px;
}

.custom-scrollbar::-webkit-scrollbar-thumb {
  background: #e2e8f0;
  border-radius: 10px;
}

.custom-scrollbar::-webkit-scrollbar-thumb:hover {
  background: #cbd5e1;
}

/* Style de focus pour la recherche */
input:focus {
  border-color: theme('colors.primary.500');
  box-shadow: 0 0 0 3px rgb(var(--brand-accent, 99 102 241) / 0.1);
}

/* ========== STYLES POUR LE MODAL RÉSUMÉ ========== */
.summary-overlay {
  position: fixed;
  inset: 0;
  z-index: 70;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1.5rem;
  background: rgba(15, 23, 42, 0.35);
  backdrop-filter: blur(8px);
}

.summary-modal {
  position: relative;
  width: min(100%, 760px);
  border: 1px solid rgb(226 232 240 / 0.95);
  border-radius: 1.75rem;
  overflow: hidden;
  background: radial-gradient(circle at top right, rgb(var(--brand-accent-soft, 224 231 255) / 0.85), transparent 30%), linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
  box-shadow: 0 32px 80px -36px rgba(15, 23, 42, 0.45);
}

.summary-modal-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 1rem;
  padding: 1.5rem 1.75rem 1.25rem;
  border-bottom: 1px solid rgb(226 232 240 / 0.9);
  background: rgb(255 255 255 / 0.86);
}

.summary-kicker {
  margin: 0 0 0.35rem;
  font-size: 0.72rem;
  font-weight: 700;
  letter-spacing: 0.28em;
  text-transform: uppercase;
  color: rgb(var(--brand-accent, 99 102 241));
}

.summary-modal-title {
  margin: 0;
  font-size: 1.4rem;
  font-weight: 700;
  color: rgb(15 23 42);
}

.summary-close-button {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  border: 1px solid rgb(226 232 240);
  border-radius: 9999px;
  background: rgb(255 255 255 / 0.95);
  padding: 0.7rem 1rem;
  font-size: 0.92rem;
  font-weight: 600;
  color: rgb(71 85 105);
  transition: all 0.2s ease;
}

.summary-close-button:hover {
  border-color: rgb(251 113 133 / 0.35);
  color: rgb(225 29 72);
}

.summary-modal-body {
  padding: 1.5rem 1.75rem;
}

.summary-content {
  display: flex;
  flex-direction: column;
  gap: 1rem;
}

.summary-grid {
  display: grid;
  gap: 0.9rem;
  grid-template-columns: repeat(2, minmax(0, 1fr));
}

.summary-row {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
  padding: 1rem 1.1rem;
  border: 1px solid rgb(226 232 240);
  border-radius: 1rem;
  background: rgb(255 255 255 / 0.92);
  box-shadow: 0 12px 30px -24px rgba(15, 23, 42, 0.35);
}

.summary-label {
  font-size: 0.78rem;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: rgb(100 116 139);
}

.summary-value {
  font-size: 1rem;
  font-weight: 700;
  line-height: 1.35;
  color: rgb(15 23 42);
  word-break: break-word;
}

.summary-modal-foot {
  display: flex;
  justify-content: flex-end;
  gap: 0.75rem;
  padding: 1.25rem 1.75rem 1.6rem;
  border-top: 1px solid rgb(226 232 240 / 0.9);
  background: rgb(248 250 252 / 0.85);
}

.summary-action {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 180px;
  border-radius: 9999px;
  padding: 0.85rem 1.25rem;
  font-size: 0.95rem;
  font-weight: 700;
  transition: all 0.2s ease;
}

.summary-action:disabled {
  cursor: not-allowed;
  opacity: 0.6;
}

.summary-action-primary {
  border: 1px solid transparent;
  background: linear-gradient(135deg, theme('colors.primary.600') 0%, theme('colors.primary.700') 100%);
  color: #fff;
  box-shadow: 0 20px 36px -24px rgb(var(--brand-accent, 79 70 229) / 0.8);
}

.summary-action-primary:hover:not(:disabled) {
  transform: translateY(-1px);
  box-shadow: 0 24px 42px -24px rgb(var(--brand-accent, 79 70 229) / 0.95);
}

.summary-action-secondary {
  border: 1px solid rgb(226 232 240);
  background: rgb(255 255 255 / 0.95);
  color: rgb(71 85 105);
}

.summary-action-secondary:hover:not(:disabled) {
  border-color: rgb(148 163 184);
  color: rgb(15 23 42);
}

/* Responsive */
@media (max-width: 640px) {
  .summary-overlay {
    padding: 0.85rem;
  }
  .summary-modal-head, .summary-modal-body, .summary-modal-foot {
    padding-left: 1rem;
    padding-right: 1rem;
  }
  .summary-modal-head, .summary-modal-foot {
    flex-direction: column;
    align-items: stretch;
  }
  .summary-grid {
    grid-template-columns: 1fr;
  }
  .summary-action {
    width: 100%;
    min-width: 0;
  }
}
</style>
