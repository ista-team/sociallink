<template>
  <AppLayout :page-title="`Content Strategy — ${workspaceStore.activeWorkspace?.name ?? ''}`">
    <div class="animate-fade-in">
      <div class="page-header">
        <div>
          <div class="page-title">Content Strategy</div>
          <div class="page-subtitle">Define your pillars, goals and posting cadence</div>
        </div>
        <button class="btn btn-primary" @click="openCreate">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
          New Strategy
        </button>
      </div>

      <div v-if="loading" class="loading-overlay"><div class="spinner spinner-lg"></div></div>
      <div v-else-if="error" class="alert alert-error mb-16">{{ error }}</div>
      <div v-else-if="successMessage" class="alert alert-success mb-16" style="display:flex; justify-content:space-between; align-items:center; animation: fadeIn 0.2s ease;">
        <span>{{ successMessage }}</span>
        <button class="btn btn-ghost btn-sm" style="color:var(--success); font-weight:bold; cursor:pointer;" @click="successMessage = null">✕</button>
      </div>

      <div v-else-if="strategies.length === 0" class="empty-state">
        <div class="empty-state__icon">
          <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="var(--accent-light)" stroke-width="2"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/></svg>
        </div>
        <div class="empty-state__title">No strategies yet</div>
        <div class="empty-state__desc">Create a content strategy to guide your AI-generated content.</div>
        <button class="btn btn-primary" @click="openCreate">Create first strategy</button>
      </div>

      <div v-else class="flex flex-col gap-16">
        <div
          v-for="s in strategies"
          :key="s.id"
          class="card"
        >
          <div class="flex items-start justify-between mb-16">
            <div>
              <div class="flex items-center gap-10 mb-4">
                <span style="font-size:1rem; font-weight:700; color:var(--text-heading);">{{ s.name }}</span>
                <span :class="['badge', s.is_active ? 'badge-active' : 'badge-inactive']">
                  {{ s.is_active ? 'Active' : 'Inactive' }}
                </span>
              </div>
              <div v-if="s.objectives" class="text-sm text-muted">{{ s.objectives }}</div>
            </div>
            <div class="flex gap-8">
              <button class="btn btn-secondary btn-sm" @click="openEdit(s)">Edit</button>
              <button class="btn btn-danger btn-sm" @click="handleDelete(s.id)">Delete</button>
            </div>
          </div>

          <div class="grid-3" style="gap:14px;">
            <div>
              <div class="section-title">Platforms</div>
              <div class="flex gap-6 flex-wrap">
                <span
                  v-for="p in s.platforms"
                  :key="p"
                  :class="['platform-badge', p]"
                >{{ shortPlatform(p) }}</span>
                <span v-if="!s.platforms?.length" class="text-xs text-muted">—</span>
              </div>
            </div>
            <div>
              <div class="section-title">Content Pillars</div>
              <div class="flex gap-6 flex-wrap">
                <span
                  v-for="pillar in s.content_pillars"
                  :key="pillar"
                  class="badge badge-draft"
                >{{ pillar }}</span>
                <span v-if="!s.content_pillars?.length" class="text-xs text-muted">—</span>
              </div>
            </div>
            <div>
              <div class="section-title">Frequency</div>
              <span class="text-sm" style="color:var(--text-heading); font-weight:500;">
                {{ s.posting_frequency ?? '—' }}
              </span>
            </div>
          </div>

          <div v-if="s.hashtags?.length" style="margin-top:14px;">
            <div class="section-title">Hashtags</div>
            <div class="flex gap-6 flex-wrap">
              <span
                v-for="tag in s.hashtags"
                :key="tag"
                class="badge"
                style="background:var(--accent-subtle); color:var(--accent-light);"
              >{{ tag }}</span>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Create / Edit modal -->
    <Teleport to="body">
      <div v-if="showModal" class="modal-overlay" @click.self="showModal = false">
        <div class="modal modal-xl animate-slide-up" style="max-height:85vh; overflow-y:auto;">
          <div class="modal-header">
            <div class="modal-title">{{ editingStrategy ? 'Edit Strategy' : 'New Content Strategy' }}</div>
            <button class="btn btn-ghost btn-icon" @click="showModal = false">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
          </div>

          <div class="flex flex-col gap-16">
            <div class="grid-2">
              <div class="form-group">
                <label class="form-label">Strategy name</label>
                <input v-model="form.name" class="form-input" placeholder="Q3 Growth Campaign" required />
              </div>
              <div class="form-group">
                <label class="form-label">Posting frequency</label>
                <select v-model="form.posting_frequency" class="form-select">
                  <option value="">Select frequency</option>
                  <option value="daily">Daily</option>
                  <option value="3x_week">3× per week</option>
                  <option value="weekly">Weekly</option>
                  <option value="biweekly">Bi-weekly</option>
                  <option value="monthly">Monthly</option>
                </select>
              </div>
            </div>

            <div class="form-group">
              <label class="form-label">Objectives</label>
              <textarea v-model="form.objectives" class="form-textarea" placeholder="What are you trying to achieve?" style="min-height:72px;"></textarea>
            </div>

            <!-- Platform checkboxes -->
            <div class="form-group">
              <label class="form-label">Platforms</label>
              <div class="flex gap-10 flex-wrap">
                <label
                  v-for="p in allPlatforms"
                  :key="p"
                  :class="['badge', 'platform-badge', p]"
                  style="cursor:pointer; padding:6px 14px; user-select:none;"
                >
                  <input type="checkbox" :value="p" v-model="form.platforms" style="margin-right:5px;" />
                  {{ shortPlatform(p) }}
                </label>
              </div>
            </div>

            <div class="form-group">
              <label class="form-label">Content Pillars <span class="text-muted">(comma-separated)</span></label>
              <input v-model="pillarsInput" class="form-input" placeholder="Education, Entertainment, Promotion, Community" />
            </div>

            <div class="form-group">
              <label class="form-label">Hashtags <span class="text-muted">(comma-separated)</span></label>
              <input v-model="hashtagsInput" class="form-input" placeholder="#socialmedia, #marketing" />
            </div>

            <div class="form-group">
              <label class="form-label">Notes</label>
              <textarea v-model="form.notes" class="form-textarea" placeholder="Additional notes..." style="min-height:64px;"></textarea>
            </div>

            <label class="flex items-center gap-10" style="cursor:pointer;">
              <input type="checkbox" v-model="form.is_active" />
              <span style="font-size:13.5px; font-weight:600; color:var(--text-heading);">Set as active strategy</span>
            </label>

            <!-- Error message for AI generation inside modal -->
            <div v-if="generationError" class="alert alert-error" style="margin-top:12px;">{{ generationError }}</div>
          </div>

          <div class="modal-footer" style="display:flex; justify-content:space-between; align-items:center; width:100%;">
            <div>
              <button
                v-if="!editingStrategy"
                class="btn"
                style="background: linear-gradient(135deg, #059669 0%, #10b981 100%); color: white; display: inline-flex; align-items: center; gap: 6px; border:none; padding: 8px 16px;"
                :disabled="generatingStrategy || saving"
                @click="handleGenerateAi"
              >
                <span v-if="generatingStrategy" class="spinner" style="width:14px;height:14px;border-top-color:white;"></span>
                <span v-else>✨</span>
                {{ generatingStrategy ? 'Generating Strategy...' : 'Generate with AI' }}
              </button>
            </div>
            <div class="flex gap-10">
              <button class="btn btn-secondary" :disabled="generatingStrategy" @click="showModal = false">Cancel</button>
              <button class="btn btn-primary" :disabled="saving || generatingStrategy" @click="handleSave">
                <span v-if="saving" class="spinner" style="width:14px;height:14px;"></span>
                {{ editingStrategy ? 'Save changes' : 'Create strategy' }}
              </button>
            </div>
          </div>
        </div>
      </div>
    </Teleport>
  </AppLayout>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import AppLayout from '@/components/AppLayout.vue'
import { useWorkspaceStore } from '@/stores/workspaceStore'
import { useApi } from '@/composables/useApi'
import apiClient from '@/lib/apiClient'
import { getAiClient } from '@/lib/apiClient'
import type { ContentStrategy, Platform } from '@/types'

const route          = useRoute()
const workspaceStore = useWorkspaceStore()
const workspaceId    = computed(() => Number(route.params.workspaceId))

const { loading, error, execute } = useApi<ContentStrategy[]>()
const strategies       = ref<ContentStrategy[]>([])
const showModal        = ref(false)
const editingStrategy  = ref<ContentStrategy | null>(null)
const saving           = ref(false)
const pillarsInput     = ref('')
const hashtagsInput    = ref('')

// AI strategy generation state
const generatingStrategy = ref(false)
const generationError    = ref<string | null>(null)
const successMessage     = ref<string | null>(null)

const form = ref({
  name: '',
  objectives: '',
  content_pillars: [] as string[],
  posting_frequency: '',
  platforms: [] as Platform[],
  content_types: [] as string[],
  hashtags: [] as string[],
  notes: '',
  is_active: true,
})

const allPlatforms: Platform[] = ['facebook','instagram','twitter','linkedin','tiktok','youtube','pinterest']

const shortLabels: Record<Platform, string> = {
  facebook:'Facebook', instagram:'Instagram', twitter:'Twitter/X',
  linkedin:'LinkedIn', tiktok:'TikTok', youtube:'YouTube', pinterest:'Pinterest',
}
function shortPlatform(p: Platform | string) { return shortLabels[p as Platform] ?? p }

async function loadStrategies() {
  const res = await execute(() => apiClient.get(`/workspaces/${workspaceId.value}/content-strategies`))
  if (res) strategies.value = Array.isArray(res) ? res : (res as unknown as { data: ContentStrategy[] }).data ?? []
}

function openCreate() {
  editingStrategy.value = null
  form.value = { name:'', objectives:'', content_pillars:[], posting_frequency:'', platforms:[], content_types:[], hashtags:[], notes:'', is_active:true }
  pillarsInput.value  = ''
  hashtagsInput.value = ''
  generationError.value = null
  showModal.value = true
}

function openEdit(s: ContentStrategy) {
  editingStrategy.value = s
  form.value = {
    name: s.name, objectives: s.objectives ?? '',
    content_pillars: s.content_pillars ?? [], posting_frequency: s.posting_frequency ?? '',
    platforms: s.platforms ?? [], content_types: s.content_types ?? [],
    hashtags: s.hashtags ?? [], notes: s.notes ?? '', is_active: s.is_active,
  }
  pillarsInput.value  = (s.content_pillars ?? []).join(', ')
  hashtagsInput.value = (s.hashtags ?? []).join(', ')
  showModal.value = true
}

async function handleSave() {
  saving.value = true
  const payload = {
    ...form.value,
    content_pillars: pillarsInput.value.split(',').map((t) => t.trim()).filter(Boolean),
    hashtags:        hashtagsInput.value.split(',').map((t) => t.trim()).filter(Boolean),
  }
  try {
    if (editingStrategy.value) {
      const res = await apiClient.put(`/workspaces/${workspaceId.value}/content-strategies/${editingStrategy.value.id}`, payload)
      const updated = res.data.content_strategy ?? res.data
      const idx = strategies.value.findIndex((s) => s.id === editingStrategy.value!.id)
      if (idx !== -1) strategies.value[idx] = updated
    } else {
      const res = await apiClient.post(`/workspaces/${workspaceId.value}/content-strategies`, payload)
      strategies.value.unshift(res.data.content_strategy ?? res.data)
    }
    showModal.value = false
  } catch {
    /* handled by global error */ 
  } finally {
    saving.value = false
  }
}

async function handleGenerateAi() {
  // Eagerly snapshot the workspace ID to avoid any reactivity delay
  const wsId = workspaceId.value
  if (!wsId) {
    generationError.value = 'No workspace selected. Please reload the page.'
    return
  }

  generatingStrategy.value = true
  generationError.value = null
  successMessage.value = null
  
  // Collect optional user preferences from form fields
  const payload = {
    name:              form.value.name || undefined,
    posting_frequency: form.value.posting_frequency || undefined,
    objectives:        form.value.objectives || undefined,
    platforms:         form.value.platforms.length ? form.value.platforms : undefined,
    content_pillars:   pillarsInput.value.split(',').map((t) => t.trim()).filter(Boolean).length 
                         ? pillarsInput.value.split(',').map((t) => t.trim()).filter(Boolean) 
                         : undefined,
    hashtags:          hashtagsInput.value.split(',').map((t) => t.trim()).filter(Boolean).length 
                         ? hashtagsInput.value.split(',').map((t) => t.trim()).filter(Boolean) 
                         : undefined,
    notes:             form.value.notes || undefined,
  }
  
  try {
    // Use dedicated AI client with 120s timeout for n8n AI workflow
    const aiClient = getAiClient()
    const res = await aiClient.post(`/workspaces/${wsId}/content-strategies/generate`, payload)
    const newStrategy = res.data.content_strategy ?? res.data
    
    // Add to list and select it
    strategies.value.unshift(newStrategy)
    
    // Success notice
    successMessage.value = res.data.message ?? 'Content strategy generated successfully via AI!'
    
    // Close modal
    showModal.value = false
  } catch (e: any) {
    if (e?.code === 'ECONNABORTED') {
      generationError.value = 'The AI generation timed out. The n8n workflow may still be processing — please wait a moment and refresh.'
    } else {
      generationError.value = e?.response?.data?.message ?? 'Failed to generate content strategy. Please verify your n8n workflow settings.'
    }
  } finally {
    generatingStrategy.value = false
  }
}

async function handleDelete(id: number) {
  if (!confirm('Delete this strategy?')) return
  await apiClient.delete(`/workspaces/${workspaceId.value}/content-strategies/${id}`)
  strategies.value = strategies.value.filter((s) => s.id !== id)
}

onMounted(loadStrategies)
</script>
