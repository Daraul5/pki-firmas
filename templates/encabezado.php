<?php
/** @var string $titulo  @var string $seccion ('inicio'|'admin'|'usuario') */
$enlaces = [
    'inicio'  => ['index.php', 'bi-house', 'Inicio'],
    'admin'   => ['admin.php', 'bi-shield-lock', 'Panel de Administrador'],
    'usuario' => ['usuario.php', 'bi-person-badge', 'Panel de Usuario'],
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($titulo) ?> · PKI ITTG</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/estilos.css">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-pki shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-semibold" href="index.php"><i class="bi bi-patch-check-fill me-2"></i>PKI · Firmas Digitales</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#menu" aria-label="Menú">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="menu">
            <ul class="navbar-nav ms-auto">
                <?php foreach ($enlaces as $clave => [$url, $icono, $texto]): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $seccion === $clave ? 'active' : '' ?>" href="<?= $url ?>">
                            <i class="bi <?= $icono ?> me-1"></i><?= $texto ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</nav>
<main class="container py-4">
