<template>
  <AppLayout :page-title="`Posts — ${workspaceStore.activeWorkspace?.name ?? ''}`">
    <template #header-actions>
      <button class="btn btn-primary" id="new-post-btn" @click="openCreate">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        New Post
      </button>
    </template>

    <div class="animate-fade-in">
      <!-- Status tabs -->
      <div class="flex items-center justify-between mb-20">
        <div class="tabs" style="width:auto; flex:none;">
          <button
            v-for="tab in tabs"
            :key="tab.key"
            :id="`tab-${tab.key}`"
            class="tab-btn"
            :class="{ active: activeTab === tab.key }"
            @click="activeTab = tab.key"
          >
            {{ tab.label }}
            <span
              v-if="tabCount(tab.key) > 0"
              style="background:var(--accent-subtle); color:var(--accent-light); border-radius:99px; padding:1px 7px; font-size:11px; margin-left:4px;"
            >{{ tabCount(tab.key) }}</span>
          </button>
        </div>
      </div>

      <!-- Loading -->
      <div v-if="loading" class="loading-overlay">
        <div class="spinner spinner-lg"></div>
      </div>

      <!-- Error -->
      <div v-else-if="error" class="alert alert-error mb-16">{{ error }}</div>

      <!-- Empty state -->
      <div v-else-if="filteredPosts.length === 0" class="empty-state">
        <div class="empty-state__icon">
          <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="var(--accent-light)" stroke-width="2"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/></svg>
        </div>
        <div class="empty-state__title">No {{ activeTab === 'all' ? '' : activeTab }} posts</div>
        <div class="empty-state__desc">{{ emptyDesc }}</div>
        <button v-if="activeTab === 'all' || activeTab === 'draft'" class="btn btn-primary" @click="openCreate">
          Create your first post
        </button>
      </div>

      <!-- Posts grid -->
      <div v-else class="posts-grid">
        <div
          v-for="post in filteredPosts"
          :key="post.id"
          class="post-card"
        >
          <!-- Image (top of card, fixed aspect ratio) -->
          <!-- Supports both HTTPS URLs and Base64 data:image/ URIs from n8n -->
          <!-- Image (top of card) — supports both HTTPS URLs and Base64 data:image/ from n8n -->
          <div v-if="post.image_url || (post.media_urls && post.media_urls.length > 0)" class="post-card__image">
            <img
              v-if="post.image_url || post.media_urls![0]"
              :key="post.image_url || post.media_urls![0]"
              :src="post.image_url || post.media_urls![0]"
              :alt="post.title || 'Post media'"
              loading="lazy"
              decoding="async"
              style="max-width:100%;height:auto;display:block;"
              @error="(e) => { console.error('[PostsView] <img> render error for post', post.id, (e.target as HTMLImageElement).src?.slice(0,80)) }"
            />
          </div>

          <!-- Card content -->
          <div class="post-card__content">
            <!-- Header: badges + actions -->
            <div class="post-card__header">
              <div class="post-card__meta">
                <span v-if="post.platform" :class="['platform-badge', post.platform]">
                  {{ platformLabel(post.platform) }}
                </span>
                <span :class="['badge', `badge-${post.status}`]">{{ post.status }}</span>
                <span v-if="post.ai_generated" class="badge badge-ai">✨ AI</span>
              </div>
              <div class="post-card__actions-row">
                <span class="text-xs text-muted">{{ formatDate(post.created_at) }}</span>
                <div class="post-card__actions">
                  <button
                    v-if="post.status === 'draft'"
                    class="btn btn-secondary btn-sm"
                    @click="openSchedule(post)"
                    data-tooltip="Schedule"
                  >
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                  </button>
                  <button
                    v-if="post.status === 'draft'"
                    class="btn btn-accent btn-sm"
                    :disabled="publishing && publishingPost?.id === post.id"
                    @click="openPublishModal(post)"
                    data-tooltip="Publish Now"
                  >
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 2L11 13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
                  </button>
                  <button
                    v-if="post.status === 'failed'"
                    class="btn btn-primary btn-sm"
                    :disabled="publishing && publishingPost?.id === post.id"
                    @click="openRetryPublish(post)"
                    data-tooltip="Retry Publication"
                  >
                    <svg
                      width="13"
                      height="13"
                      viewBox="0 0 24 24"
                      fill="none"
                      stroke="currentColor"
                      stroke-width="2"
                    >
                      <polyline points="23 4 23 10 17 10" />
                      <polyline points="1 20 1 14 7 14" />
                      <path d="M3.51 9a9 9 0 0114.85-3.36L23 10" />
                      <path d="M20.49 15a9 9 0 01-14.85 3.36L1 14" />
                    </svg>
                  </button>
                  <button
                    v-if="post.status === 'draft'"
                    class="btn btn-improve btn-sm"
                    @click="openImprove(post)"
                    data-tooltip="Improve with AI"
                  >
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87L18.18 22 12 18.56 5.82 22 7 14.14l-5-4.87 6.91-1.01L12 2z"/></svg>
                  </button>
                  <button class="btn btn-ghost btn-sm" @click="openEdit(post)" data-tooltip="Edit">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                  </button>
                  <button class="btn btn-danger btn-sm" @click="handleDelete(post.id)" data-tooltip="Delete">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 01-2 2H8a2 2 0 01-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/></svg>
                  </button>
                </div>
              </div>
            </div>

            <!-- Title -->
            <div v-if="post.title" class="post-card__title">{{ post.title }}</div>

            <!-- Body (clamped) -->
            <div class="post-card__body">{{ post.body }}</div>

            <!-- Footer: schedule info -->
            <div class="post-card__footer" v-if="post.scheduled_post">
              <span class="post-card__schedule-tag">
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                Scheduled for {{ formatDate(post.scheduled_post.scheduled_at) }}
              </span>
            </div>
          </div>
        </div>
      </div>

      <!-- Pagination -->
      <div v-if="postStore.hasMore" class="flex justify-end mt-16">
        <button class="btn btn-secondary" @click="loadMore">Load more</button>
      </div>
    </div>

    <!-- ─── Create / Edit modal ───────────────────────────────────────────────── -->
    <Teleport to="body">
      <div v-if="showModal" class="modal-overlay" @click.self="showModal = false">
        <div class="modal modal-lg animate-slide-up">
          <div class="modal-header">
            <div class="modal-title">{{ editingPost ? 'Edit Post' : 'Create Post' }}</div>
            <button class="btn btn-ghost btn-icon" @click="showModal = false">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
          </div>

          <!-- ─── AI Generator (create mode only) ───────────────────── -->
          <div v-if="!editingPost" class="card card-sm mb-16" style="border-color: var(--accent-subtle);">
            <div class="flex items-center gap-8 mb-12">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="var(--accent-light)" stroke-width="2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
              <span style="font-size:13px; font-weight:600; color:var(--accent-light);">Generate with AI (Caption & Image)</span>
            </div>
            <div class="flex gap-10">
              <input
                v-model="aiPrompt"
                class="form-input flex-1"
                placeholder="Describe what you want to post…"
                @keydown.enter="generateAi"
              />
              <button class="btn btn-primary" :disabled="loadingAi" @click="generateAi">
                <span v-if="loadingAi" class="spinner" style="width:14px;height:14px;"></span>
                <span v-else>Generate</span>
              </button>
            </div>
            <div v-if="aiError" class="form-error mt-8">{{ aiError }}</div>
          </div>

          <div class="flex flex-col gap-16">
            <div class="form-group">
              <label class="form-label">Content <span class="text-muted">(required)</span></label>
              <textarea
                v-model="postForm.body"
                class="form-textarea"
                :class="{ 'has-error': fieldErrors.body }"
                placeholder="What do you want to share?"
                style="min-height:120px;"
              ></textarea>
              <div v-if="fieldErrors.body" class="form-error">{{ fieldErrors.body[0] }}</div>
            </div>

            <div v-if="postForm.image_url" class="form-group">
              <label class="form-label">Generated Image</label>
              <div class="mt-8 rounded overflow-hidden border border-[var(--border)]" style="max-width: 300px;">
                <img
                  :key="postForm.image_url"
                  :src="postForm.image_url"
                  alt="Generated by AI"
                  class="w-full h-auto block"
                  decoding="async"
                  @error="() => { console.error('[PostsView] Form preview image render error:', postForm.image_url.slice(0, 80)); postForm.image_url = '' }"
                />
              </div>

              <div
                v-if="imageLoadError"
                class="alert alert-error mt-8"
              >
                {{ imageLoadError }}
              </div>
            </div>

            <div class="grid-2">
              <div class="form-group">
                <label class="form-label">Platform</label>
                <select v-model="postForm.platform" class="form-select">
                  <option value="">Any platform</option>
                  <option v-for="p in platforms" :key="p" :value="p">{{ platformLabel(p) }}</option>
                </select>
              </div>
              <div class="form-group">
                <label class="form-label">Title <span class="text-muted">(optional)</span></label>
                <input v-model="postForm.title" class="form-input" placeholder="Post title" />
              </div>
            </div>
          </div>

          <div class="modal-footer">
            <button class="btn btn-secondary" @click="showModal = false">Cancel</button>
            <button class="btn btn-primary" :disabled="saving" @click="handleSave">
              <span v-if="saving" class="spinner" style="width:14px;height:14px;"></span>
              {{ editingPost ? 'Save changes' : 'Create draft' }}
            </button>
          </div>
        </div>
      </div>
    </Teleport>

    <!-- ─── Schedule modal ────────────────────────────────────────────────────── -->
    <Teleport to="body">
      <div v-if="schedulingPost" class="modal-overlay" @click.self="schedulingPost = null">
        <div class="modal animate-slide-up">
          <div class="modal-header">
            <div class="modal-title">Schedule Post</div>
            <button class="btn btn-ghost btn-icon" @click="schedulingPost = null">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
          </div>

          <div class="post-card__body mb-16" style="font-size:13.5px; padding:12px; background: var(--bg-input); border-radius:8px;">
            {{ schedulingPost?.body }}
          </div>

          <div class="flex flex-col gap-16">

          <div class="form-group">
  <label class="form-label">Social account</label>

  <select
    v-model="scheduleForm.social_account_id"
    class="form-select"
    :disabled="loadingAccounts"
  >
    <option value="" disabled>
      {{ loadingAccounts ? 'Loading accounts...' : 'Select an account' }}
    </option>

    <option
      v-for="account in socialAccounts"
      :key="account.id"
      :value="String(account.id)"
    >
      {{ platformLabel(socialAccountProvider(account)) }} —
      {{ socialAccountName(account) }}
    </option>
  </select>
</div>
            <div class="form-group">
              <label class="form-label">Schedule date & time</label>
             
              <input v-model="scheduleForm.scheduled_at" type="datetime-local" class="form-input" />
            </div>
          </div>

          <div class="modal-footer">
            <button class="btn btn-secondary" @click="schedulingPost = null">Cancel</button>
            <button class="btn btn-primary" :disabled="scheduling" @click="handleSchedule">
              <span v-if="scheduling" class="spinner" style="width:14px;height:14px;"></span>
              Schedule
            </button>
          </div>
        </div>
      </div>
    </Teleport>

    <!-- ─── Publish now modal ───────────────────────────────────────────────── -->
    <Teleport to="body">
      <div
        v-if="publishingPost"
        class="modal-overlay"
        @click.self="publishingPost = null"
      >
        <div class="modal animate-slide-up">
          <div class="modal-header">
            <div class="modal-title">
              {{
                publishingPost?.status === 'failed'
                  ? 'Retry Publication'
                  : 'Publish Post'
              }}
            </div>

            <button
              class="btn btn-ghost btn-icon"
              @click="publishingPost = null"
            >
              <svg
                width="18"
                height="18"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
              >
                <line x1="18" y1="6" x2="6" y2="18" />
                <line x1="6" y1="6" x2="18" y2="18" />
              </svg>
            </button>
          </div>

          <div
            class="post-card__body mb-16"
            style="font-size:13.5px; padding:12px; background:var(--bg-input); border-radius:8px;"
          >
            {{ publishingPost.body }}
          </div>

          <div class="form-group">
            <label class="form-label">
              Choisir Instagram ou Facebook
            </label>

            <select
              v-model="publishForm.social_account_id"
              class="form-select"
              :disabled="loadingAccounts || publishing"
            >
              <option value="" disabled>
                {{
                  loadingAccounts
                    ? 'Loading accounts...'
                    : 'Select an account'
                }}
              </option>

              <option
                v-for="account in publishableAccounts"
                :key="account.id"
                :value="String(account.id)"
              >
                {{ platformLabel(socialAccountProvider(account)) }} —
                {{ socialAccountName(account) }}
              </option>
            </select>
          </div>

          <div
            v-if="publishErrorMessage"
            class="alert alert-error mt-12"
          >
            {{ publishErrorMessage }}
          </div>

          <div class="modal-footer">
            <button
              class="btn btn-secondary"
              :disabled="publishing"
              @click="publishingPost = null"
            >
              Cancel
            </button>

            <button
              class="btn btn-primary"
              :disabled="
                publishing ||
                loadingAccounts ||
                !publishForm.social_account_id
              "
              @click="handlePublishNow"
            >
              <span
                v-if="publishing"
                class="spinner"
                style="width:14px;height:14px;"
              ></span>
              {{
                publishingPost?.status === 'failed'
                  ? 'Retry now'
                  : 'Publish now'
              }}
            </button>
          </div>
        </div>
      </div>
    </Teleport>

    <!-- ─── Improve Post modal ──────────────────────────────────────────────── -->
    <Teleport to="body">
      <div v-if="improvingPost" class="modal-overlay" @click.self="improvingPost = null">
        <div class="modal" style="max-width:480px;">
          <div class="modal-header">
            <h3 class="modal-title">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--accent-light)" stroke-width="2" style="vertical-align:middle;margin-right:6px;">
                <path d="M12 2l3.09 6.26L22 9.27l-5 4.87L18.18 22 12 18.56 5.82 22 7 14.14l-5-4.87 6.91-1.01L12 2z"/>
              </svg>
              Improve Post with AI
            </h3>
            <button class="modal-close" @click="improvingPost = null">&times;</button>
          </div>

          <div class="modal-body" style="display:flex;flex-direction:column;gap:18px;">
            <!-- Target selection -->
            <div class="form-group">
              <label class="form-label">What to improve</label>
              <div class="improve-options">
                <label class="improve-option" :class="{ active: improveForm.target === 'caption' }">
                  <input type="radio" v-model="improveForm.target" value="caption" />
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                  <span>Caption</span>
                </label>
                <label class="improve-option" :class="{ active: improveForm.target === 'image' }">
                  <input type="radio" v-model="improveForm.target" value="image" />
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                  <span>Image</span>
                </label>
                <label class="improve-option" :class="{ active: improveForm.target === 'both' }">
                  <input type="radio" v-model="improveForm.target" value="both" />
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87L18.18 22 12 18.56 5.82 22 7 14.14l-5-4.87 6.91-1.01L12 2z"/></svg>
                  <span>Both</span>
                </label>
              </div>
            </div>

            <!-- Custom instruction -->
            <div class="form-group">
              <label class="form-label">Custom instruction <span class="text-muted">(optional)</span></label>
              <textarea
                v-model="improveForm.instruction"
                class="form-textarea"
                placeholder="e.g. Make it more professional, add relevant emojis, shorter copy…"
                style="min-height:80px;"
              ></textarea>
            </div>

            <!-- Error -->
            <div v-if="improveError" class="alert alert-error">{{ improveError }}</div>
          </div>

          <div class="modal-footer">
            <button class="btn btn-secondary" @click="improvingPost = null">Cancel</button>
            <button class="btn btn-primary" :disabled="improving" @click="handleImprove">
              <span v-if="improving" class="spinner" style="width:14px;height:14px;"></span>
              <svg v-else width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right:4px;"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87L18.18 22 12 18.56 5.82 22 7 14.14l-5-4.87 6.91-1.01L12 2z"/></svg>
              Apply Improvements
            </button>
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
import { usePostStore } from '@/stores/postStore'
import { usePosts } from '@/composables/usePosts'
import type { Publication, Platform } from '@/types'
import apiClient from '@/lib/apiClient'

const route = useRoute()
const workspaceStore = useWorkspaceStore()
const postStore = usePostStore()

// L'URL est /workspaces/:workspaceId/posts.
// On récupère uniquement la valeur du paramètre et on la transforme en nombre.
const workspaceId = computed<number>(() => {
  const routeParam = route.params.workspaceId
  const rawWorkspaceId = Array.isArray(routeParam) ? routeParam[0] : routeParam
  const id = Number(rawWorkspaceId)

  if (!Number.isInteger(id) || id <= 0) {
    console.error('[PostsView] workspaceId invalide :', routeParam)
    return 0
  }

  return id
})

const {
  loading, error, fieldErrors,
  loadingAi, aiError,
  improving, improveError,
  fetchPublications, createDraft, updatePost, deletePost,
  improvePost,
  schedulePost, generateWithAi,
} = usePosts(workspaceId.value)

// ─── Tabs ─────────────────────────────────────────────────────────────────────
type TabKey = 'all' | 'draft' | 'scheduled' | 'published' | 'failed'
const activeTab = ref<TabKey>('all')
const tabs: { key: TabKey; label: string }[] = [
  { key: 'all',       label: 'All' },
  { key: 'draft',     label: 'Drafts' },
  { key: 'scheduled', label: 'Scheduled' },
  { key: 'published', label: 'Published' },
  { key: 'failed',    label: 'Failed' },
]

function tabCount(key: TabKey) {
  if (key === 'all') return 0
  return postStore.byStatus(key).length
}

const filteredPosts = computed(() => {
  if (activeTab.value === 'all') return postStore.posts
  return postStore.byStatus(activeTab.value)
})

const emptyDescs: Record<TabKey, string> = {
  all:       'Create your first post to get started.',
  draft:     'No drafts — click New Post to write one.',
  scheduled: 'No scheduled posts. Schedule a draft to see it here.',
  published: 'No published posts yet.',
  failed:    'No failed posts.',
}
const emptyDesc = computed(() => emptyDescs[activeTab.value])

// ─── Platforms ────────────────────────────────────────────────────────────────
const platforms: Platform[] = ['facebook','instagram','twitter','linkedin','tiktok','youtube','pinterest']
const platformLabels: Record<Platform, string> = {
  facebook:'Facebook', instagram:'Instagram', twitter:'Twitter/X',
  linkedin:'LinkedIn', tiktok:'TikTok', youtube:'YouTube', pinterest:'Pinterest',
}
function platformLabel(p: Platform | string) { return platformLabels[p as Platform] ?? p }

// ─── Create / Edit modal ──────────────────────────────────────────────────────
const showModal   = ref(false)
const editingPost = ref<Publication | null>(null)
const saving      = ref(false)
const postForm = ref({
  body: '',
  title: '',
  platform: '' as Platform | '',
  image_url: '',
})

const imageLoadError = ref('')

function openCreate() {
  editingPost.value = null
  postForm.value = {
    body: '',
    title: '',
    platform: '',
    image_url: '',
  }

  aiPrompt.value = ''
  imageLoadError.value = ''
  showModal.value = true
}

function openEdit(post: Publication) {
  editingPost.value = post
  postForm.value    = { 
    body: post.body, 
    title: post.title ?? '', 
    platform: post.platform ?? '',
    image_url: post.media_urls?.[0] ?? '' 
  }
  showModal.value   = true
}

async function handleSave() {
  if (!postForm.value.body.trim()) {
    alert('Le contenu de la publication est obligatoire.')
    return
  }

  if (!workspaceId.value) {
    alert('Workspace invalide.')
    return
  }

  saving.value = true
  imageLoadError.value = ''

  try {
    const imageSource = postForm.value.image_url.trim()

    const isPublicImageUrl =
      imageSource.startsWith('https://') ||
      imageSource.startsWith('http://')

    const isBase64Image =
      imageSource.startsWith('data:image/')

    const payload: {
      body: string
      title?: string
      platform?: Platform
      media_urls?: string[]
    } = {
      body: postForm.value.body.trim(),
    }

    if (postForm.value.title.trim()) {
      payload.title = postForm.value.title.trim()
    }

    if (postForm.value.platform) {
      payload.platform = postForm.value.platform
    }

    if (isPublicImageUrl) {
      payload.media_urls = [imageSource]
    }

    if (isBase64Image) {
      console.warn(
        '[PostsView] Image Base64 détectée : le brouillon sera créé sans image.',
      )
    }

    if (editingPost.value) {
      const updated = await updatePost(
        editingPost.value.id,
        payload,
      )

      if (!updated) {
        return
      }
    } else {
      const created = await createDraft(payload)

      if (!created) {
        return
      }
    }

    showModal.value = false

    await fetchPublications()

    if (isBase64Image) {
      alert(
        'Le brouillon a été créé sans image. L’image Base64 doit être envoyée vers un stockage public avant d’être enregistrée.',
      )
    }
  } catch (err) {
    console.error(
      '[PostsView] Erreur pendant l’enregistrement du brouillon :',
      err,
    )

    alert(
      'Une erreur est survenue pendant la création du brouillon. Consulte la console du navigateur.',
    )
  } finally {
    saving.value = false
  }
}

async function handleDelete(id: number) {
  if (!confirm('Delete this post?')) return
  await deletePost(id)
}



// ─── AI generation ────────────────────────────────────────────────────────────
const aiPrompt = ref('')

function normalizePublicImageUrl(value: unknown): string {
  if (typeof value !== 'string') {
    return ''
  }

  const imageUrl = value.trim()

  if (
    imageUrl.startsWith('https://') ||
    imageUrl.startsWith('http://')
  ) {
    return imageUrl
  }

  return ''
}

function buildPollinationsImageUrl(prompt: unknown): string {
  if (typeof prompt !== 'string' || !prompt.trim()) {
    return ''
  }

  return `https://image.pollinations.ai/prompt/${encodeURIComponent(prompt.trim())}`
}

function extractPublicGeneratedImage(result: any): string {
  const raw = result as Record<string, any>

  const generated =
    raw.generated && typeof raw.generated === 'object'
      ? raw.generated
      : {}

  const data =
    raw.data && typeof raw.data === 'object'
      ? raw.data
      : {}

  const resultNode =
    raw.result && typeof raw.result === 'object'
      ? raw.result
      : {}

  const urlCandidates: unknown[] = [
    generated.image_url,
    generated.imageUrl,
    generated.secure_url,
    generated.url,
    Array.isArray(generated.media_urls)
      ? generated.media_urls[0]
      : undefined,

    data.image_url,
    data.imageUrl,
    data.secure_url,
    data.url,
    Array.isArray(data.media_urls)
      ? data.media_urls[0]
      : undefined,

    resultNode.image_url,
    resultNode.imageUrl,
    resultNode.secure_url,
    resultNode.url,
    Array.isArray(resultNode.media_urls)
      ? resultNode.media_urls[0]
      : undefined,

    raw.image_url,
    raw.imageUrl,
    raw.secure_url,
    raw.url,
    Array.isArray(raw.media_urls)
      ? raw.media_urls[0]
      : undefined,

    raw.publication?.image_url,
    raw.post?.image_url,
  ]

  for (const candidate of urlCandidates) {
    const publicUrl = normalizePublicImageUrl(candidate)

    if (publicUrl) {
      return publicUrl
    }
  }

  const promptCandidates: unknown[] = [
    generated.image_prompt,
    generated.imagePrompt,
    data.image_prompt,
    data.imagePrompt,
    resultNode.image_prompt,
    resultNode.imagePrompt,
    raw.image_prompt,
    raw.imagePrompt,
    raw.publication?.image_prompt,
    raw.post?.image_prompt,
  ]

  for (const prompt of promptCandidates) {
    const pollinationsUrl = buildPollinationsImageUrl(prompt)

    if (pollinationsUrl) {
      return pollinationsUrl
    }
  }

  return buildPollinationsImageUrl(aiPrompt.value)
}

function handleGeneratedImageError(event: Event) {
  const image = event.target as HTMLImageElement

  console.error(
    '[SocialLink] Impossible de charger l’image :',
    image.src,
  )

  imageLoadError.value =
    'L’image n’a pas pu être chargée depuis son URL publique.'
}

async function generateAi() {
  if (!aiPrompt.value.trim()) return
  const result = await generateWithAi({ prompt: aiPrompt.value, platform: postForm.value.platform || undefined })
  if (!result) return

  // ── Normalize response shape ────────────────────────────────────────────
  // n8n may structure its response differently depending on the workflow node:
  //   Shape A: { generated: { content, image_url, ... } }   ← Laravel wrapper
  //   Shape B: { data: { content, image_url, ... } }        ← n8n data wrapper
  //   Shape C: { content, image_url, ... }                  ← flat root
  const raw = result as Record<string, unknown>
  const src: Record<string, unknown> =
    (raw.generated as Record<string, unknown> | undefined) ??
    (raw.data     as Record<string, unknown> | undefined) ??
    raw

  // ── Diagnostic log ──────────────────────────────────────────────────────
  console.group('[PostsView] generateAi — API Response')
  console.log('Raw result :', result)
  console.log('src node   :', src)
  console.log('Keys       :', Object.keys(src))
  console.groupEnd()

  // ── Content ─────────────────────────────────────────────────────────────
  const content = String(
    src.content ?? src.text ?? src.output ?? src.response ?? src.caption ?? src.body ?? ''
  ).trim()

  if (content && content !== '...') {
    const hashtags = Array.isArray(src.hashtags) ? (src.hashtags as string[]) : []
    postForm.value.body = hashtags.length
      ? content + '\n\n' + hashtags.join(' ')
      : content
  } else {
    console.warn('[SocialLink] AI: no content found. Keys present:', Object.keys(src))
  }

  // ── Title ───────────────────────────────────────────────────────────────
  const title = src.title
  if (typeof title === 'string' && title.trim()) {
    postForm.value.title = title.trim()
  }

  // ── Image publique uniquement ──────────────────────────────────────────
  const publicImageUrl = extractPublicGeneratedImage(result)

  if (publicImageUrl) {
    postForm.value.image_url = publicImageUrl
    imageLoadError.value = ''

    console.log(
      '[PostsView] URL publique utilisée pour l’image :',
      publicImageUrl,
    )
  } else {
    postForm.value.image_url = ''
    imageLoadError.value =
      'Aucune URL publique d’image n’a été trouvée dans la réponse.'
  }
}

// ─── Schedule modal ───────────────────────────────────────────────────────────
const schedulingPost = ref<Publication | null>(null)
const scheduleForm = ref({
    scheduled_at: '',
    social_account_id: ''
})
const scheduling     = ref(false)
type SocialAccountOption = {
  id: number
  provider?: string
  provider_name?: string
  platform?: string
  account_name?: string
  username?: string
  token_expires_at?: string | null
}

function socialAccountProvider(account: SocialAccountOption): string {
  return account.provider ?? account.platform ?? ''
}

function socialAccountName(account: SocialAccountOption): string {
  return (
    account.provider_name ??
    account.account_name ??
    account.username ??
    `Account ${account.id}`
  )
}

const socialAccounts = ref<SocialAccountOption[]>([])
const loadingAccounts = ref(false)

async function fetchSocialAccounts() {
  loadingAccounts.value = true

  try {
    const response = await apiClient.get(
      `/workspaces/${workspaceId.value}/social-accounts`
    )

    socialAccounts.value =
      response.data.data ??
      response.data.social_accounts ??
      response.data
  } catch (error) {
    console.error('Erreur chargement comptes sociaux :', error)
    socialAccounts.value = []
  } finally {
    loadingAccounts.value = false
  }
}

async function openSchedule(post: Publication) {
  schedulingPost.value = post

  const d = new Date(Date.now() + 3600_000)

  scheduleForm.value = {
    scheduled_at: d.toISOString().slice(0, 16),
    social_account_id: '',
  }

  await fetchSocialAccounts()

  if (socialAccounts.value.length === 1) {
    scheduleForm.value.social_account_id =
      String(socialAccounts.value[0].id)
  }
}

async function handleSchedule() {
  if (!schedulingPost.value) return

  if (!scheduleForm.value.social_account_id) {
    alert('Choisis un compte Instagram ou Facebook.')
    return
  }

  if (!scheduleForm.value.scheduled_at) {
    alert('Choisis une date et une heure.')
    return
  }

  scheduling.value = true

  try {
    const result = await schedulePost({
      publication_id: schedulingPost.value.id,
      social_account_id: Number(
        scheduleForm.value.social_account_id
      ),
      scheduled_at: new Date(
        scheduleForm.value.scheduled_at
      ).toISOString(),
    })

    if (!result) {
      alert('La programmation a échoué.')
      return
    }

    schedulingPost.value = null
    activeTab.value = 'scheduled'

    await fetchPublications()
  } finally {
    scheduling.value = false
  }
}

// ─── Publish-now modal ───────────────────────────────────────────────────────
const publishingPost = ref<Publication | null>(null)
const publishing = ref(false)
const publishErrorMessage = ref('')

const publishForm = ref({
  social_account_id: '',
})

const publishableAccounts = computed(() =>
  socialAccounts.value.filter((account) =>
    ['instagram', 'facebook'].includes(
      socialAccountProvider(account).toLowerCase()
    )
  )
)

async function openPublishModal(post: Publication) {
  publishingPost.value = post
  publishErrorMessage.value = ''
  publishForm.value.social_account_id = ''

  await fetchSocialAccounts()

  if (publishableAccounts.value.length === 0) {
    publishErrorMessage.value =
      'Connecte d’abord un compte Instagram ou Facebook.'
    return
  }

  if (publishableAccounts.value.length === 1) {
    publishForm.value.social_account_id = String(
      publishableAccounts.value[0].id
    )
  }
}


async function openRetryPublish(post: Publication) {
  publishingPost.value = post
  publishErrorMessage.value = ''
  publishForm.value.social_account_id = ''

  await fetchSocialAccounts()

  if (publishableAccounts.value.length === 0) {
    publishErrorMessage.value =
      'Connecte d’abord un compte Instagram ou Facebook.'
    return
  }

  const matchingAccount = publishableAccounts.value.find(
    (account) =>
      socialAccountProvider(account).toLowerCase() ===
      String(post.platform ?? '').toLowerCase(),
  )

  if (matchingAccount) {
    publishForm.value.social_account_id =
      String(matchingAccount.id)
  } else if (publishableAccounts.value.length === 1) {
    publishForm.value.social_account_id =
      String(publishableAccounts.value[0].id)
  }
}

async function handlePublishNow() {
  if (!publishingPost.value) return

  if (!publishForm.value.social_account_id) {
    publishErrorMessage.value =
      'Choisis le compte Instagram ou Facebook à utiliser.'
    return
  }

  publishing.value = true
  publishErrorMessage.value = ''

  try {
    const response = await apiClient.post(
      `/workspaces/${workspaceId.value}` +
        `/publications/${publishingPost.value.id}/publish`,
      {
        social_account_id: Number(
          publishForm.value.social_account_id
        ),
      }
    )

    alert(
      response.data?.message ??
        'La publication a été envoyée.'
    )

    publishingPost.value = null
    activeTab.value = 'all'

    await fetchPublications()
  } catch (error: any) {
    console.error(
      'Erreur de publication immédiate :',
      error.response?.data ?? error
    )

    publishErrorMessage.value =
      error.response?.data?.message ??
      'La publication a échoué.'
  } finally {
    publishing.value = false
  }
}

// ─── Improve modal ──────────────────────────────────────────────────────────
const improvingPost = ref<Publication | null>(null)
const improveForm = ref({ target: 'both' as 'caption'|'image'|'both', instruction: '' })

function openImprove(post: Publication) {
  improvingPost.value = post
  improveForm.value = { target: 'both', instruction: '' }
}

async function handleImprove() {
  if (!improvingPost.value) return
  const result = await improvePost(improvingPost.value.id, {
    target: improveForm.value.target,
    custom_instruction: improveForm.value.instruction,
  })

  // Close the modal only on success (no error set by useApi)
  if (!improveError.value && result?.success !== false) {
    improvingPost.value = null
    improveForm.value = { target: 'both', instruction: '' }
  }
}

// ─── Pagination ────────────────────────────────────────────────────────────────
async function loadMore() {
  await fetchPublications(postStore.currentPage + 1)
}

function formatDate(iso: string) {
  return new Date(iso).toLocaleString(undefined, { day:'numeric', month:'short', year:'numeric', hour:'2-digit', minute:'2-digit' })
}

onMounted(async () => {
  if (!workspaceId.value) {
    console.error(
      '[PostsView] Impossible de charger les publications : workspaceId invalide.',
    )
    return
  }

  console.log(
    '[PostsView] workspaceId envoyé au backend :',
    workspaceId.value,
  )

  await fetchPublications()
})
</script>
