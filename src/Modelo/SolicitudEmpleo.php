<?php
declare(strict_types=1);

namespace App\Modelo;

use InvalidArgumentException;

/**
 * Entidad Solicitud de Empleo.
 *
 * Construye la CADENA ORIGINAL de forma determinista:
 *   ||nombre|correo|puesto|experiencia|pretension||
 *
 * Para evitar falsos negativos al verificar:
 *  1. Los datos se NORMALIZAN una sola vez, antes de firmar y de guardar
 *     (saltos de línea \r\n -> \n, espacios repetidos, trim, correo en minúsculas,
 *     salario con exactamente 2 decimales). En la BD se guarda el valor ya normalizado.
 *  2. Al auditar, la cadena se RECONSTRUYE desde las columnas de la BD con el mismo
 *     método, sin volver a normalizar. Si nadie alteró los datos, es idéntica byte a byte.
 *  3. El separador "|" y la barra "\" se escapan dentro de los valores, de modo que
 *     dos solicitudes distintas no puedan producir la misma cadena.
 */
final class SolicitudEmpleo
{
    private ?int $id = null;
    private string $nombre = '';
    private string $correo = '';
    private string $puesto = '';
    private string $experiencia = '';
    private string $pretensionSalarial = '0.00';
    private string $firmaHex = '';
    private string $certificadoUsuario = '';

    /** Crea la solicitud desde el formulario, validando y normalizando. */
    public static function desdeFormulario(array $datos): self
    {
        $s = new self();
        $s->setNombre((string) ($datos['nombre'] ?? ''));
        $s->setCorreo((string) ($datos['correo'] ?? ''));
        $s->setPuesto((string) ($datos['puesto'] ?? ''));
        $s->setExperiencia((string) ($datos['experiencia'] ?? ''));
        $s->setPretensionSalarial((string) ($datos['pretension'] ?? ''));
        return $s;
    }

    /** Rehidrata desde una fila de la BD SIN normalizar (para auditar tal cual). */
    public static function desdeFilaBd(array $fila): self
    {
        $s = new self();
        $s->id = (int) $fila['id_solicitud'];
        $s->nombre = (string) $fila['nombre_solicitante'];
        $s->correo = (string) $fila['correo_solicitante'];
        $s->puesto = (string) $fila['puesto_solicitado'];
        $s->experiencia = (string) $fila['experiencia'];
        $s->pretensionSalarial = (string) $fila['pretension_salarial'];
        $s->firmaHex = (string) $fila['firma_hex'];
        $s->certificadoUsuario = (string) $fila['certificado_usuario_pem'];
        return $s;
    }

    // ---------------- Normalización ----------------

    public static function normalizarTexto(string $valor, bool $multilinea = false): string
    {
        $valor = str_replace(["\r\n", "\r"], "\n", $valor);
        if (class_exists(\Normalizer::class)) {
            $valor = \Normalizer::normalize($valor, \Normalizer::FORM_C) ?: $valor;
        }
        // Elimina caracteres de control (excepto \n en campos multilínea).
        $valor = preg_replace($multilinea ? '/[^\P{C}\n]/u' : '/\p{C}/u', '', $valor) ?? '';
        $valor = preg_replace('/[ \t\x{00A0}]+/u', ' ', $valor) ?? '';
        if ($multilinea) {
            $valor = implode("\n", array_map('trim', explode("\n", $valor)));
            $valor = preg_replace("/\n{3,}/", "\n\n", $valor) ?? '';
        }
        return trim($valor);
    }

    private static function escapar(string $valor): string
    {
        return str_replace(['\\', '|'], ['\\\\', '\\|'], $valor);
    }

    public function construirCadenaOriginal(): string
    {
        $campos = [$this->nombre, $this->correo, $this->puesto, $this->experiencia, $this->pretensionSalarial];
        return '||' . implode('|', array_map([self::class, 'escapar'], $campos)) . '||';
    }

    // ---------------- Getters / Setters ----------------

    public function getId(): ?int { return $this->id; }

    public function getNombre(): string { return $this->nombre; }

    public function setNombre(string $nombre): void
    {
        $nombre = self::normalizarTexto($nombre);
        self::validarLongitud($nombre, 'nombre', 3, 150);
        $this->nombre = $nombre;
    }

    public function getCorreo(): string { return $this->correo; }

    public function setCorreo(string $correo): void
    {
        $correo = mb_strtolower(self::normalizarTexto($correo));
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || strlen($correo) > 150) {
            throw new InvalidArgumentException('El correo del solicitante no es válido.');
        }
        $this->correo = $correo;
    }

    public function getPuesto(): string { return $this->puesto; }

    public function setPuesto(string $puesto): void
    {
        $puesto = self::normalizarTexto($puesto);
        self::validarLongitud($puesto, 'puesto deseado', 2, 100);
        $this->puesto = $puesto;
    }

    public function getExperiencia(): string { return $this->experiencia; }

    public function setExperiencia(string $experiencia): void
    {
        $experiencia = self::normalizarTexto($experiencia, true);
        self::validarLongitud($experiencia, 'experiencia', 5, 5000);
        $this->experiencia = $experiencia;
    }

    public function getPretensionSalarial(): string { return $this->pretensionSalarial; }

    public function setPretensionSalarial(string $monto): void
    {
        $monto = str_replace([',', '$', ' '], '', trim($monto));
        if (!preg_match('/^\d{1,10}(\.\d{1,2})?$/', $monto)) {
            throw new InvalidArgumentException('La pretensión salarial debe ser un número (máx. 2 decimales).');
        }
        // Siempre 2 decimales: coincide con DECIMAL(12,2) al leer de la BD.
        $this->pretensionSalarial = number_format((float) $monto, 2, '.', '');
    }

    public function getFirmaHex(): string { return $this->firmaHex; }

    public function setFirmaHex(string $firmaHex): void
    {
        if (!ctype_xdigit($firmaHex)) {
            throw new InvalidArgumentException('La firma debe estar en hexadecimal.');
        }
        $this->firmaHex = strtolower($firmaHex);
    }

    public function getCertificadoUsuario(): string { return $this->certificadoUsuario; }

    public function setCertificadoUsuario(string $pem): void
    {
        if (openssl_x509_read($pem) === false) {
            throw new InvalidArgumentException('El archivo user_cert.crt no es un certificado X.509 válido.');
        }
        openssl_x509_export(openssl_x509_read($pem), $normalizado);
        $this->certificadoUsuario = $normalizado;
    }

    private static function validarLongitud(string $valor, string $campo, int $min, int $max): void
    {
        $n = mb_strlen($valor);
        if ($n < $min || $n > $max) {
            throw new InvalidArgumentException("El campo $campo debe tener entre $min y $max caracteres.");
        }
    }
}
