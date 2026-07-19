<template>
  <div class="app-layout">
    <!-- ─── Sidebar ─────────────────────────────────────────────────────────── -->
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

      <!-- Workspace selector -->
      <div class="sidebar__workspace">
        <button class="workspace-selector" @click="$router.push('/workspaces')">
          <div class="workspace-avatar">
            {{ workspaceInitial }}
          </div>
          <div class="workspace-info">
            <div class="workspace-name">{{ workspaceName }}</div>
            <div class="workspace-role">Switch workspace</div>
          </div>
          <SvgChevronRight :size="14" style="color: var(--text-muted); flex-shrink:0;" />
        </button>

        <!-- Logout -->
        <button class="sidebar__nav-item" style="margin-top:6px; color: var(--text-muted);" @click="handleLogout">
          <SvgLogOut :size="16" />
          Log out
        </button>
      </div>
    </aside>

    <!-- ─── Right side ────────────────────────────────────────────────────────── -->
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

// ─── Inline micro SVG components (no external dependency) ──────────────────────
const SvgHome       = { template: '<svg :width="size" :height="size" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>', props: { size: { default: 16 } } }
const SvgLayout     = { template: '<svg :width="size" :height="size" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>', props: { size: { default: 16 } } }
const SvgFileText   = { template: '<svg :width="size" :height="size" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>', props: { size: { default: 16 } } }
const SvgClock      = { template: '<svg :width="size" :height="size" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>', props: { size: { default: 16 } } }
const SvgZap        = { template: '<svg :width="size" :height="size" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>', props: { size: { default: 16 } } }
const SvgShare2     = { template: '<svg :width="size" :height="size" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>', props: { size: { default: 16 } } }
const SvgTarget     = { template: '<svg :width="size" :height="size" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/></svg>', props: { size: { default: 16 } } }
const SvgChevronRight = { template: '<svg :width="size" :height="size" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>', props: { size: { default: 16 } } }
const SvgLogOut     = { template: '<svg :width="size" :height="size" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>', props: { size: { default: 16 } } }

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
  { to: '/dashboard',   label: 'Dashboard',   icon: SvgHome },
  { to: '/workspaces',  label: 'Workspaces',  icon: SvgLayout },
]

const workspaceNav = [
  { name: 'posts',            label: 'Posts',            icon: SvgFileText },
  { name: 'schedule',         label: 'Schedule',         icon: SvgClock },
  { name: 'brand-profile',    label: 'Brand Profile',    icon: SvgZap },
  { name: 'social-accounts',  label: 'Social Accounts',  icon: SvgShare2 },
  { name: 'content-strategy', label: 'Content Strategy', icon: SvgTarget },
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
