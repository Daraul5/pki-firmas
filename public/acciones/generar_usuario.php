<?php
/**
 * Genera la identidad de un usuario: par de llaves + certificado FIRMADO POR LA CA.
 * La llave privada de la CA llega como archivo subido (admin_private.key), se usa
 * en memoria para firmar el CSR y se descarta. Nunca se guarda.
 */
declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Http\Respuesta;
use App\Pki\FirmaElectronicaUser;
use App\Repositorio\AutoridadRepositorio;
use App\Repositorio\CertificadoUsuarioRepositorio;
use App\Repositorio\UsuarioRepositorio;

Respuesta::exigirPost();

$zip = null;
try {
    $activa = (new AutoridadRepositorio())->obtenerActiva();
    if ($activa === null) {
        Respuesta::json([
            'ok' => false,
            'error' => 'No existe una Autoridad Certificadora (Administrador) activa. Genere primero el certificado raíz.',
        ], 409);
    }

    $usuario = new FirmaElectronicaUser(
        (string) ($_POST['cn'] ?? ''),
        (string) ($_POST['ou'] ?? ''),
        (string) ($_POST['correo'] ?? '')
    );

    $repoCert = new CertificadoUsuarioRepositorio();
    $previos = $repoCert->contarPorCorreo($usuario->getCorreo());
    if ($previos > 0 && ($_POST['confirmar_regeneracion'] ?? '') !== '1') {
        Respuesta::json([
            'ok' => false,
            'requiereConfirmacion' => true,
            'titulo' => 'Este correo ya tiene un certificado',
            'mensaje' => "Ya se emitieron $previos certificado(s) para {$usuario->getCorreo()}. "
                . 'Si regenera su llave y certificado, las firmas que haya hecho con el par anterior dejarán de poder '
                . 'verificarse con el nuevo, y deberá usar los archivos NUEVOS para firmar de aquí en adelante.',
        ], 409);
    }

    // Llave privada de la CA: se lee en memoria y el temporal de PHP se borra.
    $llaveAdmin = Respuesta::leerArchivoSubido('admin_key', 'admin_private.key');
    $usuario->setAdminCredentials((string) $activa['certificado_pem'], $llaveAdmin);
    $llaveAdmin = str_repeat("\0", strlen($llaveAdmin));
    unset($llaveAdmin);

    $usuario->generarParLlaves();
    $usuario->emitirCertificado();          // también descarta la llave de la CA

    $zip = $usuario->exportarArchivosZip();
    $usuario->destruirLlavePrivada();

    $idUsuario = (new UsuarioRepositorio())->guardar($usuario);
    $repoCert->registrar($usuario, $idUsuario, (int) $activa['id_admin']);
    unset($usuario);

    Respuesta::zipYDestruir($zip, 'user_credenciales.zip');
} catch (Throwable $e) {
    Respuesta::error($e);
} finally {
    if ($zip !== null && is_file($zip)) {
        @unlink($zip);
    }
}
