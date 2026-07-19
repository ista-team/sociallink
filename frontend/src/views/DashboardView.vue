<template>
  <AppLayout page-title="Dashboard">
    <div class="animate-fade-in">
      <!-- Page header -->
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
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
          New Post
        </router-link>
      </div>

      <!-- Stats row -->
      <div class="grid-stats mb-24">
        <div
          v-for="stat in stats"
          :key="stat.label"
          class="stat-card"
        >
          <div class="stat-card__icon" :style="{ background: stat.iconBg }">
            <component :is="stat.icon" :size="18" :style="{ color: stat.iconColor }" />
          </div>
          <div class="stat-card__value">{{ stat.value }}</div>
          <div class="stat-card__label">{{ stat.label }}</div>
        </div>
      </div>

      <!-- Two-column content -->
      <div class="grid-2" style="align-items:start;">
        <!-- Recent posts -->
        <div>
          <div class="flex items-center justify-between mb-16">
            <h3 style="font-size:1rem;">Recent Posts</h3>
            <router-link
              v-if="workspaceStore.activeWorkspaceId"
              :to="{ name: 'posts', params: { workspaceId: workspaceStore.activeWorkspaceId } }"
              class="btn btn-ghost btn-sm"
            >View all →</router-link>
          </div>

          <!-- Loading -->
          <div v-if="loadingPosts" class="loading-overlay">
            <div class="spinner spinner-lg"></div>
          </div>

          <!-- Empty -->
          <div v-else-if="postStore.posts.length === 0" class="empty-state" style="padding:40px 20px;">
            <div class="empty-state__icon">
              <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="var(--accent-light)" stroke-width="2"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
            </div>
            <div class="empty-state__title">No posts yet</div>
            <div class="empty-state__desc">Create your first post to get started</div>
          </div>

          <!-- Post cards -->
          <div v-else style="display:flex; flex-direction:column; gap:12px;">
            <div
              v-for="post in recentPosts"
              :key="post.id"
              class="post-card"
            >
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

        <!-- Quick links / workspace overview -->
        <div>
          <div class="mb-16">
            <h3 style="font-size:1rem; margin-bottom:16px;">Quick Actions</h3>
            <div style="display:flex; flex-direction:column; gap:10px;">
              <router-link
                v-for="action in quickActions"
                :key="action.label"
                :to="action.to"
                class="card card-sm flex items-center gap-12"
                style="text-decoration:none; transition: border-color 0.15s, transform 0.15s;"
                @mouseenter="($event.currentTarget as HTMLElement).style.borderColor='rgba(139,92,246,0.4)'"
                @mouseleave="($event.currentTarget as HTMLElement).style.borderColor='var(--border)'"
              >
                <div class="stat-card__icon" :style="{ background: action.iconBg, width:'36px', height:'36px', borderRadius:'8px' }">
                  <component :is="action.icon" :size="16" :style="{ color: action.iconColor }" />
                </div>
                <div>
                  <div style="font-size:13.5px; font-weight:600; color: var(--text-heading);">{{ action.label }}</div>
                  <div style="font-size:12px; color: var(--text-muted); margin-top:2px;">{{ action.desc }}</div>
                </div>
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="var(--text-muted)" stroke-width="2" style="margin-left:auto; flex-shrink:0;"><polyline points="9 18 15 12 9 6"/></svg>
              </router-link>
            </div>
          </div>

          <!-- Workspace switcher card -->
          <div>
            <h3 style="font-size:1rem; margin-bottom:16px;">Your Workspaces</h3>
            <div v-if="workspaceStore.workspaces.length === 0" class="card card-sm text-muted text-sm" style="text-align:center;">
              No workspaces yet —
              <router-link to="/workspaces" style="color:var(--accent-light);">create one</router-link>
            </div>
            <div v-else style="display:flex; flex-direction:column; gap:8px;">
              <div
                v-for="ws in workspaceStore.workspaces"
                :key="ws.id"
                class="card card-sm flex items-center gap-10"
                :style="{ borderColor: ws.id === workspaceStore.activeWorkspaceId ? 'var(--accent)' : 'var(--border)', cursor:'pointer' }"
                @click="workspaceStore.setActiveWorkspace(ws.id)"
              >
                <div class="workspace-avatar" style="width:28px;height:28px;font-size:11px;">{{ ws.name[0].toUpperCase() }}</div>
                <div class="flex-1">
                  <div style="font-size:13px; font-weight:600; color:var(--text-heading);">{{ ws.name }}</div>
                  <div v-if="ws.description" class="text-xs text-muted">{{ ws.description }}</div>
                </div>
                <div v-if="ws.id === workspaceStore.activeWorkspaceId">
                  <div class="dot dot-success"></div>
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
import { useRouter } from 'vue-router'
import AppLayout from '@/components/AppLayout.vue'
import { useAuthStore } from '@/stores/authStore'
import { useWorkspaceStore } from '@/stores/workspaceStore'
import { usePostStore } from '@/stores/postStore'
import { useWorkspaces } from '@/composables/useWorkspaces'
import { usePosts } from '@/composables/usePosts'
import type { Platform } from '@/types'

const authStore      = useAuthStore()
const workspaceStore = useWorkspaceStore()
const postStore      = usePostStore()
const router         = useRouter()
const { fetchWorkspaces } = useWorkspaces()

// Inline SVG components
const SvgFile  = { template: '<svg :width="size" :height="size" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>', props:{size:{default:16}} }
const SvgClock = { template: '<svg :width="size" :height="size" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>', props:{size:{default:16}} }
const SvgCheck = { template: '<svg :width="size" :height="size" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>', props:{size:{default:16}} }
const SvgZap   = { template: '<svg :width="size" :height="size" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>', props:{size:{default:16}} }
const SvgShare = { template: '<svg :width="size" :height="size" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>', props:{size:{default:16}} }
const SvgTarget= { template: '<svg :width="size" :height="size" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/></svg>', props:{size:{default:16}} }

// ─── Greeting ────────────────────────────────────────────────────────────────
const greeting  = computed(() => {
  const h = new Date().getHours()
  if (h < 12) return 'morning'
  if (h < 17) return 'afternoon'
  return 'evening'
})
const firstName = computed(() => authStore.userName.split(' ')[0] || 'there')

// ─── Stats ────────────────────────────────────────────────────────────────────
const stats = computed(() => [
  {
    label: 'Total Posts',
    value: postStore.total,
    icon: SvgFile,
    iconBg: 'rgba(139,92,246,0.15)',
    iconColor: 'var(--accent-light)',
  },
  {
    label: 'Scheduled',
    value: postStore.scheduled.length,
    icon: SvgClock,
    iconBg: 'rgba(59,130,246,0.15)',
    iconColor: 'var(--info)',
  },
  {
    label: 'Published',
    value: postStore.published.length,
    icon: SvgCheck,
    iconBg: 'rgba(16,185,129,0.15)',
    iconColor: 'var(--success)',
  },
  {
    label: 'Workspaces',
    value: workspaceStore.workspaces.length,
    icon: SvgZap,
    iconBg: 'rgba(245,158,11,0.15)',
    iconColor: 'var(--warning)',
  },
])

// ─── Quick actions ────────────────────────────────────────────────────────────
const quickActions = computed(() => {
  const wid = workspaceStore.activeWorkspaceId
  if (!wid) return []
  return [
    { label: 'Create & Schedule Post',  desc: 'Write and schedule for any platform',   to: { name: 'posts',            params: { workspaceId: wid } }, icon: SvgFile,   iconBg: 'rgba(139,92,246,0.15)', iconColor: 'var(--accent-light)' },
    { label: 'View Schedule',           desc: 'See upcoming scheduled posts',          to: { name: 'schedule',         params: { workspaceId: wid } }, icon: SvgClock,  iconBg: 'rgba(59,130,246,0.15)',  iconColor: 'var(--info)' },
    { label: 'Connected Accounts',      desc: 'Manage your social accounts',           to: { name: 'social-accounts',  params: { workspaceId: wid } }, icon: SvgShare,  iconBg: 'rgba(16,185,129,0.15)',  iconColor: 'var(--success)' },
    { label: 'Content Strategy',        desc: 'Define pillars, tone & frequency',      to: { name: 'content-strategy', params: { workspaceId: wid } }, icon: SvgTarget, iconBg: 'rgba(245,158,11,0.15)', iconColor: 'var(--warning)' },
  ]
})

// ─── Recent posts ─────────────────────────────────────────────────────────────
const recentPosts  = computed(() => postStore.posts.slice(0, 5))
const loadingPosts = computed(() => false)

// ─── Helpers ──────────────────────────────────────────────────────────────────
function timeAgo(iso: string): string {
  const diff = Date.now() - new Date(iso).getTime()
  const m = Math.floor(diff / 60000)
  if (m < 1)   return 'just now'
  if (m < 60)  return `${m}m ago`
  const h = Math.floor(m / 60)
  if (h < 24)  return `${h}h ago`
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
