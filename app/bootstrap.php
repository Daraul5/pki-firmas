<?php
/**
 * Punto de arranque común: autoload PSR-4 simple (App\ => src/), configuración
 * y zona horaria. Todas las páginas y acciones lo incluyen.
 */
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

spl_autoload_register(static function (string $clase): void {
    if (!str_starts_with($clase, 'App\\')) {
        return;
    }
    $ruta = APP_ROOT . '/src/' . str_replace('\\', '/', substr($clase, 4)) . '.php';
    if (is_file($ruta)) {
        require $ruta;
    }
});

$GLOBALS['config'] = require APP_ROOT . '/config/config.php';
date_default_timezone_set($GLOBALS['config']['zona_horaria']);

\App\Pki\FirmaElectronica::setRutaConfigOpenSSL($GLOBALS['config']['openssl_cnf']);

/** Escapa texto para HTML. */
function h(?string $texto): string
{
    return htmlspecialchars((string) $texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
