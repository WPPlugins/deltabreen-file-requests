// The block editor side of the Share file request block: choose a request (from the workspace's list once the site
// is connected, else by pasting its link), how the form looks and when it loads, and see at once whether the page
// can show it. PHP draws the page itself (includes/render.php), so the saved post holds only these settings. The
// client's file request block (includes/members.php) chooses one of the requests for people you invite instead, and
// the ID check block (includes/idcheck.php) has nothing to choose: what a check covers is set in Share. A pasted
// shortcode, or a request's link pasted on a line of its own, becomes the matching block.
import { allowUrl, parseLink } from './link'

interface Attributes {
  link: string
  theme: 'light' | 'dark' | 'auto'
  height: number
  load: 'visible' | 'click'
  redirect: string
}

interface MemberAttributes {
  requestId: string
  theme: Attributes['theme']
  height: number
  redirect: string
}

/** A file request as this site's own REST route lists it (includes/rest.php). */
interface SiteRequest {
  id: string
  title: string
  status: string
  link: string
  visibility: string
  allowed_here: boolean
}

/** What that route answers: the requests, and which blocks for signed-in members Share allows this site. */
interface SiteRequests {
  requests: SiteRequest[]
  blocks: { member_requests: boolean; id_checks: boolean; deliveries: boolean }
}

const config: DeltabreenShareConfig = window.deltabreenShare ?? { base: 'https://share.deltabreen.eu', site: '', devHttp: false, connected: false, canManage: false }
// Every call names the text domain as a literal, which is how translate.wordpress.org finds the words in the
// bundle; the bundle keeps no comments, so no string has placeholders that would need a translators' note.
const { __ } = wp.i18n
const { useEffect, useState } = wp.element
const { InspectorControls, URLInput, useBlockProps } = wp.blockEditor
const { Button, ExternalLink, Notice, PanelBody, Placeholder, RangeControl, SelectControl, TextControl } = wp.components

/** A request's state in words, for the ones that are not taking files right now. */
const statusWord = (status: string): string => (status === 'closed' ? __('closed', 'deltabreen-file-requests') : __('paused', 'deltabreen-file-requests'))

const isTheme = (v: string): v is Attributes['theme'] => v === 'light' || v === 'dark' || v === 'auto'
const isLoad = (v: string): v is Attributes['load'] => v === 'visible' || v === 'click'

/** The workspace's requests through this site, once connected; null until they arrive or when they cannot. */
function useRequests(): { requests: SiteRequest[] | null; memberRequests: boolean | null; idChecks: boolean | null; deliveries: boolean | null; failed: boolean; reload: () => void } {
  const [answer, setAnswer] = useState<SiteRequests | null>(null)
  const [failed, setFailed] = useState(false)
  const [round, setRound] = useState(0)
  useEffect(() => {
    if (!config.connected) return
    wp.apiFetch<SiteRequests>({ path: '/deltabreen-share/v1/requests' })
      .then((a) => { setAnswer(a); setFailed(false) })
      .catch(() => setFailed(true))
  }, [round])
  return { requests: answer?.requests ?? null, memberRequests: answer ? answer.blocks.member_requests : null, idChecks: answer ? answer.blocks.id_checks : null, deliveries: answer ? answer.blocks.deliveries : null, failed, reload: () => setRound((n) => n + 1) }
}

/** Lets this site show a request, through Share; the list is read again after. */
function useAllow(reload: () => void): { allowing: boolean; allowFailed: boolean; allowHere: (r: SiteRequest) => Promise<void> } {
  const [allowing, setAllowing] = useState(false)
  const [allowFailed, setAllowFailed] = useState(false)
  async function allowHere(r: SiteRequest) {
    setAllowing(true)
    setAllowFailed(false)
    try {
      await wp.apiFetch<{ allowed: boolean }>({ path: `/deltabreen-share/v1/requests/${r.id}/allow`, method: 'POST' })
      reload()
    } catch {
      setAllowFailed(true)
    } finally {
      setAllowing(false)
    }
  }
  return { allowing, allowFailed, allowHere }
}

function Edit({ attributes, setAttributes }: EditProps<Attributes>) {
  const blockProps = useBlockProps()
  const request = parseLink(attributes.link, config.devHttp)
  const { requests, failed, reload } = useRequests()
  const chosen = requests?.find((r) => r.link === attributes.link) ?? null
  const { allowing, allowFailed, allowHere } = useAllow(reload)

  const linkField = (
    <TextControl
      label={__('File request link', 'deltabreen-file-requests')}
      value={attributes.link}
      placeholder={`${config.base}/r/…`}
      help={attributes.link && !request ? __('Paste the link exactly as Share copies it: it ends with # and a long code.', 'deltabreen-file-requests') : __('In Share, open Requests and copy the request\'s link.', 'deltabreen-file-requests')}
      onChange={(link) => setAttributes({ link: link.trim() })}
      __nextHasNoMarginBottom
      __next40pxDefaultSize
    />
  )
  const picker = requests && requests.length > 0 && (
    <SelectControl
      label={__('File request', 'deltabreen-file-requests')}
      value={chosen?.id ?? ''}
      options={[{ label: __('Choose a file request', 'deltabreen-file-requests'), value: '' }, ...requests.map((r) => ({ label: r.status === 'active' ? r.title : `${r.title} (${statusWord(r.status)})`, value: r.id }))]}
      onChange={(id) => {
        const r = requests.find((x) => x.id === id)
        if (r) setAttributes({ link: r.link })
      }}
      __nextHasNoMarginBottom
      __next40pxDefaultSize
    />
  )
  // Whether this site may show the chosen request: known once connected, else a link to Share that asks.
  const allowed = chosen ? (
    chosen.allowed_here ? (
      <p>{__('This site may show this request.', 'deltabreen-file-requests')}</p>
    ) : config.canManage ? (
      <p>
        {__('Share shows a request only on the websites listed for it, and this site is not listed yet.', 'deltabreen-file-requests')}{' '}
        <Button variant="secondary" isBusy={allowing} disabled={allowing} onClick={() => void allowHere(chosen)}>{__('Allow this site', 'deltabreen-file-requests')}</Button>
      </p>
    ) : (
      <p>{__('Share does not list this site for the request yet. Ask an administrator to allow it.', 'deltabreen-file-requests')}</p>
    )
  ) : request ? (
    <p>
      {__('Share shows a request only on the websites listed for it.', 'deltabreen-file-requests')}{' '}
      <ExternalLink href={allowUrl(config.base, config.site, request.slug)}>{__('Allow this site in Share', 'deltabreen-file-requests')}</ExternalLink>
    </p>
  ) : null

  return (
    <div {...blockProps}>
      <InspectorControls>
        <PanelBody title={__('File request', 'deltabreen-file-requests')}>
          {picker}
          {linkField}
          <LookControls theme={attributes.theme} height={attributes.height} onTheme={(theme) => setAttributes({ theme })} onHeight={(height) => setAttributes({ height })} />
          <SelectControl
            label={__('Load the form', 'deltabreen-file-requests')}
            value={attributes.load}
            options={[
              { label: __('When it comes into view', 'deltabreen-file-requests'), value: 'visible' },
              { label: __('After the visitor clicks a button', 'deltabreen-file-requests'), value: 'click' },
            ]}
            help={attributes.load === 'click' ? __('Nothing loads from Share until a visitor asks for the form.', 'deltabreen-file-requests') : undefined}
            onChange={(load) => isLoad(load) && setAttributes({ load })}
            __nextHasNoMarginBottom
            __next40pxDefaultSize
          />
        </PanelBody>
        <AfterSending redirect={attributes.redirect} onChange={(redirect) => setAttributes({ redirect })} />
      </InspectorControls>
      <Placeholder
        icon="upload"
        label={chosen ? chosen.title : __('Share file request', 'deltabreen-file-requests')}
        instructions={request ? __('This page shows the file request below. Preview the page to see it.', 'deltabreen-file-requests') : __('Visitors send you files or answers, encrypted in their browser.', 'deltabreen-file-requests')}
      >
        {failed && <Notice status="warning" isDismissible={false}>{__('Share could not be reached, so the list of requests is missing. Paste a link instead.', 'deltabreen-file-requests')}</Notice>}
        {allowFailed && <Notice status="error" isDismissible={false}>{__('This site could not be allowed. Check its connection under Settings, Share.', 'deltabreen-file-requests')}</Notice>}
        {request ? (
          <>
            <p>
              <code>{`${request.origin}/r/${request.slug}`}</code>
            </p>
            {allowed}
          </>
        ) : (
          picker || linkField
        )}
      </Placeholder>
    </div>
  )
}

/** Where a visitor goes once everything is sent: a page on this site or anywhere, or nowhere, keeping the form's own message. */
function AfterSending({ redirect, onChange }: { redirect: string; onChange: (redirect: string) => void }) {
  return (
    <PanelBody title={__('After sending', 'deltabreen-file-requests')} initialOpen={redirect !== ''}>
      <URLInput label={__('Go to this page', 'deltabreen-file-requests')} value={redirect} onChange={(url) => onChange(url.trim())} __nextHasNoMarginBottom />
      <p className="components-base-control__help">
        {__('A thank-you page, for instance: search for one of this site\'s pages or paste a link. Leave it empty to keep the form\'s own message. With a checklist, the visitor goes there once everything you asked for has arrived.', 'deltabreen-file-requests')}
      </p>
    </PanelBody>
  )
}

/** The look and starting height, shared by both blocks' settings. */
function LookControls({ theme, height, onTheme, onHeight }: { theme: Attributes['theme']; height: number; onTheme: (t: Attributes['theme']) => void; onHeight: (h: number) => void }) {
  return (
    <>
      <SelectControl
        label={__('Look', 'deltabreen-file-requests')}
        value={theme}
        options={[
          { label: __('Light', 'deltabreen-file-requests'), value: 'light' },
          { label: __('Dark', 'deltabreen-file-requests'), value: 'dark' },
          { label: __('Follow the visitor\'s device', 'deltabreen-file-requests'), value: 'auto' },
        ]}
        onChange={(t) => isTheme(t) && onTheme(t)}
        __nextHasNoMarginBottom
        __next40pxDefaultSize
      />
      <RangeControl
        label={__('Starting height, in pixels', 'deltabreen-file-requests')}
        help={__('The form grows or shrinks to fit once it loads.', 'deltabreen-file-requests')}
        value={height}
        min={200}
        max={1200}
        step={10}
        onChange={(h) => onHeight(h ?? 640)}
        __nextHasNoMarginBottom
        __next40pxDefaultSize
      />
    </>
  )
}

function EditMember({ attributes, setAttributes }: EditProps<MemberAttributes>) {
  const blockProps = useBlockProps()
  const { requests, memberRequests, failed, reload } = useRequests()
  const forInvited = requests?.filter((r) => r.visibility === 'private') ?? []
  const chosen = forInvited.find((r) => r.id === attributes.requestId) ?? null
  const { allowing, allowFailed, allowHere } = useAllow(reload)

  const picker = forInvited.length > 0 && (
    <SelectControl
      label={__('File request', 'deltabreen-file-requests')}
      value={chosen?.id ?? ''}
      options={[{ label: __('Choose a file request', 'deltabreen-file-requests'), value: '' }, ...forInvited.map((r) => ({ label: r.status === 'active' ? r.title : `${r.title} (${statusWord(r.status)})`, value: r.id }))]}
      help={__('Only file requests for people you invite are listed.', 'deltabreen-file-requests')}
      onChange={(requestId) => setAttributes({ requestId })}
      __nextHasNoMarginBottom
      __next40pxDefaultSize
    />
  )
  // What still stands between this block and a client's own place, in the order it must be done.
  const missing = !config.connected ? (
    <p>{__('Connect this site to Share first, under Settings, Share.', 'deltabreen-file-requests')}</p>
  ) : memberRequests === false ? (
    <p>{__('Share has not turned this on for this site yet. In Share, under Requests, tick "Give each client signed in to this website their own place on a file request" for this site.', 'deltabreen-file-requests')}</p>
  ) : requests && forInvited.length === 0 ? (
    <p>{__('In Share, make a file request for people you invite, then choose it here.', 'deltabreen-file-requests')}</p>
  ) : chosen && !chosen.allowed_here ? (
    config.canManage ? (
      <p>
        {__('Share shows a request only on the websites listed for it, and this site is not listed yet.', 'deltabreen-file-requests')}{' '}
        <Button variant="secondary" isBusy={allowing} disabled={allowing} onClick={() => void allowHere(chosen)}>{__('Allow this site', 'deltabreen-file-requests')}</Button>
      </p>
    ) : (
      <p>{__('Share does not list this site for the request yet. Ask an administrator to allow it.', 'deltabreen-file-requests')}</p>
    )
  ) : null

  return (
    <div {...blockProps}>
      <InspectorControls>
        <PanelBody title={__('File request', 'deltabreen-file-requests')}>
          {picker}
          <LookControls theme={attributes.theme} height={attributes.height} onTheme={(theme) => setAttributes({ theme })} onHeight={(height) => setAttributes({ height })} />
        </PanelBody>
        <AfterSending redirect={attributes.redirect} onChange={(redirect) => setAttributes({ redirect })} />
      </InspectorControls>
      <Placeholder
        icon="id"
        label={chosen ? chosen.title : __('Share client\'s file request', 'deltabreen-file-requests')}
        instructions={__('Each client signed in to this site gets their own place on the request, with no code to type. Visitors who are not signed in see a link to sign in.', 'deltabreen-file-requests')}
      >
        {failed && <Notice status="warning" isDismissible={false}>{__('Share could not be reached, so the list of requests is missing. Try again in a moment.', 'deltabreen-file-requests')}</Notice>}
        {allowFailed && <Notice status="error" isDismissible={false}>{__('This site could not be allowed. Check its connection under Settings, Share.', 'deltabreen-file-requests')}</Notice>}
        {missing ?? (chosen ? <p>{__('Preview the page while signed in to see the form.', 'deltabreen-file-requests')}</p> : picker)}
      </Placeholder>
    </div>
  )
}

function EditIdCheck() {
  const blockProps = useBlockProps()
  const { idChecks, failed } = useRequests()
  // What still stands between this block and a client's ID check, in the order it must be done.
  const missing = !config.connected ? (
    <p>{__('Connect this site to Share first, under Settings, Share.', 'deltabreen-file-requests')}</p>
  ) : idChecks === false ? (
    <p>{__('Share has not turned ID checks on for this site yet. In Share, under Requests, tick "Let clients signed in to this website start an ID check" for this site, and choose what each check covers.', 'deltabreen-file-requests')}</p>
  ) : null
  return (
    <div {...blockProps}>
      <Placeholder
        icon="id-alt"
        label={__('Share ID check', 'deltabreen-file-requests')}
        instructions={__('Clients signed in to this site start an ID check here and see where it stands. Visitors who are not signed in see a link to sign in. What the check covers is chosen in Share.', 'deltabreen-file-requests')}
      >
        {failed && <Notice status="warning" isDismissible={false}>{__('Share could not be reached. Try again in a moment.', 'deltabreen-file-requests')}</Notice>}
        {missing ?? (idChecks ? <p>{__('Preview the page while signed in to see it.', 'deltabreen-file-requests')}</p> : null)}
      </Placeholder>
    </div>
  )
}

function EditDeliveries() {
  const blockProps = useBlockProps()
  const { deliveries, failed } = useRequests()
  const missing = !config.connected ? (
    <p>{__('Connect this site to Share first, under Settings, Share.', 'deltabreen-file-requests')}</p>
  ) : deliveries === false ? (
    <p>{__('Share has not turned this on for this site yet. In Share, under Requests, tick "Show files you send in clients\' portals on this website" for this site, and compare the security code Settings, Share shows here.', 'deltabreen-file-requests')}</p>
  ) : null
  return (
    <div {...blockProps}>
      <Placeholder
        icon="media-document"
        label={__('Share documents for a client', 'deltabreen-file-requests')}
        instructions={__('Clients signed in to this site see the files you sent them through Share, and open each after confirming their email. Visitors who are not signed in see a link to sign in.', 'deltabreen-file-requests')}
      >
        {failed && <Notice status="warning" isDismissible={false}>{__('Share could not be reached. Try again in a moment.', 'deltabreen-file-requests')}</Notice>}
        {missing ?? (deliveries ? <p>{__('In Share, send a file and choose to show it in their portal on this site. Preview the page while signed in as them to see it.', 'deltabreen-file-requests')}</p> : null)}
      </Placeholder>
    </div>
  )
}

/** A shortcode's named setting as text, empty when it is missing. */
const named = (s: ShortcodeMatch, name: string): string => s.named[name] ?? ''

/** A shortcode's look and starting height, as the block keeps them. */
const lookFrom = {
  theme: { type: 'string', shortcode: (s: ShortcodeMatch) => (isTheme(named(s, 'theme')) ? named(s, 'theme') : 'light') },
  height: { type: 'number', shortcode: (s: ShortcodeMatch) => Number(named(s, 'height')) || 640 },
  redirect: { type: 'string', shortcode: (s: ShortcodeMatch) => named(s, 'redirect') },
}

wp.blocks.registerBlockType<Attributes>('deltabreen/file-request', {
  edit: Edit,
  save: () => null,
  transforms: {
    from: [
      {
        type: 'shortcode',
        tag: 'deltabreen_file_request',
        attributes: { ...lookFrom, link: { type: 'string', shortcode: (s: ShortcodeMatch) => named(s, 'link') }, load: { type: 'string', shortcode: (s: ShortcodeMatch) => (named(s, 'load') === 'click' ? 'click' : 'visible') } },
      },
      {
        // Ahead of WordPress's own embed, which would try the link as a video and fail.
        type: 'raw',
        priority: 5,
        isMatch: (node: Node) => node.nodeName === 'P' && parseLink(node.textContent ?? '', config.devHttp) !== null,
        transform: (node: Node) => wp.blocks.createBlock('deltabreen/file-request', { link: (node.textContent ?? '').trim() }),
      },
    ],
  },
})
wp.blocks.registerBlockType<MemberAttributes>('deltabreen/member-request', {
  edit: EditMember,
  save: () => null,
  transforms: { from: [{ type: 'shortcode', tag: 'deltabreen_client_request', attributes: { ...lookFrom, requestId: { type: 'string', shortcode: (s: ShortcodeMatch) => named(s, 'id').toLowerCase() } } }] },
})
wp.blocks.registerBlockType<Record<string, never>>('deltabreen/id-check', { edit: EditIdCheck, save: () => null, transforms: { from: [{ type: 'shortcode', tag: 'deltabreen_id_check', attributes: {} }] } })
wp.blocks.registerBlockType<Record<string, never>>('deltabreen/deliveries', { edit: EditDeliveries, save: () => null, transforms: { from: [{ type: 'shortcode', tag: 'deltabreen_documents', attributes: {} }] } })
