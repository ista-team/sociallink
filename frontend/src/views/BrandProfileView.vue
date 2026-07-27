<template>
  <AppLayout :page-title="`Brand Profile — ${workspaceStore.activeWorkspace?.name ?? ''}`">
    <div class="animate-fade-in">
      <div class="page-header">
        <div>
          <div class="page-title">Brand Profile</div>
          <div class="page-subtitle">Define your brand identity for AI content generation</div>
        </div>
        <button
          v-if="!isProfileEmpty && !editing && !generatingAiProfile"
          class="btn btn-secondary"
          @click="startEdit"
        >Edit Profile</button>
      </div>

      <!-- Initial loading state -->
      <div v-if="loading && !generatingAiProfile" class="loading-overlay">
        <div class="spinner spinner-lg"></div>
      </div>

      <!-- Success message banner -->
      <div v-if="successMessage" class="alert alert-success mb-16" style="display:flex; justify-content:space-between; align-items:center; animation: fadeIn 0.2s ease;">
        <span>{{ successMessage }}</span>
        <button class="btn btn-ghost btn-sm" style="color:var(--success); font-weight:bold; cursor:pointer;" @click="successMessage = null">✕</button>
      </div>

      <!-- Special AI Generation loading state -->
      <div v-else-if="generatingAiProfile" class="empty-state" style="padding: 60px 20px;">
        <div class="empty-state__icon">
          <div class="spinner spinner-lg" style="border-top-color: var(--accent);"></div>
        </div>
        <div class="empty-state__title" style="margin-top: 16px;">Generating AI Brand Profile...</div>
        <div class="empty-state__desc">Please wait while we scrape and analyze your website to build your brand strategy. This can take up to a minute.</div>
      </div>

      <!-- AI generation failed / retry state -->
      <div v-else-if="generationError && !editing" class="empty-state" style="padding: 60px 20px;">
        <div class="empty-state__icon" style="background: var(--danger-bg); border-color: rgba(220,38,38,0.2);">
          <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="var(--danger)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="10"/>
            <line x1="12" y1="8" x2="12" y2="12"/>
            <line x1="12" y1="16" x2="12.01" y2="16"/>
          </svg>
        </div>
        <div class="empty-state__title" style="margin-top: 16px;">AI Generation Failed</div>
        <div class="empty-state__desc" style="margin-bottom: 20px;">{{ generationError }}</div>
        
        <!-- Input field for website URL to allow recovery -->
        <div class="form-group" style="width: 100%; max-width: 440px; margin: 0 auto 24px; text-align: left;">
          <label class="form-label">Enter Website URL to Scrape</label>
          <input v-model="inputWebsiteUrl" class="form-input" placeholder="https://example.com" />
          <div class="form-hint" style="margin-top: 4px;">Provide a website URL to scan and automatically generate a profile using AI.</div>
        </div>

        <div class="flex gap-10">
          <button class="btn btn-primary" :disabled="!inputWebsiteUrl" @click="generateProfile">Retry AI Generation</button>
          <button class="btn btn-secondary" @click="startEdit">Create Manually</button>
        </div>
      </div>

      <!-- Empty state: No profile & not generating & no error -->
      <div v-else-if="isProfileEmpty && !editing" class="empty-state">
        <div class="empty-state__icon">
          <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="var(--accent-light)" stroke-width="2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
        </div>
        <div class="empty-state__title">No brand profile yet</div>
        <div class="empty-state__desc" style="margin-bottom: 20px;">Provide your website URL to automatically generate your brand Strategy, Voice & Tone, and Brand Colors using AI.</div>
        
        <!-- Input field for website URL -->
        <div class="form-group" style="width: 100%; max-width: 440px; margin: 0 auto 24px; text-align: left;">
          <label class="form-label">Enter Website URL to Scrape</label>
          <input v-model="inputWebsiteUrl" class="form-input" placeholder="https://example.com" />
        </div>

        <div class="flex gap-10">
          <button class="btn btn-primary" :disabled="!inputWebsiteUrl" @click="generateProfile">Generate with AI</button>
          <button class="btn btn-secondary" @click="startEdit">Create Manually</button>
        </div>
      </div>

      <!-- View mode -->
      <div v-else-if="!isProfileEmpty && !editing" class="grid-2" style="align-items:start; gap:20px;">
        <div class="flex flex-col gap-16">
          <div class="card">
            <div class="section-title">Identity</div>
            <div class="flex flex-col gap-12">
              <InfoRow label="Brand name"  :value="profile.brand_name" />
              <InfoRow label="Industry"    :value="profile.industry" />
              <InfoRow label="Website"     :value="profile.website" />
              <InfoRow label="Language"    :value="profile.language" />
              <InfoRow label="Country"     :value="profile.country" />
            </div>
          </div>
          <div class="card">
            <div class="section-title">Voice & Tone</div>
            <div class="flex flex-col gap-12">
              <InfoRow label="Brand tone"  :value="profile.brand_tone" />
              <InfoRow label="Products / Services" :value="profile.products_services" multiline />
              <InfoRow label="Target audience"     :value="profile.target_audience" multiline />
            </div>
          </div>
        </div>

        <div class="flex flex-col gap-16">
          <!-- AI summary -->
          <div v-if="profile.ai_summary" class="card" style="border-color: var(--accent-subtle);">
            <div class="flex items-center gap-8 mb-12">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="var(--accent-light)" stroke-width="2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
              <span style="font-size:13px; font-weight:600; color:var(--accent-light);">AI Summary</span>
            </div>
            <p style="font-size:13.5px; line-height:1.7;">{{ profile.ai_summary }}</p>
          </div>

          <!-- Brand colours -->
          <div v-if="profile.brand_colors?.length" class="card">
            <div class="section-title">Brand Colors</div>
            <div class="flex gap-10 flex-wrap">
              <div
                v-for="color in profile.brand_colors"
                :key="color"
                class="flex items-center gap-8"
              >
                <div class="color-dot" :style="{ background: color }"></div>
                <span class="text-sm font-semibold" style="color:var(--text-heading);">{{ color }}</span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Edit form -->
      <div v-if="editing" class="grid-2" style="align-items:start; gap:20px;">
        <div class="flex flex-col gap-16">
          <div class="card">
            <div class="section-title">Identity</div>
            <div class="flex flex-col gap-14">
              <div class="form-group">
                <label class="form-label">Brand name</label>
                <input v-model="form.brand_name" class="form-input" placeholder="Acme Corp" required />
              </div>
              <div class="grid-2">
                <div class="form-group">
                  <label class="form-label">Industry</label>
                  <input v-model="form.industry" class="form-input" placeholder="e.g. SaaS, Retail" />
                </div>
                <div class="form-group">
                  <label class="form-label">Language</label>
                  <input v-model="form.language" class="form-input" placeholder="English" />
                </div>
              </div>
              <div class="grid-2">
                <div class="form-group">
                  <label class="form-label">Website</label>
                  <input v-model="form.website" class="form-input" placeholder="https://example.com" />
                </div>
                <div class="form-group">
                  <label class="form-label">Country</label>
                  <input v-model="form.country" class="form-input" placeholder="e.g. United States" />
                </div>
              </div>
            </div>
          </div>

          <div class="card">
            <div class="section-title">Voice & Tone</div>
            <div class="flex flex-col gap-14">
              <div class="form-group">
                <label class="form-label">Brand tone</label>
                <input v-model="form.brand_tone" class="form-input" placeholder="e.g. Friendly, Professional, Bold" />
              </div>
              <div class="form-group">
                <label class="form-label">Products / Services</label>
                <textarea v-model="form.products_services" class="form-textarea" placeholder="What do you offer?" style="min-height:80px;"></textarea>
              </div>
              <div class="form-group">
                <label class="form-label">Target audience</label>
                <textarea v-model="form.target_audience" class="form-textarea" placeholder="Who are your customers?" style="min-height:80px;"></textarea>
              </div>
            </div>
          </div>
        </div>

        <div class="flex flex-col gap-16">
          <div class="card">
            <div class="section-title">Brand Colors</div>
            <div class="form-hint mb-12">Enter hex codes separated by commas</div>
            <input v-model="colorsInput" class="form-input" placeholder="#AA3BFF, #EC4899" />
            <div class="flex gap-10 flex-wrap mt-12">
              <div v-for="c in parsedColors" :key="c" class="flex items-center gap-8">
                <div class="color-dot" :style="{ background: c }"></div>
                <span class="text-sm" style="color:var(--text-heading);">{{ c }}</span>
              </div>
            </div>
          </div>

          <!-- Error -->
          <div v-if="saveError" class="alert alert-error">{{ saveError }}</div>

          <div class="flex gap-10 justify-end">
            <button class="btn btn-secondary" @click="cancelEdit">Cancel</button>
            <button class="btn btn-primary" :disabled="saving" @click="handleSave">
              <span v-if="saving" class="spinner" style="width:14px;height:14px;"></span>
              {{ profile ? 'Save changes' : 'Create profile' }}
            </button>
          </div>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script setup lang="ts">
import { ref, computed, onMounted, watch, h } from 'vue'
import { useRoute } from 'vue-router'
import AppLayout from '@/components/AppLayout.vue'
import { useWorkspaceStore } from '@/stores/workspaceStore'
import { useApi } from '@/composables/useApi'
import apiClient from '@/lib/apiClient'
import { getAiClient } from '@/lib/apiClient'
import type { BrandProfile } from '@/types'

// Simple InfoRow sub-component using render function to avoid runtime template compilation issues
const InfoRow = {
  props: { label: String, value: [String, null], multiline: Boolean },
  setup(props: any) {
    return () => h('div', {}, [
      h('div', { class: 'text-xs text-muted font-semibold', style: 'margin-bottom:3px;' }, props.label),
      props.value
        ? h('div', {
            style: props.multiline
              ? 'white-space:pre-wrap; font-size:13.5px;'
              : 'font-size:13.5px; color:var(--text-heading); font-weight:500;'
          }, props.value)
        : h('div', { class: 'text-sm text-muted' }, '—')
    ])
  }
}

const route          = useRoute()
const workspaceStore = useWorkspaceStore()
const workspaceId    = computed(() => Number(route.params.workspaceId))

const { loading, execute } = useApi<{ brand_profile: BrandProfile | null }>()
const profile  = ref<BrandProfile | null>(null)
const editing  = ref(false)
const saving   = ref(false)
const saveError = ref<string | null>(null)

// AI generation states
const generatingAiProfile = ref(false)
const generationError = ref<string | null>(null)
const successMessage = ref<string | null>(null)
const inputWebsiteUrl = ref('')

const isProfileEmpty = computed(() => {
  if (!profile.value) return true
  const p = profile.value
  // If it has no database ID or no core AI-generated columns populated, it counts as empty
  return !p.id || (!p.industry && !p.products_services && !p.target_audience && !p.brand_tone && !p.ai_summary)
})

const form = ref({
  brand_name: '', industry: '', website: '', products_services: '',
  target_audience: '', brand_tone: '', language: '', country: '',
})
const colorsInput = ref('')
const parsedColors = computed(() =>
  colorsInput.value.split(',').map((c) => c.trim()).filter((c) => /^#[0-9a-fA-F]{3,8}$/.test(c))
)

function detectWebsiteUrl() {
  const ws = workspaceStore.activeWorkspace
  if (!ws) return ''
  
  // 1. Check if description is a valid URL
  if (ws.description && (ws.description.startsWith('http://') || ws.description.startsWith('https://'))) {
    return ws.description
  }
  
  // 2. Check if description contains a URL
  const match = ws.description?.match(/https?:\/\/[^\s]+/)
  if (match) return match[0]
  
  // 3. Check if name is a domain
  if (ws.name && /^[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/.test(ws.name.trim())) {
    return 'https://' + ws.name.trim()
  }
  
  return ''
}

async function loadProfile() {
  const result = await execute(() => apiClient.get(`/workspaces/${workspaceId.value}/brand-profile`))
  if (result) {
    profile.value = result.brand_profile
    // Try to auto-detect a website URL from the workspace model context
    inputWebsiteUrl.value = detectWebsiteUrl()
    
    // Automatically trigger AI generation only if the profile is empty AND we detected a valid URL
    if (isProfileEmpty.value && inputWebsiteUrl.value) {
      await generateProfile()
    }
  }
}

async function generateProfile() {
  generatingAiProfile.value = true
  generationError.value = null
  successMessage.value = null
  try {
    const aiClient = getAiClient()
    const res = await aiClient.post(`/workspaces/${workspaceId.value}/brand-profile/generate`, {
      website_url: inputWebsiteUrl.value || undefined
    })
    if (res.data && res.data.brand_profile) {
      profile.value = res.data.brand_profile
      successMessage.value = res.data.message ?? 'Brand profile generated successfully!'
    } else {
      generationError.value = 'Failed to generate profile. No data returned from server.'
    }
  } catch (e: any) {
    generationError.value = e?.response?.data?.message ?? 'Failed to automatically generate brand profile via AI.'
  } finally {
    generatingAiProfile.value = false
  }
}

function startEdit() {
  if (profile.value && profile.value.id) {
    form.value = {
      brand_name:        profile.value.brand_name,
      industry:          profile.value.industry ?? '',
      website:           profile.value.website ?? '',
      products_services: profile.value.products_services ?? '',
      target_audience:   profile.value.target_audience ?? '',
      brand_tone:        profile.value.brand_tone ?? '',
      language:          profile.value.language ?? '',
      country:           profile.value.country ?? '',
    }
    colorsInput.value = (profile.value.brand_colors ?? []).join(', ')
  } else {
    form.value = {
      brand_name: workspaceStore.activeWorkspace?.name ?? '',
      industry: '',
      website: inputWebsiteUrl.value,
      products_services: '',
      target_audience: '',
      brand_tone: '',
      language: '',
      country: '',
    }
    colorsInput.value = ''
  }
  editing.value = true
}

function cancelEdit() { editing.value = false }

async function handleSave() {
  saving.value    = true
  saveError.value = null
  successMessage.value = null
  try {
    const payload = { ...form.value, brand_colors: parsedColors.value.length ? parsedColors.value : undefined }
    if (profile.value && profile.value.id) {
      const res = await apiClient.put(`/workspaces/${workspaceId.value}/brand-profile`, payload)
      profile.value = res.data.brand_profile
    } else {
      const res = await apiClient.post(`/workspaces/${workspaceId.value}/brand-profile`, payload)
      profile.value = res.data.brand_profile
    }
    successMessage.value = 'Brand profile saved successfully!'
    editing.value = false
  } catch (e: any) {
    saveError.value = e?.response?.data?.message ?? 'Failed to save brand profile.'
  } finally {
    saving.value = false
  }
}

onMounted(loadProfile)

watch(workspaceId, () => {
  profile.value = null
  editing.value = false
  generatingAiProfile.value = false
  generationError.value = null
  successMessage.value = null
  inputWebsiteUrl.value = ''
  loadProfile()
})
</script>
