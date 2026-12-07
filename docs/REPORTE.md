# Implementación de Llaves SSL y Firmas Digitales (Sistema Web)

**Materia:** Sistemas Operativos, Tema VI: Protección y Seguridad
**Institución:** Instituto Tecnológico de Tuxtla Gutiérrez
**Equipo:** _[Nombre 1 – No. control]_, _[Nombre 2 – No. control]_, _[...]_
**Docente:** _[Nombre]_
**Fecha:** 9 de diciembre de 2026
**Repositorio público:** _[https://github.com/USUARIO/pki-firmas]_

---

## 1. Introducción y arquitectura

El sistema implementa una **Infraestructura de Llave Pública (PKI) interna de un solo nivel**:

```
Administrador (CA raíz, certificado autofirmado)
        │ firma con su llave privada
        ▼
Usuario (certificado X.509 emitido por la CA)
        │ firma con su llave privada
        ▼
Solicitud de empleo (firma digital SHA-512 en hexadecimal)
```

- El **Administrador** genera un par RSA 2048 y un certificado autofirmado con vigencia de 1825 días.
- El **Usuario** genera su propio par de llaves. Su CSR lo firma la CA, así que su certificado queda encadenado a la raíz.
- El usuario **firma** la cadena original de su solicitud de empleo con su llave privada.
- El administrador **audita** cada solicitud con dos verificaciones independientes:
  1. **Integridad del documento:** comprueba si la firma coincide con los datos actuales.
  2. **Cadena de confianza:** comprueba si el certificado fue emitido por la CA vigente y si no ha expirado.

**Stack tecnológico:** PHP 8 con POO y la extensión OpenSSL (`openssl_pkey_new`, `openssl_csr_new`, `openssl_csr_sign`, `openssl_sign`, `openssl_verify`, `openssl_x509_verify`), MySQL/MariaDB mediante PDO, Bootstrap 5 y JavaScript `fetch` para descargar automáticamente los ZIP.

## 2. Decisiones de diseño y seguridad

### 2.1 Las llaves privadas nunca tocan el almacenamiento persistente

| Momento | Qué pasa con la llave privada |
|---|---|
| Generación | `openssl_pkey_new()` la crea en memoria. `openssl_pkey_export()` la deja en el atributo `protected $privateKey`. |
| Descarga | `exportarArchivosZip()` crea el ZIP con `tempnam(sys_get_temp_dir())`, es decir, en el directorio temporal del sistema operativo y no en el proyecto, con permisos `0600`. `Respuesta::zipYDestruir()` **lee el ZIP a memoria y lo borra con `unlink()` antes de enviar el primer byte**, así que no queda residuo aunque el navegador cancele la descarga. Un `finally` garantiza el borrado incluso si ocurre una excepción. |
| Uso (firmar CSR o documento) | El archivo subido se lee con `file_get_contents($_FILES[..]['tmp_name'])` y el temporal se borra de inmediato. **Nunca** se usa `move_uploaded_file()`. |
| Después de usarse | `destruirLlavePrivada()` sobrescribe la cadena con bytes nulos y la vacía. El destructor `__destruct()` hace lo mismo como respaldo. |
| Base de datos | Ninguna tabla tiene columnas para llaves privadas. Sólo se guardan certificados PEM, datos del titular, la solicitud, la cadena original y la firma en hexadecimal. |
| Sesiones | El sistema no usa `$_SESSION`. |

**Problema de la llave del Administrador.** Como la llave privada de la CA no se guarda, el formulario de *Generación de Identidad de Usuario* pide subir el archivo `admin_private.key`. Antes de usarla, el sistema comprueba con `openssl_x509_check_private_key()` que esa llave corresponde al certificado de la CA activa en la BD. Así se evita que una llave cualquiera firme certificados. Después de firmar el CSR, la llave se descarta.

### 2.2 Construcción determinista de la cadena original

Formato: `||nombre|correo|puesto|experiencia|pretension||`

Una firma sólo se verifica si la cadena es **idéntica byte a byte** a la que se firmó. Para evitar falsos negativos:

1. **Se normaliza una sola vez, antes de firmar y de guardar.** Los saltos de línea `\r\n` (que envían los navegadores en un `<textarea>`) se convierten a `\n`. Además se quitan caracteres de control, se colapsan espacios repetidos, se aplica `trim`, el correo se pasa a minúsculas y la pretensión salarial siempre lleva 2 decimales (`25000` → `25000.00`). Este último formato coincide exactamente con lo que devuelve la columna `DECIMAL(12,2)`.
2. **En la BD se guarda el valor ya normalizado.** Al auditar, la cadena se **reconstruye desde las columnas** con el mismo método y sin volver a normalizar. Así, si alguien modifica cualquier dato en la BD, la firma deja de coincidir.
3. **Escape de separadores.** Dentro de los valores, `|` se escribe `\|` y `\` se escribe `\\`. Así no se puede mover texto de un campo a otro y producir la misma cadena.
4. **Modo estricto de MySQL** (`STRICT_ALL_TABLES`), con validación previa de longitudes. Un dato demasiado largo provoca error en lugar de truncarse en silencio, porque un truncado rompería la firma.
5. Conexión con `charset=utf8mb4` para que los acentos se lean exactamente como se firmaron.

### 2.3 Programación Orientada a Objetos

![Diagrama de clases](diagrama_clases.png)

- **Herencia:** `FirmaElectronicaAdmin` y `FirmaElectronicaUser` extienden la clase abstracta `FirmaElectronica`.
- **Abstracción y polimorfismo:** `emitirCertificado()` es abstracto. En el Admin, `openssl_csr_sign($csr, null, $privKey, 1825, ...)` crea un certificado autofirmado. En el User, `openssl_csr_sign($csr, $adminCert, $adminPrivKey, 1825, ...)` crea uno firmado por la CA. `destruirLlavePrivada()` se sobrescribe en `User` para borrar también la llave de la CA.
- **Se trabaja con instancias, no con funciones sueltas:** incluso para verificar, el sistema crea objetos. `FirmaElectronicaUser::desdeCertificado($pem)` es una fábrica heredada (devuelve `static`, es decir, una instancia de la clase hija que la invoca). Luego `$titular->verificarFirmaDoc($cadena, $firma)` verifica con la llave pública de **su** certificado, y `$ca->validarCadena($titular)` recibe la instancia del usuario.
- **Sin lógica duplicada:** la fábrica, la lectura de serie y vigencia (`getNumeroSerie()`, `getValidoDesde()`, `estaVigente()`) y la verificación de la firma viven una sola vez en la clase base. Las respuestas de error se centralizan en `Respuesta::error()`.
- **Encapsulamiento:** los atributos son `protected` o `private`. La llave privada sólo tiene getter y setter **protegidos**: no hay forma de leerla desde fuera de la jerarquía. Los setters validan los datos (DN, correo, longitud).
- **Separación de responsabilidades:** criptografía (`App\Pki`), entidades (`App\Modelo`), persistencia (`App\Repositorio`), HTTP (`App\Http`) y vistas (`public/`, `templates/`).

Fragmento de herencia:

```php
abstract class FirmaElectronica {
    protected array $dn = [];
    protected string $privateKey = '';
    protected string $publicKey = '';
    protected string $certificate = '';

    abstract public function emitirCertificado(): void;

    public function generarParLlaves(): void {
        $recurso = openssl_pkey_new($this->opcionesOpenSSL());
        openssl_pkey_export($recurso, $privada, null, $this->opcionesOpenSSL());
        $this->privateKey = $privada;
        $this->publicKey  = openssl_pkey_get_details($recurso)['key'];
    }
}

final class FirmaElectronicaAdmin extends FirmaElectronica {
    public function emitirCertificado(): void {
        $csr  = $this->crearCsr();
        $cert = openssl_csr_sign($csr, null, openssl_pkey_get_private($this->getPrivateKey()),
                                 self::DIAS_VIGENCIA, $this->opcionesOpenSSL(), self::numeroSerie());
        openssl_x509_export($cert, $this->certificate);
    }
}

// Uso desde el panel de auditoría (sólo instancias):
$titular = FirmaElectronicaUser::desdeCertificado($solicitud->getCertificadoUsuario());
$integridad = $titular->verificarFirmaDoc($solicitud->construirCadenaOriginal(), $solicitud->getFirmaHex());
$confianza  = $ca->validarCadena($titular);   // $ca es una instancia de FirmaElectronicaAdmin

final class FirmaElectronicaUser extends FirmaElectronica {
    private string $adminCert = '';
    private string $adminPrivKey = '';

    public function firmarDocumento(string $cadena, ?string $llave = null): string {
        if ($llave !== null) $this->setPrivateKey($llave);
        openssl_sign($cadena, $firma, openssl_pkey_get_private($this->getPrivateKey()), OPENSSL_ALGO_SHA512);
        return bin2hex($firma);
    }
}
```

### 2.4 Auditoría de la cadena de confianza (`validarCadena`)

`validarCadena(FirmaElectronicaUser $usuario)` revisa estos puntos:

1. **Raíz autofirmada válida:** `openssl_x509_verify($adminCert, $adminPubKey) === 1`.
2. **Raíz vigente:** `validFrom_time_t <= time() <= validTo_time_t`.
3. **Firmado por la CA actual:** `openssl_x509_verify($userCert, $adminPubKey) === 1`.
4. **El emisor coincide con la raíz:** el `issuer` del certificado del usuario es igual al `subject` de la raíz.
5. **Certificado del usuario vigente:** se compara contra `time()`.

Las extensiones X.509 vienen de `config/openssl.cnf`. La raíz lleva `CA:true` y `keyCertSign`. Los usuarios llevan `CA:false`, `digitalSignature` y `nonRepudiation`.

### 2.5 Entrega de los tres archivos

Los tres archivos (`*_private.key`, `*_public.pem` y `*_cert.crt`) se descargan **automáticamente** en un solo `.zip`, junto con un `LEEME.txt`. Elegimos un solo archivo porque los navegadores bloquean o piden permiso cuando una página intenta varias descargas seguidas, y así ningún archivo se pierde.

## 3. Diseño de la interfaz (UX)

- **Navegación sin login:** una barra superior fija lleva a *Inicio*, *Panel de Administrador* y *Panel de Usuario*.
- **¿Qué sigue?:** la página de inicio muestra el estado del sistema (CA activa, usuarios, certificados y solicitudes) y un aviso con el siguiente paso según ese estado.
- **Pasos numerados:** en el Panel de Usuario, el flujo se presenta como **1** *Generar identidad* → **2** *Firmar solicitud*. Cada formulario, al terminar, indica el siguiente paso con un enlace.
- **Retroalimentación visual:** el botón muestra un *spinner* ("Procesando…") mientras se generan las llaves. Al terminar aparece un mensaje verde que dice qué archivo se descargó y recuerda que el servidor no conserva la llave privada. La solicitud firmada muestra la cadena original y la firma en hexadecimal.
- **Errores entendibles:** por ejemplo, *"La llave privada subida NO corresponde al certificado del administrador activo"*, *"No existe una Autoridad Certificadora (Administrador) activa. Genere primero el certificado raíz."* o *"El campo puesto deseado debe tener entre 2 y 100 caracteres"*. Nunca se muestra un simple "error".
- **Advertencias de regeneración:** una alerta roja permanente en el panel y un **modal rojo** que exige marcar *"Entiendo las consecuencias"* antes de regenerar, tanto al administrador como al usuario. El servidor también exige esa confirmación (`confirmar_regeneracion=1`), así que no se puede saltar.
- **Bloqueo preventivo:** sin CA activa, los formularios del usuario aparecen deshabilitados, con la explicación y un enlace al panel de administrador.
- **Auditoría legible:** dos insignias independientes por solicitud (*Firma válida / inválida* y *Confiable / No confiable*). El botón *Detalle* muestra la cadena reconstruida, la firma y cada verificación de la cadena con su explicación.

## 4. Diseño de base de datos

![Diagrama EER](diagrama_eer.png)

| Tabla | Contenido | Relaciones |
|---|---|---|
| `autoridad_certificadora` | Datos del administrador y su certificado **público**. Una fila por cada CA generada; sólo una tiene `activo = 1` y las anteriores se conservan como histórico. | 1:N con certificados y solicitudes |
| `usuarios` | Información del titular (nombre, área y correo **único**). | 1:N con certificados y solicitudes |
| `certificados_usuario` | Cada certificado **público** emitido: serie, vigencia y CA emisora. Al regenerar, el anterior queda con `vigente = 0`. Esto permite advertir al usuario y mostrar el historial. | FK a `usuarios` y a `autoridad_certificadora` |
| `solicitudes_empleo` | Datos de la solicitud, cadena original, firma en hexadecimal y **su propia copia del certificado** con que se firmó. Así se puede auditar aunque el usuario regenere después su identidad. | FK a `autoridad_certificadora` y a `usuarios` |

No existe ninguna columna para llaves privadas.

Script SQL completo: ver `database.sql` en el repositorio _(pegar aquí su contenido)_.

## 5. Manual visual y pruebas de funcionamiento

> _Insertar capturas de pantalla._

**Prueba 1. Generación del certificado del administrador.** Panel de Administrador → llenar CN/OU/correo → *Generar identidad raíz*. Se descarga `admin_credenciales.zip`, que contiene `admin_private.key`, `admin_public.pem` y `admin_cert.crt`. _[Captura del formulario, la descarga y el contenido del ZIP]_. Al intentar regenerar aparece la alerta y el **modal rojo** de advertencia. _[Captura]_

**Prueba 2. Error controlado sin administrador.** Con la BD vacía, el Panel de Usuario muestra: *"No existe una Autoridad Certificadora (Administrador) activa. Genere primero el certificado raíz."* y los formularios quedan deshabilitados. _[Captura]_

**Prueba 3. Certificado de usuario y firma de la solicitud.** Se sube `admin_private.key` y se descarga `user_credenciales.zip`. Después se llena la solicitud y se suben `user_private.key` y `user_cert.crt`. El sistema muestra la cadena original y la firma en hexadecimal. _[Capturas]_

**Prueba 4. Solicitud válida.** Panel de Administrador → tabla de auditoría: *Firma válida* y *Confiable*, ambas en verde. _[Captura]_

**Prueba 5. Detección de alteraciones.**
- a) `UPDATE solicitudes_empleo SET pretension_salarial = 99999 WHERE id_solicitud = 1;` → **Firma inválida** en rojo. El detalle avisa que los datos no coinciden con la cadena original almacenada. _[Captura]_
- b) Regenerar la CA y volver a auditar → **No confiable** en rojo: "El certificado NO fue firmado por el administrador activo". _[Captura]_
- c) Intentar firmar con una llave privada que no corresponde al certificado subido → *"La llave privada subida NO corresponde al certificado subido."* _[Captura]_

## 6. Conclusiones

_[Redactar: qué aprendieron sobre criptografía asimétrica, por qué separar integridad y confianza, y las limitaciones del sistema (sin login, sin CRL/OCSP, la llave de la CA viaja por HTTP, por lo que en producción se necesita HTTPS).]_
