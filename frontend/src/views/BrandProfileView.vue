<template>
  <AppLayout :page-title="`Brand Profile — ${workspaceStore.activeWorkspace?.name ?? ''}`">
    <div class="animate-fade-in">
      <div class="page-header">
        <div>
          <div class="page-title">Brand Profile</div>
          <div class="page-subtitle">Define your brand identity for AI content generation</div>
        </div>
        <button
          v-if="profile && !editing"
          class="btn btn-secondary"
          @click="startEdit"
        >Edit Profile</button>
      </div>

      <div v-if="loading" class="loading-overlay"><div class="spinner spinner-lg"></div></div>

      <!-- No profile yet -->
      <div v-else-if="!profile && !editing" class="empty-state">
        <div class="empty-state__icon">
          <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="var(--accent-light)" stroke-width="2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
        </div>
        <div class="empty-state__title">No brand profile yet</div>
        <div class="empty-state__desc">Add your brand details to help the AI generate better content.</div>
        <button class="btn btn-primary" @click="startEdit">Create Brand Profile</button>
      </div>

      <!-- View mode -->
      <div v-else-if="profile && !editing" class="grid-2" style="align-items:start; gap:20px;">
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
import { ref, computed, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import AppLayout from '@/components/AppLayout.vue'
import { useWorkspaceStore } from '@/stores/workspaceStore'
import { useApi } from '@/composables/useApi'
import apiClient from '@/lib/apiClient'
import type { BrandProfile } from '@/types'

// Simple InfoRow sub-component
const InfoRow = {
  props: { label: String, value: [String, null], multiline: Boolean },
  template: `
    <div>
      <div class="text-xs text-muted font-semibold" style="margin-bottom:3px;">{{ label }}</div>
      <div v-if="value" :style="multiline ? 'white-space:pre-wrap; font-size:13.5px;' : 'font-size:13.5px; color:var(--text-heading); font-weight:500;'">{{ value }}</div>
      <div v-else class="text-sm text-muted">—</div>
    </div>
  `,
}

const route          = useRoute()
const workspaceStore = useWorkspaceStore()
const workspaceId    = computed(() => Number(route.params.workspaceId))

const { loading, execute } = useApi<{ brand_profile: BrandProfile }>()
const profile  = ref<BrandProfile | null>(null)
const editing  = ref(false)
const saving   = ref(false)
const saveError = ref<string | null>(null)

const form = ref({
  brand_name: '', industry: '', website: '', products_services: '',
  target_audience: '', brand_tone: '', language: '', country: '',
})
const colorsInput = ref('')
const parsedColors = computed(() =>
  colorsInput.value.split(',').map((c) => c.trim()).filter((c) => /^#[0-9a-fA-F]{3,8}$/.test(c))
)

async function loadProfile() {
  const result = await execute(() => apiClient.get(`/workspaces/${workspaceId.value}/brand-profile`))
  if (result) profile.value = result.brand_profile
}

function startEdit() {
  if (profile.value) {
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
  }
  editing.value = true
}

function cancelEdit() { editing.value = false }

async function handleSave() {
  saving.value    = true
  saveError.value = null
  try {
    const payload = { ...form.value, brand_colors: parsedColors.value.length ? parsedColors.value : undefined }
    if (profile.value) {
      const res = await apiClient.put(`/workspaces/${workspaceId.value}/brand-profile`, payload)
      profile.value = res.data.brand_profile
    } else {
      const res = await apiClient.post(`/workspaces/${workspaceId.value}/brand-profile`, payload)
      profile.value = res.data.brand_profile
    }
    editing.value = false
  } catch (e: unknown) {
    saveError.value = (e as { response?: { data?: { message?: string } } })?.response?.data?.message ?? 'Failed to save'
  } finally {
    saving.value = false
  }
}

onMounted(loadProfile)
</script>
