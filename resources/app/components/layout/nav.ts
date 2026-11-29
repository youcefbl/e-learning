import { BookOpen, Home, MessageCircle, UserRound, Video, type LucideIcon } from 'lucide-react'
import type { User } from '@/lib/types'

export interface NavItem {
  to: string
  label: string // translation key
  /** Shorter label for the phone bottom bar (five items share 320 px); `label` stays the accessible name. */
  short?: string
  icon: LucideIcon
  end?: boolean
  badge?: 'messages'
}

/** Same items for the phone bottom bar and the desktop side bar. */
export function navFor(user: User | null): NavItem[] {
  const teacher = user?.roles.includes('teacher')
  // Office staff only use the app for the support inbox.
  const officeOnly = !!user && !teacher && !user.roles.includes('student')
  if (officeOnly)
    return [
      { to: '/', label: 'nav.home', icon: Home, end: true },
      { to: '/messages', label: 'nav.messages', icon: MessageCircle, badge: 'messages' },
      { to: '/account', label: 'nav.account', icon: UserRound },
    ]
  return [
    { to: '/', label: 'nav.home', icon: Home, end: true },
    { to: '/courses', label: teacher ? 'nav.my_courses' : 'nav.courses', short: 'nav.courses', icon: BookOpen },
    { to: '/live', label: 'nav.live', icon: Video },
    { to: '/messages', label: 'nav.messages', icon: MessageCircle, badge: 'messages' },
    { to: '/account', label: 'nav.account', icon: UserRound },
  ]
}
