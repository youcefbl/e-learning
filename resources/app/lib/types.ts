export type Locale = 'ar' | 'fr' | 'en'

export type Role = 'admin' | 'staff' | 'teacher' | 'student'

export interface User {
  id: number
  name: string
  email: string
  phone: string | null
  avatar_url: string | null
  locale: Locale
  timezone: string
  email_verified: boolean
  two_factor_enabled: boolean
  roles: Role[]
  permissions?: string[]
  can_open_admin: boolean
  created_at: string
}

export interface AppConfig {
  name: string
  default_locale: Locale
  locales: { code: Locale; name: string; dir: 'rtl' | 'ltr' }[]
  registration_open: boolean
  support: { email: string | null; phone: string | null }
  currency: string
  timezone: string
  mobile: { min_version: string; latest_version: string }
  features: { online_payment: boolean; live_classes: boolean; messages: boolean; push: boolean }
  /** Cloudflare Turnstile site key; null = no bot check. */
  turnstile_site_key: string | null
  realtime: { key: string; host: string; port: number; scheme: 'http' | 'https' }
}

export type LoginResult =
  | { two_factor: true; challenge: string }
  | { two_factor: false; user: User; token?: string }

export type CourseLevel = 'beginner' | 'intermediate' | 'advanced' | 'all'
export type CourseStatus = 'draft' | 'review' | 'published' | 'archived'
export type LessonType = 'text' | 'video' | 'pdf' | 'mixed'
export type Translated<T = string> = Partial<Record<Locale, T>>

export interface Paginated<T> {
  data: T[]
  meta: { next_cursor: string | null; prev_cursor: string | null; per_page: number; path: string }
  links: { next: string | null; prev: string | null }
}

export interface CourseCard {
  id: number
  slug: string
  title: string
  summary: string | null
  level: CourseLevel
  language: Locale
  status: CourseStatus
  cover_url: string | null
  duration_seconds: number
  lessons_count: number
  teacher?: { id: number; name: string; avatar_url: string | null }
  published_at: string | null
}

export interface CourseDetail extends CourseCard {
  description: string | null
  outcomes: string[]
  teachers: { id: number; name: string; avatar_url: string | null }[]
  modules: {
    id: number
    title: string
    lessons: { id: number; title: string; type: LessonType; duration_seconds: number; is_preview: boolean }[]
  }[]
}

export interface MediaItem {
  id: number
  uuid: string
  name: string
  mime: string
  size: number
  kind: 'video' | 'pdf' | 'image' | 'file'
  status: 'pending' | 'ready' | 'failed'
  url?: string
}

export interface TeacherLesson {
  id: number
  module_id: number
  title: string
  type: LessonType
  body: string | null
  transcript: string | null
  duration_seconds: number
  is_preview: boolean
  /** Students read the PDF only in the app's viewer (no download). */
  pdf_view_only: boolean
  sort: number
  video: MediaItem | null
  pdf: MediaItem | null
  resources: { id: number; title: string; media: MediaItem }[]
}

export interface TeacherCourse {
  id: number
  slug: string
  title: Translated
  summary: Translated
  description: Translated
  outcomes: Translated<string[]>
  level: CourseLevel
  language: Locale
  status: CourseStatus
  review_note: string | null
  cover: MediaItem | null
  duration_seconds: number
  lessons_count: number
  submitted_at: string | null
  published_at: string | null
  updated_at: string
  modules: { id: number; title: string; sort: number; lessons: TeacherLesson[] }[]
}

export interface OutlineLesson {
  id: number
  title: string
  type: LessonType
  has_video: boolean
  duration_seconds: number
  is_preview: boolean
  locked: boolean
  completed: boolean
  position_seconds: number
}

export interface EnrollmentInfo {
  status: 'active' | 'completed' | 'cancelled'
  source: 'subscription' | 'staff'
  progress_percent: number
  last_lesson: { id: number; title: string } | null
  /** Where "Continue" goes: the last lesson, or the next one not completed. */
  resume_lesson?: { id: number; title: string } | null
  last_activity_at: string | null
  completed_at: string | null
}

export interface Outline {
  course: { id: number; slug: string; title: string; language: Locale }
  access: { can_learn: boolean; can_enroll: boolean; reason: 'not_enrolled' | 'subscription_required' | 'subscription_expired' | null; is_teacher: boolean }
  enrollment: EnrollmentInfo | null
  modules: { id: number; title: string; lessons: OutlineLesson[] }[]
}

export interface LessonView {
  id: number
  title: string
  type: LessonType
  body: string | null
  transcript: string | null
  duration_seconds: number
  is_preview: boolean
  /** Signed link, valid 10 minutes (expires_in seconds): fetch the lesson again when it fails. */
  video: { url: string; mime: string; expires_in: number } | null
  /** No link: GET /lessons/{id}/pdf gives the student's stamped copy. */
  pdf: { name: string; size: number; view_only: boolean } | null
  /** Shown moving over the video: name, last phone digits, reference code. */
  watermark: string | null
  resources: { id: number; title: string; size: number; mime: string }[]
  module: { id: number; title: string }
  course: { id: number; slug: string; title: string; language: Locale }
  prev_id: number | null
  next_id: number | null
  position: { index: number | null; total: number }
  progress: { position_seconds: number; completed: boolean }
}

export interface PlanInfo {
  id: number
  name: string
  description: string | null
  price: number
  duration_months: number
  monthly_price: number
  scope: 'all' | 'selected'
  courses: { id: number; slug: string; title: string }[]
}

export interface HomeData {
  continue: { course: CourseCard; progress_percent: number; last_lesson: { id: number; title: string } | null; resume_lesson?: { id: number; title: string } | null }[]
  subscription: { plan: string; status: string; paid_until: string; days_left: number } | null
  pending_subscription: { plan: string } | null
  next_live_class: LiveClassItem | null
  stats: { enrolled: number; completed: number }
}

export type LiveState = 'pending_link' | 'upcoming' | 'open' | 'live' | 'ended' | 'cancelled' | 'failed'

export interface LiveClassItem {
  id: number
  title: string
  description: string | null
  provider: 'zoom' | 'google' | 'fake'
  starts_at: string
  ends_at: string
  opens_at: string
  duration_minutes: number
  state: LiveState
  can_join: boolean
  /** Why this student can't join; the class stays visible. */
  access?: 'not_in_group' | 'subscription_required' | 'subscription_expired' | null
  cancel_reason: string | null
  course?: { id: number; slug: string; title: string }
  group?: { id: number; name: string }
  teacher?: { id: number; name: string }
  is_teacher: boolean
  sync?: { state: 'pending' | 'synced' | 'failed'; error: string | null; account: string | null; capacity: number | null; participants: number | null }
  attendance_count?: number
}

export interface ConversationItem {
  id: number
  type: 'group' | 'support'
  title: string | null
  subtitle: string | null
  status: 'open' | 'resolved'
  unread: number
  last_message: { body: string | null; user: string | null; created_at: string } | null
  last_read_message_id?: number
  can_moderate?: boolean
}

export interface ChatMessage {
  id: number
  conversation_id: number
  client_uuid: string
  body: string | null
  deleted: boolean
  edited: boolean
  attachment: { id: number } | null
  user: { id: number; name: string; avatar_url: string | null; role: string | null } | null
  created_at: string
  /** Client-only: optimistic messages before the server confirms. */
  pending?: 'sending' | 'failed'
}

export interface NotificationItem {
  id: string
  type: string
  data: Record<string, unknown> & { url?: string; title?: string }
  read: boolean
  created_at: string
}
