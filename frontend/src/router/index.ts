import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '@/stores/authStore'

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    // ─── Public ──────────────────────────────────────────────────────────────
    {
      path: '/login',
      name: 'login',
      component: () => import('@/views/auth/LoginView.vue'),
      meta: { requiresAuth: false },
    },
    {
      path: '/register',
      name: 'register',
      component: () => import('@/views/auth/RegisterView.vue'),
      meta: { requiresAuth: false },
    },

    // ─── Protected ───────────────────────────────────────────────────────────
    {
      path: '/',
      redirect: '/dashboard',
    },
    {
      path: '/dashboard',
      name: 'dashboard',
      component: () => import('@/views/DashboardView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/workspaces',
      name: 'workspaces',
      component: () => import('@/views/WorkspacesView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/workspaces/:workspaceId',
      meta: { requiresAuth: true },
      children: [
        {
          path: 'posts',
          name: 'posts',
          component: () => import('@/views/PostsView.vue'),
        },
        {
          path: 'schedule',
          name: 'schedule',
          component: () => import('@/views/ScheduleView.vue'),
        },
        {
          path: 'brand-profile',
          name: 'brand-profile',
          component: () => import('@/views/BrandProfileView.vue'),
        },
        {
          path: 'social-accounts',
          name: 'social-accounts',
          component: () => import('@/views/SocialAccountsView.vue'),
        },
        {
          path: 'content-strategy',
          name: 'content-strategy',
          component: () => import('@/views/ContentStrategyView.vue'),
        },
      ],
    },

    // ─── 404 ─────────────────────────────────────────────────────────────────
    {
      path: '/:pathMatch(.*)*',
      name: 'not-found',
      component: () => import('@/views/NotFoundView.vue'),
    },
  ],
})

// ─── Navigation Guard ─────────────────────────────────────────────────────────
router.beforeEach((to) => {
  const authStore = useAuthStore()

  // Extract auth_token from URL query parameters if present (e.g. from OAuth callback redirects)
  const searchParams = new URLSearchParams(window.location.search)
  const rawToken = searchParams.get('auth_token') || (to.query.auth_token as string)
  if (rawToken) {
    localStorage.setItem('auth_token', rawToken)
    authStore.token = rawToken
  }

  if (to.meta.requiresAuth && !authStore.isAuthenticated) {
    return { name: 'login' }
  }

  if (!to.meta.requiresAuth && authStore.isAuthenticated) {
    // Prevent logged-in users from hitting /login or /register
    return { name: 'dashboard' }
  }
})

export default router
