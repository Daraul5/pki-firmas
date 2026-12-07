<?php
declare(strict_types=1);

namespace App\Repositorio;

use PDO;
use PDOException;

/**
 * Conexión PDO única (Singleton) a MySQL / MariaDB / TiDB.
 *
 * Si la base de datos todavía no existe (error 1049, "Unknown database"),
 * la crea automáticamente ejecutando database.sql y vuelve a conectar.
 * Sólo se dispara cuando la BD NO existe, así que nunca borra datos.
 */
final class Conexion
{
    private const ERROR_BD_DESCONOCIDA = '[1049]';

    private static ?PDO $pdo = null;

    private function __construct()
    {
    }

    public static function obtener(): PDO
    {
        if (self::$pdo === null) {
            try {
                $pdo = self::conectar(true);
            } catch (PDOException $e) {
                if (!str_contains($e->getMessage(), self::ERROR_BD_DESCONOCIDA)) {
                    throw $e;
                }
                self::crearEsquema();
                $pdo = self::conectar(true);
            }
            // Modo estricto: un dato demasiado largo provoca error en lugar de
            // truncarse en silencio (lo que rompería la verificación de la firma).
            $pdo->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO'");
            self::$pdo = $pdo;
        }
        return self::$pdo;
    }

    private static function conectar(bool $conBaseDeDatos): PDO
    {
        $db = $GLOBALS['config']['db'];
        $dsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $db['host'], $db['port'])
            . ($conBaseDeDatos ? ';dbname=' . $db['nombre'] : '');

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
        return new PDO($dsn, $db['usuario'], $db['clave'], $opciones);
    }

    /** Ejecuta database.sql sentencia por sentencia (sin la BD seleccionada). */
    private static function crearEsquema(): void
    {
        $nombre = $GLOBALS['config']['db']['nombre'];
        if (!preg_match('/^\w+$/', $nombre)) {
            throw new PDOException('Nombre de base de datos inválido.');
        }
        $sql = (string) file_get_contents(APP_ROOT . '/database.sql');
        $sql = preg_replace('/^\s*--.*$/m', '', $sql);      // quita comentarios
        $sql = str_replace('pki_firmas_db', $nombre, $sql);   // respeta PKI_DB_NAME

        $pdo = self::conectar(false);
        foreach (explode(';', $sql) as $sentencia) {
            if (trim($sentencia) !== '') {
                $pdo->exec($sentencia);
            }
        }
        error_log("PKI: base de datos '$nombre' creada automáticamente a partir de database.sql");
    }
}
