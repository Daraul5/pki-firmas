<?php
declare(strict_types=1);

namespace App\Repositorio;

use App\Modelo\SolicitudEmpleo;
use PDO;

/** Persistencia de las solicitudes de empleo firmadas. */
final class SolicitudRepositorio
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Conexion::obtener();
    }

    public function registrar(SolicitudEmpleo $s, int $idAdmin, ?int $idUsuario): int
    {
        $st = $this->pdo->prepare(
            'INSERT INTO solicitudes_empleo
                (id_admin_referencia, id_usuario, nombre_solicitante, correo_solicitante, puesto_solicitado,
                 experiencia, pretension_salarial, cadena_original, firma_hex, certificado_usuario_pem)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $st->execute([
            $idAdmin,
            $idUsuario,
            $s->getNombre(),
            $s->getCorreo(),
            $s->getPuesto(),
            $s->getExperiencia(),
            $s->getPretensionSalarial(),
            $s->construirCadenaOriginal(),
            $s->getFirmaHex(),
            $s->getCertificadoUsuario(),
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return list<array<string,mixed>> */
    public function listar(): array
    {
        return $this->pdo->query(
            'SELECT se.*, ac.nombre_comun AS admin_nombre, ac.activo AS admin_activo
               FROM solicitudes_empleo se
               JOIN autoridad_certificadora ac ON ac.id_admin = se.id_admin_referencia
              ORDER BY se.id_solicitud DESC'
        )->fetchAll();
    }
}
