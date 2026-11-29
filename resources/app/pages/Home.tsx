import { useQuery } from '@tanstack/react-query'
import { BookOpen, CalendarClock, CreditCard, ExternalLink, Headset } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { LiveClassCard, NextClassBanner } from '@/components/live/LiveClassCard'
import { PageHeader } from '@/components/common/PageHeader'
import { ProgressBar } from '@/components/common/Progress'
import { EmptyState, ErrorState, ListSkeleton } from '@/components/common/States'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { get } from '@/lib/api'
import { hasRole, useAuth } from '@/lib/auth'
import { useBadges } from '@/hooks/use-badges'
import { openExternal } from '@/native/external'
import { apiOrigin } from '@/native/platform'
import { formatDate, isolate } from '@/lib/format'
import type { HomeData } from '@/lib/types'
import { cn } from '@/lib/utils'

function SubscriptionCard({ data }: { data: HomeData }) {
  const { t } = useTranslation()
  const s = data.subscription
  return (
    <section aria-labelledby="h-sub" className="flex flex-col gap-3 rounded-lg border bg-card p-5">
      <h2 id="h-sub" className="font-semibold">
        {t('home.subscription')}
      </h2>
      {s ? (
        <>
          <div className="flex flex-wrap items-center gap-2">
            <span className="text-lg font-semibold">{s.plan}</span>
            <Badge className={cn(s.days_left <= 7 ? 'bg-warning-soft text-warning' : 'bg-success-soft text-success')}>
              {s.status === 'cancelled' ? t('subscription.status.cancelled') : t('subscription.status.active')}
            </Badge>
          </div>
          <p className="text-muted-foreground">{t('subscription.paid_until', { date: formatDate(s.paid_until) })}</p>
          {s.days_left <= 7 && <p className="text-sm font-medium text-warning">{t('subscription.days_left', { count: s.days_left })}</p>}
          <Button asChild variant="outline" className="w-fit">
            <Link to="/subscription">{t('subscription.manage')}</Link>
          </Button>
        </>
      ) : (
        <EmptyState
          icon={CreditCard}
          title={data.pending_subscription ? t('subscription.pending_title') : t('home.no_subscription')}
          body={data.pending_subscription ? t('subscription.pending_body') : t('home.no_subscription_body')}
          action={
            <Button asChild variant="outline">
              <Link to="/subscription">{t('subscription.see_plans')}</Link>
            </Button>
          }
          className="border-none p-0 py-4"
        />
      )}
    </section>
  )
}

function StudentHome() {
  const { t } = useTranslation()
  const home = useQuery({ queryKey: ['home'], queryFn: () => get<HomeData>('/home') })

  if (home.isPending) return <ListSkeleton rows={3} />
  if (home.isError) return <ErrorState onRetry={() => home.refetch()} />
  const d = home.data

  return (
    <div className="grid grid-cols-1 gap-4 lg:grid-cols-3">
      {d.next_live_class && (
        <div className="empty:hidden lg:col-span-3">
          <NextClassBanner c={d.next_live_class} />
        </div>
      )}
      <section aria-labelledby="h-continue" className="rounded-lg border bg-card p-5 lg:col-span-2">
        <h2 id="h-continue" className="mb-4 font-semibold">
          {t('home.continue')}
        </h2>
        {d.continue.length === 0 ? (
          <EmptyState
            icon={BookOpen}
            title={t('home.no_courses')}
            body={t('home.no_courses_body')}
            action={
              <Button asChild variant="outline">
                <Link to="/courses">{t('home.browse')}</Link>
              </Button>
            }
            className="border-none py-6"
          />
        ) : (
          <ul className="flex flex-col gap-3">
            {d.continue.map((c) => {
              const next = c.resume_lesson ?? c.last_lesson
              return (
                <li key={c.course.id} className="relative flex items-center gap-4 rounded-md border p-3 hover:bg-accent">
                  <div className="hidden aspect-video w-28 shrink-0 overflow-hidden rounded bg-primary-soft sm:block">
                    {c.course.cover_url && <img src={c.course.cover_url} alt="" className="size-full object-cover" />}
                  </div>
                  <div className="flex min-w-0 flex-1 flex-col gap-2">
                    <Link to={next ? `/lessons/${next.id}` : `/courses/${c.course.slug}`} className="truncate font-medium after:absolute after:inset-0">
                      <bdi>{c.course.title}</bdi>
                    </Link>
                    {next && <p className="truncate text-sm text-muted-foreground">{t('home.up_next', { title: isolate(next.title) })}</p>}
                    <ProgressBar value={c.progress_percent} label={t('learn.course_progress')} />
                  </div>
                </li>
              )
            })}
          </ul>
        )}
      </section>
      <div className="flex flex-col gap-4">
        <section aria-labelledby="h-next" className="rounded-lg border bg-card p-5">
          <h2 id="h-next" className="mb-2 font-semibold">
            {t('home.next_live')}
          </h2>
          {d.next_live_class ? <LiveClassCard c={d.next_live_class} compact /> : <EmptyState icon={CalendarClock} title={t('home.no_live')} className="border-none p-0 py-4" />}
        </section>
        <SubscriptionCard data={d} />
      </div>
    </div>
  )
}

function TeacherHome() {
  const { t } = useTranslation()
  const home = useQuery({ queryKey: ['home'], queryFn: () => get<HomeData>('/home') })
  const groups = useQuery({
    queryKey: ['teacher-groups'],
    queryFn: () => get<{ data: { id: number; name: string; course: { title: string }; students: number; avg_progress: number }[] }>('/teacher/groups'),
  })
  return (
    <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
      <section aria-labelledby="h-groups" className="rounded-lg border bg-card p-5 md:col-span-2">
        <h2 id="h-groups" className="mb-3 font-semibold">
          {t('roster.my_groups')}
        </h2>
        {groups.isPending ? (
          <ListSkeleton rows={2} />
        ) : !groups.data?.data.length ? (
          <p className="text-muted-foreground">{t('live.no_groups_body')}</p>
        ) : (
          <ul className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
            {groups.data.data.map((g) => (
              <li key={g.id} className="relative flex flex-col gap-2 rounded-md border p-3 hover:bg-accent">
                <Link to={`/groups/${g.id}`} className="font-medium after:absolute after:inset-0">
                  <bdi>{g.name}</bdi>
                </Link>
                <p className="truncate text-sm text-muted-foreground">
                  <bdi>{g.course.title}</bdi> · {t('live.students_count', { count: g.students })}
                </p>
                <ProgressBar value={g.avg_progress} label={t('roster.avg_progress')} />
              </li>
            ))}
          </ul>
        )}
      </section>
      <section aria-labelledby="h-courses" className="rounded-lg border bg-card p-5">
        <h2 id="h-courses" className="mb-2 font-semibold">
          {t('home.your_courses')}
        </h2>
        <p className="mb-4 text-muted-foreground">{t('teacher.my_courses_intro')}</p>
        <Button asChild>
          <Link to="/courses">{t('nav.my_courses')}</Link>
        </Button>
      </section>
      <section aria-labelledby="h-next" className="rounded-lg border bg-card p-5">
        <h2 id="h-next" className="mb-2 font-semibold">
          {t('home.next_live')}
        </h2>
        {home.data?.next_live_class ? (
          <LiveClassCard c={home.data.next_live_class} compact />
        ) : (
          <EmptyState
            icon={CalendarClock}
            title={t('home.no_live')}
            action={
              <Button asChild variant="outline">
                <Link to="/live/new">{t('live.schedule')}</Link>
              </Button>
            }
            className="border-none p-0 py-4"
          />
        )}
      </section>
    </div>
  )
}

function StaffHome() {
  const { t } = useTranslation()
  const badges = useBadges()
  const open = badges?.support_open ?? 0
  return (
    <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
      <section aria-labelledby="h-support" className="flex flex-col gap-3 rounded-lg border bg-card p-5">
        <h2 id="h-support" className="flex items-center gap-2 font-semibold">
          <Headset aria-hidden className="size-5 text-primary" /> {t('messages.tab_support')}
        </h2>
        <p className="text-muted-foreground">{t('home.support_open', { count: open })}</p>
        <Button asChild className="w-fit">
          <Link to="/messages?tab=support">{t('home.open_inbox')}</Link>
        </Button>
      </section>
      <section aria-labelledby="h-office" className="flex flex-col gap-3 rounded-lg border bg-card p-5">
        <h2 id="h-office" className="font-semibold">{t('nav.admin')}</h2>
        <p className="text-muted-foreground">{t('home.office_intro')}</p>
        <Button variant="outline" className="w-fit" onClick={() => openExternal(`${apiOrigin()}/admin`)}>
          <ExternalLink aria-hidden /> {t('nav.admin')}
        </Button>
      </section>
    </div>
  )
}

export default function Home() {
  const { t } = useTranslation()
  const { user } = useAuth()
  const teacher = user?.roles.includes('teacher')
  const office = !!user && !teacher && !hasRole(user, 'student')
  return (
    <>
      <PageHeader title={t('home.greeting', { name: isolate(user?.name.split(' ')[0]) })} description={office ? undefined : teacher ? t('home.teacher_intro') : t('home.student_intro')} />
      {office ? <StaffHome /> : teacher ? <TeacherHome /> : <StudentHome />}
    </>
  )
}
