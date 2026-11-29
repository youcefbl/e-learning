// Fails when a translation key used in resources/app is missing in any locale,
// or when the locale files don't have the same keys.
import { readFileSync, readdirSync, statSync } from 'node:fs'
import { join } from 'node:path'

const root = new URL('../resources/app/', import.meta.url).pathname
const locales = ['ar', 'fr', 'en']
const flat = (obj, prefix = '') =>
  Object.entries(obj).flatMap(([k, v]) => (typeof v === 'object' ? flat(v, `${prefix}${k}.`) : [`${prefix}${k}`]))

// Plural forms (key_one, key_few, ...) count as the base key; Arabic has more forms than English.
const PLURAL = /_(zero|one|two|few|many|other)$/
const keys = Object.fromEntries(
  locales.map((l) => [l, new Set(flat(JSON.parse(readFileSync(join(root, 'locales', `${l}.json`), 'utf8'))).map((k) => k.replace(PLURAL, '')))]),
)

const files = []
const walk = (dir) => {
  for (const f of readdirSync(dir)) {
    const p = join(dir, f)
    if (statSync(p).isDirectory()) walk(p)
    else if (/\.(tsx?|jsx?)$/.test(f)) files.push(p)
  }
}
walk(root)

const used = new Set()
const patterns = [/\bt\(\s*['"]([a-z0-9_.]+)['"]/g, /i18n\.t\(\s*['"]([a-z0-9_.]+)['"]/g, /\b(?:title|label)[=:]\s*['"]([a-z_]+\.[a-z0-9_.]+)['"]/g]
// Keys built at run time: t(`course.level.${x}`) → check every value listed here.
const DYNAMIC = {
  'course.level.': ['beginner', 'intermediate', 'advanced', 'all'],
  'course.status.': ['draft', 'review', 'published', 'archived'],
  'teacher.tab_': ['curriculum', 'details'],
  'learn.reason.': ['subscription_required', 'subscription_expired', 'not_enrolled'],
  'subscription.method.': ['cash', 'transfer', 'other'],
  'live.state.': ['pending_link', 'upcoming', 'open', 'live', 'ended', 'cancelled', 'failed'],
  'live.tab_': ['upcoming', 'past'],
  'messages.tab_': ['chats', 'support'],
}
for (const [prefix, values] of Object.entries(DYNAMIC)) values.forEach((v) => used.add(prefix + v))
for (const f of files) {
  const src = readFileSync(f, 'utf8')
  for (const re of patterns) for (const m of src.matchAll(re)) used.add(m[1])
}

let errors = 0
for (const k of used) for (const l of locales) if (!keys[l].has(k)) {
  console.error(`missing ${l}: ${k}`)
  errors++
}
for (const l of locales) for (const k of keys.en) if (!keys[l].has(k)) {
  console.error(`${l} lacks ${k} (present in en)`)
  errors++
}
for (const l of locales) for (const k of keys[l]) if (!keys.en.has(k)) {
  console.error(`${l} has extra key ${k}`)
  errors++
}
console.log(`${used.size} keys used, ${errors} problem(s)`)
process.exit(errors ? 1 : 0)
