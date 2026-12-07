<?php
/**
 * Genera la identidad raíz (CA): par de llaves + certificado autofirmado.
 * BD: sólo certificado público y datos. Descarga: ZIP con las 3 piezas.
 */
declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Http\Respuesta;
use App\Pki\FirmaElectronicaAdmin;
use App\Repositorio\AutoridadRepositorio;

Respuesta::exigirPost();

$zip = null;
try {
    $repo = new AutoridadRepositorio();
    $activa = $repo->obtenerActiva();

    // Si ya existe una CA, exigir confirmación explícita (la UI muestra el modal rojo).
    if ($activa !== null && ($_POST['confirmar_regeneracion'] ?? '') !== '1') {
        Respuesta::json([
            'ok' => false,
            'requiereConfirmacion' => true,
            'titulo' => 'Ya existe una Autoridad Certificadora activa',
            'mensaje' => 'Existe un administrador registrado (' . $activa['nombre_comun'] . '). '
                . 'Regenerar la llave y el certificado raíz INVALIDARÁ la verificación de TODOS los certificados '
                . 'de usuario emitidos hasta ahora, no sólo el suyo: toda la cadena de confianza depende de la llave original. '
                . 'Las solicitudes existentes aparecerán con la cadena de confianza en ROJO y cada usuario tendrá que generar un certificado nuevo.',
        ], 409);
    }

    $admin = new FirmaElectronicaAdmin(
        (string) ($_POST['cn'] ?? ''),
        (string) ($_POST['ou'] ?? ''),
        (string) ($_POST['correo'] ?? '')
    );
    $admin->generarParLlaves();
    $admin->emitirCertificado();

    $zip = $admin->exportarArchivosZip();   // ZIP temporal fuera del proyecto
    $admin->destruirLlavePrivada();         // la llave ya sólo existe dentro del ZIP
    $repo->registrar($admin);               // sólo certificado público + datos
    unset($admin);

    Respuesta::zipYDestruir($zip, 'admin_credenciales.zip');
} catch (Throwable $e) {
    Respuesta::error($e);
} finally {
    if ($zip !== null && is_file($zip)) {
        @unlink($zip);
    }
}
