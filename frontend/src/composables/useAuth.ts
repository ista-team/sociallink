/**
 * useAuth — Composable for authentication API calls.
 * The authStore is the source of truth for auth state;
 * this composable handles the HTTP layer only.
 */

import apiClient from '@/lib/apiClient'
import { useApi } from '@/composables/useApi'
import { useAuthStore } from '@/stores/authStore'
import type { AuthResponse, User } from '@/types'

export function useAuth() {
  const authStore = useAuthStore()
  const { loading, error, fieldErrors, execute } = useApi<AuthResponse>()
  const { loading: loadingUser, execute: executeUser } = useApi<{ user: User }>()

  async function register(payload: {
    name: string
    email: string
    password: string
    password_confirmation: string
  }) {
    const result = await execute(() => apiClient.post('/register', payload))
    if (result) {
      authStore.setAuth(result.user, result.token)
    }
    return result
  }

  async function login(payload: { email: string; password: string }) {
    const result = await execute(() => apiClient.post('/login', payload))
    if (result) {
      authStore.setAuth(result.user, result.token)
    }
    return result
  }

  async function logout() {
    await execute(() => apiClient.post('/logout'))
    authStore.clearAuth()
  }

  async function fetchCurrentUser() {
    const result = await executeUser(() => apiClient.get('/user'))
    if (result) {
      authStore.user = result.user
    }
    return result?.user ?? null
  }

  return {
    loading,
    loadingUser,
    error,
    fieldErrors,
    register,
    login,
    logout,
    fetchCurrentUser,
  }
}
