# PKI interna: Llaves SSL y Firmas Digitales

Trabajo final de **Sistemas Operativos, Tema VI: Protección y Seguridad**, del Instituto Tecnológico de Tuxtla Gutiérrez.

Aplicación web que implementa una Infraestructura de Llave Pública (PKI) de un nivel, **Administrador (CA raíz) ➔ Usuario**, con firma digital de solicitudes de empleo.

**Stack:** PHP 8.1+ (POO, extensiones `openssl`, `zip`, `pdo_mysql`) · MySQL 8 / MariaDB 10.4+ · Bootstrap 5.

## Instalación

```bash
# 1. Crear la base de datos
mysql -u root -p < database.sql

# 2. (Opcional) Credenciales propias: crear config/config.local.php
#    <?php return ['db' => ['usuario' => 'root', 'clave' => 'mi_clave']];

# 3. Levantar el servidor (la carpeta pública es public/)
php -S localhost:8000 -t public
```

Abrir <http://localhost:8000>.

**XAMPP/Laragon:** copiar la carpeta a `htdocs` y abrir `http://localhost/pki-firmas/public/`. Hay que habilitar `extension=openssl`, `extension=zip` y `extension=pdo_mysql` en `php.ini`. El proyecto trae su propio `config/openssl.cnf`, así que no depende del archivo `openssl.cnf` del sistema.

## Estructura

```
app/bootstrap.php            Autoload PSR-4 (App\ → src/) y configuración
config/config.php            Conexión a BD (sobrescribible con config.local.php)
config/openssl.cnf           Extensiones X.509 (v3_ca para la raíz, usr_cert para usuarios)
src/Pki/FirmaElectronica.php         Clase abstracta (llaves, ZIP, verificación)
src/Pki/FirmaElectronicaAdmin.php    CA raíz: certificado autofirmado + auditoría de cadena
src/Pki/FirmaElectronicaUser.php     Usuario: certificado firmado por la CA + firma de documentos
src/Modelo/SolicitudEmpleo.php       Entidad + construcción de la cadena original
src/Repositorio/*.php                Acceso a datos (PDO): CA, usuarios, certificados, solicitudes
src/Http/Respuesta.php               JSON, descarga y borrado del ZIP, lectura de archivos subidos
public/                              Páginas (index, admin, usuario) y acciones (endpoints POST)
database.sql                         Script SQL completo
docs/                                Diagrama EER, diagrama de clases y borrador del reporte
```

## Parámetros criptográficos

`digest_alg=sha512`, `private_key_bits=2048`, `private_key_type=OPENSSL_KEYTYPE_RSA`, `days=1825`, y el DN `C=MX, ST=Chiapas, L=Tuxtla Gutierrez, O=Instituto Tecnológico de Tuxtla Gutiérrez`. Los campos `OU`, `CN` y `emailAddress` se capturan en el formulario.

## Cómo se firma el certificado del usuario

La llave privada del administrador **no está en la BD**. En el Panel de Usuario, el formulario de generación de identidad pide subir el archivo `admin_private.key`. El servidor hace lo siguiente:

1. Lee el archivo subido en memoria y borra el temporal de PHP.
2. Comprueba con `openssl_x509_check_private_key` que esa llave corresponde al certificado de la CA activa guardado en la BD.
3. Firma el CSR del usuario con `openssl_csr_sign($csr, $adminCert, $adminPrivKey, 1825, ...)`.
4. Sobrescribe la llave en memoria y la descarta.

## Prueba de alteración (Prueba 5)

```sql
-- Alterar un dato firmado: el indicador "Integridad" pasa a ROJO
UPDATE pki_firmas_db.solicitudes_empleo SET pretension_salarial = 99999 WHERE id_solicitud = 1;
```

También se puede regenerar la identidad raíz en el Panel de Administrador. Todas las solicitudes anteriores pasan a **Cadena de confianza: No confiable**, porque sus certificados fueron firmados por la CA antigua. Su integridad sigue en verde, porque el documento en sí no cambió.

## Despliegue en internet

Ver [docs/DESPLIEGUE_RENDER.md](docs/DESPLIEGUE_RENDER.md) (Render + TiDB Cloud, con `Dockerfile` y `render.yaml` incluidos).
