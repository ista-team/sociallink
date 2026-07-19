/**
 * useApi — Generic composable that wraps every Axios call.
 *
 * Provides:
 * - Reactive loading / error / data state
 * - Field-level validation error extraction (Laravel 422 format)
 * - A clean execute() function that callers await
 *
 * Usage:
 *   const { data, loading, error, fieldErrors, execute } = useApi<Workspace[]>()
 *   await execute(() => apiClient.get('/workspaces'))
 */

import { ref } from 'vue'
import type { Ref } from 'vue'
import type { AxiosError, AxiosResponse } from 'axios'
import type { ApiValidationError } from '@/types'

export interface UseApiReturn<T> {
  /** The unwrapped response data */
  data: Ref<T | null>
  /** True while the request is in-flight */
  loading: Ref<boolean>
  /** Generic error message (non-422) */
  error: Ref<string | null>
  /** Field-level validation errors from Laravel 422 responses */
  fieldErrors: Ref<Record<string, string[]>>
  /** Trigger the request. Resolves to the data or null on error. */
  execute: (request: () => Promise<AxiosResponse<T>>) => Promise<T | null>
  /** Manually reset state */
  reset: () => void
}

export function useApi<T = unknown>(): UseApiReturn<T> {
  const data       = ref<T | null>(null) as Ref<T | null>
  const loading    = ref(false)
  const error      = ref<string | null>(null)
  const fieldErrors = ref<Record<string, string[]>>({})

  function reset() {
    data.value        = null
    loading.value     = false
    error.value       = null
    fieldErrors.value = {}
  }

  async function execute(request: () => Promise<AxiosResponse<T>>): Promise<T | null> {
    loading.value     = true
    error.value       = null
    fieldErrors.value = {}

    try {
      const response = await request()
      data.value = response.data
      return response.data
    } catch (err: unknown) {
      const axiosError = err as AxiosError<ApiValidationError>

      if (axiosError.response) {
        const status = axiosError.response.status

        if (status === 422 && axiosError.response.data?.errors) {
          // Laravel validation errors — expose field-level messages
          fieldErrors.value = axiosError.response.data.errors
          error.value = axiosError.response.data.message ?? 'Validation failed.'
        } else {
          // Other HTTP errors (403, 404, 500…)
          const message =
            (axiosError.response.data as { message?: string })?.message ??
            `Error ${status}`
          error.value = message
        }
      } else if (axiosError.code === 'ECONNABORTED') {
        error.value = 'The request timed out. Please check your connection.'
      } else {
        error.value = 'An unexpected network error occurred.'
      }

      return null
    } finally {
      loading.value = false
    }
  }

  return { data, loading, error, fieldErrors, execute, reset }
}
