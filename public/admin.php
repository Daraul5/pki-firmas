<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Modelo\SolicitudEmpleo;
use App\Pki\FirmaElectronicaUser;
use App\Repositorio\AutoridadRepositorio;
use App\Repositorio\CertificadoUsuarioRepositorio;
use App\Repositorio\SolicitudRepositorio;

$titulo = 'Panel de Administrador';
$seccion = 'admin';

$errorBd = null;
$activa = null;
$auditoria = [];
$certificados = [];
try {
    $repoCa = new AutoridadRepositorio();
    $activa = $repoCa->obtenerActiva();
    $ca = $repoCa->obtenerInstanciaActiva();

    // Auditoría: dos verificaciones INDEPENDIENTES por solicitud.
    foreach ((new SolicitudRepositorio())->listar() as $fila) {
        $solicitud = SolicitudEmpleo::desdeFilaBd($fila);
        $titular = FirmaElectronicaUser::desdeCertificado($solicitud->getCertificadoUsuario());

        // (1) Integridad: la cadena se reconstruye desde las columnas actuales de la BD
        //     y se verifica con la llave pública EXTRAÍDA DEL CERTIFICADO adjunto.
        $cadenaReconstruida = $solicitud->construirCadenaOriginal();
        $integridad = $titular->verificarFirmaDoc($cadenaReconstruida, $solicitud->getFirmaHex());

        // (2) Cadena de confianza contra la CA ACTUAL.
        $confianza = $ca
            ? $ca->validarCadena($titular)
            : ['valido' => false, 'verificaciones' => [['nombre' => 'CA activa', 'ok' => false, 'detalle' => 'No hay Autoridad Certificadora activa.']]];

        $auditoria[] = [
            'fila' => $fila,
            'integridad' => $integridad,
            'cadenaCoincide' => hash_equals((string) $fila['cadena_original'], $cadenaReconstruida),
            'cadenaReconstruida' => $cadenaReconstruida,
            'confianza' => $confianza,
            'sujeto' => $titular->getCommonName() ?: '—',
            'emisor' => $titular->getNombreEmisor() ?: '—',
            'serie' => $titular->getNumeroSerie() ?: '—',
        ];
    }
    $certificados = (new CertificadoUsuarioRepositorio())->listar();
} catch (PDOException $e) {
    $errorBd = $e->getMessage();
}

$badge = static fn (bool $ok, string $si, string $no): string => $ok
    ? '<span class="badge badge-check text-bg-success"><i class="bi bi-check-circle-fill me-1"></i>' . $si . '</span>'
    : '<span class="badge badge-check text-bg-danger"><i class="bi bi-x-circle-fill me-1"></i>' . $no . '</span>';

require APP_ROOT . '/templates/encabezado.php';
?>
<h1 class="h3 mb-4"><i class="bi bi-shield-lock me-2"></i>Panel de Administrador <small class="text-muted fs-6">Autoridad Certificadora raíz</small></h1>

<?php if ($errorBd): ?>
    <div class="alert alert-danger"><strong>No se pudo conectar a la base de datos.</strong> Importe <code>database.sql</code> y revise <code>config/config.php</code>.<br><small class="mono"><?= h($errorBd) ?></small></div>
<?php endif; ?>

<div class="row g-4">
    <!-- Estado de la CA -->
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-award me-1"></i>Autoridad Certificadora activa</div>
            <div class="card-body">
                <?php if ($activa): ?>
                    <dl class="row mb-0 small">
                        <dt class="col-4">Nombre (CN)</dt><dd class="col-8"><?= h($activa['nombre_comun']) ?></dd>
                        <dt class="col-4">Área (OU)</dt><dd class="col-8"><?= h($activa['unidad_organizacional']) ?></dd>
                        <dt class="col-4">Correo</dt><dd class="col-8"><?= h($activa['correo']) ?></dd>
                        <dt class="col-4">No. serie</dt><dd class="col-8 mono"><?= h($activa['numero_serie']) ?></dd>
                        <dt class="col-4">Emisión</dt><dd class="col-8"><?= h($activa['fecha_emision']) ?></dd>
                        <dt class="col-4">Expira</dt><dd class="col-8"><?= h($activa['fecha_expiracion']) ?></dd>
                    </dl>
                    <a href="acciones/descargar_ca.php" class="btn btn-sm btn-outline-primary mt-3"><i class="bi bi-download me-1"></i>Descargar certificado público (admin_cert.crt)</a>
                <?php else: ?>
                    <div class="text-center text-muted py-4">
                        <i class="bi bi-shield-x display-5 d-block mb-2"></i>
                        Aún no existe una Autoridad Certificadora. Genere la identidad raíz.
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Generación de identidad raíz -->
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-key me-1"></i>Generación de Identidad Raíz</div>
            <div class="card-body">
                <?php if ($activa): ?>
                    <div class="alert alert-danger d-flex">
                        <i class="bi bi-exclamation-triangle-fill fs-4 me-2"></i>
                        <div><strong>Ya existe un administrador registrado.</strong> Regenerar las llaves raíz
                            <u>invalidará la verificación de todos los certificados de usuario emitidos hasta ahora</u>, no sólo el suyo:
                            toda la cadena de confianza depende de la llave original.</div>
                    </div>
                <?php endif; ?>
                <form class="form-pki" action="acciones/generar_admin.php" method="post" data-recargar="1" novalidate
                      data-siguiente="Siguiente paso: vaya al &lt;a href=&quot;usuario.php&quot;&gt;Panel de Usuario&lt;/a&gt; para emitir certificados. Necesitará el archivo &lt;code&gt;admin_private.key&lt;/code&gt; que acaba de descargar.">
                    <div class="mb-3">
                        <label class="form-label" for="a_cn">Nombre completo (CN)</label>
                        <input class="form-control" id="a_cn" name="cn" required maxlength="64" placeholder="Ej. María López Hernández">
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="a_ou">Área / Departamento (OU)</label>
                        <input class="form-control" id="a_ou" name="ou" required maxlength="64" placeholder="Ej. Departamento de Sistemas y Computación">
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="a_mail">Correo electrónico</label>
                        <input class="form-control" id="a_mail" name="correo" type="email" required maxlength="128" placeholder="admin@tuxtla.tecnm.mx">
                    </div>
                    <p class="small text-muted mb-3">
                        RSA 2048 · SHA-512 · vigencia 1825 días · C=MX, ST=Chiapas, L=Tuxtla Gutierrez,
                        O=Instituto Tecnológico de Tuxtla Gutiérrez. Se descargará <code>admin_private.key</code>,
                        <code>admin_public.pem</code> y <code>admin_cert.crt</code>.
                    </p>
                    <button type="submit" class="btn <?= $activa ? 'btn-danger' : 'btn-primary' ?>">
                        <i class="bi bi-<?= $activa ? 'arrow-repeat' : 'plus-circle' ?> me-1"></i><?= $activa ? 'Regenerar identidad raíz' : 'Generar identidad raíz' ?>
                    </button>
                    <div class="resultado"></div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Auditoría -->
<div class="card mt-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-clipboard-check me-1"></i>Revisión y Auditoría de Solicitudes de Empleo</span>
        <span class="badge text-bg-secondary"><?= count($auditoria) ?> solicitud(es)</span>
    </div>
    <div class="card-body p-0">
        <?php if (!$auditoria): ?>
            <p class="text-muted text-center py-4 mb-0">No hay solicitudes registradas.</p>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover tabla-auditoria mb-0">
                <thead class="table-light">
                <tr>
                    <th>#</th><th>Solicitante</th><th>Puesto</th><th>Pretensión</th><th>Fecha</th>
                    <th class="text-center">Integridad del documento</th>
                    <th class="text-center">Cadena de confianza (PKI)</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($auditoria as $a): $f = $a['fila']; $idDet = 'det' . $f['id_solicitud']; ?>
                    <tr>
                        <td><?= (int) $f['id_solicitud'] ?></td>
                        <td><?= h($f['nombre_solicitante']) ?><br><small class="text-muted"><?= h($f['correo_solicitante']) ?></small></td>
                        <td><?= h($f['puesto_solicitado']) ?></td>
                        <td>$<?= number_format((float) $f['pretension_salarial'], 2) ?></td>
                        <td class="small"><?= h($f['fecha_registro']) ?></td>
                        <td class="text-center"><?= $badge($a['integridad'], 'Firma válida', 'Firma inválida') ?></td>
                        <td class="text-center"><?= $badge($a['confianza']['valido'], 'Confiable', 'No confiable') ?></td>
                        <td><button class="btn btn-sm btn-outline-secondary" type="button" data-toggle-detalle="<?= $idDet ?>"><i class="bi bi-eye"></i> Detalle</button></td>
                    </tr>
                    <tr id="<?= $idDet ?>" class="fila-detalle d-none">
                        <td colspan="8">
                            <div class="row g-3 p-2">
                                <div class="col-lg-6">
                                    <h6 class="fw-semibold">Integridad del documento</h6>
                                    <p class="small mb-1">Se reconstruye la cadena original con los datos <em>actuales</em> de la BD y se verifica la firma con la llave pública del certificado adjunto (<code>openssl_verify</code>, SHA-512).</p>
                                    <?php if (!$a['cadenaCoincide']): ?>
                                        <div class="alert alert-warning py-1 small mb-2"><i class="bi bi-exclamation-triangle me-1"></i>Los datos de la solicitud no coinciden con la cadena original almacenada: el registro fue modificado.</div>
                                    <?php endif; ?>
                                    <div class="small fw-semibold">Cadena reconstruida:</div>
                                    <div class="caja-mono mono mb-2"><?= h($a['cadenaReconstruida']) ?></div>
                                    <div class="small fw-semibold">Firma (hex):</div>
                                    <div class="caja-mono mono"><?= h($f['firma_hex']) ?></div>
                                </div>
                                <div class="col-lg-6">
                                    <h6 class="fw-semibold">Cadena de confianza</h6>
                                    <p class="small mb-2">Certificado de <strong><?= h($a['sujeto']) ?></strong>, emitido por <strong><?= h($a['emisor']) ?></strong> (serie <span class="mono"><?= h($a['serie']) ?></span>).</p>
                                    <ul class="list-group list-group-flush small">
                                        <?php foreach ($a['confianza']['verificaciones'] as $v): ?>
                                            <li class="list-group-item bg-transparent px-0">
                                                <i class="bi <?= $v['ok'] ? 'bi-check-circle-fill text-success' : 'bi-x-circle-fill text-danger' ?> me-1"></i>
                                                <strong><?= h($v['nombre']) ?>:</strong> <?= h($v['detalle']) ?>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Certificados emitidos -->
<div class="card mt-4">
    <div class="card-header"><i class="bi bi-person-vcard me-1"></i>Certificados de usuario emitidos</div>
    <div class="card-body p-0">
        <?php if (!$certificados): ?>
            <p class="text-muted text-center py-4 mb-0">Aún no se han emitido certificados de usuario.</p>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead class="table-light"><tr><th>#</th><th>Titular</th><th>Área</th><th>Serie</th><th>Vigencia</th><th>Emisor</th><th>Estado</th></tr></thead>
                <tbody>
                <?php foreach ($certificados as $c): ?>
                    <tr>
                        <td><?= (int) $c['id_certificado'] ?></td>
                        <td><?= h($c['nombre_comun']) ?><br><small class="text-muted"><?= h($c['correo']) ?></small></td>
                        <td><?= h($c['unidad_organizacional']) ?></td>
                        <td class="mono"><?= h($c['numero_serie']) ?></td>
                        <td class="small"><?= h(substr($c['fecha_emision'], 0, 10)) ?> → <?= h(substr($c['fecha_expiracion'], 0, 10)) ?></td>
                        <td><?= $c['emisor_activo'] ? '<span class="badge text-bg-success">CA actual</span>' : '<span class="badge text-bg-secondary">CA anterior</span>' ?></td>
                        <td><?= $c['vigente'] ? '<span class="badge text-bg-primary">Vigente</span>' : '<span class="badge text-bg-light border">Reemplazado</span>' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php require APP_ROOT . '/templates/pie.php'; ?>
