<?php
declare(strict_types=1);

namespace App\Pki;

use InvalidArgumentException;
use RuntimeException;

/**
 * Titular final (Usuario).
 *  - Su certificado lo firma la CA (Administrador) con la llave privada que el
 *    operador SUBE en el formulario: se usa en memoria y se descarta.
 *  - Firma documentos (cadena original) con SHA-512 y devuelve la firma en hex.
 */
final class FirmaElectronicaUser extends FirmaElectronica
{
    private string $adminCert = '';
    private string $adminPrivKey = '';

    protected function prefijoArchivos(): string
    {
        return 'user';
    }

    protected function seccionExtensiones(): string
    {
        return 'usr_cert';
    }

    /**
     * Carga en memoria el certificado público de la CA (desde la BD) y su llave
     * privada (subida por el operador). Verifica que formen un par.
     */
    public function setAdminCredentials(string $adminCertPem, string $adminPrivKeyPem): void
    {
        if (openssl_x509_read($adminCertPem) === false) {
            throw new InvalidArgumentException('El certificado del administrador no es válido.');
        }
        $llave = openssl_pkey_get_private($adminPrivKeyPem);
        if ($llave === false) {
            throw new InvalidArgumentException('El archivo admin_private.key no contiene una llave privada válida.');
        }
        if (!openssl_x509_check_private_key($adminCertPem, $llave)) {
            throw new InvalidArgumentException(
                'La llave privada subida NO corresponde al certificado del administrador activo.'
            );
        }
        $this->adminCert = $adminCertPem;
        $this->adminPrivKey = $adminPrivKeyPem;
    }

    public function getAdminCert(): string
    {
        return $this->adminCert;
    }

    /** Firmado por la CA: openssl_csr_sign($csr, $adminCert, $adminPrivKey, 1825, ...). */
    public function emitirCertificado(): void
    {
        if ($this->adminCert === '' || $this->adminPrivKey === '') {
            throw new RuntimeException('Cargue primero las credenciales del administrador.');
        }
        $csr = $this->crearCsr();

        $certificado = openssl_csr_sign(
            $csr,
            $this->adminCert,
            openssl_pkey_get_private($this->adminPrivKey),
            self::DIAS_VIGENCIA,
            $this->opcionesOpenSSL(),
            self::numeroSerie()
        );
        if ($certificado === false) {
            throw new RuntimeException('No se pudo firmar el certificado del usuario: ' . self::erroresOpenSSL());
        }
        openssl_x509_export($certificado, $pem);
        $this->certificate = $pem;

        // La llave de la CA ya no es necesaria: se descarta de inmediato.
        $this->destruirLlaveAdmin();
    }

    /**
     * Firma la cadena original con la llave privada cargada (SHA-512) y devuelve
     * la firma en hexadecimal. Si se proporciona $llavePrivadaCargada se valida
     * que corresponda al certificado del usuario.
     */
    public function firmarDocumento(string $cadenaOriginal, ?string $llavePrivadaCargada = null): string
    {
        if ($llavePrivadaCargada !== null) {
            $this->setPrivateKey($llavePrivadaCargada);
        }
        if ($this->getPrivateKey() === '') {
            throw new RuntimeException('No hay llave privada cargada para firmar.');
        }
        $llave = openssl_pkey_get_private($this->getPrivateKey());

        if ($this->certificate !== '' && !openssl_x509_check_private_key($this->certificate, $llave)) {
            throw new InvalidArgumentException('La llave privada subida NO corresponde al certificado subido.');
        }
        if (!openssl_sign($cadenaOriginal, $firmaBinaria, $llave, OPENSSL_ALGO_SHA512)) {
            throw new RuntimeException('No se pudo firmar el documento: ' . self::erroresOpenSSL());
        }
        return bin2hex($firmaBinaria);
    }

    private function destruirLlaveAdmin(): void
    {
        if ($this->adminPrivKey !== '') {
            $this->adminPrivKey = str_repeat("\0", strlen($this->adminPrivKey));
        }
        $this->adminPrivKey = '';
    }

    /** Sobrescritura (polimorfismo): además destruye la llave de la CA. */
    public function destruirLlavePrivada(): void
    {
        parent::destruirLlavePrivada();
        $this->destruirLlaveAdmin();
    }
}
