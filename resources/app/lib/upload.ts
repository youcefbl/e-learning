import { post } from '@/lib/api'
import i18n from '@/lib/i18n'
import type { MediaItem } from '@/lib/types'

/**
 * Uploads a file straight to object storage: ask for a signed URL, PUT the file
 * there (with progress), then confirm. Works the same in the browser and in Capacitor.
 */
export async function uploadFile(file: File, kind: MediaItem['kind'], onProgress?: (pct: number) => void): Promise<MediaItem> {
  const { media, upload } = await post<{ media: MediaItem; upload: { url: string; method: string; headers: Record<string, string> } }>(
    '/uploads',
    { kind, name: file.name, mime: file.type || 'application/octet-stream', size: file.size },
  )

  await new Promise<void>((resolve, reject) => {
    const xhr = new XMLHttpRequest()
    xhr.open(upload.method, upload.url)
    Object.entries(upload.headers).forEach(([k, v]) => xhr.setRequestHeader(k, v))
    xhr.upload.onprogress = (e) => e.lengthComputable && onProgress?.(Math.round((e.loaded / e.total) * 100))
    xhr.onload = () => (xhr.status >= 200 && xhr.status < 300 ? resolve() : reject(new Error(i18n.t('upload.failed'))))
    xhr.onerror = () => reject(new Error(i18n.t('upload.failed')))
    xhr.send(file)
  })

  return post<MediaItem>(`/uploads/${media.uuid}/complete`)
}

export const ACCEPT: Record<MediaItem['kind'], string> = {
  video: 'video/mp4,video/webm,video/quicktime',
  pdf: 'application/pdf',
  image: 'image/jpeg,image/png,image/webp',
  file: '.pdf,.zip,.txt,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.jpg,.jpeg,.png,.mp3',
}
