/** Descarga un archivo (Blob) que devolvió el backend con el nombre indicado. */
export function descargarArchivo(blob, nombreArchivo) {
  const url = URL.createObjectURL(blob instanceof Blob ? blob : new Blob([blob]))
  const enlace = document.createElement('a')
  enlace.href = url
  enlace.download = nombreArchivo
  document.body.appendChild(enlace)
  enlace.click()
  enlace.remove()
  setTimeout(() => URL.revokeObjectURL(url), 60_000)
}
