import Link from '@tiptap/extension-link'
import Placeholder from '@tiptap/extension-placeholder'
import { EditorContent, useEditor } from '@tiptap/react'
import StarterKit from '@tiptap/starter-kit'
import { Bold, Heading2, Italic, Link2, List, ListOrdered, Quote, Redo2, Undo2 } from 'lucide-react'
import type { LucideIcon } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { cn } from '@/lib/utils'

/** Rich text for lessons. The server cleans the HTML again before saving. */
export function RichText({ value, onChange, dir, labelId }: { value: string; onChange: (html: string) => void; dir: 'rtl' | 'ltr'; labelId: string }) {
  const { t } = useTranslation()
  const editor = useEditor({
    extensions: [
      StarterKit.configure({ heading: { levels: [2, 3] } }),
      Link.configure({ openOnClick: false, autolink: true, protocols: ['https', 'http', 'mailto'] }),
      Placeholder.configure({ placeholder: t('teacher.lesson_body_placeholder') }),
    ],
    content: value,
    editorProps: {
      attributes: {
        class: 'prose-lesson min-h-64 px-4 py-3 outline-none',
        dir,
        role: 'textbox',
        'aria-multiline': 'true',
        'aria-labelledby': labelId,
      },
    },
    onUpdate: ({ editor }) => onChange(editor.isEmpty ? '' : editor.getHTML()),
    immediatelyRender: true,
  })

  if (!editor) return null

  const tool = (label: string, Icon: LucideIcon, run: () => void, active = false) => (
    <button
      type="button"
      onClick={run}
      aria-label={label}
      aria-pressed={active}
      title={label}
      className={cn('grid size-11 place-items-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground', active && 'bg-primary-soft text-primary')}
    >
      <Icon aria-hidden className="size-5" />
    </button>
  )

  const setLink = () => {
    const url = window.prompt(t('teacher.link_prompt'), editor.getAttributes('link').href ?? 'https://')
    if (url === null) return
    if (url === '') editor.chain().focus().unsetLink().run()
    else editor.chain().focus().setLink({ href: url }).run()
  }

  return (
    <div className="overflow-hidden rounded-md border border-input bg-card focus-within:ring-2 focus-within:ring-ring">
      <div role="toolbar" aria-label={t('teacher.formatting')} className="flex flex-wrap gap-0.5 border-b bg-background p-1">
        {tool(t('editor.bold'), Bold, () => editor.chain().focus().toggleBold().run(), editor.isActive('bold'))}
        {tool(t('editor.italic'), Italic, () => editor.chain().focus().toggleItalic().run(), editor.isActive('italic'))}
        {tool(t('editor.heading'), Heading2, () => editor.chain().focus().toggleHeading({ level: 2 }).run(), editor.isActive('heading', { level: 2 }))}
        {tool(t('editor.bullets'), List, () => editor.chain().focus().toggleBulletList().run(), editor.isActive('bulletList'))}
        {tool(t('editor.numbers'), ListOrdered, () => editor.chain().focus().toggleOrderedList().run(), editor.isActive('orderedList'))}
        {tool(t('editor.quote'), Quote, () => editor.chain().focus().toggleBlockquote().run(), editor.isActive('blockquote'))}
        {tool(t('editor.link'), Link2, setLink, editor.isActive('link'))}
        <span className="mx-1 w-px self-stretch bg-border" aria-hidden />
        {tool(t('editor.undo'), Undo2, () => editor.chain().focus().undo().run())}
        {tool(t('editor.redo'), Redo2, () => editor.chain().focus().redo().run())}
      </div>
      <EditorContent editor={editor} />
    </div>
  )
}
