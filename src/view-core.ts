// What the page around a Share file request trusts from its frame: a ready signal, a height and word that something
// was sent, and only from that frame's own window and origin. Kept apart from the DOM so it can be tested on its own.

export const READY = 'share:embed-ready'
export const HEIGHT = 'share:embed-height'
export const SENT = 'share:embed-sent'
export const MIN_HEIGHT = 200
export const MAX_HEIGHT = 4000
/** How long after the frame loads it has to say it is ready before the page offers the request's own link. */
export const READY_WAIT_MS = 5000
/** How long the frame's own "Sent" shows before the page goes to the block's thank-you page. */
export const AFTER_SENT_MS = 1500

export type FrameSignal = { type: 'ready' } | { type: 'height'; height: number } | { type: 'sent'; complete: boolean }

interface MessageLike {
  origin: string
  source: unknown
  data: unknown
}

/** A height the page may give the frame. */
export function clampHeight(h: number): number {
  return Math.min(Math.max(Math.round(h) || 0, MIN_HEIGHT), MAX_HEIGHT)
}

/** What a message means for one frame; null unless it came from that frame, from its origin, in its shape. */
export function readSignal(e: MessageLike, frameOrigin: string, frameWindow: unknown): FrameSignal | null {
  if (e.origin !== frameOrigin || e.source === null || e.source !== frameWindow) return null
  const data = e.data
  if (typeof data !== 'object' || data === null) return null
  const type = (data as { type?: unknown }).type
  if (type === READY) return { type: 'ready' }
  if (type === HEIGHT) {
    const height = (data as { height?: unknown }).height
    return typeof height === 'number' && Number.isFinite(height) ? { type: 'height', height: clampHeight(height) } : null
  }
  if (type === SENT) return { type: 'sent', complete: (data as { complete?: unknown }).complete === true }
  return null
}

/** The block's thank-you page as an address to go to: http or https only, on any site its editor chose; null else. */
export function afterUrl(raw: string | undefined, base: string): string | null {
  if (!raw) return null
  try {
    const u = new URL(raw, base)
    return u.protocol === 'https:' || u.protocol === 'http:' ? u.href : null
  } catch {
    return null
  }
}

/** The sign-in link with this page as where to come back to, so a block in a sidebar or a template returns here. */
export function signInHref(href: string, here: string): string {
  try {
    const u = new URL(href, here)
    u.searchParams.set('redirect_to', here.split('#')[0])
    return u.href
  } catch {
    return href
  }
}

/** What this site answered for a signed-in member's frame (includes/rest.php, deltabreen_share_rest_member). */
export type MemberAnswer = { kind: 'frame'; src: string; page: string; origin: string } | { kind: 'signin' } | { kind: 'error'; message: string | null }

/**
 * Reads that answer: the member's frame, but only a Share file request's frame on the origin it names; the sign-in
 * link for someone not signed in; else the words the site or Share gave, or null to keep the page's own.
 */
export function readMemberAnswer(status: number, body: unknown): MemberAnswer {
  if (status === 401) return { kind: 'signin' }
  const b = typeof body === 'object' && body !== null ? (body as Record<string, unknown>) : {}
  if (status === 200) {
    const { src, page, origin } = b
    if (typeof src === 'string' && typeof page === 'string' && typeof origin === 'string' && /^https?:\/\/[^/]+$/.test(origin) && src.startsWith(`${origin}/embed/r/`) && page.startsWith(`${origin}/r/`)) {
      return { kind: 'frame', src, page, origin }
    }
    return { kind: 'error', message: null }
  }
  return { kind: 'error', message: typeof b.message === 'string' && b.message.trim() ? b.message : null }
}

/** The nonce this site gave the signed-in browser (deltabreen_share_ajax_nonce), or null for someone not signed in. */
export function readNonce(body: unknown): string | null {
  const nonce = typeof body === 'object' && body !== null ? (body as { nonce?: unknown }).nonce : null
  return typeof nonce === 'string' && /^[0-9a-f]{6,32}$/.test(nonce) ? nonce : null
}

/** Where a member's ID check can stand (includes/idcheck.php). */
export type IdState = 'none' | 'waiting' | 'in_progress' | 'passed' | 'review' | 'failed' | 'expired' | 'cancelled'
const ID_STATES: readonly IdState[] = ['none', 'waiting', 'in_progress', 'passed', 'review', 'failed', 'expired', 'cancelled']

export type IdAnswer = { kind: 'state'; status: IdState; finishedAt: string | null } | { kind: 'link'; link: string } | { kind: 'signin' } | { kind: 'error'; message: string | null }

/** The part of the ID check block a state shows: Start again for a check that never happened. */
export function idPart(status: IdState): 'start' | 'continue' | 'passed' | 'review' | 'failed' {
  if (status === 'in_progress') return 'continue'
  if (status === 'passed' || status === 'review' || status === 'failed') return status
  return 'start'
}

/**
 * Reads this site's answer about a member's ID check: where it stands, or the link to its page at Share (https, or
 * http on this machine, and nothing but /id/ and a token); the sign-in link for someone not signed in; else the
 * words given, or null to keep the page's own.
 */
export function readIdAnswer(status: number, body: unknown): IdAnswer {
  if (status === 401) return { kind: 'signin' }
  const b = typeof body === 'object' && body !== null ? (body as Record<string, unknown>) : {}
  if (status !== 200) return { kind: 'error', message: typeof b.message === 'string' && b.message.trim() ? b.message : null }
  if (typeof b.link === 'string') {
    const ok = /^(https:\/\/[A-Za-z0-9.-]+|http:\/\/(localhost|127\.0\.0\.1))(:\d{1,5})?\/id\/[A-Za-z0-9_-]{43}$/.test(b.link)
    return ok ? { kind: 'link', link: b.link } : { kind: 'error', message: null }
  }
  const state = ID_STATES.find((x) => x === b.status)
  if (!state) return { kind: 'error', message: null }
  return { kind: 'state', status: state, finishedAt: typeof b.finished_at === 'string' ? b.finished_at : null }
}

/** One document the firm sent a member, as this site opened it (includes/deliveries.php). */
export interface Delivered {
  files: { name: string; size: number }[]
  more: number
  link: string
  sent_at: string
  expires_at: string
}

export type DeliveriesAnswer = { kind: 'list'; items: Delivered[] } | { kind: 'signin' } | { kind: 'error'; message: string | null }

/** Reads this site's answer: only entries whose link has a share link's shape (https, or http on this machine); which
 * address is Share's the server has already checked. */
export function readDeliveries(status: number, body: unknown): DeliveriesAnswer {
  if (status === 401) return { kind: 'signin' }
  const b = typeof body === 'object' && body !== null ? (body as Record<string, unknown>) : {}
  if (status !== 200) return { kind: 'error', message: typeof b.message === 'string' && b.message.trim() ? b.message : null }
  if (!Array.isArray(b.deliveries)) return { kind: 'error', message: null }
  const items: Delivered[] = []
  for (const d of b.deliveries as unknown[]) {
    const x = typeof d === 'object' && d !== null ? (d as Record<string, unknown>) : {}
    const link = typeof x.link === 'string' ? x.link : ''
    if (!/^(https:\/\/[A-Za-z0-9.-]+|http:\/\/(localhost|127\.0\.0\.1))(:\d{1,5})?\/s\/[A-Za-z0-9_-]{16}\?r=[A-Za-z0-9_%-]{1,64}#[A-Za-z0-9_.-]{20,200}$/.test(link)) continue
    const files = Array.isArray(x.files) ? (x.files as unknown[]).flatMap((f) => (typeof f === 'object' && f !== null && typeof (f as { name?: unknown }).name === 'string' ? [{ name: (f as { name: string }).name, size: Number((f as { size?: unknown }).size) || 0 }] : [])) : []
    items.push({ files, more: Math.max(0, Number(x.more) || 0), link, sent_at: typeof x.sent_at === 'string' ? x.sent_at : '', expires_at: typeof x.expires_at === 'string' ? x.expires_at : '' })
  }
  return { kind: 'list', items }
}

/** A delivery's name on the list: its first file, and how many more it holds. */
export function deliveredName(d: Delivered, moreWords: string): string {
  const others = d.files.length - 1 + d.more
  const first = d.files[0]?.name ?? ''
  return others > 0 ? `${first} ${moreWords.replace('%d', String(others))}` : first
}

/** A size in the page's language, in the largest unit that keeps it at or above one (12 KB, 3.4 MB). */
export function fileSize(bytes: number, lang: string | undefined): string {
  const units = ['byte', 'kilobyte', 'megabyte', 'gigabyte', 'terabyte'] as const
  let n = Math.max(0, bytes)
  let i = 0
  while (n >= 1000 && i < units.length - 1) {
    n /= 1000
    i++
  }
  return new Intl.NumberFormat(lang, { style: 'unit', unit: units[i], unitDisplay: i === 0 ? 'long' : 'short', maximumFractionDigits: i === 0 || n >= 10 ? 0 : 1 }).format(n)
}

/** What follows a delivery's name: when it was sent, its size when every file is listed, and until when it opens. */
export function deliveredDetails(d: Delivered, words: { sent: string; until: string }, lang: string | undefined): string[] {
  const day = (iso: string) => new Date(iso).toLocaleDateString(lang, { dateStyle: 'long' })
  const out: string[] = []
  if (d.sent_at && !Number.isNaN(Date.parse(d.sent_at))) out.push(words.sent.replace('%s', day(d.sent_at)))
  if (d.more === 0 && d.files.length > 0) out.push(fileSize(d.files.reduce((n, f) => n + f.size, 0), lang))
  if (d.expires_at && !Number.isNaN(Date.parse(d.expires_at))) out.push(words.until.replace('%s', day(d.expires_at)))
  return out
}
