// ─── Post lifecycle statuses ───────────────────────────────────────────────────
// These mirror the values stored/returned by the Laravel API.
// The Vue app never writes statuses directly (except 'draft') — transitions
// happen through the scheduling workflow and n8n webhook callbacks.
export type PostStatus = 'draft' | 'scheduled' | 'published' | 'failed' | 'cancelled'

// ─── Supported social platforms ────────────────────────────────────────────────
export type Platform =
  | 'facebook'
  | 'instagram'
  | 'twitter'
  | 'linkedin'
  | 'tiktok'
  | 'youtube'
  | 'pinterest'

// ─── Auth ──────────────────────────────────────────────────────────────────────
export interface User {
  id: number
  name: string
  email: string
  email_verified_at: string | null
  created_at: string
  updated_at: string
}

export interface AuthResponse {
  message: string
  user: User
  token: string
}

// ─── Workspace ─────────────────────────────────────────────────────────────────
export interface Workspace {
  id: number
  user_id: number
  name: string
  description: string | null
  created_at: string
  updated_at: string
}

// ─── Brand Profile ─────────────────────────────────────────────────────────────
export interface BrandProfile {
  id: number
  workspace_id: number
  brand_name: string
  industry: string | null
  website: string | null
  products_services: string | null
  target_audience: string | null
  brand_tone: string | null
  language: string | null
  country: string | null
  brand_colors: string[] | null
  logo_url: string | null
  ai_summary: string | null
  created_at: string
  updated_at: string
}

// ─── Social Account ────────────────────────────────────────────────────────────
export interface SocialAccount {
  id: number
  user_id: number
  workspace_id: number | null
  provider: string
  provider_user_id: string
  provider_name: string | null
  provider_email: string | null
  avatar: string | null
  token_expires_at: string | null
  metadata: Record<string, unknown> | null
  created_at: string
  updated_at: string
}
  // access_token and refresh_token are intentionally excluded:
  // they are $hidden on the Laravel model and must never reach the frontend.


// ─── Content Strategy ──────────────────────────────────────────────────────────
export interface ContentStrategy {
  id: number
  workspace_id: number
  name: string
  objectives: string | null
  content_pillars: string[] | null
  posting_frequency: string | null
  platforms: Platform[] | null
  content_types: string[] | null
  hashtags: string[] | null
  notes: string | null
  is_active: boolean
  created_at: string
  updated_at: string
}

// ─── Publication ───────────────────────────────────────────────────────────────
export interface Publication {
  id: number
  workspace_id: number
  social_account_id: number | null
  content_strategy_id: number | null
  title: string | null
  body: string
  // Computed accessors appended by Laravel ($appends):
  //   content   → mirrors body (getContentAttribute)
  //   image_url → mirrors media_urls[0] (getImageUrlAttribute)
  content?: string | null
  image_url?: string | null
  media_urls: string[] | null
  platform: Platform | null
  status: PostStatus
  published_at: string | null
  platform_post_id: string | null
  ai_generated: boolean
  ai_prompt: string | null
  metadata: Record<string, unknown> | null
  created_at: string
  updated_at: string
  // Optional eager-loaded relations
  social_account?: SocialAccount
  content_strategy?: ContentStrategy
  scheduled_post?: ScheduledPost
}

// ─── Scheduled Post ────────────────────────────────────────────────────────────
export interface ScheduledPost {
  id: number
  workspace_id: number
  publication_id: number
  social_account_id: number | null
  scheduled_at: string
  status: 'pending' | 'dispatched' | 'published' | 'failed' | 'cancelled'
  n8n_execution_id: string | null
  error_message: string | null
  retry_count: number
  created_at: string
  updated_at: string
  publication?: Publication
  social_account?: SocialAccount
}

// ─── AI Generation ─────────────────────────────────────────────────────────────
export interface AiGeneratePayload {
  prompt: string
  platform?: Platform
  content_type?: 'post' | 'caption' | 'story' | 'thread' | 'reel'
  tone?: string
  include_hashtags?: boolean
  language?: string
  save_as_draft?: boolean
}

export interface AiGenerateResponse {
  message: string
  generated: {
    content: string
    hashtags?: string[]
    [key: string]: unknown
  }
  publication?: Publication
}

// ─── Laravel Pagination ────────────────────────────────────────────────────────
export interface PaginatedResponse<T> {
  data: T[]
  current_page: number
  last_page: number
  per_page: number
  total: number
  from: number
  to: number
}

// ─── Generic API Error ─────────────────────────────────────────────────────────
export interface ApiValidationError {
  message: string
  errors: Record<string, string[]>
}
