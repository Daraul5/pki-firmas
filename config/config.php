<?php
/**
 * Configuración general. Para cambiar credenciales sin tocar este archivo,
 * cree config/config.local.php devolviendo un arreglo con las claves a
 * sobrescribir, o use variables de entorno (PKI_DB_HOST, PKI_DB_USER, ...).
 */
declare(strict_types=1);

/**
 * Lee una variable de entorno quitando espacios, saltos de línea y caracteres
 * invisibles que suelen colarse al copiar/pegar en los paneles web (Render, TiDB).
 */
$env = static function (string $nombre, string $porDefecto): string {
    $valor = getenv($nombre);
    if ($valor === false) {
        return $porDefecto;
    }
    $valor = trim(preg_replace('/[\x{00A0}\x{200B}-\x{200D}\x{FEFF}]/u', '', $valor) ?? $valor);
    return $valor === '' ? $porDefecto : $valor;
};

// Host "limpio": sin protocolo, sin ruta y sin ":puerto" pegado por error.
$host = $env('PKI_DB_HOST', '127.0.0.1');
$host = preg_replace('#^[a-z]+://#i', '', $host);
$host = preg_replace('#[/:].*$#', '', $host);

$config = [
    'db' => [
        'host'    => $host,
        'port'    => (int) $env('PKI_DB_PORT', '3306'),
        'nombre'  => $env('PKI_DB_NAME', 'pki_firmas_db'),
        'usuario' => $env('PKI_DB_USER', 'root'),
        'clave'   => $env('PKI_DB_PASS', ''),
        // TiDB Cloud y la mayoría de las BD en la nube exigen conexión cifrada (TLS).
        'ssl'     => filter_var($env('PKI_DB_SSL', 'false'), FILTER_VALIDATE_BOOLEAN),
        'ssl_ca'  => $env('PKI_DB_SSL_CA', '/etc/ssl/certs/ca-certificates.crt'),
    ],
    'openssl_cnf' => __DIR__ . '/openssl.cnf',
    'zona_horaria' => 'America/Mexico_City',
];

$local = __DIR__ . '/config.local.php';
if (is_file($local)) {
    $config = array_replace_recursive($config, require $local);
}

return $config;
