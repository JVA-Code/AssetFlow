import { LocalStorage } from 'quasar'

const KEY = 'recent_scans'
const LIMIT = 8

export const recentScans = {
  list: () => LocalStorage.getItem(KEY) || [],

  add({ asset_code, asset_name }) {
    const rest = this.list().filter((r) => r.asset_code !== asset_code)
    LocalStorage.set(KEY, [{ asset_code, asset_name }, ...rest].slice(0, LIMIT))
  },

  clear: () => LocalStorage.remove(KEY),
}
