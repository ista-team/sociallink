<template>
  <AppLayout page-title="Dashboard">
    <div class="animate-fade-in">

      <!-- ─── Page header ─────────────────────────────────────────────────── -->
      <div class="page-header">
        <div>
          <div class="page-title">Good {{ greeting }}, {{ firstName }} 👋</div>
          <div class="page-subtitle">Here's what's happening across your workspaces</div>
        </div>
        <router-link
          v-if="workspaceStore.activeWorkspaceId"
          :to="{ name: 'posts', params: { workspaceId: workspaceStore.activeWorkspaceId } }"
          class="btn btn-primary"
        >
          <PlusCircle :size="15" />
          New Post
        </router-link>
      </div>

      <!-- ─── Stats row ────────────────────────────────────────────────────── -->
      <div class="grid-stats mb-24">
        <div v-for="stat in stats" :key="stat.label" class="stat-card">
          <div class="stat-icon-badge">
            <component :is="stat.icon" :size="20" />
          </div>
          <div class="stat-card__value">{{ stat.value }}</div>
          <div class="stat-card__label">{{ stat.label }}</div>
        </div>
      </div>

      <!-- ─── Two-column layout ────────────────────────────────────────────── -->
      <div class="grid-2" style="align-items:start; gap:20px;">

        <!-- Left: Recent Posts -->
        <div>
          <div class="flex items-center justify-between mb-16">
            <div class="section-heading">Recent Posts</div>
            <router-link
              v-if="workspaceStore.activeWorkspaceId"
              :to="{ name: 'posts', params: { workspaceId: workspaceStore.activeWorkspaceId } }"
              class="btn btn-ghost btn-sm"
              style="color: var(--accent-light); font-size:12px;"
            >View all →</router-link>
          </div>

          <!-- Loading -->
          <div v-if="loadingPosts" class="loading-overlay">
            <div class="spinner spinner-lg"></div>
          </div>

          <!-- Empty state -->
          <div v-else-if="postStore.posts.length === 0" class="empty-state" style="padding:48px 20px;">
            <div class="empty-state__icon">
              <FolderOpen :size="28" color="var(--accent-light)" :stroke-width="1.75" />
            </div>
            <div class="empty-state__title">No posts yet</div>
            <div class="empty-state__desc">Create your first post to get started</div>
          </div>

          <!-- Post cards -->
          <div v-else style="display:flex; flex-direction:column; gap:12px;">
            <div v-for="post in recentPosts" :key="post.id" class="post-card">
              <div class="post-card__header">
                <div class="post-card__meta">
                  <span v-if="post.platform" :class="['platform-badge', post.platform]">
                    {{ platformLabel(post.platform) }}
                  </span>
                  <span :class="['badge', `badge-${post.status}`]">{{ post.status }}</span>
                </div>
                <span class="text-xs text-muted">{{ timeAgo(post.created_at) }}</span>
              </div>
              <div class="post-card__body">{{ post.body }}</div>
              <div class="post-card__footer">
                <span class="text-xs text-muted">
                  {{ post.ai_generated ? '✨ AI Generated' : '✍️ Manual' }}
                </span>
              </div>
            </div>
          </div>
        </div>

        <!-- Right: Quick Actions + Workspaces -->
        <div style="display:flex; flex-direction:column; gap:24px;">

          <!-- Quick Actions -->
          <div>
            <div class="section-heading mb-16">Quick Actions</div>
            <div style="display:flex; flex-direction:column; gap:8px;">
              <router-link
                v-for="action in quickActions"
                :key="action.label"
                :to="action.to"
                class="quick-action-card"
              >
                <div class="qa-icon-wrap">
                  <component :is="action.icon" :size="17" />
                </div>
                <div style="flex:1; min-width:0;">
                  <div style="font-size:13.5px; font-weight:600; color:var(--text-heading);">{{ action.label }}</div>
                  <div style="font-size:12px; color:var(--text-muted); margin-top:1px;">{{ action.desc }}</div>
                </div>
                <ChevronRight class="qa-chevron" :size="15" />
              </router-link>
            </div>
          </div>

          <!-- Workspaces -->
          <div>
            <div class="section-heading mb-16">Your Workspaces</div>

            <div v-if="workspaceStore.workspaces.length === 0" class="empty-state" style="padding:36px 16px;">
              <div class="empty-state__icon">
                <Layers :size="26" color="var(--accent-light)" :stroke-width="1.75" />
              </div>
              <div class="empty-state__title" style="font-size:0.9rem;">No workspaces yet</div>
              <div class="empty-state__desc">
                <router-link to="/workspaces" style="color:var(--accent-light);">Create your first workspace</router-link>
              </div>
            </div>

            <div v-else style="display:flex; flex-direction:column; gap:8px;">
              <div
                v-for="ws in workspaceStore.workspaces"
                :key="ws.id"
                class="card card-sm flex items-center gap-12"
                :class="{ 'workspace-card-active': ws.id === workspaceStore.activeWorkspaceId }"
                style="cursor:pointer; transition:all 200ms ease;"
                @click="workspaceStore.setActiveWorkspace(ws.id)"
              >
                <div class="workspace-avatar" style="width:30px;height:30px;font-size:11px;">
                  {{ ws.name[0].toUpperCase() }}
                </div>
                <div class="flex-1">
                  <div style="font-size:13px; font-weight:600; color:var(--text-heading);">{{ ws.name }}</div>
                  <div v-if="ws.description" class="text-xs text-muted">{{ ws.description }}</div>
                </div>
                <div v-if="ws.id === workspaceStore.activeWorkspaceId" style="display:flex; align-items:center; gap:5px;">
                  <div class="dot dot-success"></div>
                  <span style="font-size:11px; color:var(--success); font-weight:600;">Active</span>
                </div>
              </div>
            </div>
          </div>

        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script setup lang="ts">
import { computed, onMounted } from 'vue'
import AppLayout from '@/components/AppLayout.vue'
import { useAuthStore } from '@/stores/authStore'
import { useWorkspaceStore } from '@/stores/workspaceStore'
import { usePostStore } from '@/stores/postStore'
import { useWorkspaces } from '@/composables/useWorkspaces'
import { usePosts } from '@/composables/usePosts'
import type { Platform } from '@/types'
import {
  BarChart3,
  Clock,
  CheckCircle2,
  Layers,
  PlusCircle,
  PenSquare,
  CalendarDays,
  Share2,
  Target,
  ChevronRight,
  FolderOpen,
} from '@lucide/vue'

const authStore      = useAuthStore()
const workspaceStore = useWorkspaceStore()
const postStore      = usePostStore()
const { fetchWorkspaces } = useWorkspaces()

// ─── Greeting ─────────────────────────────────────────────────────────────────
const greeting  = computed(() => {
  const h = new Date().getHours()
  if (h < 12) return 'morning'
  if (h < 17) return 'afternoon'
  return 'evening'
})
const firstName = computed(() => authStore.userName.split(' ')[0] || 'there')

// ─── Stats ────────────────────────────────────────────────────────────────────
const stats = computed(() => [
  { label: 'Total Posts',  value: postStore.total,                 icon: BarChart3     },
  { label: 'Scheduled',    value: postStore.scheduled.length,      icon: Clock         },
  { label: 'Published',    value: postStore.published.length,      icon: CheckCircle2  },
  { label: 'Workspaces',   value: workspaceStore.workspaces.length, icon: Layers       },
])

// ─── Quick actions ────────────────────────────────────────────────────────────
const quickActions = computed(() => {
  const wid = workspaceStore.activeWorkspaceId
  if (!wid) return []
  return [
    { label: 'Create & Schedule Post', desc: 'Write and schedule for any platform',  to: { name: 'posts',            params: { workspaceId: wid } }, icon: PenSquare    },
    { label: 'View Schedule',          desc: 'See upcoming scheduled posts',          to: { name: 'schedule',         params: { workspaceId: wid } }, icon: CalendarDays },
    { label: 'Connected Accounts',     desc: 'Manage your social accounts',           to: { name: 'social-accounts',  params: { workspaceId: wid } }, icon: Share2       },
    { label: 'Content Strategy',       desc: 'Define pillars, tone & frequency',      to: { name: 'content-strategy', params: { workspaceId: wid } }, icon: Target       },
  ]
})

// ─── Recent posts ─────────────────────────────────────────────────────────────
const recentPosts  = computed(() => postStore.posts.slice(0, 5))
const loadingPosts = computed(() => false)

// ─── Helpers ──────────────────────────────────────────────────────────────────
function timeAgo(iso: string): string {
  const diff = Date.now() - new Date(iso).getTime()
  const m = Math.floor(diff / 60000)
  if (m < 1)  return 'just now'
  if (m < 60) return `${m}m ago`
  const h = Math.floor(m / 60)
  if (h < 24) return `${h}h ago`
  return `${Math.floor(h / 24)}d ago`
}

const platformLabels: Record<Platform, string> = {
  facebook: 'Facebook', instagram: 'Instagram', twitter: 'Twitter/X',
  linkedin: 'LinkedIn', tiktok: 'TikTok', youtube: 'YouTube', pinterest: 'Pinterest',
}
function platformLabel(p: Platform) { return platformLabels[p] ?? p }

// ─── Data loading ─────────────────────────────────────────────────────────────
onMounted(async () => {
  await fetchWorkspaces()
  if (workspaceStore.activeWorkspaceId) {
    const { fetchPublications } = usePosts(workspaceStore.activeWorkspaceId)
    await fetchPublications()
  }
})
</script>

<style scoped>
/* Stat icon badge */
.stat-icon-badge {
  width: 44px;
  height: 44px;
  border-radius: 12px;
  background: rgba(16, 185, 129, 0.10);
  border: 1px solid rgba(16, 185, 129, 0.18);
  display: flex;
  align-items: center;
  justify-content: center;
  color: #059669;
  margin-bottom: 8px;
  transition: background 200ms ease;
}

.stat-card:hover .stat-icon-badge {
  background: rgba(16, 185, 129, 0.18);
}
</style>
