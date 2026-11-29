/**
 * Opening links outside the app: Zoom/Meet join links, downloads, mail and phone links.
 * In the browser this is a new tab. The mobile build swaps in @capacitor/browser or
 * App Launcher so links open in the system browser or the provider's app, never in
 * the web view.
 */
type Opener = (url: string) => void | Promise<void>

let opener: Opener = (url) => {
  window.open(url, '_blank', 'noopener,noreferrer')
}

export const setExternalOpener = (fn: Opener) => {
  opener = fn
}

export const openExternal = (url: string) => opener(url)

/** Signed download URLs: the browser downloads them; the app hands them to the share sheet. */
let downloader: Opener = (url) => {
  const a = document.createElement('a')
  a.href = url
  a.rel = 'noopener'
  a.target = '_blank'
  document.body.appendChild(a)
  a.click()
  a.remove()
}

export const setDownloader = (fn: Opener) => {
  downloader = fn
}

export const download = (url: string) => downloader(url)
