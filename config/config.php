<?php
/**
 * Configuración general. Para cambiar credenciales sin tocar este archivo,
 * cree config/config.local.php devolviendo un arreglo con las claves a
 * sobrescribir, o use variables de entorno (PKI_DB_HOST, PKI_DB_USER, ...).
 */
declare(strict_types=1);

$config = [
    'db' => [
        'host'    => getenv('PKI_DB_HOST') ?: '127.0.0.1',
        'port'    => (int) (getenv('PKI_DB_PORT') ?: 3306),
        'nombre'  => getenv('PKI_DB_NAME') ?: 'pki_firmas_db',
        'usuario' => getenv('PKI_DB_USER') ?: 'root',
        'clave'   => getenv('PKI_DB_PASS') ?: '',
        // TiDB Cloud y la mayoría de las BD en la nube exigen conexión cifrada (TLS).
        'ssl'     => filter_var(getenv('PKI_DB_SSL') ?: 'false', FILTER_VALIDATE_BOOLEAN),
        'ssl_ca'  => getenv('PKI_DB_SSL_CA') ?: '/etc/ssl/certs/ca-certificates.crt',
    ],
    'openssl_cnf' => __DIR__ . '/openssl.cnf',
    'zona_horaria' => 'America/Mexico_City',
];

$local = __DIR__ . '/config.local.php';
if (is_file($local)) {
    $config = array_replace_recursive($config, require $local);
}

return $config;
