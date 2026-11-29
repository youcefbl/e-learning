import { BookOpen } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { Badge } from '@/components/ui/badge'
import { formatDuration } from '@/lib/format'
import type { CourseCard as Course } from '@/lib/types'

export function CourseCard({ course, to }: { course: Course; to: string }) {
  const { t } = useTranslation()
  return (
    <li className="group relative flex flex-col overflow-hidden rounded-lg border bg-card transition-shadow hover:shadow-md">
      <div className="aspect-video bg-primary-soft">
        {course.cover_url ? (
          <img src={course.cover_url} alt="" loading="lazy" className="size-full object-cover" />
        ) : (
          <div aria-hidden className="grid grid-cols-1 size-full place-items-center text-primary">
            <BookOpen className="size-10" strokeWidth={1.5} />
          </div>
        )}
      </div>
      <div className="flex flex-1 flex-col gap-2 p-4">
        <div className="flex flex-wrap gap-2">
          <Badge className="bg-primary-soft text-primary">{t(`course.level.${course.level}`)}</Badge>
          {course.status !== 'published' && <StatusBadge status={course.status} />}
        </div>
        <h3 className="line-clamp-2 text-lg font-semibold">
          <Link to={to} className="after:absolute after:inset-0 focus-visible:outline-none">
            <bdi>{course.title}</bdi>
          </Link>
        </h3>
        {course.teacher && <p className="text-sm text-muted-foreground">{course.teacher.name}</p>}
        <p className="mt-auto text-sm text-muted-foreground">
          {t('course.lessons', { count: course.lessons_count })}
          {course.duration_seconds > 0 && ` · ${formatDuration(course.duration_seconds)}`}
        </p>
      </div>
    </li>
  )
}

const STATUS_CLASS: Record<string, string> = {
  draft: 'bg-muted text-muted-foreground',
  review: 'bg-warning-soft text-warning',
  published: 'bg-success-soft text-success',
  archived: 'bg-destructive-soft text-destructive',
}

export function StatusBadge({ status }: { status: Course['status'] }) {
  const { t } = useTranslation()
  return <Badge className={STATUS_CLASS[status]}>{t(`course.status.${status}`)}</Badge>
}
