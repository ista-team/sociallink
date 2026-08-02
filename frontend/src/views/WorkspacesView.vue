<template>
  <AppLayout page-title="Workspaces">
    <div class="animate-fade-in">
      <div v-if="successMessage" class="alert alert-success mb-16">
        {{ successMessage }}
      </div>

      <div v-if="connectionErrorMessage" class="alert alert-error mb-16">
        {{ connectionErrorMessage }}
      </div>

      <div class="page-header">
        <div>
          <div class="page-title">Workspaces</div>
          <div class="page-subtitle">Manage all your brand workspaces</div>
        </div>
        <button class="btn btn-primary" id="create-workspace-btn" @click="showCreate = true">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
          New Workspace
        </button>
      </div>

      <!-- Loading -->
      <div v-if="loading" class="loading-overlay">
        <div class="spinner spinner-lg"></div>
      </div>

      <!-- Error -->
      <div v-else-if="error" class="alert alert-error mb-16">{{ error }}</div>

      <!-- Empty state -->
      <div v-else-if="workspaceStore.workspaces.length === 0" class="empty-state">
        <div class="empty-state__icon">
          <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="var(--accent-light)" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
        </div>
        <div class="empty-state__title">No workspaces yet</div>
        <div class="empty-state__desc">Create a workspace to start managing your brand's social presence.</div>
        <button class="btn btn-primary" @click="showCreate = true">Create your first workspace</button>
      </div>

      <!-- Workspace grid -->
      <div v-else class="card-grid">
        <div
          v-for="ws in workspaceStore.workspaces"
          :key="ws.id"
          class="card"
          :style="{
            cursor: 'pointer',
            borderColor: ws.id === workspaceStore.activeWorkspaceId ? 'var(--accent)' : 'var(--border)',
            position: 'relative',
          }"
          @click="selectAndGo(ws.id)"
        >
          <!-- Active badge -->
          <div
            v-if="ws.id === workspaceStore.activeWorkspaceId"
            class="badge badge-active"
            style="position:absolute; top:14px; right:14px;"
          >Active</div>

          <!-- Avatar -->
          <div
            class="workspace-avatar"
            style="width:48px; height:48px; font-size:20px; border-radius:12px; margin-bottom:14px;"
          >{{ ws.name[0].toUpperCase() }}</div>

          <div style="font-size:1rem; font-weight:700; color:var(--text-heading); margin-bottom:4px;">{{ ws.name }}</div>
          <div v-if="ws.description" class="text-sm text-muted" style="margin-bottom:14px;">{{ ws.description }}</div>
          <div class="text-xs text-muted" style="margin-bottom:16px;">Created {{ formatDate(ws.created_at) }}</div>

          <div class="flex gap-8" @click.stop>
            <button
              class="btn btn-secondary btn-sm flex-1"
              @click="openEdit(ws)"
            >Edit</button>
            <button
              class="btn btn-danger btn-sm"
              @click="confirmDelete(ws.id)"
            >Delete</button>
          </div>
        </div>
      </div>
    </div>

    <!-- ─── Create modal ──────────────────────────────────────────────────────── -->
    <Teleport to="body">
      <div v-if="showCreate" class="modal-overlay" @click.self="showCreate = false">
        <div class="modal animate-slide-up">
          <div class="modal-header">
            <div class="modal-title">New Workspace</div>
            <button class="btn btn-ghost btn-icon" @click="showCreate = false">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
          </div>
          <div class="flex flex-col gap-16">
            <div class="form-group">
              <label class="form-label" for="ws-name">Workspace name</label>
              <input id="ws-name" v-model="createForm.name" class="form-input" placeholder="e.g. Acme Corp" required />
              <span v-if="createFieldErrors.name" class="form-error">{{ createFieldErrors.name[0] }}</span>
            </div>
            <div class="form-group">
              <label class="form-label" for="ws-desc">Description <span class="text-muted">(optional)</span></label>
              <textarea id="ws-desc" v-model="createForm.description" class="form-textarea" placeholder="What is this workspace for?" style="min-height:80px;"></textarea>
            </div>
          </div>
          <div class="modal-footer">
            <button class="btn btn-secondary" @click="showCreate = false">Cancel</button>
            <button class="btn btn-primary" :disabled="creating" @click="handleCreate">
              <span v-if="creating" class="spinner" style="width:14px;height:14px;"></span>
              Create
            </button>
          </div>
        </div>
      </div>
    </Teleport>

    <!-- ─── Edit modal ────────────────────────────────────────────────────────── -->
    <Teleport to="body">
      <div v-if="editTarget" class="modal-overlay" @click.self="editTarget = null">
        <div class="modal animate-slide-up">
          <div class="modal-header">
            <div class="modal-title">Edit Workspace</div>
            <button class="btn btn-ghost btn-icon" @click="editTarget = null">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
          </div>
          <div class="flex flex-col gap-16">
            <div class="form-group">
              <label class="form-label">Name</label>
              <input v-model="editForm.name" class="form-input" />
            </div>
            <div class="form-group">
              <label class="form-label">Description</label>
              <textarea v-model="editForm.description" class="form-textarea" style="min-height:80px;"></textarea>
            </div>
          </div>
          <div class="modal-footer">
            <button class="btn btn-secondary" @click="editTarget = null">Cancel</button>
            <button class="btn btn-primary" :disabled="updating" @click="handleUpdate">
              <span v-if="updating" class="spinner" style="width:14px;height:14px;"></span>
              Save changes
            </button>
          </div>
        </div>
      </div>
    </Teleport>
  </AppLayout>
</template>

<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import AppLayout from '@/components/AppLayout.vue'
import { useWorkspaceStore } from '@/stores/workspaceStore'
import { useWorkspaces } from '@/composables/useWorkspaces'
import { useApi } from '@/composables/useApi'
import type { Workspace } from '@/types'

const router         = useRouter()
const workspaceStore = useWorkspaceStore()
const { loading, error, createFieldErrors, fetchWorkspaces, createWorkspace, updateWorkspace, deleteWorkspace } = useExtended()

const showCreate = ref(false)
const createForm = ref({ name: '', description: '' })
const creating   = ref(false)

const editTarget = ref<Workspace | null>(null)
const editForm   = ref({ name: '', description: '' })
const updating   = ref(false)

function selectAndGo(id: number) {
  workspaceStore.setActiveWorkspace(id)
  router.push({ name: 'posts', params: { workspaceId: id } })
}

function openEdit(ws: Workspace) {
  editTarget.value = ws
  editForm.value   = { name: ws.name, description: ws.description ?? '' }
}

async function handleCreate() {
  creating.value = true
  const ws = await createWorkspace(createForm.value)
  creating.value = false
  if (ws) {
    showCreate.value = false
    createForm.value = { name: '', description: '' }
  }
}

async function handleUpdate() {
  if (!editTarget.value) return
  updating.value = true
  const ws = await updateWorkspace(editTarget.value.id, editForm.value)
  updating.value = false
  if (ws) editTarget.value = null
}

async function confirmDelete(id: number) {
  if (!confirm('Delete this workspace? This cannot be undone.')) return
  await deleteWorkspace(id)
}

function formatDate(iso: string) {
  return new Date(iso).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' })
}

const successMessage = ref('')
const connectionErrorMessage = ref('')

onMounted(async () => {
  await fetchWorkspaces()

  if (typeof window !== 'undefined' && window.location.search) {
    const searchParams = new URLSearchParams(window.location.search)
    const status = searchParams.get('status')
    const instagram = searchParams.get('instagram')
    const facebook = searchParams.get('facebook')
    const msg = searchParams.get('msg')
    const errorMsg = msg ? decodeURIComponent(msg) : ''

    if (instagram === 'success' || facebook === 'success' || status === 'success') {
      successMessage.value = 'Compte social connecté avec succès.'
    } else if (instagram === 'error' || facebook === 'error' || status === 'error') {
      connectionErrorMessage.value = errorMsg ? `Erreur de connexion OAuth: ${errorMsg}` : 'La connexion OAuth a échoué.'
    }
  }
})

// ─── Extended composable wrapping ─────────────────────────────────────────────
function useExtended() {
  const ws = useWorkspaces()
  // expose fieldErrors from workspace composable for create form
  return { ...ws, createFieldErrors: ws.fieldErrors }
}
</script>
