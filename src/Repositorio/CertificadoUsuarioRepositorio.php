<?php
declare(strict_types=1);

namespace App\Repositorio;

use App\Pki\FirmaElectronicaUser;
use PDO;

/** Registro de certificados de usuario emitidos (sólo la parte pública). */
final class CertificadoUsuarioRepositorio
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Conexion::obtener();
    }

    /** Marca como no vigentes los certificados previos del usuario y registra el nuevo. */
    public function registrar(FirmaElectronicaUser $usuario, int $idUsuario, int $idAdmin): int
    {
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('UPDATE certificados_usuario SET vigente = 0 WHERE id_usuario = ?')
                ->execute([$idUsuario]);
            $st = $this->pdo->prepare(
                'INSERT INTO certificados_usuario
                    (id_usuario, id_admin_emisor, certificado_pem, numero_serie, fecha_emision, fecha_expiracion, vigente)
                 VALUES (?, ?, ?, ?, ?, ?, 1)'
            );
            $st->execute([
                $idUsuario,
                $idAdmin,
                $usuario->getCertificate(),
                $usuario->getNumeroSerie(),
                date('Y-m-d H:i:s', $usuario->getValidoDesde()),
                date('Y-m-d H:i:s', $usuario->getValidoHasta()),
            ]);
            $id = (int) $this->pdo->lastInsertId();
            $this->pdo->commit();
            return $id;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function contarPorCorreo(string $correo): int
    {
        $st = $this->pdo->prepare(
            'SELECT COUNT(*) FROM certificados_usuario cu JOIN usuarios u ON u.id_usuario = cu.id_usuario WHERE u.correo = ?'
        );
        $st->execute([mb_strtolower(trim($correo))]);
        return (int) $st->fetchColumn();
    }

    /** @return list<array<string,mixed>> */
    public function listar(): array
    {
        return $this->pdo->query(
            'SELECT cu.*, u.nombre_comun, u.unidad_organizacional, u.correo, ac.activo AS emisor_activo
               FROM certificados_usuario cu
               JOIN usuarios u ON u.id_usuario = cu.id_usuario
               JOIN autoridad_certificadora ac ON ac.id_admin = cu.id_admin_emisor
              ORDER BY cu.id_certificado DESC'
        )->fetchAll();
    }
}
