/**
 * workspaceStore — Global workspace state.
 *
 * Tracks the full list of workspaces and the currently active workspace.
 * The active workspace ID is persisted so navigation refreshes don't
 * lose context.
 */

import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import type { Workspace } from '@/types'

const ACTIVE_WORKSPACE_KEY = 'active_workspace_id'

export const useWorkspaceStore = defineStore('workspace', () => {
  // ─── State ─────────────────────────────────────────────────────────────────
  const workspaces        = ref<Workspace[]>([])
  const activeWorkspaceId = ref<number | null>(
    Number(localStorage.getItem(ACTIVE_WORKSPACE_KEY)) || null,
  )

  // ─── Getters ───────────────────────────────────────────────────────────────
  const activeWorkspace = computed<Workspace | null>(() =>
    workspaces.value.find((w) => w.id === activeWorkspaceId.value) ?? null,
  )

  const hasWorkspaces = computed(() => workspaces.value.length > 0)

  // ─── Actions ───────────────────────────────────────────────────────────────
  function setWorkspaces(list: Workspace[]) {
    workspaces.value = list

    // If there is no active workspace yet but we have workspaces, default to
    // the first one so the UI is never in a "nothing selected" limbo.
    if (!activeWorkspaceId.value && list.length > 0) {
      setActiveWorkspace(list[0].id)
    }
  }

  function setActiveWorkspace(id: number) {
    activeWorkspaceId.value = id
    localStorage.setItem(ACTIVE_WORKSPACE_KEY, String(id))
  }

  function addWorkspace(workspace: Workspace) {
    workspaces.value.push(workspace)
  }

  function updateWorkspace(updated: Workspace) {
    const idx = workspaces.value.findIndex((w) => w.id === updated.id)
    if (idx !== -1) {
      workspaces.value[idx] = updated
    }
  }

  function removeWorkspace(id: number) {
    workspaces.value = workspaces.value.filter((w) => w.id !== id)

    // If the deleted workspace was active, switch to the first remaining one
    if (activeWorkspaceId.value === id) {
      const next = workspaces.value[0] ?? null
      activeWorkspaceId.value = next?.id ?? null
      if (next) {
        localStorage.setItem(ACTIVE_WORKSPACE_KEY, String(next.id))
      } else {
        localStorage.removeItem(ACTIVE_WORKSPACE_KEY)
      }
    }
  }

  function reset() {
    workspaces.value        = []
    activeWorkspaceId.value = null
    localStorage.removeItem(ACTIVE_WORKSPACE_KEY)
  }

  return {
    workspaces,
    activeWorkspaceId,
    activeWorkspace,
    hasWorkspaces,
    setWorkspaces,
    setActiveWorkspace,
    addWorkspace,
    updateWorkspace,
    removeWorkspace,
    reset,
  }
})
