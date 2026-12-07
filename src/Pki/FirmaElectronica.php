<?php
declare(strict_types=1);

namespace App\Pki;

use RuntimeException;
use InvalidArgumentException;
use ZipArchive;

/**
 * Clase base (abstracta) de la PKI interna.
 *
 * Responsabilidades:
 *  - Administrar el Distinguished Name (DN) con los parámetros fijos de la guía.
 *  - Generar el par de llaves RSA 2048 en memoria y derivar la llave pública.
 *  - Empaquetar llave privada + llave pública + certificado en un ZIP temporal.
 *  - Verificar firmas digitales SHA-512.
 *
 * La llave privada SOLO vive en el atributo $privateKey mientras dura la
 * petición HTTP; nunca se escribe en BD, sesión ni archivos del proyecto.
 */
abstract class FirmaElectronica
{
    // ---- Parámetros criptográficos estándar (Sección 2 de la guía) ----
    public const DIGEST_ALG       = 'sha512';
    public const PRIVATE_KEY_BITS = 2048;
    public const PRIVATE_KEY_TYPE = OPENSSL_KEYTYPE_RSA;
    public const DIAS_VIGENCIA    = 1825; // 5 años

    protected const DN_FIJO = [
        'countryName'         => 'MX',
        'stateOrProvinceName' => 'Chiapas',
        'localityName'        => 'Tuxtla Gutierrez',
        'organizationName'    => 'Instituto Tecnológico de Tuxtla Gutiérrez',
    ];

    private static string $rutaConfigOpenSSL = '';

    /** @var array<string,string> Distinguished Name completo */
    protected array $dn = [];
    protected string $privateKey = '';
    protected string $publicKey = '';
    protected string $certificate = '';

    public function __construct(string $commonName = '', string $unidadOrganizacional = '', string $correo = '')
    {
        if ($commonName !== '' || $unidadOrganizacional !== '' || $correo !== '') {
            $this->setDatosTitular($commonName, $unidadOrganizacional, $correo);
        }
    }

    /** Al destruirse el objeto se sobrescribe la llave privada en memoria. */
    public function __destruct()
    {
        $this->destruirLlavePrivada();
    }

    /**
     * Fábrica: crea una instancia (Admin o User, según la clase que la invoque)
     * a partir de un certificado PEM ya existente, p. ej. el guardado en la BD.
     */
    public static function desdeCertificado(string $certificadoPem): static
    {
        $titular = new static();
        $titular->setCertificate($certificadoPem);
        $titular->dn = array_map('strval', $titular->infoCertificado()['subject'] ?? []);
        return $titular;
    }

    // ------------------------------------------------------------------
    // Métodos abstractos / plantilla
    // ------------------------------------------------------------------

    /** Cada hija decide quién firma el certificado (autofirmado o por la CA). */
    abstract public function emitirCertificado(): void;

    /** Prefijo de los archivos dentro del ZIP: "admin" o "user". */
    abstract protected function prefijoArchivos(): string;

    /** Sección de extensiones X.509 del openssl.cnf a utilizar. */
    abstract protected function seccionExtensiones(): string;

    // ------------------------------------------------------------------
    // Getters / Setters (encapsulamiento)
    // ------------------------------------------------------------------

    public static function setRutaConfigOpenSSL(string $ruta): void
    {
        if (!is_file($ruta)) {
            throw new RuntimeException("No se encontró el archivo de configuración OpenSSL: $ruta");
        }
        self::$rutaConfigOpenSSL = $ruta;
    }

    /** @return array<string,string> */
    public function getDn(): array
    {
        return $this->dn;
    }

    /** Establece los datos variables del titular y completa el DN fijo. */
    public function setDatosTitular(string $commonName, string $unidadOrganizacional, string $correo): void
    {
        $commonName = trim($commonName);
        $unidadOrganizacional = trim($unidadOrganizacional);
        $correo = mb_strtolower(trim($correo));

        if ($commonName === '' || mb_strlen($commonName) > 64) {
            throw new InvalidArgumentException('El nombre completo es obligatorio (máx. 64 caracteres).');
        }
        if ($unidadOrganizacional === '' || mb_strlen($unidadOrganizacional) > 64) {
            throw new InvalidArgumentException('El área/departamento es obligatorio (máx. 64 caracteres).');
        }
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || strlen($correo) > 128) {
            throw new InvalidArgumentException('El correo electrónico no es válido.');
        }

        $this->dn = self::DN_FIJO + [
            'organizationalUnitName' => $unidadOrganizacional,
            'commonName'             => $commonName,
            'emailAddress'           => $correo,
        ];
    }

    public function getCommonName(): string
    {
        return $this->dn['commonName'] ?? '';
    }

    public function getUnidadOrganizacional(): string
    {
        return $this->dn['organizationalUnitName'] ?? '';
    }

    public function getCorreo(): string
    {
        return $this->dn['emailAddress'] ?? '';
    }

    public function getPublicKey(): string
    {
        return $this->publicKey;
    }

    public function getCertificate(): string
    {
        return $this->certificate;
    }

    /** Carga un certificado PEM existente (por ejemplo, el guardado en BD). */
    public function setCertificate(string $certificadoPem): void
    {
        $x509 = openssl_x509_read($certificadoPem);
        if ($x509 === false) {
            throw new InvalidArgumentException('El certificado proporcionado no es un X.509 PEM válido.');
        }
        openssl_x509_export($x509, $normalizado);
        $this->certificate = $normalizado;
        $this->publicKey = $this->extraerLlavePublica($normalizado);
    }

    /**
     * Carga una llave privada en memoria (p. ej. subida por el usuario).
     * Es protegida: sólo las clases de la jerarquía pueden manipularla.
     */
    protected function setPrivateKey(string $llavePrivadaPem): void
    {
        if (openssl_pkey_get_private($llavePrivadaPem) === false) {
            throw new InvalidArgumentException('La llave privada no es válida o está protegida con contraseña.');
        }
        $this->privateKey = $llavePrivadaPem;
    }

    protected function getPrivateKey(): string
    {
        return $this->privateKey;
    }

    /** @return array<string,mixed> Datos del certificado cargado (openssl_x509_parse). */
    protected function infoCertificado(): array
    {
        return $this->certificate === '' ? [] : (openssl_x509_parse($this->certificate) ?: []);
    }

    /** Inicio de vigencia del certificado (timestamp). */
    public function getValidoDesde(): int
    {
        return (int) ($this->infoCertificado()['validFrom_time_t'] ?? 0);
    }

    /** Fin de vigencia del certificado (timestamp). */
    public function getValidoHasta(): int
    {
        return (int) ($this->infoCertificado()['validTo_time_t'] ?? 0);
    }

    /** Número de serie del certificado en hexadecimal. */
    public function getNumeroSerie(): string
    {
        $info = $this->infoCertificado();
        return (string) ($info['serialNumberHex'] ?? $info['serialNumber'] ?? '');
    }

    /** Nombre común (CN) del emisor del certificado. */
    public function getNombreEmisor(): string
    {
        return (string) ($this->infoCertificado()['issuer']['CN'] ?? '');
    }

    /** ¿La fecha actual cae dentro del periodo de vigencia? */
    public function estaVigente(?int $momento = null): bool
    {
        $momento ??= time();
        return $this->certificate !== '' && $this->getValidoDesde() <= $momento && $momento <= $this->getValidoHasta();
    }

    // ------------------------------------------------------------------
    // Lógica criptográfica común
    // ------------------------------------------------------------------

    /** Opciones comunes para openssl_pkey_new / openssl_csr_new / openssl_csr_sign. */
    protected function opcionesOpenSSL(): array
    {
        return [
            'config'           => self::$rutaConfigOpenSSL,
            'digest_alg'       => self::DIGEST_ALG,
            'private_key_bits' => self::PRIVATE_KEY_BITS,
            'private_key_type' => self::PRIVATE_KEY_TYPE,
            'x509_extensions'  => $this->seccionExtensiones(),
            'encrypt_key'      => false,
        ];
    }

    /**
     * Genera el par de llaves RSA en memoria:
     * openssl_pkey_new -> openssl_pkey_export (privada) -> openssl_pkey_get_details (pública).
     */
    public function generarParLlaves(): void
    {
        $recurso = openssl_pkey_new($this->opcionesOpenSSL());
        if ($recurso === false) {
            throw new RuntimeException('No se pudo generar el par de llaves: ' . self::erroresOpenSSL());
        }
        if (!openssl_pkey_export($recurso, $privada, null, $this->opcionesOpenSSL())) {
            throw new RuntimeException('No se pudo exportar la llave privada: ' . self::erroresOpenSSL());
        }
        $detalles = openssl_pkey_get_details($recurso);

        $this->privateKey = $privada;
        $this->publicKey = $detalles['key'];
        $this->certificate = '';
    }

    /** Crea el CSR (Certificate Signing Request) firmado con la llave propia. */
    protected function crearCsr(): \OpenSSLCertificateSigningRequest
    {
        if ($this->dn === []) {
            throw new RuntimeException('Defina los datos del titular antes de emitir el certificado.');
        }
        if ($this->privateKey === '') {
            throw new RuntimeException('Genere el par de llaves antes de emitir el certificado.');
        }
        $llave = openssl_pkey_get_private($this->privateKey);
        $csr = openssl_csr_new($this->dn, $llave, $this->opcionesOpenSSL());
        if (!$csr instanceof \OpenSSLCertificateSigningRequest) {
            throw new RuntimeException('No se pudo crear el CSR: ' . self::erroresOpenSSL());
        }
        return $csr;
    }

    /** Número de serie aleatorio (positivo, 63 bits) para cada certificado. */
    protected static function numeroSerie(): int
    {
        return random_int(1, PHP_INT_MAX);
    }

    /**
     * Empaqueta privada.key, publica.pem y certificado.crt en un ZIP TEMPORAL
     * (directorio temporal del sistema, fuera del proyecto) y devuelve su ruta.
     * Quien lo descarga DEBE borrarlo inmediatamente (ver Http\Respuesta::zip()).
     */
    public function exportarArchivosZip(): string
    {
        if ($this->privateKey === '' || $this->certificate === '') {
            throw new RuntimeException('No hay llaves/certificado que exportar.');
        }

        $ruta = tempnam(sys_get_temp_dir(), 'pki_');
        if ($ruta === false) {
            throw new RuntimeException('No se pudo crear el archivo temporal.');
        }
        @chmod($ruta, 0600);

        $zip = new ZipArchive();
        if ($zip->open($ruta, ZipArchive::OVERWRITE) !== true) {
            @unlink($ruta);
            throw new RuntimeException('No se pudo crear el archivo ZIP.');
        }
        $p = $this->prefijoArchivos();
        $zip->addFromString("{$p}_private.key", $this->privateKey);
        $zip->addFromString("{$p}_public.pem", $this->publicKey);
        $zip->addFromString("{$p}_cert.crt", $this->certificate);
        $zip->addFromString('LEEME.txt', $this->textoLeeme());
        $zip->close();

        return $ruta;
    }

    protected function textoLeeme(): string
    {
        $p = $this->prefijoArchivos();
        return "PKI interna - Instituto Tecnológico de Tuxtla Gutiérrez\r\n"
            . "Titular: {$this->getCommonName()} <{$this->getCorreo()}>\r\n"
            . "Generado: " . date('Y-m-d H:i:s') . "\r\n\r\n"
            . "{$p}_private.key : LLAVE PRIVADA. Guárdela en un lugar seguro. El servidor NO conserva copia.\r\n"
            . "{$p}_public.pem  : Llave pública.\r\n"
            . "{$p}_cert.crt    : Certificado X.509 (vigencia " . self::DIAS_VIGENCIA . " días).\r\n";
    }

    /** Sobrescribe y libera la llave privada de la memoria del objeto. */
    public function destruirLlavePrivada(): void
    {
        if ($this->privateKey !== '') {
            $this->privateKey = str_repeat("\0", strlen($this->privateKey));
        }
        $this->privateKey = '';
    }

    /**
     * Verifica una firma digital (hex) sobre una cadena original con la llave
     * pública EXTRAÍDA DEL CERTIFICADO de este titular (openssl_verify, SHA-512).
     * Se usa la llave del certificado y no un archivo suelto porque el certificado
     * viene acompañado de una identidad respaldada por la CA.
     */
    public function verificarFirmaDoc(string $cadenaOriginal, string $firmaHex): bool
    {
        $firmaHex = trim($firmaHex);
        if ($this->publicKey === '' || $firmaHex === '' || strlen($firmaHex) % 2 !== 0 || !ctype_xdigit($firmaHex)) {
            return false;
        }
        $resultado = openssl_verify($cadenaOriginal, hex2bin($firmaHex), $this->publicKey, OPENSSL_ALGO_SHA512);
        while (openssl_error_string() !== false); // limpia la cola de errores
        return $resultado === 1;
    }

    protected function extraerLlavePublica(string $certificadoPem): string
    {
        $llave = openssl_pkey_get_public($certificadoPem);
        if ($llave === false) {
            throw new InvalidArgumentException('No se pudo extraer la llave pública del certificado.');
        }
        return openssl_pkey_get_details($llave)['key'];
    }

    /** Devuelve y limpia los errores acumulados de OpenSSL. */
    protected static function erroresOpenSSL(): string
    {
        $errores = [];
        while (($e = openssl_error_string()) !== false) {
            $errores[] = $e;
        }
        return $errores ? implode('; ', $errores) : 'error desconocido';
    }
}
