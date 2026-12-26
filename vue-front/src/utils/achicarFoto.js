/** Límites de una foto que viaja en un correo: 20 de ellas deben caber juntas en un solo envío. */
const LADO = 1280
const PESO = 330 * 1024

const aJpeg = (lienzo, calidad) => new Promise((si) => lienzo.toBlob(si, 'image/jpeg', calidad))

/**
 * Achica una foto en el propio navegador y la devuelve como JPEG (Blob) de
 * hasta 330 KB. También le quita los datos ocultos (lugar, celular…).
 * Lanza un error entendible si el archivo no es una imagen que se pueda abrir.
 */
export async function achicarFoto(archivo) {
  let imagen
  try {
    imagen = await createImageBitmap(archivo, { imageOrientation: 'from-image' })
  } catch {
    throw new Error('Ese archivo no se puede abrir como foto. Usa una imagen JPG o PNG.')
  }
  try {
    for (let lado = LADO; ; lado = Math.round(lado * 0.8)) {
      const escala = Math.min(1, lado / Math.max(imagen.width, imagen.height))
      const lienzo = document.createElement('canvas')
      lienzo.width = Math.max(1, Math.round(imagen.width * escala))
      lienzo.height = Math.max(1, Math.round(imagen.height * escala))
      const c = lienzo.getContext('2d')
      c.fillStyle = '#fff' // lo transparente, en blanco
      c.fillRect(0, 0, lienzo.width, lienzo.height)
      c.drawImage(imagen, 0, 0, lienzo.width, lienzo.height)
      for (const calidad of [0.8, 0.65, 0.5]) {
        const blob = await aJpeg(lienzo, calidad)
        if (!blob) throw new Error('No se pudo preparar la foto. Inténtalo otra vez.')
        if (blob.size <= PESO || lado < 300) return blob
      }
    }
  } finally {
    imagen.close()
  }
}
