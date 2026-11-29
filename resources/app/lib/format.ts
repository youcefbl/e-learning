import i18n from '@/lib/i18n'

/** Arabic in Algeria uses Western digits; "ar-DZ" + latn numbering gives that. */
const tag = () => {
  const l = i18n.resolvedLanguage ?? 'ar'
  return l === 'ar' ? 'ar-DZ-u-nu-latn' : l === 'fr' ? 'fr-DZ' : 'en-GB'
}

/** "8 ديسمبر 2026" / "8 déc. 2026". Date-only strings (YYYY-MM-DD) are read as calendar dates, not UTC midnight. */
export const formatDate = (iso: string, opts: Intl.DateTimeFormatOptions = { day: 'numeric', month: 'short', year: 'numeric' }) => {
  const d = /^\d{4}-\d{2}-\d{2}$/.test(iso) ? new Date(`${iso}T12:00:00`) : new Date(iso)
  return new Intl.DateTimeFormat(tag(), opts).format(d)
}

export const formatDateTime = (iso: string) =>
  new Intl.DateTimeFormat(tag(), { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(iso))

export const formatNumber = (n: number) => new Intl.NumberFormat(tag()).format(n)

/** "2 500 DA" / "2 500 د.ج": space as thousands separator in every language, as usual in Algeria. */
export const formatMoney = (amount: number) => {
  const n = Math.round(amount).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '\u202F')
  return `${n}\u00A0${i18n.resolvedLanguage === 'ar' ? 'د.ج' : 'DA'}`
}

export const formatRelative = (iso: string) => {
  const diff = (new Date(iso).getTime() - Date.now()) / 1000
  const rtf = new Intl.RelativeTimeFormat(tag(), { numeric: 'auto' })
  const abs = Math.abs(diff)
  if (abs < 60) return rtf.format(Math.round(diff), 'second')
  if (abs < 3600) return rtf.format(Math.round(diff / 60), 'minute')
  if (abs < 86400) return rtf.format(Math.round(diff / 3600), 'hour')
  return rtf.format(Math.round(diff / 86400), 'day')
}

/** "1 h 20 min", "45 min" — localized units come from the translation file. */
export const formatDuration = (seconds: number) => {
  const minutes = Math.round(seconds / 60)
  const h = Math.floor(minutes / 60)
  const m = minutes % 60
  const parts = []
  if (h) parts.push(i18n.t('units.hours', { count: h }))
  if (m || !h) parts.push(i18n.t('units.minutes', { count: m }))
  return parts.join(' ')
}

export const formatBytes = (bytes: number) => {
  const units = ['B', 'KB', 'MB', 'GB']
  let i = 0
  let n = bytes
  while (n >= 1024 && i < units.length - 1) {
    n /= 1024
    i++
  }
  return `${formatNumber(Math.round(n * 10) / 10)} ${units[i]}`
}

/**
 * Wraps user text (a title, a name) in Unicode isolates before it goes into a translated
 * sentence, so French text inside Arabic (or the reverse) keeps its punctuation in place.
 */
export const isolate = (s: string | null | undefined) => `⁨${s ?? ''}⁩`

/** Direction of a piece of user text, from its first strong letter (Arabic → rtl, Latin → ltr). */
export const textDir = (s: string | null | undefined): 'rtl' | 'ltr' | undefined => {
  const m = (s ?? '').match(/[A-Za-zÀ-ɏ]|[֐-ࣿיִ-﷿ﹰ-﻿]/)
  return m ? (/[A-Za-zÀ-ɏ]/.test(m[0]) ? 'ltr' : 'rtl') : undefined
}
