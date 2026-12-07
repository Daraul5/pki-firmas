-- =====================================================================
--  PKI interna - Llaves SSL y Firmas Digitales
--  Sistemas Operativos - Tema VI: Protección y Seguridad
--  Script de creación de la base de datos (MySQL 8 / MariaDB 10.4+)
--
--  REGLA: ninguna tabla almacena llaves privadas. Sólo certificados
--  públicos (PEM), datos del titular, datos de la solicitud y firmas (hex).
-- =====================================================================

CREATE DATABASE IF NOT EXISTS pki_firmas_db
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE pki_firmas_db;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS solicitudes_empleo;
DROP TABLE IF EXISTS certificados_usuario;
DROP TABLE IF EXISTS usuarios;
DROP TABLE IF EXISTS autoridad_certificadora;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. Autoridad Certificadora (Administrador raíz).
--    Sólo el certificado público; NUNCA la llave privada.
--    Al regenerar, el registro anterior queda con activo = 0 (histórico).
CREATE TABLE autoridad_certificadora (
    id_admin              INT AUTO_INCREMENT PRIMARY KEY,
    nombre_comun          VARCHAR(150) NOT NULL,
    unidad_organizacional VARCHAR(150) NOT NULL,
    correo                VARCHAR(150) NOT NULL,
    certificado_pem       TEXT         NOT NULL,
    numero_serie          VARCHAR(64)  NOT NULL,
    fecha_emision         DATETIME     NOT NULL,
    fecha_expiracion      DATETIME     NOT NULL,
    activo                TINYINT(1)   NOT NULL DEFAULT 1,
    INDEX idx_ac_activo (activo)
) ENGINE=InnoDB;

-- 2. Usuarios (titulares). Un registro por correo; se actualiza si regenera su identidad.
CREATE TABLE usuarios (
    id_usuario            INT AUTO_INCREMENT PRIMARY KEY,
    nombre_comun          VARCHAR(150) NOT NULL,
    unidad_organizacional VARCHAR(150) NOT NULL,
    correo                VARCHAR(150) NOT NULL,
    fecha_alta            TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_usuarios_correo (correo)
) ENGINE=InnoDB;

-- 3. Certificados de usuario emitidos por la CA (sólo la parte pública).
--    Al regenerar, el certificado anterior queda con vigente = 0 (histórico).
CREATE TABLE certificados_usuario (
    id_certificado   INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario       INT         NOT NULL,
    id_admin_emisor  INT         NOT NULL,
    certificado_pem  TEXT        NOT NULL,
    numero_serie     VARCHAR(64) NOT NULL,
    fecha_emision    DATETIME    NOT NULL,
    fecha_expiracion DATETIME    NOT NULL,
    vigente          TINYINT(1)  NOT NULL DEFAULT 1,
    INDEX idx_cu_usuario (id_usuario, vigente),
    CONSTRAINT fk_cu_usuario FOREIGN KEY (id_usuario)
        REFERENCES usuarios (id_usuario),
    CONSTRAINT fk_cu_admin FOREIGN KEY (id_admin_emisor)
        REFERENCES autoridad_certificadora (id_admin)
) ENGINE=InnoDB;

-- 4. Solicitudes de empleo firmadas digitalmente.
--    Guarda su propia copia del certificado con el que se firmó, para poder
--    auditarla aunque el usuario regenere después su identidad.
CREATE TABLE solicitudes_empleo (
    id_solicitud            INT AUTO_INCREMENT PRIMARY KEY,
    id_admin_referencia     INT           NOT NULL,
    id_usuario              INT           NULL,
    nombre_solicitante      VARCHAR(150)  NOT NULL,
    correo_solicitante      VARCHAR(150)  NOT NULL,
    puesto_solicitado       VARCHAR(100)  NOT NULL,
    experiencia             TEXT          NOT NULL,
    pretension_salarial     DECIMAL(12,2) NOT NULL,
    cadena_original         TEXT          NOT NULL,
    firma_hex               TEXT          NOT NULL,
    certificado_usuario_pem TEXT          NOT NULL,
    fecha_registro          TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_se_admin FOREIGN KEY (id_admin_referencia)
        REFERENCES autoridad_certificadora (id_admin),
    CONSTRAINT fk_se_usuario FOREIGN KEY (id_usuario)
        REFERENCES usuarios (id_usuario) ON DELETE SET NULL
) ENGINE=InnoDB;
