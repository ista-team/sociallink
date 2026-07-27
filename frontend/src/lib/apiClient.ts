/**
 * Secure Axios client for the SocialLink Laravel API.
 *
 * Rules enforced here:
 * - Base URL is read from VITE_API_URL — the frontend has zero knowledge of
 *   n8n or any other internal service URL.
 * - The Sanctum Bearer token is injected from localStorage on every request
 *   via a request interceptor.
 * - 401 responses auto-clear the token and redirect to /login so stale
 *   sessions are never silently retried.
 * - 422 (Laravel validation) errors are passed through as-is so the calling
 *   composable can surface field-level errors.
 */

import axios from 'axios'
import type { AxiosInstance, InternalAxiosRequestConfig, AxiosResponse, AxiosError } from 'axios'
import router from '@/router'

// ─── Validate that the environment variable exists ────────────────────────────
const API_URL = import.meta.env.VITE_API_URL as string

if (!API_URL) {
  throw new Error(
    '[sociallink] VITE_API_URL is not defined in your .env.local file.\n' +
    'Copy .env.example to .env.local and set the value.',
  )
}

// ─── Create the Axios instance ────────────────────────────────────────────────
const apiClient: AxiosInstance = axios.create({
  baseURL: API_URL,
  headers: {
    'Content-Type': 'application/json',
    Accept: 'application/json',
  },
  // 30-second default timeout — sufficient for most API calls
  timeout: 30_000,
})

/**
 * Fully-configured Axios client for long-running AI generation requests.
 * Uses a 2-minute timeout since n8n AI inference can take 15–60+ seconds.
 * Includes the same auth and error interceptors as the default apiClient.
 */
export function getAiClient(): AxiosInstance {
  const client = axios.create({
    baseURL: API_URL,
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
    },
    timeout: 120_000,
  })
  client.interceptors.request.use(
    (config: InternalAxiosRequestConfig) => {
      const token = localStorage.getItem('auth_token')
      if (token) {
        config.headers.Authorization = `Bearer ${token}`
      }
      return config
    },
    (error: AxiosError) => Promise.reject(error),
  )
  client.interceptors.response.use(
    (response: AxiosResponse) => response,
    async (error: AxiosError) => {
      if (error.response?.status === 401) {
        localStorage.removeItem('auth_token')
        await router.push({ name: 'login' })
      }
      return Promise.reject(error)
    },
  )
  return client
}

// ─── Request interceptor — attach Bearer token ────────────────────────────────
apiClient.interceptors.request.use(
  (config: InternalAxiosRequestConfig) => {
    const token = localStorage.getItem('auth_token')
    if (token) {
      config.headers.Authorization = `Bearer ${token}`
    }
    return config
  },
  (error: AxiosError) => Promise.reject(error),
)

// ─── Response interceptor — handle global errors ─────────────────────────────
apiClient.interceptors.response.use(
  (response: AxiosResponse) => response,
  async (error: AxiosError) => {
    const status = error.response?.status

    if (status === 401) {
      // Token expired or invalid — clear state and force re-login
      localStorage.removeItem('auth_token')
      // Use Vue Router to navigate without a full page reload
      await router.push({ name: 'login' })
    }

    // For all other errors (400, 422, 500…) — let the composable handle them
    return Promise.reject(error)
  },
)

export default apiClient
