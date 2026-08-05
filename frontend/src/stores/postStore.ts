/**
 * postStore — Global publication state for the active workspace.
 *
 * Manages a paginated list of publications and exposes filtered views
 * by post status (Draft, Scheduled, Published, Failed).
 */

import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import type { Publication, PostStatus, PaginatedResponse } from '@/types'

export const usePostStore = defineStore('post', () => {
  // ─── State ─────────────────────────────────────────────────────────────────
  const posts       = ref<Publication[]>([])
  const currentPage = ref(1)
  const lastPage    = ref(1)
  const total       = ref(0)

  // ─── Getters — filtered by status ──────────────────────────────────────────
  const drafts     = computed(() => posts.value.filter((p) => p.status === 'draft'))
  const scheduled  = computed(() => posts.value.filter((p) => p.status === 'scheduled'))
  const published  = computed(() => posts.value.filter((p) => p.status === 'published'))
  const failed     = computed(() => posts.value.filter((p) => p.status === 'failed'))
  const hasMore    = computed(() => currentPage.value < lastPage.value)

  function byStatus(status: PostStatus) {
    return posts.value.filter((p) => p.status === status)
  }

  // ─── Actions ───────────────────────────────────────────────────────────────
  function setPagination(response: PaginatedResponse<Publication>) {
    posts.value       = response.data
    currentPage.value = response.current_page
    lastPage.value    = response.last_page
    total.value       = response.total
  }

  function addPost(post: Publication) {
    posts.value.unshift(post)
    total.value++
  }

  function updatePost(updated: Publication) {
    const idx = posts.value.findIndex((p) => p.id === updated.id)
    if (idx !== -1) {
      // Merge so local reactive fields not included in the response are preserved.
      // Also sync body ← content and media_urls ← image_url if the server
      // returns the computed accessor fields but not the raw DB columns.
      const merged = { ...posts.value[idx], ...updated }
      if (updated.content && !updated.body) merged.body = updated.content
      if (updated.image_url && (!updated.media_urls || updated.media_urls.length === 0)) {
        merged.media_urls = [updated.image_url]
      }
      posts.value[idx] = merged
    }
  }

  function updatePostStatus(id: number, status: PostStatus) {
    const post = posts.value.find((p) => p.id === id)
    if (post) {
      post.status = status
    }
  }

  function removePost(id: number) {
    posts.value = posts.value.filter((p) => p.id !== id)
    total.value = Math.max(0, total.value - 1)
  }

  function reset() {
    posts.value       = []
    currentPage.value = 1
    lastPage.value    = 1
    total.value       = 0
  }

  return {
    posts,
    currentPage,
    lastPage,
    total,
    drafts,
    scheduled,
    published,
    failed,
    hasMore,
    byStatus,
    setPagination,
    addPost,
    updatePost,
    updatePostStatus,
    removePost,
    reset,
  }
})
