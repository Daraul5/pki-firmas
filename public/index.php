<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Repositorio\AutoridadRepositorio;

$titulo = 'Inicio';
$estado = null;
try {
    $repo = new AutoridadRepositorio();
    $estado = $repo->resumen() + ['activa' => $repo->obtenerActiva()];
} catch (PDOException $e) {
    $estado = null;
}
$seccion = 'inicio';
require APP_ROOT . '/templates/encabezado.php';
?>
<div class="p-4 p-md-5 mb-4 bg-white rounded-3 shadow-sm">
    <h1 class="display-6 fw-semibold">Llaves SSL y Firmas Digitales</h1>
    <p class="lead mb-4">Infraestructura de Llave Pública (PKI) interna de un nivel: <strong>Administrador (CA raíz) ➔ Usuario</strong>.</p>
    <div class="d-flex flex-wrap gap-2">
        <a href="admin.php" class="btn btn-primary btn-lg"><i class="bi bi-shield-lock me-1"></i>Panel de Administrador</a>
        <a href="usuario.php" class="btn btn-outline-primary btn-lg"><i class="bi bi-person-badge me-1"></i>Panel de Usuario</a>
    </div>
</div>

<?php if ($estado === null): ?>
    <div class="alert alert-danger"><i class="bi bi-database-x me-1"></i><strong>No hay conexión con la base de datos.</strong> Importe <code>database.sql</code> y revise <code>config/config.php</code>.</div>
<?php else:
    if (!$estado['activa']) {
        [$tipo, $icono, $msg] = ['warning', 'bi-1-circle-fill', 'Primero genere la identidad raíz en el <a href="admin.php" class="alert-link">Panel de Administrador</a>.'];
    } elseif ((int) $estado['certificados'] === 0) {
        [$tipo, $icono, $msg] = ['info', 'bi-2-circle-fill', 'La CA está lista. Ahora emita un certificado de usuario en el <a href="usuario.php" class="alert-link">Panel de Usuario</a>.'];
    } elseif ((int) $estado['solicitudes'] === 0) {
        [$tipo, $icono, $msg] = ['info', 'bi-3-circle-fill', 'Ya hay usuarios con certificado. Firme una solicitud de empleo en el <a href="usuario.php" class="alert-link">Panel de Usuario</a>.'];
    } else {
        [$tipo, $icono, $msg] = ['success', 'bi-4-circle-fill', 'Hay solicitudes registradas. Revíselas en el <a href="admin.php" class="alert-link">Panel de Administrador</a>.'];
    } ?>
    <div class="alert alert-<?= $tipo ?> d-flex align-items-center"><i class="bi <?= $icono ?> fs-4 me-2"></i><div><strong>¿Qué sigue?</strong> <?= $msg ?></div></div>
    <div class="row g-3 mb-4 text-center">
        <?php foreach ([
            ['CA activa', $estado['activa'] ? h($estado['activa']['nombre_comun']) : 'Ninguna', 'bi-shield-check'],
            ['Usuarios', (int) $estado['usuarios'], 'bi-people'],
            ['Certificados emitidos', (int) $estado['certificados'], 'bi-person-vcard'],
            ['Solicitudes firmadas', (int) $estado['solicitudes'], 'bi-file-earmark-check'],
        ] as [$etq, $val, $ico]): ?>
            <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
                <i class="bi <?= $ico ?> fs-3 text-primary"></i>
                <div class="fs-5 fw-semibold text-truncate"><?= $val ?></div>
                <div class="small text-muted"><?= $etq ?></div>
            </div></div></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="row g-4">
    <?php
    $pasos = [
        ['Administrador', 'Genera la identidad raíz: par RSA 2048 y certificado autofirmado (SHA-512, 5 años). Descarga su llave privada; en la BD sólo queda el certificado público.'],
        ['Usuario', 'Solicita su certificado subiendo la llave privada del administrador, que se usa en memoria para firmar el CSR. Descarga sus 3 archivos.'],
        ['Firma', 'Llena la solicitud de empleo y sube su llave privada y certificado. Se firma la cadena original y se guarda la firma en hexadecimal.'],
        ['Auditoría', 'El administrador verifica de forma independiente la integridad del documento y la cadena de confianza del certificado.'],
    ];
    foreach ($pasos as $i => [$t, $d]): ?>
        <div class="col-md-6 col-lg-3">
            <div class="card h-100"><div class="card-body">
                <span class="hero-paso mb-2"><?= $i + 1 ?></span>
                <h5 class="mt-2"><?= $t ?></h5>
                <p class="small text-muted mb-0"><?= $d ?></p>
            </div></div>
        </div>
    <?php endforeach; ?>
</div>

<div class="alert alert-secondary mt-4 small">
    <i class="bi bi-lock-fill me-1"></i><strong>Regla de seguridad:</strong> ninguna llave privada se guarda en la base de datos,
    en sesiones ni en archivos del servidor. Se generan en memoria, se empaquetan en un ZIP temporal que se borra antes de enviarse, y se descartan.
</div>
<?php require APP_ROOT . '/templates/pie.php'; ?>
