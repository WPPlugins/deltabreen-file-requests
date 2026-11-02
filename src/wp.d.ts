// The parts of WordPress's script globals (window.wp) the block editor code uses, typed as narrowly as it uses
// them. WordPress loads these scripts itself; the plugin bundles none of them.
import type { ComponentType, ReactNode } from 'react'

declare global {
  /** What PHP tells the editor (deltabreen_share_editor_config). */
  interface DeltabreenShareConfig {
    base: string
    site: string
    devHttp: boolean
    connected: boolean
    canManage: boolean
  }

  interface Window {
    deltabreenShare?: DeltabreenShareConfig
  }

  interface EditProps<A> {
    attributes: A
    setAttributes: (next: Partial<A>) => void
  }

  interface SelectOption {
    label: string
    value: string
  }

  /** A shortcode as the block editor hands it to a transform: its named settings. */
  interface ShortcodeMatch {
    named: Record<string, string | undefined>
  }

  /** How pasted content becomes a block: a shortcode by its tag (WordPress reads its attributes even when there are
   * none), or raw HTML a test picks out. */
  type BlockTransform =
    | { type: 'shortcode'; tag: string; attributes: Record<string, { type: string; shortcode: (s: ShortcodeMatch) => unknown }> }
    | { type: 'raw'; priority?: number; isMatch: (node: Node) => boolean; transform: (node: Node) => unknown }

  interface ControlSize {
    __nextHasNoMarginBottom?: boolean
    __next40pxDefaultSize?: boolean
  }

  const wp: {
    i18n: {
      __: (text: string, domain: string) => string
    }
    element: {
      useState: typeof import('react').useState
      useEffect: typeof import('react').useEffect
    }
    apiFetch: <T>(options: { path: string; method?: 'GET' | 'POST' }) => Promise<T>
    blocks: {
      registerBlockType: <A>(name: string, settings: { edit: ComponentType<EditProps<A>>; save: () => null; transforms?: { from: BlockTransform[] } }) => unknown
      createBlock: (name: string, attributes?: Record<string, unknown>) => unknown
    }
    blockEditor: {
      useBlockProps: (props?: Record<string, string>) => Record<string, string>
      InspectorControls: ComponentType<{ children?: ReactNode }>
      URLInput: ComponentType<{ label?: string; value: string; onChange: (url: string) => void; __nextHasNoMarginBottom?: boolean }>
    }
    components: {
      PanelBody: ComponentType<{ title: string; initialOpen?: boolean; children?: ReactNode }>
      Placeholder: ComponentType<{ icon?: string; label: string; instructions?: string; children?: ReactNode }>
      TextControl: ComponentType<ControlSize & { label: string; value: string; onChange: (value: string) => void; help?: string; placeholder?: string }>
      SelectControl: ComponentType<ControlSize & { label: string; value: string; options: SelectOption[]; onChange: (value: string) => void; help?: string }>
      RangeControl: ComponentType<ControlSize & { label: string; value: number; min: number; max: number; step?: number; onChange: (value?: number) => void; help?: string }>
      ExternalLink: ComponentType<{ href: string; children?: ReactNode }>
      Button: ComponentType<{ variant?: 'primary' | 'secondary' | 'link'; onClick?: () => void; disabled?: boolean; isBusy?: boolean; children?: ReactNode }>
      Notice: ComponentType<{ status?: 'info' | 'warning' | 'error' | 'success'; isDismissible?: boolean; children?: ReactNode }>
    }
  }
}

export {}
