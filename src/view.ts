// On pages that show a Share file request: size each frame from its own messages, load the frame on a click when
// the block asks for that, and offer the request's own page when the frame never says it is ready (a browser, or
// Share's list of websites allowed to show it, kept it from showing here). When the frame says something was sent,
// the block tells the page (the deltabreen-share:sent event) and goes to its thank-you page, if it has one. A
// client's file request asks this site for the signed-in member's own frame first, an ID check for where theirs
// stands, and the documents block for what the firm sent them, so the page itself holds nothing about them.
import { AFTER_SENT_MS, afterUrl, deliveredDetails, deliveredName, idPart, READY_WAIT_MS, readDeliveries, readIdAnswer, readMemberAnswer, readNonce, readSignal, signInHref } from './view-core'

function wire(box: HTMLElement): void {
  const frame = box.querySelector<HTMLIFrameElement>('iframe.deltabreen-share-frame')
  if (!frame) return
  const fallback = box.querySelector<HTMLElement>('.deltabreen-share-fallback')
  let ready = false

  window.addEventListener('message', (e) => {
    // Read each time: a member's frame learns its origin only once this site answers.
    const signal = readSignal(e, box.dataset.origin ?? '', frame.contentWindow)
    if (!signal) return
    if (signal.type === 'ready') {
      ready = true
      if (fallback) fallback.hidden = true
    } else if (signal.type === 'height') {
      frame.style.height = `${signal.height}px`
    } else {
      box.dispatchEvent(new CustomEvent('deltabreen-share:sent', { bubbles: true, detail: { complete: signal.complete } }))
      const after = afterUrl(box.dataset.redirect, window.location.href)
      if (signal.complete && after) window.setTimeout(() => window.location.assign(after), AFTER_SENT_MS)
    }
  })

  frame.addEventListener('load', () => {
    // A frame waiting for its click, or for this site's answer, has loaded nothing yet.
    if (!frame.getAttribute('src')) return
    window.setTimeout(() => {
      if (!ready && fallback) fallback.hidden = false
    }, READY_WAIT_MS)
  })

  const load = box.querySelector<HTMLAnchorElement>('.deltabreen-share-load')
  const src = frame.dataset.src
  if (load && src) {
    load.addEventListener('click', (e) => {
      e.preventDefault()
      frame.src = src
      frame.hidden = false
      load.closest('.deltabreen-share-start')?.remove()
    })
  }
}

/** The signed-in member's own frame, from this site's REST route; the sign-in link for anyone else. */
async function member(box: HTMLElement): Promise<void> {
  const frame = box.querySelector<HTMLIFrameElement>('iframe.deltabreen-share-frame')
  const signin = box.querySelector<HTMLElement>('.deltabreen-share-signin')
  const error = box.querySelector<HTMLElement>('.deltabreen-share-error')
  const { nonce: nonceUrl, rest, theme } = box.dataset
  if (!frame || !nonceUrl || !rest) return
  const fail = (message: string | null) => {
    if (!error) return
    if (message) error.textContent = message
    error.hidden = false
  }
  try {
    const nonce = await nonceFrom(nonceUrl)
    if (!nonce) {
      if (signin) signin.hidden = false
      return
    }
    const r = await fetch(rest, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce }, body: JSON.stringify({ theme: theme ?? 'light' }) })
    const answer = readMemberAnswer(r.status, await r.json().catch(() => null))
    if (answer.kind === 'signin') {
      if (signin) signin.hidden = false
    } else if (answer.kind === 'error') {
      fail(answer.message)
    } else {
      box.dataset.origin = answer.origin
      box.querySelector<HTMLAnchorElement>('.deltabreen-share-fallback a')?.setAttribute('href', answer.page)
      frame.src = answer.src
      frame.hidden = false
    }
  } catch {
    fail(null)
  }
}

/** This browser's nonce from the site, or null for someone not signed in; the page may have come from a cache. */
async function nonceFrom(url: string): Promise<string | null> {
  const n = await fetch(url, { credentials: 'same-origin' })
  return readNonce(n.ok ? await n.json().catch(() => null) : null)
}

/** The ID check block: where the member's check stands, and Start or Carry on, which go to the check's page at Share. */
async function idCheck(box: HTMLElement): Promise<void> {
  const { nonce: nonceUrl, rest } = box.dataset
  const show = (part: string) => {
    const el = box.querySelector<HTMLElement>(`.deltabreen-share-${part}`)
    if (el) el.hidden = false
  }
  const fail = (message: string | null) => {
    const error = box.querySelector<HTMLElement>('.deltabreen-share-error')
    if (!error) return
    if (message) error.textContent = message
    error.hidden = false
  }
  if (!nonceUrl || !rest) return
  try {
    const nonce = await nonceFrom(nonceUrl)
    if (!nonce) return show('signin')
    const ask = async (path: string) => {
      const r = await fetch(rest + path, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce }, body: '{}' })
      return readIdAnswer(r.status, await r.json().catch(() => null))
    }
    const answer = await ask('')
    if (answer.kind === 'signin') return show('signin')
    if (answer.kind !== 'state') return fail(answer.kind === 'error' ? answer.message : null)
    const part = idPart(answer.status)
    if (part === 'passed' && answer.finishedAt) {
      const at = box.querySelector('.deltabreen-share-id-passed time')
      if (at) {
        at.setAttribute('datetime', answer.finishedAt)
        at.textContent = new Date(answer.finishedAt).toLocaleDateString(document.documentElement.lang || undefined, { dateStyle: 'long' })
      }
    }
    show(`id-${part}`)
    box.querySelectorAll<HTMLButtonElement>('.deltabreen-share-id-go').forEach((button) => {
      button.addEventListener('click', () => {
        button.disabled = true
        void ask('/start').then((started) => {
          if (started.kind === 'link') window.location.assign(started.link)
          else if (started.kind === 'signin') show('signin')
          else {
            fail(started.kind === 'error' ? started.message : null)
            button.disabled = false
          }
        }, () => {
          fail(null)
          button.disabled = false
        })
      })
    })
  } catch {
    fail(null)
  }
}

/** The documents block: what the firm sent the signed-in member, each opening at Share in a new tab. */
async function documents(box: HTMLElement): Promise<void> {
  const { nonce: nonceUrl, rest, more = 'and %d more', until = 'Open until %s', sent = 'Sent %s' } = box.dataset
  const lang = document.documentElement.lang || undefined
  const show = (part: string) => {
    const el = box.querySelector<HTMLElement>(`.deltabreen-share-${part}`)
    if (el) el.hidden = false
  }
  if (!nonceUrl || !rest) return
  try {
    const nonce = await nonceFrom(nonceUrl)
    if (!nonce) return show('signin')
    const r = await fetch(rest, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce }, body: '{}' })
    const answer = readDeliveries(r.status, await r.json().catch(() => null))
    if (answer.kind === 'signin') return show('signin')
    if (answer.kind === 'error') {
      const error = box.querySelector<HTMLElement>('.deltabreen-share-error')
      if (error && answer.message) error.textContent = answer.message
      return show('error')
    }
    if (answer.items.length === 0) return show('empty')
    const list = box.querySelector<HTMLUListElement>('.deltabreen-share-list')
    if (!list) return
    for (const d of answer.items) {
      const li = document.createElement('li')
      const a = document.createElement('a')
      a.href = d.link
      a.target = '_blank'
      a.rel = 'noopener'
      a.textContent = deliveredName(d, more)
      li.append(a)
      const details = deliveredDetails(d, { sent, until }, lang)
      if (details.length) {
        const tail = document.createElement('span')
        tail.className = 'deltabreen-share-details'
        tail.textContent = ` · ${details.join(' · ')}`
        li.append(tail)
      }
      list.append(li)
    }
    list.hidden = false
    show('note-open')
  } catch {
    show('error')
  }
}

/** Starts one block, once: a script loaded twice, or a block seen again, does nothing more. */
function start(box: HTMLElement): void {
  if (box.dataset.deltabreenStarted) return
  box.dataset.deltabreenStarted = '1'
  // The page may be cached, or the block may sit in a sidebar or a template: signing in comes back to this page.
  box.querySelectorAll<HTMLAnchorElement>('.deltabreen-share-signin a').forEach((a) => {
    a.href = signInHref(a.href, window.location.href)
  })
  if (box.classList.contains('deltabreen-share-deliveries')) return void documents(box)
  if (box.classList.contains('deltabreen-share-id')) return void idCheck(box)
  wire(box)
  if (box.classList.contains('deltabreen-share-member')) void member(box)
}

document.querySelectorAll<HTMLElement>('.deltabreen-share').forEach(start)
// Blocks a popup, a tab or a page builder adds after the page has loaded.
new MutationObserver((changes) => {
  for (const change of changes) {
    change.addedNodes.forEach((node) => {
      if (!(node instanceof HTMLElement)) return
      if (node.matches('.deltabreen-share')) start(node)
      node.querySelectorAll<HTMLElement>('.deltabreen-share').forEach(start)
    })
  }
}).observe(document.body, { childList: true, subtree: true })
