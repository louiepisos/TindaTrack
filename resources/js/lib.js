// small helpers used by many pages

// money is added up in whole centavos, the same way the server does it
export const cents = (pesos) => Math.round(Number(pesos || 0) * 100)

export const peso = (amount) => (amount < 0 ? '-' : '') + '₱' + Math.abs(Number(amount || 0)).toLocaleString('en-PH', {
    minimumFractionDigits: 2, maximumFractionDigits: 2,
})

// a random key for each cart, so a cart sent twice is saved once
// (crypto.randomUUID only exists on https pages)
export const newKey = () => Array.from(crypto.getRandomValues(new Uint8Array(16)), b => b.toString(16).padStart(2, '0')).join('')

// some scanners drop or add the first 0 of the same barcode
export const sameBarcode = (a, b) => {
    const clean = (code) => String(code || '').trim().replace(/^0(\d{12})$/, '$1')
    return clean(a) !== '' && clean(a) === clean(b)
}

// first "running low" number for newly counted stock: one fifth of it
export const warnAt = (pieces) => Math.max(1, Math.round(Number(pieces || 0) / 5))

// phone photos are several MB: make them small before uploading
export async function shrinkPhoto(file, size = 600) {
    const image = await createImageBitmap(file)
    const scale = Math.min(1, size / Math.max(image.width, image.height))
    const canvas = document.createElement('canvas')
    canvas.width = Math.round(image.width * scale)
    canvas.height = Math.round(image.height * scale)
    const context = canvas.getContext('2d')
    context.fillStyle = '#fff' // see-through pictures get a white back
    context.fillRect(0, 0, canvas.width, canvas.height)
    context.drawImage(image, 0, 0, canvas.width, canvas.height)
    const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.82))
    return new File([blob], 'photo.jpg', { type: 'image/jpeg' })
}
