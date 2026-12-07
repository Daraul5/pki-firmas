<?php
declare(strict_types=1);

namespace App\Http;

use InvalidArgumentException;

/** Utilidades HTTP: respuestas JSON, descarga+borrado de ZIP y lectura segura de archivos subidos. */
final class Respuesta
{
    public static function json(array $datos, int $codigo = 200): never
    {
        http_response_code($codigo);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($datos, JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * Envía el ZIP temporal al navegador y lo BORRA del servidor.
     * El contenido se lee a memoria y el archivo se elimina ANTES de enviarlo,
     * de forma que aunque el cliente cancele la descarga no queda residuo en disco.
     */
    public static function zipYDestruir(string $rutaTemporal, string $nombreDescarga): never
    {
        try {
            $contenido = file_get_contents($rutaTemporal);
        } finally {
            @unlink($rutaTemporal);
        }
        if ($contenido === false) {
            self::json(['ok' => false, 'error' => 'No se pudo preparar la descarga.'], 500);
        }

        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $nombreDescarga . '"');
        header('Content-Length: ' . strlen($contenido));
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');
        header('X-Content-Type-Options: nosniff');
        echo $contenido;
        exit;
    }

    /**
     * Lee en memoria un archivo subido y borra inmediatamente el temporal de PHP.
     * Nunca se mueve a una carpeta del proyecto (no se usa move_uploaded_file).
     */
    public static function leerArchivoSubido(string $campo, string $etiqueta, int $maxBytes = 16384): string
    {
        $archivo = $_FILES[$campo] ?? null;
        if ($archivo === null || ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            throw new InvalidArgumentException("Debe subir el archivo $etiqueta.");
        }
        $tmp = (string) $archivo['tmp_name'];
        try {
            if ($archivo['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) {
                throw new InvalidArgumentException("Error al subir $etiqueta.");
            }
            if ($archivo['size'] > $maxBytes) {
                throw new InvalidArgumentException("El archivo $etiqueta es demasiado grande.");
            }
            $contenido = file_get_contents($tmp);
            if ($contenido === false || trim($contenido) === '') {
                throw new InvalidArgumentException("El archivo $etiqueta está vacío.");
            }
            return $contenido;
        } finally {
            if ($tmp !== '' && is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }

    /** Traduce una excepción en una respuesta JSON con un mensaje entendible. */
    public static function error(\Throwable $e): never
    {
        if ($e instanceof InvalidArgumentException) {
            self::json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
        error_log((string) $e);
        if ($e instanceof \PDOException) {
            self::json(['ok' => false, 'error' => 'No se pudo guardar en la base de datos. Verifique que el servidor MySQL esté activo y que se haya importado database.sql.'], 500);
        }
        self::json(['ok' => false, 'error' => $e->getMessage()], 500);
    }

    public static function exigirPost(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            self::json(['ok' => false, 'error' => 'Método no permitido.'], 405);
        }
    }
}
