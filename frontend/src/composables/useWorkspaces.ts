/**
 * useWorkspaces — Composable for Workspace API calls.
 * Reads/writes the workspaceStore after every successful call.
 */

import apiClient from '@/lib/apiClient'
import { useApi } from '@/composables/useApi'
import { useWorkspaceStore } from '@/stores/workspaceStore'
import type { Workspace } from '@/types'

export function useWorkspaces() {
  const workspaceStore = useWorkspaceStore()
  const { loading, error, fieldErrors, execute } = useApi<Workspace[]>()
  const { execute: executeSingle } = useApi<{ message: string; workspace: Workspace }>()

  async function fetchWorkspaces() {
    const result = await execute(() => apiClient.get('/workspaces'))
    if (result) {
      workspaceStore.setWorkspaces(result)
    }
    return result
  }

  async function createWorkspace(payload: { name: string; description?: string }) {
    const result = await executeSingle(() => apiClient.post('/workspaces', payload))
    if (result) {
      workspaceStore.addWorkspace(result.workspace)
    }
    return result?.workspace ?? null
  }

  async function updateWorkspace(
    id: number,
    payload: { name: string; description?: string },
  ) {
    const result = await executeSingle(() => apiClient.put(`/workspaces/${id}`, payload))
    if (result) {
      workspaceStore.updateWorkspace(result.workspace)
    }
    return result?.workspace ?? null
  }

  async function deleteWorkspace(id: number) {
    const { execute: executeDelete } = useApi<{ message: string }>()
    const result = await executeDelete(() => apiClient.delete(`/workspaces/${id}`))
    if (result) {
      workspaceStore.removeWorkspace(id)
    }
    return !!result
  }

  return {
    loading,
    error,
    fieldErrors,
    fetchWorkspaces,
    createWorkspace,
    updateWorkspace,
    deleteWorkspace,
  }
}
