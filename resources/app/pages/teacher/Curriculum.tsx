import { closestCenter, DndContext, KeyboardSensor, PointerSensor, TouchSensor, useSensor, useSensors, type DragEndEvent } from '@dnd-kit/core'
import { arrayMove, SortableContext, sortableKeyboardCoordinates, useSortable, verticalListSortingStrategy } from '@dnd-kit/sortable'
import { CSS } from '@dnd-kit/utilities'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { Eye, FileText, GripVertical, MoreVertical, Pencil, PlayCircle, Plus, Trash2 } from 'lucide-react'
import { useEffect, useState, type FormEvent, type ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { toast } from 'sonner'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu'
import { Input } from '@/components/ui/input'
import { del, patch, post, put } from '@/lib/api'
import { formatDuration } from '@/lib/format'
import type { TeacherCourse, TeacherLesson } from '@/lib/types'
import { cn } from '@/lib/utils'

type Modules = TeacherCourse['modules']

function Sortable({ id, children, className }: { id: string; children: (handle: ReactNode) => ReactNode; className?: string }) {
  const { t } = useTranslation()
  const { attributes, listeners, setNodeRef, transform, transition, isDragging } = useSortable({ id })
  const handle = (
    <button
      type="button"
      className="grid grid-cols-1 size-11 shrink-0 cursor-grab touch-none place-items-center rounded-md text-muted-foreground hover:bg-accent active:cursor-grabbing"
      aria-label={t('teacher.drag_to_reorder')}
      {...attributes}
      {...listeners}
    >
      <GripVertical aria-hidden className="size-5" />
    </button>
  )
  return (
    <li ref={setNodeRef} style={{ transform: CSS.Transform.toString(transform), transition }} className={cn(className, isDragging && 'relative z-10 shadow-md')}>
      {children(handle)}
    </li>
  )
}

function InlineAdd({ label, onAdd }: { label: string; onAdd: (title: string) => Promise<unknown> }) {
  const { t } = useTranslation()
  const [open, setOpen] = useState(false)
  const [busy, setBusy] = useState(false)
  if (!open)
    return (
      <Button variant="ghost" className="justify-start text-primary" onClick={() => setOpen(true)}>
        <Plus aria-hidden />
        {label}
      </Button>
    )
  const submit = async (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault()
    const title = String(new FormData(e.currentTarget).get('title') ?? '').trim()
    if (!title) return
    setBusy(true)
    try {
      await onAdd(title)
      setOpen(false)
    } finally {
      setBusy(false)
    }
  }
  return (
    <form onSubmit={submit} className="flex flex-wrap gap-2 p-2">
      <Input name="title" autoFocus aria-label={label} className="min-w-0 flex-1 basis-48" maxLength={160} />
      <Button type="submit" disabled={busy}>
        {t('common.add')}
      </Button>
      <Button type="button" variant="ghost" onClick={() => setOpen(false)}>
        {t('common.cancel')}
      </Button>
    </form>
  )
}

export function Curriculum({ course }: { course: TeacherCourse }) {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const [modules, setModules] = useState<Modules>(course.modules)
  const [renaming, setRenaming] = useState<number | null>(null)
  useEffect(() => setModules(course.modules), [course.modules])

  const refresh = () => qc.invalidateQueries({ queryKey: ['teacher-course', String(course.id)] })
  const saveOrder = useMutation({
    mutationFn: (next: Modules) => put(`/teacher/courses/${course.id}/order`, { modules: next.map((m) => ({ id: m.id, lessons: m.lessons.map((l) => l.id) })) }),
    onError: () => {
      toast.error(t('teacher.order_failed'))
      void refresh()
    },
  })
  const apply = (next: Modules) => {
    setModules(next)
    saveOrder.mutate(next)
  }

  const sensors = useSensors(
    useSensor(PointerSensor, { activationConstraint: { distance: 6 } }),
    useSensor(TouchSensor, { activationConstraint: { delay: 150, tolerance: 6 } }),
    useSensor(KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates }),
  )

  const onModuleDragEnd = ({ active, over }: DragEndEvent) => {
    if (!over || active.id === over.id) return
    const from = modules.findIndex((m) => `m${m.id}` === active.id)
    const to = modules.findIndex((m) => `m${m.id}` === over.id)
    apply(arrayMove(modules, from, to))
  }

  const onLessonDragEnd = (moduleId: number) => ({ active, over }: DragEndEvent) => {
    if (!over || active.id === over.id) return
    apply(
      modules.map((m) => {
        if (m.id !== moduleId) return m
        const from = m.lessons.findIndex((l) => `l${l.id}` === active.id)
        const to = m.lessons.findIndex((l) => `l${l.id}` === over.id)
        return { ...m, lessons: arrayMove(m.lessons, from, to) }
      }),
    )
  }

  const moveLesson = (lesson: TeacherLesson, toModule: number) => {
    apply(
      modules.map((m) => {
        if (m.id === lesson.module_id) return { ...m, lessons: m.lessons.filter((l) => l.id !== lesson.id) }
        if (m.id === toModule) return { ...m, lessons: [...m.lessons, { ...lesson, module_id: toModule }] }
        return m
      }),
    )
  }

  const addModule = async (title: string) => {
    await post(`/teacher/courses/${course.id}/modules`, { title })
    await refresh()
  }
  const addLesson = (moduleId: number) => async (title: string) => {
    await post(`/teacher/modules/${moduleId}/lessons`, { title })
    await refresh()
  }
  const renameModule = async (e: FormEvent<HTMLFormElement>, id: number) => {
    e.preventDefault()
    const title = String(new FormData(e.currentTarget).get('title') ?? '').trim()
    if (title) await patch(`/teacher/modules/${id}`, { title })
    setRenaming(null)
    await refresh()
  }
  const removeModule = async (id: number) => {
    if (!window.confirm(t('teacher.confirm_delete_module'))) return
    await del(`/teacher/modules/${id}`)
    await refresh()
  }
  const removeLesson = async (id: number) => {
    if (!window.confirm(t('teacher.confirm_delete_lesson'))) return
    await del(`/teacher/lessons/${id}`)
    await refresh()
  }

  return (
    <div className="flex flex-col gap-4">
      <DndContext sensors={sensors} collisionDetection={closestCenter} onDragEnd={onModuleDragEnd}>
        <SortableContext items={modules.map((m) => `m${m.id}`)} strategy={verticalListSortingStrategy}>
          <ol className="flex flex-col gap-4">
            {modules.map((m, mi) => (
              <Sortable key={m.id} id={`m${m.id}`} className="rounded-lg border bg-card">
                {(handle) => (
                  <section aria-label={m.title}>
                    <header className="flex items-center gap-1 border-b p-2">
                      {handle}
                      {renaming === m.id ? (
                        <form onSubmit={(e) => renameModule(e, m.id)} className="flex flex-1 gap-2">
                          <Input name="title" defaultValue={m.title} autoFocus aria-label={t('teacher.module_title')} />
                          <Button type="submit">{t('common.save')}</Button>
                        </form>
                      ) : (
                        <h3 className="flex-1 font-semibold">
                          <span className="text-muted-foreground">{t('teacher.module_n', { n: mi + 1 })} · </span>
                          <bdi>{m.title}</bdi>
                        </h3>
                      )}
                      <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                          <Button variant="ghost" size="icon" aria-label={t('common.more_actions')}>
                            <MoreVertical aria-hidden />
                          </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                          <DropdownMenuItem className="min-h-11" onSelect={() => setRenaming(m.id)}>
                            <Pencil aria-hidden /> {t('teacher.rename')}
                          </DropdownMenuItem>
                          <DropdownMenuItem className="min-h-11 text-destructive" onSelect={() => removeModule(m.id)}>
                            <Trash2 aria-hidden /> {t('common.delete')}
                          </DropdownMenuItem>
                        </DropdownMenuContent>
                      </DropdownMenu>
                    </header>
                    <DndContext sensors={sensors} collisionDetection={closestCenter} onDragEnd={onLessonDragEnd(m.id)}>
                      <SortableContext items={m.lessons.map((l) => `l${l.id}`)} strategy={verticalListSortingStrategy}>
                        <ol className="divide-y">
                          {m.lessons.map((l) => {
                            const Icon = l.type === 'video' || l.video ? PlayCircle : FileText
                            return (
                              <Sortable key={l.id} id={`l${l.id}`} className="bg-card">
                                {(lessonHandle) => (
                                  <div className="flex items-center gap-1 px-2 py-1">
                                    {lessonHandle}
                                    <Icon aria-hidden className="size-5 shrink-0 text-muted-foreground" />
                                    <Link to={`/teach/${course.id}/lessons/${l.id}`} className="flex min-h-11 min-w-0 flex-1 items-center gap-2 rounded-md px-2 hover:bg-accent">
                                      <span className="truncate"><bdi>{l.title}</bdi></span>
                                      {l.is_preview && (
                                        <Badge className="bg-primary-soft text-primary">
                                          <Eye aria-hidden /> {t('course.preview')}
                                        </Badge>
                                      )}
                                    </Link>
                                    {l.duration_seconds > 0 && <span className="hidden text-sm text-muted-foreground sm:inline">{formatDuration(l.duration_seconds)}</span>}
                                    <DropdownMenu>
                                      <DropdownMenuTrigger asChild>
                                        <Button variant="ghost" size="icon" aria-label={t('common.more_actions')}>
                                          <MoreVertical aria-hidden />
                                        </Button>
                                      </DropdownMenuTrigger>
                                      <DropdownMenuContent align="end">
                                        {modules.length > 1 && (
                                          <>
                                            <DropdownMenuLabel>{t('teacher.move_to')}</DropdownMenuLabel>
                                            {modules
                                              .filter((x) => x.id !== m.id)
                                              .map((x) => (
                                                <DropdownMenuItem key={x.id} className="min-h-11" onSelect={() => moveLesson(l, x.id)}>
                                                  <bdi>{x.title}</bdi>
                                                </DropdownMenuItem>
                                              ))}
                                            <DropdownMenuSeparator />
                                          </>
                                        )}
                                        <DropdownMenuItem className="min-h-11 text-destructive" onSelect={() => removeLesson(l.id)}>
                                          <Trash2 aria-hidden /> {t('common.delete')}
                                        </DropdownMenuItem>
                                      </DropdownMenuContent>
                                    </DropdownMenu>
                                  </div>
                                )}
                              </Sortable>
                            )
                          })}
                        </ol>
                      </SortableContext>
                    </DndContext>
                    <div className="border-t">
                      <InlineAdd label={t('teacher.add_lesson')} onAdd={addLesson(m.id)} />
                    </div>
                  </section>
                )}
              </Sortable>
            ))}
          </ol>
        </SortableContext>
      </DndContext>
      <div className="rounded-lg border border-dashed">
        <InlineAdd label={t('teacher.add_module')} onAdd={addModule} />
      </div>
    </div>
  )
}
