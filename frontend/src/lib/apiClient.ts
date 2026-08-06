/**
 * Secure Axios client for the SocialLink Laravel API.
 *
 * Rules:
 * - Uses one Axios instance for normal and AI requests.
 * - Reads the Laravel API URL from VITE_API_URL.
 * - Adds the Sanctum Bearer token automatically.
 * - Redirects to login on 401.
 * - Keeps Laravel 422 validation errors available to the caller.
 */

import axios from 'axios'
import type {
  AxiosError,
  AxiosInstance,
  AxiosResponse,
  InternalAxiosRequestConfig,
} from 'axios'

import router from '@/router'

// ─── API URL ──────────────────────────────────────────────────────────────────

const API_URL = import.meta.env.VITE_API_URL as string

if (!API_URL) {
  throw new Error(
    '[SocialLink] VITE_API_URL is not defined.\n' +
      'Add it to frontend/.env.local, for example:\n' +
      'VITE_API_URL=http://localhost:8000/api',
  )
}

// ─── Shared interceptors ──────────────────────────────────────────────────────

function attachAuthToken(
  config: InternalAxiosRequestConfig,
): InternalAxiosRequestConfig {
  const token = localStorage.getItem('auth_token')

  if (token) {
    config.headers.Authorization = `Bearer ${token}`
  }

  return config
}

function handleRequestError(error: AxiosError) {
  return Promise.reject(error)
}

async function handleResponseError(error: AxiosError) {
  const status = error.response?.status

  if (status === 401) {
    localStorage.removeItem('auth_token')

    if (router.currentRoute.value.name !== 'login') {
      await router.push({ name: 'login' })
    }
  }

  return Promise.reject(error)
}

// ─── Main Axios client ────────────────────────────────────────────────────────

const apiClient: AxiosInstance = axios.create({
  baseURL: API_URL,

  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  },

  timeout: 120_000,

  /*
   * Keep this false when authentication uses a Bearer token.
   * It avoids unnecessary cookie-based CORS requirements.
   */
  withCredentials: false,
})

// ─── Request interceptor ──────────────────────────────────────────────────────

apiClient.interceptors.request.use(
  attachAuthToken,
  handleRequestError,
)

// ─── Response interceptor ─────────────────────────────────────────────────────

apiClient.interceptors.response.use(
  (response: AxiosResponse) => response,
  handleResponseError,
)

// ─── AI client ────────────────────────────────────────────────────────────────

/**
 * AI requests use the same configured client.
 *
 * This prevents:
 * - different base URLs;
 * - missing auth headers;
 * - inconsistent CORS behavior;
 * - duplicate interceptors.
 */
export function getAiClient(): AxiosInstance {
  return apiClient
}

export default apiClient