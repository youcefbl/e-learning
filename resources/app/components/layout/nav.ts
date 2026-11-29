import { BookOpen, Home, MessageCircle, UserRound, Video, type LucideIcon } from 'lucide-react'
import type { User } from '@/lib/types'

export interface NavItem {
  to: string
  label: string // translation key
  icon: LucideIcon
  end?: boolean
}

/** Same items for the phone bottom bar and the desktop side bar. */
export function navFor(user: User | null): NavItem[] {
  const teacher = user?.roles.includes('teacher')
  return [
    { to: '/', label: 'nav.home', icon: Home, end: true },
    { to: '/courses', label: teacher ? 'nav.my_courses' : 'nav.courses', icon: BookOpen },
    { to: '/live', label: 'nav.live', icon: Video },
    { to: '/messages', label: 'nav.messages', icon: MessageCircle },
    { to: '/account', label: 'nav.account', icon: UserRound },
  ]
}
