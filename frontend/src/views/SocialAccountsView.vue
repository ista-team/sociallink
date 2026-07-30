<template>
  <AppLayout :page-title="`Social Accounts — ${workspaceStore.activeWorkspace?.name ?? ''}`">
    <div class="animate-fade-in">
    <div v-if="successMessage" class="alert alert-success mb-16">
  {{ successMessage }}
</div>

<div v-if="connectionErrorMessage" class="alert alert-error mb-16">
  {{ connectionErrorMessage }}
</div>
      <div class="page-header">
        <div>
          <div class="page-title">Social Accounts</div>
          <div class="page-subtitle">Connected platforms for this workspace</div>
        </div>
        <button class="btn btn-primary" @click="showConnect = true">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
          Connect Account
        </button>
      </div>

      <div v-if="loading" class="loading-overlay"><div class="spinner spinner-lg"></div></div>
      <div v-else-if="error" class="alert alert-error mb-16">{{ error }}</div>

      <div v-else-if="accounts.length === 0" class="empty-state">
        <div class="empty-state__icon">
          <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="var(--accent-light)" stroke-width="2"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>
        </div>
        <div class="empty-state__title">No connected accounts</div>
        <div class="empty-state__desc">Connect your social media accounts to start scheduling posts.</div>
        <button class="btn btn-primary" @click="showConnect = true">Connect your first account</button>
      </div>

<div v-else class="card-grid">
  <div
    v-for="acc in accounts"
    :key="acc.id"
    class="card"
    style="position: relative;"
  >
    <!-- Point de statut -->
    <div
      class="dot"
      :class="isAccountActive(acc) ? 'dot-success' : 'dot-danger'"
      style="position: absolute; top: 16px; right: 16px;"
    ></div>

    <!-- Avatar + plateforme + nom -->
    <div class="flex items-center gap-12 mb-14">
      <img
        v-if="acc.avatar"
        :src="acc.avatar"
        :alt="acc.provider_name ?? 'Compte Facebook'"
        class="social-account-avatar"
      />

      <div
        v-else
        class="stat-card__icon"
        :style="{
          width: '44px',
          height: '44px',
          borderRadius: '12px',
          background: platformBg(normalizePlatform(acc.provider)),
        }"
      >
        <span style="font-size: 19px;">
          {{ platformEmoji(normalizePlatform(acc.provider)) }}
        </span>
      </div>

      <div>
        <div
          style="
            font-size: 14px;
            font-weight: 700;
            color: var(--text-heading);
          "
        >
          {{ platformLabel(normalizePlatform(acc.provider)) }}
        </div>

        <div class="text-xs text-muted">
          {{
            acc.provider_name
              ?? acc.provider_user_id
              ?? 'Compte sans nom'
          }}
        </div>
      </div>
    </div>

    <!-- Statut -->
    <div class="flex gap-8 mb-12">
      <span
        :class="[
          'badge',
          isAccountActive(acc)
            ? 'badge-active'
            : 'badge-inactive'
        ]"
      >
        {{ isAccountActive(acc) ? 'Active' : 'Inactive' }}
      </span>
    </div>

    <!-- Date d’expiration -->
    <div
      v-if="acc.token_expires_at"
      class="text-xs text-muted mb-14"
    >
      Token expires {{ formatDate(acc.token_expires_at) }}
    </div>

    <button
      class="btn btn-danger btn-sm w-full"
      @click="handleDisconnect(acc.id)"
    >
      Disconnect
    </button>
  </div>
</div>
    </div>

    <!-- Connect modal -->
    <Teleport to="body">
      <div v-if="showConnect" class="modal-overlay" @click.self="showConnect = false">
        <div class="modal animate-slide-up">
          <div class="modal-header">
            <div class="modal-title">Connect a Social Account</div>
            <button class="btn btn-ghost btn-icon" @click="showConnect = false">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
          </div>

          <div class="flex flex-col gap-10">
            <button
              v-for="p in platforms"
              :key="p"
              class="card card-sm flex items-center gap-14"
              style="cursor:pointer; border:1px solid var(--border); background:var(--bg-elevated); transition: border-color 0.15s;"
              @click="connectPlatform(p)"
              @mouseenter="($event.currentTarget as HTMLElement).style.borderColor='rgba(139,92,246,0.4)'"
              @mouseleave="($event.currentTarget as HTMLElement).style.borderColor='var(--border)'"
            >
              <div
                class="stat-card__icon"
                :style="{ width:'40px', height:'40px', borderRadius:'10px', background: platformBg(p) }"
              >
                <span style="font-size:18px;">{{ platformEmoji(p) }}</span>
              </div>
              <div style="font-size:14px; font-weight:600; color:var(--text-heading);">{{ platformLabel(p) }}</div>
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="var(--text-muted)" stroke-width="2" style="margin-left:auto;"><polyline points="9 18 15 12 9 6"/></svg>
            </button>
          </div>

          <div class="mt-16 alert alert-info" style="font-size:12.5px;">
            OAuth flows will be configured in the backend. This UI is the connection entry point.
          </div>
        </div>
      </div>
    </Teleport>
  </AppLayout>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppLayout from '@/components/AppLayout.vue'
import { useWorkspaceStore } from '@/stores/workspaceStore'
import { useApi } from '@/composables/useApi'
import apiClient from '@/lib/apiClient'
import type { SocialAccount, Platform } from '@/types'

const route          = useRoute()
const router = useRouter()
const workspaceStore = useWorkspaceStore()
const workspaceId    = computed(() => Number(route.params.workspaceId))

const { loading, error, execute } = useApi<SocialAccount[]>()
const accounts    = ref<SocialAccount[]>([])
const showConnect = ref(false)
const successMessage = ref('')
const connectionErrorMessage = ref('')

async function loadAccounts() {
  const result = await execute(() => apiClient.get(`/workspaces/${workspaceId.value}/social-accounts`))
  if (result) accounts.value = Array.isArray(result) ? result : (result as unknown as { data: SocialAccount[] }).data ?? []
}

async function handleDisconnect(id: number) {
  if (!confirm('Disconnect this account?')) return
  await apiClient.delete(`/workspaces/${workspaceId.value}/social-accounts/${id}`)
  accounts.value = accounts.value.filter((a) => a.id !== id)
}

async function connectPlatform(p: Platform) {
  if (p !== 'facebook' && p !== 'instagram') {
    alert(`OAuth flow for ${p} will be implemented later.`)
    showConnect.value = false
    return
  }

  try {
    const token = localStorage.getItem('auth_token')

    if (!token) {
      throw new Error("Aucun token d'authentification trouvé.")
    }

    const endpoint =
      p === 'facebook'
        ? 'https://reseller-smirk-hydroxide.ngrok-free.dev/api/social-auth/facebook/start'
        : 'https://reseller-smirk-hydroxide.ngrok-free.dev/api/social-auth/instagram/start'

    const response = await fetch(endpoint, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        Authorization: `Bearer ${token}`,
      },
      body: JSON.stringify({
        workspace_id: workspaceId.value,
      }),
    })

    const data = await response.json()

    if (!response.ok) {
      throw new Error(
        data.message || `Impossible de connecter ${p}.`
      )
    }

    window.location.href = data.url
  } catch (error) {
    console.error(error)

    connectionErrorMessage.value =
      error instanceof Error
        ? error.message
        : `Impossible de connecter ${p}.`
  }
}

const platforms: Platform[] = [
  'facebook',
  'instagram',
  'twitter',
  'linkedin',
  'tiktok',
  'youtube',
  'pinterest',
]
const platformLabels: Record<Platform, string> = {
  facebook:'Facebook', instagram:'Instagram', twitter:'Twitter/X',
  linkedin:'LinkedIn', tiktok:'TikTok', youtube:'YouTube', pinterest:'Pinterest',
}
const platformEmojis: Record<Platform, string> = {
  facebook:'📘', instagram:'📸', twitter:'🐦',
  linkedin:'💼', tiktok:'🎵', youtube:'▶️', pinterest:'📌',
}
const platformBgs: Record<Platform, string> = {
  facebook:'rgba(24,119,242,0.15)', instagram:'rgba(225,48,108,0.15)', twitter:'rgba(29,161,242,0.15)',
  linkedin:'rgba(10,102,194,0.15)', tiktok:'rgba(255,255,255,0.1)', youtube:'rgba(255,0,0,0.15)', pinterest:'rgba(230,0,35,0.15)',
}

function platformLabel(p: Platform) {
  return platformLabels[p] ?? p
}

function platformEmoji(p: Platform) {
  return platformEmojis[p] ?? '🌐'
}

function platformBg(p: Platform) {
  return platformBgs[p] ?? 'rgba(139,92,246,0.15)'
}

function normalizePlatform(provider: string): Platform {
  const supportedPlatforms: Platform[] = [
    'facebook',
    'instagram',
    'twitter',
    'linkedin',
    'tiktok',
    'youtube',
    'pinterest',
  ]

  if (supportedPlatforms.includes(provider as Platform)) {
    return provider as Platform
  }

  return 'facebook'
}

function isAccountActive(account: SocialAccount): boolean {
  if (!account.token_expires_at) {
    return true
  }

  return new Date(account.token_expires_at).getTime() > Date.now()
}

function formatDate(iso: string) {
  return new Date(iso).toLocaleDateString(undefined, {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
  })
}

onMounted(async () => {
  if (route.query.facebook === 'success') {
    successMessage.value =
      'Compte Facebook connecté avec succès.'
  }

  if (route.query.facebook === 'error') {
    connectionErrorMessage.value =
      'La connexion Facebook a échoué.'
  }

  if (route.query.instagram === 'success') {
    successMessage.value =
      'Compte Instagram connecté avec succès.'
  }

  if (route.query.instagram === 'error') {
    connectionErrorMessage.value =
      'La connexion Instagram a échoué.'
  }

  await loadAccounts()

  if (route.query.facebook || route.query.instagram) {
    await router.replace({
      path: route.path,
    })
  }
})


</script>
<style scoped>
.social-account-avatar {
  width: 44px;
  height: 44px;
  border-radius: 12px;
  object-fit: cover;
  flex-shrink: 0;
}
</style>