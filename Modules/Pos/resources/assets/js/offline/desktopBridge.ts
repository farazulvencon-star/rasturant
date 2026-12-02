export interface OfflineDesktopBridge {
  isDesktop: boolean
  isOfflineMode: boolean
  remoteOrigin: string
  readStateSync: () => Record<string, any> | null
  writeState: (state: Record<string, any>) => Promise<boolean>
  syncRemote: (
    endpoint: string,
    token: string | null,
    payload: Record<string, any>,
    locale?: string,
  ) => Promise<{ ok: boolean; status: number; data: any }>
  checkOnline: () => Promise<boolean>
  switchToLive: (targetPath?: string) => Promise<void>
}

declare global {
  interface Window {
    biriyaniDesktop?: OfflineDesktopBridge
  }
}

export const OFFLINE_STORAGE_KEY = 'biriyani_boithok_pos_offline_v1'

export function getDesktopBridge(): OfflineDesktopBridge | null {
  if (typeof window === 'undefined') return null
  return window.biriyaniDesktop?.isDesktop ? window.biriyaniDesktop : null
}

export function isOfflineShell(): boolean {
  return Boolean(getDesktopBridge()?.isOfflineMode)
}

export function readPersistedRawState(): Record<string, any> | null {
  const bridge = getDesktopBridge()
  if (bridge) {
    try {
      const diskState = bridge.readStateSync()
      if (diskState && typeof diskState === 'object') {
        return diskState
      }
    } catch {
      // Fall back to localStorage below
    }
  }

  if (typeof localStorage === 'undefined') return null

  try {
    const raw = localStorage.getItem(OFFLINE_STORAGE_KEY)
    return raw ? (JSON.parse(raw) as Record<string, any>) : null
  } catch {
    return null
  }
}

export function writePersistedRawState(state: Record<string, any>): void {
  const serialized = JSON.stringify(state)

  if (typeof localStorage !== 'undefined') {
    try {
      localStorage.setItem(OFFLINE_STORAGE_KEY, serialized)
    } catch {
      // Ignore quota errors in browser mode
    }
  }

  const bridge = getDesktopBridge()
  if (bridge) {
    void bridge.writeState(JSON.parse(serialized)).catch(() => undefined)
  }
}

export function randomHex(bytes = 16): string {
  if (typeof crypto !== 'undefined' && typeof crypto.getRandomValues === 'function') {
    const arr = new Uint8Array(bytes)
    crypto.getRandomValues(arr)
    return Array.from(arr, (b) => b.toString(16).padStart(2, '0')).join('')
  }

  let out = ''
  for (let i = 0; i < bytes * 2; i++) {
    out += Math.floor(Math.random() * 16).toString(16)
  }
  return out
}

export function createUuid(): string {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return crypto.randomUUID()
  }

  const hex = randomHex(16)
  return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-4${hex.slice(13, 16)}-a${hex.slice(17, 20)}-${hex.slice(20, 32)}`
}

export async function sha256Hex(input: string): Promise<string> {
  if (typeof crypto !== 'undefined' && crypto.subtle && typeof TextEncoder !== 'undefined') {
    const encoded = new TextEncoder().encode(input)
    const digest = await crypto.subtle.digest('SHA-256', encoded)
    return Array.from(new Uint8Array(digest), (b) => b.toString(16).padStart(2, '0')).join('')
  }

  // Fallback FNV-1a mix for non-secure test contexts without SubtleCrypto
  let h1 = 0x811c9dc5
  let h2 = 0xdeadbeef
  for (let i = 0; i < input.length; i++) {
    const ch = input.charCodeAt(i)
    h1 = Math.imul(h1 ^ ch, 0x01000193)
    h2 = Math.imul(h2 ^ (ch + i), 0x01000193)
  }
  return `${(h1 >>> 0).toString(16).padStart(8, '0')}${(h2 >>> 0).toString(16).padStart(8, '0')}`
}
