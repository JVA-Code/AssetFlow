import { LocalStorage } from 'quasar'

const KEY = 'server_url'

// The API address is entered by the user on the login screen (LAN IP, Tailscale IP or a domain).
export const server = {
  get: () => LocalStorage.getItem(KEY) || '',

  set: (url) => LocalStorage.set(KEY, url),

  /**
   * "192.168.1.10:8081" -> "http://192.168.1.10:8081". Returns '' when the input is empty.
   */
  normalize(input) {
    let url = String(input || '').trim()
    if (!url) return ''
    if (!/^https?:\/\//i.test(url)) url = `http://${url}`
    return url.replace(/\/+$/, '')
  },
}
