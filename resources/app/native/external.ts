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

/**
 * Open a link the server has to make first (a stamped PDF). In the browser the tab opens
 * right away, while the click still counts, and goes to the link when it arrives: Safari
 * blocks tabs opened after a network wait. Apps just wait and open.
 */
let afterOpener: (getUrl: () => Promise<string>) => Promise<void> = async (getUrl) => {
  const tab = window.open('', '_blank')
  try {
    const url = await getUrl()
    if (tab) {
      tab.opener = null
      tab.location.href = url
    } else {
      window.location.assign(url)
    }
  } catch (e) {
    tab?.close()
    throw e
  }
}

export const setExternalOpenerAfter = (fn: typeof afterOpener) => {
  afterOpener = fn
}

export const openExternalAfter = (getUrl: () => Promise<string>) => afterOpener(getUrl)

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
