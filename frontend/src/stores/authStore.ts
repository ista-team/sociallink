/**
 * authStore — Global authentication state.
 *
 * Persists token to localStorage so the session survives page refreshes.
 * The Axios client reads from localStorage directly (not from this store)
 * to avoid circular dependency issues.
 */

import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import type { User } from '@/types'

export const useAuthStore = defineStore('auth', () => {
  // ─── State ─────────────────────────────────────────────────────────────────
  const user  = ref<User | null>(null)
  const token = ref<string | null>(localStorage.getItem('auth_token'))

  // ─── Getters ───────────────────────────────────────────────────────────────
  const isAuthenticated = computed(() => !!token.value)
  const userName        = computed(() => user.value?.name ?? '')

  // ─── Actions ───────────────────────────────────────────────────────────────
  function setAuth(newUser: User, newToken: string) {
    user.value  = newUser
    token.value = newToken
    localStorage.setItem('auth_token', newToken)
  }

  function clearAuth() {
    user.value  = null
    token.value = null
    localStorage.removeItem('auth_token')
  }

  return {
    user,
    token,
    isAuthenticated,
    userName,
    setAuth,
    clearAuth,
  }
})
