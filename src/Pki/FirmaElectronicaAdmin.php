<?php
declare(strict_types=1);

namespace App\Pki;

use RuntimeException;

/**
 * Autoridad Certificadora raíz (Administrador).
 *  - Emite su propio certificado AUTOFIRMADO.
 *  - Audita la cadena de confianza de los certificados de usuario.
 */
final class FirmaElectronicaAdmin extends FirmaElectronica
{
    protected function prefijoArchivos(): string
    {
        return 'admin';
    }

    protected function seccionExtensiones(): string
    {
        return 'v3_ca';
    }

    /** Certificado autofirmado: openssl_csr_sign($csr, null, $privKey, 1825, ...). */
    public function emitirCertificado(): void
    {
        $csr = $this->crearCsr();
        $llave = openssl_pkey_get_private($this->getPrivateKey());

        $certificado = openssl_csr_sign(
            $csr,
            null,                       // null => autofirmado
            $llave,
            self::DIAS_VIGENCIA,
            $this->opcionesOpenSSL(),
            self::numeroSerie()
        );
        if ($certificado === false) {
            throw new RuntimeException('No se pudo firmar el certificado raíz: ' . self::erroresOpenSSL());
        }
        openssl_x509_export($certificado, $pem);
        $this->certificate = $pem;
    }

    /**
     * Auditoría de la Cadena de Confianza de un certificado de usuario
     * (sección 5 de la guía): raíz válida contra sí misma, certificado del
     * usuario firmado por la llave pública de ESTA raíz, y vigencia.
     *
     * @return array{valido: bool, verificaciones: list<array{nombre:string, ok:bool, detalle:string}>}
     */
    public function validarCadena(FirmaElectronicaUser $usuario): array
    {
        $verificaciones = [];
        $agregar = static function (string $nombre, bool $ok, string $detalle) use (&$verificaciones): void {
            $verificaciones[] = ['nombre' => $nombre, 'ok' => $ok, 'detalle' => $detalle];
        };
        $periodo = static fn (FirmaElectronica $t): string =>
            'Vigente del ' . date('d/m/Y', $t->getValidoDesde()) . ' al ' . date('d/m/Y', $t->getValidoHasta()) . '.';

        // 1. La raíz es válida contra sí misma (autofirmada) y está vigente.
        $okRaiz = openssl_x509_verify($this->getCertificate(), $this->getPublicKey()) === 1;
        $agregar('Raíz autofirmada válida', $okRaiz, $okRaiz
            ? 'La firma del certificado raíz se verifica con su propia llave pública.'
            : 'El certificado raíz no se verifica contra sí mismo.');
        $okVigRaiz = $this->estaVigente();
        $agregar('Raíz vigente', $okVigRaiz, $periodo($this));

        // 2. El certificado del usuario fue firmado con la llave pública del administrador (no con la suya).
        $okFirma = openssl_x509_verify($usuario->getCertificate(), $this->getPublicKey()) === 1;
        while (openssl_error_string() !== false);
        $agregar('Firmado por la CA actual', $okFirma, $okFirma
            ? 'La firma del certificado se verifica con la llave pública del administrador activo.'
            : 'El certificado NO fue firmado por el administrador activo (¿CA anterior o certificado ajeno?). Emisor declarado: '
              . ($usuario->getNombreEmisor() ?: 'desconocido') . '.');

        // 2b. El emisor declarado coincide con el sujeto de la raíz.
        $okEmisor = $this->infoCertificado()['subject'] == ($usuario->infoCertificado()['issuer'] ?? null);
        $agregar('Emisor coincide con la raíz', $okEmisor, $okEmisor
            ? 'El Issuer del certificado es igual al Subject de la raíz.'
            : 'El emisor declarado no coincide con la raíz activa.');

        // 3. Vigencia del certificado del usuario.
        $okVig = $usuario->estaVigente();
        $agregar('Certificado de usuario vigente', $okVig, $periodo($usuario));

        return [
            'valido' => $okRaiz && $okVigRaiz && $okFirma && $okEmisor && $okVig,
            'verificaciones' => $verificaciones,
        ];
    }
}
