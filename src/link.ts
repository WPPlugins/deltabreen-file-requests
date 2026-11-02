// A Share file request link, taken apart the way includes/link.php does it, so the block editor can say at once
// whether a pasted link will show.

export interface RequestLink {
  origin: string
  slug: string
  key: string
}

const PATTERN = /^(https?):\/\/([A-Za-z0-9.-]+|\[[0-9A-Fa-f:]+\])(?::([0-9]{1,5}))?\/(?:embed\/)?r\/([A-Za-z0-9_-]{16})#([A-Za-z0-9_-]{43})$/

/** The origin, slug and key of a file request link, or null for anything else. */
export function parseLink(raw: string, allowHttp: boolean): RequestLink | null {
  const link = raw.trim()
  if (!link || link.length > 400) return null
  const m = PATTERN.exec(link)
  if (!m) return null
  const scheme = m[1].toLowerCase()
  const host = m[2].toLowerCase()
  const local = host === 'localhost' || host === '127.0.0.1' || host === '[::1]'
  if (scheme === 'http' && !(allowHttp && local)) return null
  if (!local && (!host.includes('.') || /^[0-9.]+$/.test(host) || host.startsWith('['))) return null
  let port = m[3] ? `:${m[3]}` : ''
  if ((scheme === 'https' && port === ':443') || (scheme === 'http' && port === ':80')) port = ''
  return { origin: `${scheme}://${host}${port}`, slug: m[4], key: m[5] }
}

/** Share's page that lets this site show the request, with the site and the request named. */
export function allowUrl(base: string, site: string, slug: string): string {
  return `${base}/app/requests?allow=${encodeURIComponent(site)}&request=${encodeURIComponent(slug)}`
}
