import i18n from 'i18next'
import LanguageDetector from 'i18next-browser-languagedetector'
import { initReactI18next } from 'react-i18next'
import ar from '@/locales/ar.json'
import en from '@/locales/en.json'
import fr from '@/locales/fr.json'

export const LOCALES = { ar: 'rtl', fr: 'ltr', en: 'ltr' } as const
export type AppLocale = keyof typeof LOCALES

const htmlLang = document.documentElement.lang as AppLocale

void i18n
  .use(LanguageDetector)
  .use(initReactI18next)
  .init({
    resources: { ar: { translation: ar }, fr: { translation: fr }, en: { translation: en } },
    supportedLngs: Object.keys(LOCALES),
    fallbackLng: htmlLang in LOCALES ? htmlLang : 'ar',
    nonExplicitSupportedLngs: true,
    load: 'languageOnly',
    detection: { order: ['localStorage', 'htmlTag', 'navigator'], lookupLocalStorage: 'taalim.locale', caches: ['localStorage'] },
    interpolation: { escapeValue: false },
    returnNull: false,
    // Missing keys are a bug: tests and the UI audit fail on them.
    saveMissing: import.meta.env.DEV,
    missingKeyHandler: (_lngs, _ns, key) => {
      console.error(`[i18n] missing key: ${key}`)
    },
  })

export function applyDirection(lng: string) {
  const code = (lng in LOCALES ? lng : 'ar') as AppLocale
  document.documentElement.lang = code
  document.documentElement.dir = LOCALES[code]
}

applyDirection(i18n.resolvedLanguage ?? 'ar')
i18n.on('languageChanged', applyDirection)

export default i18n
