<?php
declare(strict_types=1);

namespace App\Repositorio;

use PDO;

/** Conexión PDO única (Singleton) a MySQL/MariaDB. */
final class Conexion
{
    private static ?PDO $pdo = null;

    private function __construct()
    {
    }

    public static function obtener(): PDO
    {
        if (self::$pdo === null) {
            $db = $GLOBALS['config']['db'];
            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $db['host'], $db['port'], $db['nombre']);
            $opciones = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ];
            if (!empty($db['ssl'])) {
                // PHP 8.4+ usa Pdo\Mysql::ATTR_*; versiones anteriores, PDO::MYSQL_ATTR_*.
                $nueva = class_exists(\Pdo\Mysql::class);
                $opciones[$nueva ? \Pdo\Mysql::ATTR_SSL_CA : PDO::MYSQL_ATTR_SSL_CA] = $db['ssl_ca'];
                $opciones[$nueva ? \Pdo\Mysql::ATTR_SSL_VERIFY_SERVER_CERT : PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
            }
            self::$pdo = new PDO($dsn, $db['usuario'], $db['clave'], $opciones);
            // Modo estricto: un dato demasiado largo provoca error en lugar de
            // truncarse en silencio (lo que rompería la verificación de la firma).
            self::$pdo->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO'");
        }
        return self::$pdo;
    }
}
