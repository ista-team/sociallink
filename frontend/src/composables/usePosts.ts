/**
 * usePosts — Composable for Publication and Scheduling API calls.
 *
 * Key rule: The frontend NEVER sets a post status to 'scheduled', 'published',
 * or 'failed' directly. It only creates drafts and calls schedule().
 * All status transitions come from the API response.
 */

import apiClient from '@/lib/apiClient'
import { getAiClient } from '@/lib/apiClient'
import { useApi } from '@/composables/useApi'
import { usePostStore } from '@/stores/postStore'
import type {
  Publication,
  ScheduledPost,
  PaginatedResponse,
  AiGeneratePayload,
  AiGenerateResponse,
} from '@/types'

export function usePosts(workspaceId: number) {
  const postStore = usePostStore()
  const { loading, error, fieldErrors, execute } = useApi<PaginatedResponse<Publication>>()
  const { execute: executeSingle } = useApi<{ message: string; publication: Publication }>()
  const { execute: executeSchedule } = useApi<{ message: string; scheduled_post: ScheduledPost }>()
  const { loading: loadingAi, error: aiError, execute: executeAi } = useApi<AiGenerateResponse>()
  const { loading: publishing, error: publishError, execute: executePublish } = useApi<{ message: string; publication: Publication }>()
  const { loading: improving, error: improveError, execute: executeImprove } = useApi<{
    success: boolean
    message: string
    title?: string
    content?: string
    image_url?: string
    publication?: Publication
    post?: Publication
    improvements?: { title?: string; content?: string; caption?: string; image_url?: string }
    improved?: { title?: string; content?: string; image_url?: string }
  }>()

  const base = `/workspaces/${workspaceId}`

  // ─── Publications ─────────────────────────────────────────────────────────

  async function fetchPublications(page = 1) {
    const result = await execute(() => apiClient.get(`${base}/publications`, { params: { page } }))
    if (result) {
      postStore.setPagination(result)
    }
    return result
  }

  async function createDraft(payload: {
    body: string
    title?: string
    platform?: string
    social_account_id?: number
    content_strategy_id?: number
    media_urls?: string[]
  }) {
    // Enforces the rule: only 'draft' status is allowed on creation
    const result = await executeSingle(() =>
      apiClient.post(`${base}/publications`, { ...payload, status: 'draft' }),
    )
    if (result) {
      postStore.addPost(result.publication)
    }
    return result?.publication ?? null
  }

  async function updatePost(
    id: number,
    payload: Partial<Pick<Publication, 'body' | 'title' | 'media_urls' | 'platform'>>,
  ) {
    const result = await executeSingle(() =>
      apiClient.put(`${base}/publications/${id}`, payload),
    )
    if (result) {
      postStore.updatePost(result.publication)
    }
    return result?.publication ?? null
  }

  async function deletePost(id: number) {
    const { execute: executeDelete } = useApi<{ message: string }>()
    const result = await executeDelete(() =>
      apiClient.delete(`${base}/publications/${id}`),
    )
    if (result) {
      postStore.removePost(id)
    }
    return !!result
  }

  // ─── Publishing ───────────────────────────────────────────────────────────
  // Sends the publish request to Laravel → Laravel proxies to n8n.

  async function publishPost(id: number) {
    const result = await executePublish(() =>
      apiClient.post(`${base}/publications/${id}/publish`),
    )
    if (result) {
      postStore.updatePost(result.publication)
    }
    return result?.publication ?? null
  }

  // ─── Improve Post ─────────────────────────────────────────────────────────
  // Sends improvement request to Laravel → Laravel proxies to n8n.

  async function improvePost(id: number, payload: {
    target: 'caption' | 'image' | 'both'
    custom_instruction?: string
  }) {
    const result = await executeImprove(() =>
      apiClient.post(`${base}/publications/${id}/improve`, payload),
    )
    if (result) {
      const updatedFromResponse: Publication | undefined = result.post ?? result.publication
      const fallbackContent = result.content ?? result.improved?.content ?? result.improvements?.content
      const fallbackTitle = result.title ?? result.improved?.title ?? result.improvements?.title
      const fallbackImage = result.image_url ?? result.improved?.image_url ?? result.improvements?.image_url

      const updated: Publication | undefined = updatedFromResponse ?? {
        id,
        workspace_id: Number(workspaceId),
        title: fallbackTitle ?? null,
        body: fallbackContent ?? '',
        content: fallbackContent ?? '',
        media_urls: fallbackImage ? [fallbackImage] : [],
        image_url: fallbackImage ?? null,
        platform: null,
        status: 'draft',
        published_at: null,
        platform_post_id: null,
        social_account_id: null,
        content_strategy_id: null,
        ai_generated: false,
        ai_prompt: null,
        metadata: null,
        created_at: new Date().toISOString(),
        updated_at: new Date().toISOString(),
      }

      if (updated.content && !updated.body) {
        updated.body = updated.content
      }
      if (updated.image_url && (!updated.media_urls || updated.media_urls.length === 0)) {
        updated.media_urls = [updated.image_url]
      }
      postStore.updatePost(updated)
    }
    return result ?? null
  }

  // ─── Scheduling ───────────────────────────────────────────────────────────
  // Sends the schedule request to Laravel — does NOT block the UI.
  // Laravel enqueues a DispatchToN8nJob that fires at the correct time.
  // The frontend is never told about n8n.

  async function schedulePost(payload: {
    publication_id: number
    social_account_id: number
    scheduled_at: string // ISO 8601 datetime string
  }) {
    const result = await executeSchedule(() =>
      apiClient.post(`${base}/scheduled-posts`, payload),
    )
    if (result) {
      // Update the local publication status to 'scheduled'
      postStore.updatePostStatus(payload.publication_id, 'scheduled')
    }
    return result?.scheduled_post ?? null
  }

  async function cancelScheduledPost(scheduledPostId: number, publicationId: number) {
    const { execute: executeCancel } = useApi<{ message: string }>()
    const result = await executeCancel(() =>
      apiClient.delete(`${base}/scheduled-posts/${scheduledPostId}`),
    )
    if (result) {
      postStore.updatePostStatus(publicationId, 'draft')
    }
    return !!result
  }

  // ─── AI Generation ────────────────────────────────────────────────────────
  // Sends the generation request to Laravel. Laravel proxies to n8n.
  // The frontend has zero knowledge of n8n's existence.

  async function generateWithAi(payload: AiGeneratePayload) {
    const aiClient = getAiClient()
    return await executeAi(() =>
      aiClient.post(`${base}/ai/generate`, payload),
    )
  }

  async function improveText(payload: {
    text: string
    instruction?: string
    platform?: string
  }) {
    const aiClient = getAiClient()
    return await executeAi(() =>
      aiClient.post(`${base}/ai/improve`, payload),
    )
  }

  return {
    loading,
    loadingAi,
    publishing,
    improving,
    error,
    aiError,
    publishError,
    improveError,
    fieldErrors,
    fetchPublications,
    createDraft,
    updatePost,
    deletePost,
    publishPost,
    improvePost,
    schedulePost,
    cancelScheduledPost,
    generateWithAi,
    improveText,
  }
}