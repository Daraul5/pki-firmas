<?php
/**
 * Recibe la solicitud de empleo + user_private.key + user_cert.crt.
 * Construye la cadena original, la firma (SHA-512 -> hex) y guarda:
 * datos + cadena original + firma hex + certificado del usuario.
 * La llave privada se usa en memoria y se descarta.
 */
declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Http\Respuesta;
use App\Modelo\SolicitudEmpleo;
use App\Pki\FirmaElectronicaUser;
use App\Repositorio\AutoridadRepositorio;
use App\Repositorio\SolicitudRepositorio;
use App\Repositorio\UsuarioRepositorio;

Respuesta::exigirPost();

try {
    $repoCa = new AutoridadRepositorio();
    $activa = $repoCa->obtenerActiva();
    if ($activa === null) {
        Respuesta::json([
            'ok' => false,
            'error' => 'No existe una Autoridad Certificadora (Administrador) activa. Genere primero el certificado raíz.',
        ], 409);
    }

    $solicitud = SolicitudEmpleo::desdeFormulario($_POST);

    $certificado = Respuesta::leerArchivoSubido('user_cert', 'user_cert.crt');
    $llavePrivada = Respuesta::leerArchivoSubido('user_key', 'user_private.key');
    $solicitud->setCertificadoUsuario($certificado);

    // Instancia del firmante a partir de su certificado + su llave subida.
    $firmante = FirmaElectronicaUser::desdeCertificado($solicitud->getCertificadoUsuario());
    $cadena = $solicitud->construirCadenaOriginal();
    $firmaHex = $firmante->firmarDocumento($cadena, $llavePrivada);
    $firmante->destruirLlavePrivada();
    $llavePrivada = str_repeat("\0", strlen($llavePrivada));
    unset($llavePrivada);

    $solicitud->setFirmaHex($firmaHex);

    // Autoverificación antes de guardar (con la llave pública del certificado).
    if (!$firmante->verificarFirmaDoc($cadena, $firmaHex)) {
        throw new RuntimeException('La firma generada no pudo verificarse.');
    }

    $idUsuario = (new UsuarioRepositorio())->buscarIdPorCorreo($firmante->getCorreo());
    $id = (new SolicitudRepositorio())->registrar($solicitud, (int) $activa['id_admin'], $idUsuario);

    // Avisos no bloqueantes (la auditoría del administrador los marcará en rojo).
    $avisos = [];
    if (!$repoCa->obtenerInstanciaActiva()->validarCadena($firmante)['valido']) {
        $avisos[] = 'Su certificado NO fue emitido por la Autoridad Certificadora activa (o no está vigente). '
            . 'La solicitud se registró, pero el administrador la verá con la cadena de confianza inválida. '
            . 'Genere un certificado nuevo en el paso 1.';
    }
    if ($firmante->getCorreo() !== '' && mb_strtolower($firmante->getCorreo()) !== $solicitud->getCorreo()) {
        $avisos[] = "El correo de la solicitud no coincide con el del certificado ({$firmante->getCorreo()}).";
    }

    Respuesta::json([
        'ok' => true,
        'mensaje' => "Solicitud #$id firmada y registrada correctamente.",
        'cadenaOriginal' => $cadena,
        'firmaHex' => $firmaHex,
        'avisos' => $avisos,
    ]);
} catch (Throwable $e) {
    Respuesta::error($e);
}
