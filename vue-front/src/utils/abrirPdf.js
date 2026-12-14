/**
 * Abre en una pestaña nueva un PDF que pide el backend (con la sesión del
 * usuario, por eso no basta un enlace). La pestaña se abre antes de esperar
 * la respuesta para que el navegador no la bloquee como ventana emergente;
 * si igual la bloquea, el PDF se descarga.
 *
 * `peticion`: función que devuelve la promesa del PDF (un Blob).
 */
export async function abrirPdf(peticion, nombreArchivo = 'reporte.pdf') {
  const pestana = window.open('', '_blank')
  if (pestana) pestana.document.write('<p style="font-family:sans-serif;padding:16px">Preparando el PDF…</p>')

  try {
    const blob = await peticion()
    const url = URL.createObjectURL(new Blob([blob], { type: 'application/pdf' }))
    if (pestana) {
      pestana.location.href = url
    } else {
      const enlace = document.createElement('a')
      enlace.href = url
      enlace.download = nombreArchivo
      enlace.click()
    }
    setTimeout(() => URL.revokeObjectURL(url), 60_000)
  } catch (e) {
    pestana?.close()
    throw e
  }
}
