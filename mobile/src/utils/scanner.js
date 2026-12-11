import { Capacitor } from '@capacitor/core'

// Google's on-device code scanner: no camera permission prompt, no custom scanner screen to build.
const MODULE_READY = 4 // GoogleBarcodeScannerModuleInstallState.COMPLETED

export const canScan = () => Capacitor.isNativePlatform()

/**
 * Opens the native scanner and resolves with the QR text, or null if the user cancelled.
 * Throws an Error with a readable message when scanning is not possible.
 */
export async function scanQr() {
  if (!canScan()) throw new Error('Scanning works in the installed Android app.')

  const { BarcodeScanner, BarcodeFormat } = await import('@capacitor-mlkit/barcode-scanning')

  const { supported } = await BarcodeScanner.isSupported()
  if (!supported) throw new Error('This device does not support scanning.')

  // First use: Google Play services downloads the scanner module once
  const { available } = await BarcodeScanner.isGoogleBarcodeScannerModuleAvailable()
  if (!available) await installScannerModule(BarcodeScanner)

  try {
    const { barcodes } = await BarcodeScanner.scan({ formats: [BarcodeFormat.QrCode] })
    return barcodes[0]?.rawValue?.trim() || null
  } catch (e) {
    // Closing the scanner without a result is not an error
    if (/cancel/i.test(e?.message || '')) return null
    throw e
  }
}

async function installScannerModule(BarcodeScanner) {
  await new Promise((resolve, reject) => {
    let handle
    BarcodeScanner.addListener('googleBarcodeScannerModuleInstallProgress', (event) => {
      if (event.state === MODULE_READY) {
        handle?.remove()
        resolve()
      } else if (event.state > MODULE_READY) {
        handle?.remove()
        reject(new Error('Could not download the scanner. Check your connection and try again.'))
      }
    }).then((h) => {
      handle = h
      BarcodeScanner.installGoogleBarcodeScannerModule().catch(reject)
    })
  })
}
