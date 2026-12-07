/**
 * Envío de formularios PKI vía fetch:
 *  - Si el servidor responde un ZIP, se descarga automáticamente (blob) y se
 *    muestra confirmación.
 *  - Si responde JSON con requiereConfirmacion, se muestra el modal rojo y, al
 *    confirmar, se reenvía con confirmar_regeneracion=1.
 *  - Si responde JSON con error/ok, se muestra en el área de resultado.
 * Sin JavaScript, los formularios siguen funcionando con un POST normal.
 */
(() => {
    'use strict';

    const modalEl = document.getElementById('modalAdvertencia');
    const modal = modalEl ? new bootstrap.Modal(modalEl) : null;
    const chkAcepto = document.getElementById('modalAcepto');
    const btnConfirmar = document.getElementById('modalConfirmar');
    let formPendiente = null;

    chkAcepto?.addEventListener('change', () => { btnConfirmar.disabled = !chkAcepto.checked; });
    btnConfirmar?.addEventListener('click', () => {
        modal.hide();
        if (formPendiente) enviar(formPendiente, true);
    });

    const escapar = (t) => String(t).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    // HTML del "siguiente paso" (viene del propio atributo data-siguiente de la página).
    const siguiente = (form) => form.dataset.siguiente
        ? '<hr class="my-2"><i class="bi bi-signpost-2-fill me-1"></i>' + form.dataset.siguiente : '';

    function mostrar(form, tipo, html) {
        const caja = form.querySelector('.resultado');
        caja.innerHTML = `<div class="alert alert-${tipo} mt-3 mb-0">${html}</div>`;
        caja.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function nombreArchivo(resp, porDefecto) {
        const cd = resp.headers.get('Content-Disposition') || '';
        const m = cd.match(/filename="?([^";]+)"?/i);
        return m ? m[1] : porDefecto;
    }

    async function enviar(form, confirmar = false) {
        const boton = form.querySelector('[type=submit]');
        const textoOriginal = boton.innerHTML;
        boton.disabled = true;
        boton.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Procesando…';

        const datos = new FormData(form);
        if (confirmar) datos.set('confirmar_regeneracion', '1');

        try {
            const resp = await fetch(form.action, { method: 'POST', body: datos });
            const tipo = resp.headers.get('Content-Type') || '';

            if (resp.ok && tipo.includes('application/zip')) {
                const blob = await resp.blob();
                const url = URL.createObjectURL(blob);
                const a = Object.assign(document.createElement('a'), { href: url, download: nombreArchivo(resp, 'credenciales.zip') });
                document.body.appendChild(a);
                a.click();
                a.remove();
                setTimeout(() => URL.revokeObjectURL(url), 2000);
                const html = '<i class="bi bi-file-earmark-zip-fill me-1"></i><strong>Llaves generadas.</strong> ' +
                    'Se descargó <code>' + escapar(a.download) + '</code> con la llave privada, la llave pública y el certificado. ' +
                    '<br><small>El servidor no conserva la llave privada: guárdela en un lugar seguro.</small>' + siguiente(form);
                form.reset();
                if (form.dataset.recargar) {
                    // Recarga para actualizar el estado de la CA, conservando el mensaje.
                    sessionStorage.setItem('pki-flash', JSON.stringify({ action: form.getAttribute('action'), html }));
                    setTimeout(() => location.reload(), 3000);
                }
                mostrar(form, 'success', html);
                return;
            }

            const json = await resp.json();
            if (json.requiereConfirmacion && modal) {
                formPendiente = form;
                document.getElementById('modalTitulo').textContent = json.titulo || 'Advertencia';
                document.getElementById('modalMensaje').textContent = json.mensaje;
                chkAcepto.checked = false;
                btnConfirmar.disabled = true;
                modal.show();
            } else if (json.ok) {
                let html = '<i class="bi bi-check-circle-fill me-1"></i><strong>' + escapar(json.mensaje) + '</strong>';
                if (json.cadenaOriginal) {
                    html += '<div class="mt-2 small fw-semibold">Cadena original firmada:</div>' +
                        '<div class="caja-mono mono">' + escapar(json.cadenaOriginal) + '</div>' +
                        '<div class="mt-2 small fw-semibold">Firma digital (SHA-512, hex):</div>' +
                        '<div class="caja-mono mono">' + escapar(json.firmaHex) + '</div>';
                }
                (json.avisos || []).forEach((a) => {
                    html += '<div class="alert alert-warning mt-2 mb-0 py-2"><i class="bi bi-exclamation-triangle me-1"></i>' + escapar(a) + '</div>';
                });
                mostrar(form, 'success', html + siguiente(form));
                form.reset();
            } else {
                mostrar(form, 'danger', '<i class="bi bi-x-octagon-fill me-1"></i>' + escapar(json.error || 'Error desconocido.'));
            }
        } catch (e) {
            mostrar(form, 'danger', '<i class="bi bi-wifi-off me-1"></i>No se pudo completar la operación: ' + escapar(e.message));
        } finally {
            boton.disabled = false;
            boton.innerHTML = textoOriginal;
        }
    }

    // Mensaje pendiente tras una recarga
    const flash = sessionStorage.getItem('pki-flash');
    if (flash) {
        sessionStorage.removeItem('pki-flash');
        const { action, html } = JSON.parse(flash);
        const form = document.querySelector(`form.form-pki[action="${action}"]`);
        if (form) mostrar(form, 'success', html);
    }

    document.querySelectorAll('form.form-pki').forEach((form) => {
        form.addEventListener('submit', (ev) => {
            ev.preventDefault();
            if (!form.checkValidity()) {
                form.classList.add('was-validated');
                return;
            }
            enviar(form);
        });
    });

    // Botones "Ver detalle" de la tabla de auditoría
    document.querySelectorAll('[data-toggle-detalle]').forEach((btn) => {
        btn.addEventListener('click', () => {
            document.getElementById(btn.dataset.toggleDetalle).classList.toggle('d-none');
        });
    });
})();
