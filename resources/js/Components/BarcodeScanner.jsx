import { useEffect, useRef, useState } from 'react'
import wasmUrl from 'zxing-wasm/reader/zxing_reader.wasm?url'

const BARCODE_FORMATS = [
    'aztec', 'code_128', 'code_39', 'code_93', 'codabar',
    'data_matrix', 'ean_13', 'ean_8', 'itf', 'pdf417',
    'qr_code', 'upc_a', 'upc_e',
]

// the built-in scanner of the browser, or our own copy when it has none (iPhone, Firefox, Windows)
async function makeDetector() {
    if ('BarcodeDetector' in window) {
        try {
            const supported = await window.BarcodeDetector.getSupportedFormats()
            const formats = supported.filter(format => BARCODE_FORMATS.includes(format))
            if (formats.includes('ean_13')) return new window.BarcodeDetector({ formats })
        } catch {
            // use our own copy
        }
    }

    const { BarcodeDetector, prepareZXingModule } = await import('barcode-detector/ponyfill')
    // load the scanner file from our own server, so it also works when that other website is down
    prepareZXingModule({
        overrides: { locateFile: (path, prefix) => path.endsWith('.wasm') ? wasmUrl : prefix + path },
    })
    return new BarcodeDetector({ formats: BARCODE_FORMATS })
}

// continuous = stay open and keep scanning (for selling many items)
// paused = the page is asking something, do not scan now
export default function BarcodeScanner({ open, title = 'Scan Barcode', helper, status, continuous = false, paused = false, onClose, onDetected }) {
    const videoRef = useRef(null)
    const streamRef = useRef(null)
    const rafRef = useRef(null)
    const detectedRef = useRef(false)
    const onDetectedRef = useRef(onDetected)
    const pausedRef = useRef(paused)
    const lastRef = useRef({ code: '', at: 0 })
    const [error, setError] = useState('')
    const [manualCode, setManualCode] = useState('')

    useEffect(() => {
        onDetectedRef.current = onDetected
        pausedRef.current = paused
    }, [onDetected, paused])

    useEffect(() => {
        if (!open) return undefined

        let cancelled = false
        detectedRef.current = false
        lastRef.current = { code: '', at: 0 }
        setError('')
        setManualCode('')

        const stopScanner = () => {
            if (rafRef.current) clearTimeout(rafRef.current)
            rafRef.current = null
            if (streamRef.current) {
                streamRef.current.getTracks().forEach(track => track.stop())
                streamRef.current = null
            }
        }

        const startScanner = async () => {
            if (!navigator.mediaDevices?.getUserMedia) {
                setError('The camera only works on an https page. Enter the barcode manually below.')
                return
            }

            let detector
            try {
                detector = await makeDetector()
            } catch {
                setError('The scanner could not start. Check the connection, or enter the barcode manually below.')
                return
            }
            if (cancelled) return

            try {
                const stream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: { ideal: 'environment' } },
                    audio: false,
                })

                if (cancelled) {
                    stream.getTracks().forEach(track => track.stop())
                    return
                }

                streamRef.current = stream
                if (videoRef.current) {
                    videoRef.current.srcObject = stream
                    await videoRef.current.play()
                }

                const scanFrame = async () => {
                    if (cancelled || detectedRef.current || !videoRef.current) return

                    // after a question, the item still in front of the camera is not scanned again
                    if (pausedRef.current) lastRef.current.at = Date.now()

                    if (videoRef.current.readyState >= 2 && !pausedRef.current) {
                        try {
                            const codes = await detector.detect(videoRef.current)
                            if (cancelled) return
                            const barcode = codes.find(code => code.rawValue)?.rawValue?.trim()
                            if (barcode && !continuous) {
                                detectedRef.current = true
                                stopScanner()
                                onDetectedRef.current(barcode)
                                return
                            }
                            if (barcode) {
                                // the same item still in front of the camera is not a second item
                                const last = lastRef.current
                                const isNew = barcode !== last.code || Date.now() - last.at > 1500
                                lastRef.current = { code: barcode, at: Date.now() }
                                if (isNew) onDetectedRef.current(barcode)
                            }
                        } catch (scanError) {
                            setError('Could not read the barcode clearly. Align it inside the frame or enter it manually.')
                        }
                    }

                    // a few times per second is enough and keeps the phone cool
                    rafRef.current = setTimeout(scanFrame, 120)
                }

                rafRef.current = setTimeout(scanFrame, 120)
            } catch (cameraError) {
                setError('Camera permission was blocked or no camera was found. Enter the barcode manually below.')
            }
        }

        startScanner()

        return () => {
            cancelled = true
            stopScanner()
        }
    }, [open, continuous])

    if (!open) return null

    const submitManualCode = () => {
        const code = manualCode.trim()
        if (code) onDetectedRef.current(code)
        setManualCode('')
    }

    return (
        <div className="barcode-scanner-backdrop" role="dialog" aria-modal="true" aria-labelledby="barcode-scanner-title">
            <div className="barcode-scanner-card">
                <div className="barcode-scanner-header">
                    <div>
                        <h3 id="barcode-scanner-title">{title}</h3>
                        <p>{helper || 'Point your phone camera at the barcode.'}</p>
                    </div>
                    <button type="button" onClick={onClose} aria-label="Close barcode scanner">✕</button>
                </div>

                <div className="barcode-video-shell">
                    <video ref={videoRef} muted playsInline autoPlay />
                    <div className="barcode-scan-frame">
                        <span />
                        <span />
                        <span />
                        <span />
                    </div>
                    <div className="barcode-scan-line" />
                </div>

                {status && <div className={`barcode-notice barcode-notice--${status.type} tt-scan-status`} role="status">{status.text}</div>}
                {error && <div className="barcode-scanner-error">⚠️ {error}</div>}

                <div className="barcode-manual-entry">
                    <label htmlFor="manual-barcode">Manual barcode entry</label>
                    <div>
                        <input
                            id="manual-barcode"
                            type="text"
                            value={manualCode}
                            onChange={event => setManualCode(event.target.value)}
                            onKeyDown={event => event.key === 'Enter' && submitManualCode()}
                            placeholder="Type or paste barcode number"
                        />
                        <button type="button" onClick={submitManualCode}>Use Code</button>
                    </div>
                </div>
            </div>
        </div>
    )
}
