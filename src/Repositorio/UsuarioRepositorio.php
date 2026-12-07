<?php
declare(strict_types=1);

namespace App\Repositorio;

use App\Pki\FirmaElectronicaUser;
use PDO;

/** Persistencia de la información de los usuarios (titulares). */
final class UsuarioRepositorio
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Conexion::obtener();
    }

    /** Inserta el usuario o actualiza sus datos si el correo ya existe. Devuelve su id. */
    public function guardar(FirmaElectronicaUser $usuario): int
    {
        // SQL estándar (sin ON DUPLICATE KEY / LAST_INSERT_ID(expr)) para funcionar
        // igual en MySQL, MariaDB y TiDB.
        $id = $this->buscarIdPorCorreo($usuario->getCorreo());
        if ($id !== null) {
            $this->pdo->prepare('UPDATE usuarios SET nombre_comun = ?, unidad_organizacional = ? WHERE id_usuario = ?')
                ->execute([$usuario->getCommonName(), $usuario->getUnidadOrganizacional(), $id]);
            return $id;
        }
        $this->pdo->prepare('INSERT INTO usuarios (nombre_comun, unidad_organizacional, correo) VALUES (?, ?, ?)')
            ->execute([$usuario->getCommonName(), $usuario->getUnidadOrganizacional(), $usuario->getCorreo()]);
        return (int) $this->pdo->lastInsertId();
    }

    public function buscarIdPorCorreo(string $correo): ?int
    {
        $st = $this->pdo->prepare('SELECT id_usuario FROM usuarios WHERE correo = ?');
        $st->execute([mb_strtolower(trim($correo))]);
        $id = $st->fetchColumn();
        return $id === false ? null : (int) $id;
    }
}
