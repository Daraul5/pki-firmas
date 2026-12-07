<?php
/** Descarga el certificado PÚBLICO de la CA activa (admin_cert.crt). */
declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Repositorio\AutoridadRepositorio;

$activa = (new AutoridadRepositorio())->obtenerActiva();
if ($activa === null) {
    http_response_code(404);
    exit('No hay Autoridad Certificadora activa.');
}
header('Content-Type: application/x-x509-ca-cert');
header('Content-Disposition: attachment; filename="admin_cert.crt"');
echo $activa['certificado_pem'];
