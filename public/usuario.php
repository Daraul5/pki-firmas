<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Repositorio\AutoridadRepositorio;

$titulo = 'Panel de Usuario';
$seccion = 'usuario';

$errorBd = null;
$activa = null;
try {
    $activa = (new AutoridadRepositorio())->obtenerActiva();
} catch (PDOException $e) {
    $errorBd = $e->getMessage();
}
$bloqueado = $activa === null;

require APP_ROOT . '/templates/encabezado.php';
?>
<h1 class="h3 mb-4"><i class="bi bi-person-badge me-2"></i>Panel de Usuario</h1>

<?php if ($errorBd): ?>
    <div class="alert alert-danger"><strong>No se pudo conectar a la base de datos.</strong> Importe <code>database.sql</code> y revise <code>config/config.php</code>.<br><small class="mono"><?= h($errorBd) ?></small></div>
<?php elseif ($bloqueado): ?>
    <div class="alert alert-danger d-flex align-items-center" role="alert">
        <i class="bi bi-shield-exclamation fs-3 me-3"></i>
        <div>
            <strong>No existe una Autoridad Certificadora (Administrador) activa. Genere primero el certificado raíz.</strong>
            <div class="small">Vaya al <a href="admin.php" class="alert-link">Panel de Administrador</a> para crearla.</div>
        </div>
    </div>
<?php else: ?>
    <div class="alert alert-info small"><i class="bi bi-info-circle me-1"></i>
        Autoridad Certificadora activa: <strong><?= h($activa['nombre_comun']) ?></strong> (<?= h($activa['correo']) ?>), vigente hasta <?= h(substr($activa['fecha_expiracion'], 0, 10)) ?>.
    </div>
<?php endif; ?>

<div class="row g-4">
    <!-- Paso 1: Identidad de usuario -->
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header"><span class="hero-paso me-2">1</span>Generación de Identidad de Usuario</div>
            <div class="card-body">
                <form class="form-pki" action="acciones/generar_usuario.php" method="post" enctype="multipart/form-data" novalidate
                      data-siguiente="Siguiente paso: llene la &lt;strong&gt;Solicitud de Empleo (paso 2)&lt;/strong&gt; y suba &lt;code&gt;user_private.key&lt;/code&gt; y &lt;code&gt;user_cert.crt&lt;/code&gt; del ZIP descargado.">
                    <fieldset <?= $bloqueado ? 'disabled' : '' ?>>
                        <div class="mb-3">
                            <label class="form-label" for="u_cn">Nombre completo (CN)</label>
                            <input class="form-control" id="u_cn" name="cn" required maxlength="64">
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="u_ou">Área / Departamento (OU)</label>
                            <input class="form-control" id="u_ou" name="ou" required maxlength="64">
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="u_mail">Correo electrónico</label>
                            <input class="form-control" id="u_mail" name="correo" type="email" required maxlength="128">
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="u_adminkey"><i class="bi bi-key-fill text-warning me-1"></i>Llave privada del administrador (<code>admin_private.key</code>)</label>
                            <input class="form-control" id="u_adminkey" name="admin_key" type="file" accept=".key,.pem" required>
                            <div class="form-text">Necesaria para que la CA firme su certificado. Se usa sólo en memoria y se descarta; no se guarda.</div>
                        </div>
                        <div class="alert alert-warning small py-2">
                            <i class="bi bi-exclamation-triangle me-1"></i>Si este correo ya tiene un certificado, regenerarlo hará que las firmas hechas con el par anterior dejen de poder verificarse con el nuevo.
                        </div>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-person-plus me-1"></i>Generar mi certificado</button>
                    </fieldset>
                    <div class="resultado"></div>
                </form>
            </div>
        </div>
    </div>

    <!-- Paso 2: Solicitud de empleo -->
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header"><span class="hero-paso me-2">2</span>Solicitud de Empleo (Firma Digital)</div>
            <div class="card-body">
                <form class="form-pki" action="acciones/firmar_solicitud.php" method="post" enctype="multipart/form-data" novalidate
                      data-siguiente="El administrador ya puede revisarla en el &lt;a href=&quot;admin.php&quot;&gt;Panel de Administrador&lt;/a&gt;.">
                    <fieldset <?= $bloqueado ? 'disabled' : '' ?>>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label" for="s_nombre">Nombre completo</label>
                                <input class="form-control" id="s_nombre" name="nombre" required maxlength="150">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="s_correo">Correo electrónico</label>
                                <input class="form-control" id="s_correo" name="correo" type="email" required maxlength="150">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="s_puesto">Puesto deseado</label>
                                <input class="form-control" id="s_puesto" name="puesto" required maxlength="100">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="s_salario">Pretensión salarial mensual (MXN)</label>
                                <div class="input-group">
                                    <span class="input-group-text">$</span>
                                    <input class="form-control" id="s_salario" name="pretension" type="number" min="0" step="0.01" required>
                                </div>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="s_exp">Experiencia</label>
                                <textarea class="form-control" id="s_exp" name="experiencia" rows="4" required minlength="5" maxlength="5000"></textarea>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="s_key"><i class="bi bi-key-fill text-warning me-1"></i>Su llave privada (<code>user_private.key</code>)</label>
                                <input class="form-control" id="s_key" name="user_key" type="file" accept=".key,.pem" required>
                                <div class="form-text">Se lee en memoria para firmar y se descarta.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="s_cert"><i class="bi bi-file-earmark-lock me-1"></i>Su certificado (<code>user_cert.crt</code>)</label>
                                <input class="form-control" id="s_cert" name="user_cert" type="file" accept=".crt,.pem,.cer" required>
                                <div class="form-text">Se guarda en la BD junto con la solicitud.</div>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-success mt-3"><i class="bi bi-pen me-1"></i>Firmar y enviar solicitud</button>
                    </fieldset>
                    <div class="resultado"></div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require APP_ROOT . '/templates/pie.php'; ?>
