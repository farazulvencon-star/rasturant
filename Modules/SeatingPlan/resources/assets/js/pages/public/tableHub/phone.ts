const LAST_TABLE_KEY = 'table-hub-link'

/** Keep what the router told us about this phone while it moves between the public pages. */
export function withPhone(
  link: string,
  mac: string | null,
  spot: string | null,
  connected = false,
): string {
  const url = new URL(link, window.location.origin)
  if (mac) url.searchParams.set('mac', mac)
  if (spot) url.searchParams.set('spot', spot)
  if (connected) url.searchParams.set('connected', '1')

  return url.pathname + url.search
}

/** Sign-in leaves this site for a moment; remember which table to come back to. */
export function rememberTableLink(link: string) {
  try {
    sessionStorage.setItem(LAST_TABLE_KEY, link)
  } catch {
    // Private windows may refuse storage; the guest then stays on the Wi-Fi page.
  }
}

export function lastTableLink(): string | null {
  try {
    const link = sessionStorage.getItem(LAST_TABLE_KEY)

    return link?.startsWith('/table-order/') ? link : null
  } catch {
    return null
  }
}
