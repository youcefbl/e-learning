import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar'
import type { User } from '@/lib/types'
import { cn } from '@/lib/utils'

export const initials = (name: string) =>
  name
    .trim()
    .split(/\s+/)
    .slice(0, 2)
    .map((p) => p.charAt(0).toUpperCase())
    .join('')

export function UserAvatar({ user, className }: { user: Pick<User, 'name' | 'avatar_url'>; className?: string }) {
  return (
    <Avatar className={cn('size-9', className)}>
      {user.avatar_url && <AvatarImage src={user.avatar_url} alt="" />}
      <AvatarFallback className="bg-primary-soft text-sm font-semibold text-primary">{initials(user.name)}</AvatarFallback>
    </Avatar>
  )
}
