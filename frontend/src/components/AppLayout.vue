<template>
  <div class="app-layout">
    <!-- ─── Sidebar ──────────────────────────────────────────────────────────── -->
    <aside class="sidebar">
      <!-- Logo -->
      <router-link to="/dashboard" class="sidebar__logo">
        <div class="sidebar__logo-icon">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none">
            <path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z" fill="white"/>
          </svg>
        </div>
        <span class="sidebar__logo-text">SocialLink</span>
      </router-link>

      <!-- Main navigation -->
      <div class="sidebar__section">
        <div class="sidebar__section-label">Overview</div>
        <router-link
          v-for="item in mainNav"
          :key="item.to"
          :to="item.to"
          class="sidebar__nav-item"
          :class="{ active: isActive(item.to) }"
        >
          <component :is="item.icon" :size="16" />
          {{ item.label }}
        </router-link>
      </div>

      <!-- Workspace navigation -->
      <div class="sidebar__section" v-if="workspaceStore.activeWorkspace">
        <div class="sidebar__section-label">Workspace</div>
        <router-link
          v-for="item in workspaceNav"
          :key="item.name"
          :to="{ name: item.name, params: { workspaceId: workspaceStore.activeWorkspaceId } }"
          class="sidebar__nav-item"
          :class="{ active: route.name === item.name }"
        >
          <component :is="item.icon" :size="16" />
          {{ item.label }}
        </router-link>
      </div>

      <div style="flex:1;" />

      <!-- Workspace selector -->
      <div class="sidebar__workspace">
        <button class="workspace-selector" @click="$router.push('/workspaces')">
          <div class="workspace-avatar">{{ workspaceInitial }}</div>
          <div class="workspace-info">
            <div class="workspace-name">{{ workspaceName }}</div>
            <div class="workspace-role">Switch workspace</div>
          </div>
          <ChevronRight :size="14" style="color: var(--text-muted); flex-shrink:0;" />
        </button>

        <!-- Logout -->
        <button class="sidebar__nav-item sidebar__nav-logout" @click="handleLogout">
          <LogOut :size="16" />
          Log out
        </button>
      </div>
    </aside>

    <!-- ─── Right side ───────────────────────────────────────────────────────── -->
    <div class="main-content">
      <!-- Top header -->
      <header class="top-header">
        <div class="top-header__left">
          <div class="top-header__title">{{ pageTitle }}</div>
        </div>
        <div class="top-header__right">
          <slot name="header-actions" />
          <div class="header-avatar" :title="authStore.userName">
            {{ userInitial }}
          </div>
        </div>
      </header>

      <!-- Page content -->
      <div class="page-body">
        <slot />
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/authStore'
import { useWorkspaceStore } from '@/stores/workspaceStore'
import { useAuth } from '@/composables/useAuth'
import {
  LayoutDashboard,
  Briefcase,
  FileText,
  Clock,
  Zap,
  Share2,
  Target,
  ChevronRight,
  LogOut,
} from '@lucide/vue'

const props = defineProps<{
  pageTitle?: string
}>()

const route          = useRoute()
const router         = useRouter()
const authStore      = useAuthStore()
const workspaceStore = useWorkspaceStore()
const { logout }     = useAuth()

// ─── Navigation config ───────────────────────────────────────────────────────
const mainNav = [
  { to: '/dashboard',  label: 'Dashboard',  icon: LayoutDashboard },
  { to: '/workspaces', label: 'Workspaces', icon: Briefcase },
]

const workspaceNav = [
  { name: 'posts',            label: 'Posts',            icon: FileText },
  { name: 'schedule',         label: 'Schedule',         icon: Clock    },
  { name: 'brand-profile',    label: 'Brand Profile',    icon: Zap      },
  { name: 'social-accounts',  label: 'Social Accounts',  icon: Share2   },
  { name: 'content-strategy', label: 'Content Strategy', icon: Target   },
]

// ─── Computed helpers ────────────────────────────────────────────────────────
const workspaceName    = computed(() => workspaceStore.activeWorkspace?.name ?? 'No workspace')
const workspaceInitial = computed(() => (workspaceStore.activeWorkspace?.name?.[0] ?? '?').toUpperCase())
const userInitial      = computed(() => (authStore.userName?.[0] ?? '?').toUpperCase())

function isActive(to: string) {
  return route.path === to || route.path.startsWith(to + '/')
}

// ─── Logout ──────────────────────────────────────────────────────────────────
async function handleLogout() {
  await logout()
  router.push('/login')
}
</script>

<style scoped>
.sidebar__nav-logout {
  color: var(--text-muted);
  margin-top: 4px;
  font-size: 13px;
}
.sidebar__nav-logout:hover {
  color: var(--danger) !important;
  background: rgba(220,38,38,0.07) !important;
}
</style>
