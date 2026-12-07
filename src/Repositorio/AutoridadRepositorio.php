<?php
declare(strict_types=1);

namespace App\Repositorio;

use App\Pki\FirmaElectronicaAdmin;
use PDO;

/** Persistencia de la Autoridad Certificadora (sólo datos públicos). */
final class AutoridadRepositorio
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Conexion::obtener();
    }

    /** @return array<string,mixed>|null */
    public function obtenerActiva(): ?array
    {
        $fila = $this->pdo
            ->query('SELECT * FROM autoridad_certificadora WHERE activo = 1 ORDER BY id_admin DESC LIMIT 1')
            ->fetch();
        return $fila ?: null;
    }

    /** Desactiva la CA anterior y registra la nueva en una transacción. Devuelve el id. */
    public function registrar(FirmaElectronicaAdmin $admin): int
    {
        $this->pdo->beginTransaction();
        try {
            $this->pdo->exec('UPDATE autoridad_certificadora SET activo = 0 WHERE activo = 1');
            $st = $this->pdo->prepare(
                'INSERT INTO autoridad_certificadora
                    (nombre_comun, unidad_organizacional, correo, certificado_pem, numero_serie,
                     fecha_emision, fecha_expiracion, activo)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 1)'
            );
            $st->execute([
                $admin->getCommonName(),
                $admin->getUnidadOrganizacional(),
                $admin->getCorreo(),
                $admin->getCertificate(),
                $admin->getNumeroSerie(),
                date('Y-m-d H:i:s', $admin->getValidoDesde()),
                date('Y-m-d H:i:s', $admin->getValidoHasta()),
            ]);
            $id = (int) $this->pdo->lastInsertId();
            $this->pdo->commit();
            return $id;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /** Instancia FirmaElectronicaAdmin de la CA activa (sin llave privada), o null. */
    public function obtenerInstanciaActiva(): ?FirmaElectronicaAdmin
    {
        $activa = $this->obtenerActiva();
        return $activa ? FirmaElectronicaAdmin::desdeCertificado((string) $activa['certificado_pem']) : null;
    }

    /** @return array{cas:int, usuarios:int, certificados:int, solicitudes:int} */
    public function resumen(): array
    {
        return $this->pdo->query(
            'SELECT (SELECT COUNT(*) FROM autoridad_certificadora) AS cas,
                    (SELECT COUNT(*) FROM usuarios) AS usuarios,
                    (SELECT COUNT(*) FROM certificados_usuario) AS certificados,
                    (SELECT COUNT(*) FROM solicitudes_empleo) AS solicitudes'
        )->fetch();
    }
}
