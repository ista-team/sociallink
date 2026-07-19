<template>
  <AppLayout :page-title="`Schedule — ${workspaceStore.activeWorkspace?.name ?? ''}`">
    <div class="animate-fade-in">
      <div class="page-header">
        <div>
          <div class="page-title">Schedule</div>
          <div class="page-subtitle">Upcoming and past scheduled posts</div>
        </div>
      </div>

      <!-- Loading -->
      <div v-if="loading" class="loading-overlay"><div class="spinner spinner-lg"></div></div>

      <!-- Error -->
      <div v-else-if="error" class="alert alert-error mb-16">{{ error }}</div>

      <!-- Empty -->
      <div v-else-if="scheduled.length === 0" class="empty-state">
        <div class="empty-state__icon">
          <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="var(--accent-light)" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
        </div>
        <div class="empty-state__title">No scheduled posts</div>
        <div class="empty-state__desc">Go to Posts, create a draft, then schedule it for a future time.</div>
        <router-link :to="{ name: 'posts', params: { workspaceId } }" class="btn btn-primary">Go to Posts</router-link>
      </div>

      <!-- Timeline -->
      <div v-else>
        <div
          v-for="(group, date) in groupedPosts"
          :key="date"
          style="margin-bottom: 28px;"
        >
          <div class="section-title" style="margin-bottom:12px;">{{ date }}</div>
          <div style="display:flex; flex-direction:column; gap:10px;">
            <div
              v-for="sp in group"
              :key="sp.id"
              class="card card-sm flex items-start gap-16"
            >
              <!-- Time -->
              <div style="min-width: 56px; text-align:center;">
                <div style="font-size:1rem; font-weight:700; color:var(--text-heading);">{{ formatTime(sp.scheduled_at) }}</div>
                <div class="text-xs text-muted">{{ formatAmPm(sp.scheduled_at) }}</div>
              </div>

              <!-- Divider line -->
              <div style="width:2px; align-self:stretch; background: var(--border); border-radius:2px; flex-shrink:0;"></div>

              <!-- Content -->
              <div class="flex-1">
                <div class="flex items-center gap-8 mb-8">
                  <span v-if="sp.publication?.platform" :class="['platform-badge', sp.publication.platform]">
                    {{ platformLabel(sp.publication.platform) }}
                  </span>
                  <span :class="['badge', `badge-${sp.status}`]">{{ sp.status }}</span>
                </div>
                <div class="post-card__body" style="font-size:13.5px;">
                  {{ sp.publication?.body ?? '—' }}
                </div>
              </div>

              <!-- Actions -->
              <div class="flex gap-6" v-if="sp.status === 'pending'">
                <button
                  class="btn btn-danger btn-sm"
                  @click="handleCancel(sp.id, sp.publication_id)"
                  :disabled="cancelling === sp.id"
                >
                  <span v-if="cancelling === sp.id" class="spinner" style="width:12px;height:12px;"></span>
                  <span v-else>Cancel</span>
                </button>
              </div>
            </div>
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
import { usePostStore } from '@/stores/postStore'
import { usePosts } from '@/composables/usePosts'
import type { ScheduledPost, Platform } from '@/types'

const route          = useRoute()
const workspaceStore = useWorkspaceStore()
const postStore      = usePostStore()
const workspaceId    = computed(() => Number(route.params.workspaceId))
const { loading, error, fetchPublications, cancelScheduledPost } = usePosts(workspaceId.value)

const cancelling = ref<number | null>(null)

// Derive scheduled posts from the publication store (each has scheduled_post relation)
const scheduled = computed(() =>
  postStore.posts
    .filter((p) => p.status === 'scheduled' && p.scheduled_post)
    .map((p) => p.scheduled_post!)
    .sort((a, b) => new Date(a.scheduled_at).getTime() - new Date(b.scheduled_at).getTime())
)

// Group by date
const groupedPosts = computed(() => {
  const groups: Record<string, ScheduledPost[]> = {}
  for (const sp of scheduled.value) {
    const key = new Date(sp.scheduled_at).toLocaleDateString(undefined, { weekday:'long', day:'numeric', month:'long' })
    if (!groups[key]) groups[key] = []
    groups[key].push(sp)
  }
  return groups
})

async function handleCancel(scheduledId: number, publicationId: number) {
  if (!confirm('Cancel this scheduled post?')) return
  cancelling.value = scheduledId
  await cancelScheduledPost(scheduledId, publicationId)
  cancelling.value = null
}

const platformLabels: Record<Platform, string> = {
  facebook:'Facebook', instagram:'Instagram', twitter:'Twitter/X',
  linkedin:'LinkedIn', tiktok:'TikTok', youtube:'YouTube', pinterest:'Pinterest',
}
function platformLabel(p: Platform) { return platformLabels[p] ?? p }

function formatTime(iso: string) {
  return new Date(iso).toLocaleTimeString(undefined, { hour:'2-digit', minute:'2-digit', hour12: false })
}
function formatAmPm(iso: string) {
  return new Date(iso).toLocaleTimeString(undefined, { hour:'numeric', hour12: true }).split(' ')[1] ?? ''
}

onMounted(() => fetchPublications())
</script>
