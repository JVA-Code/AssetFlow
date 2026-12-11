import QRCode from 'qrcode'

const escapeHtml = (value) =>
  String(value ?? '').replace(
    /[&<>"']/g,
    (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c],
  )

const SHEET_CSS = `
  @page { margin: 8mm; }
  * { box-sizing: border-box; }
  body { margin: 0; font-family: Arial, Helvetica, sans-serif; color: #000; }
  .sheet { display: flex; flex-wrap: wrap; gap: 3mm; }
  .label {
    width: 62mm; height: 30mm; border: 0.3mm solid #000; border-radius: 1.5mm;
    padding: 2mm; display: flex; align-items: center; gap: 2.5mm;
    page-break-inside: avoid; break-inside: avoid;
  }
  .label img { width: 24mm; height: 24mm; flex: none; }
  .text { min-width: 0; }
  .org { font-size: 6pt; letter-spacing: 0.4pt; text-transform: uppercase; color: #444; }
  .code { font-size: 10pt; font-weight: 700; margin: 0.8mm 0; word-break: break-all; }
  .name { font-size: 7.5pt; line-height: 1.2; overflow: hidden; max-height: 11mm; }
`

/**
 * Build a printable sheet of QR labels and open the browser print dialog.
 * The QR content is the plain asset code, so the mobile app (or any scanner) reads it as text.
 *
 * @param {{ asset_code: string, asset_name: string }[]} assets
 * @param {string} orgName printed small at the top of each label
 */
export async function printQrLabels(assets, orgName = 'AssetFlow') {
  const win = window.open('', '_blank')
  if (!win) throw new Error('The browser blocked the print window. Allow pop-ups and try again.')

  win.document.write('<p style="font-family:Arial">Preparing labels…</p>')

  const labels = await Promise.all(
    assets.map(async (a) => {
      const src = await QRCode.toDataURL(a.asset_code, {
        errorCorrectionLevel: 'M',
        margin: 0,
        width: 300,
      })

      return `<div class="label">
        <img src="${src}" alt="${escapeHtml(a.asset_code)}" />
        <div class="text">
          <div class="org">${escapeHtml(orgName)}</div>
          <div class="code">${escapeHtml(a.asset_code)}</div>
          <div class="name">${escapeHtml(a.asset_name)}</div>
        </div>
      </div>`
    }),
  )

  win.document.open()
  win.document.write(`<!doctype html><html><head><meta charset="utf-8">
    <title>QR labels</title><style>${SHEET_CSS}</style></head>
    <body><div class="sheet">${labels.join('')}</div></body></html>`)
  win.document.close()

  win.onload = () => {
    win.focus()
    win.print()
  }
}
