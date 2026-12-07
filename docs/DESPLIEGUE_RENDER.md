# Guía de despliegue: Render + TiDB Cloud

La aplicación corre en **Render**, dentro de un contenedor Docker. La base de datos está en **TiDB Cloud**, un servicio gratuito compatible con MySQL.

El repositorio ya incluye todo lo necesario:

| Archivo | Para qué sirve |
|---|---|
| `Dockerfile` | PHP 8.3 + Apache con `openssl`, `zip` y `pdo_mysql`. Escucha en el puerto `$PORT` que indica Render. |
| `render.yaml` | *Blueprint*: Render crea el servicio solo y pide únicamente las credenciales. |
| `config/config.php` | Lee las variables de entorno `PKI_DB_*`, incluida la conexión TLS que exige TiDB. |

---

## Paso 1. Crear la base de datos en TiDB Cloud (unos 5 minutos)

1. Entra a <https://tidbcloud.com> y crea una cuenta. Puedes entrar con GitHub.
2. Crea un clúster del plan gratuito (**Serverless / Starter**). Elige la región más cercana a la que usarás en Render; por ejemplo, **AWS us-east-1 (N. Virginia)** si en Render eliges *Virginia* u *Ohio*.
3. Cuando el clúster esté listo, pulsa **Connect**:
   - En *Connect With* selecciona **General**.
   - Pulsa **Generate Password** y **cópiala en ese momento**, porque no se vuelve a mostrar.
   - Anota estos tres datos:
     - **HOST**, algo como `gateway01.us-east-1.prod.aws.tidbcloud.com`
     - **USERNAME**, algo como `3xYz12AbC.root` (el prefijo antes de `.root` es parte del usuario)
     - **PORT**: `4000`
4. Crea las tablas. Hay dos formas:
   - **Desde la web:** abre el **SQL Editor** del clúster, pega todo el contenido de `database.sql` y ejecútalo.
   - **Desde tu terminal:**
     ```bash
     mariadb -h <HOST> -P 4000 -u '<USERNAME>' -p --ssl-verify-server-cert < database.sql
     ```
5. Comprueba que existan las 4 tablas:
   ```sql
   USE pki_firmas_db; SHOW TABLES;
   ```

## Paso 2. Crear el servicio en Render (unos 5 minutos)

1. Entra a <https://dashboard.render.com> y conecta tu cuenta de GitHub, si aún no lo has hecho.
2. Pulsa **New + → Blueprint** y elige el repositorio `pki-firmas`. Render detecta el `render.yaml` solo.
3. Render te pide tres valores:

   | Variable | Valor |
   |---|---|
   | `PKI_DB_HOST` | El HOST de TiDB |
   | `PKI_DB_USER` | El USERNAME de TiDB, completo, con el prefijo y `.root` |
   | `PKI_DB_PASS` | La contraseña que generaste |

   Las demás variables ya vienen definidas en el blueprint: `PKI_DB_PORT=4000`, `PKI_DB_NAME=pki_firmas_db` y `PKI_DB_SSL=true`.
4. Pulsa **Apply**. La primera compilación tarda de 3 a 5 minutos.
5. Abre la URL que te da Render, del tipo `https://pki-firmas-xxxx.onrender.com`. Ese enlace va en la **portada del reporte**.

> **Alternativa sin blueprint:** *New + → Web Service*, elige el repo, *Language: Docker*, plan *Free*, y agrega a mano las 6 variables `PKI_DB_*` en **Environment**.

## Paso 3. Probar

1. La página de inicio debe mostrar el aviso **"¿Qué sigue?"** con las tarjetas de estado.
   - Si en su lugar aparece **"No hay conexión con la base de datos"**, revisa el Paso 4.
2. Haz el flujo completo: genera el administrador, genera un usuario, firma una solicitud y revisa la auditoría.

## Paso 4. Si algo falla

| Síntoma | Causa probable / solución |
|---|---|
| "No hay conexión con la base de datos" | Revisa en Render → *Logs* el mensaje de PDO. Suele ser un usuario sin el prefijo (`xxxx.root`), la contraseña mal copiada o `PKI_DB_SSL` sin el valor `true`. |
| `Unknown database 'pki_firmas_db'` | No se ejecutó `database.sql` en TiDB (Paso 1.4). |
| `Access denied` | La contraseña está mal. En TiDB pulsa *Connect → Reset password* y actualiza `PKI_DB_PASS` en Render (*Environment → Save*; se redepliega solo). |
| La primera carga tarda unos 50 s | Es normal en el plan gratuito: el servicio se duerme tras 15 minutos sin uso. |
| Cambié código y no se ve | Haz `git push`. Render redepliega solo con cada push a `main` (*Auto-Deploy*). |

## Seguridad en producción

- Render sirve todo por **HTTPS**, así que las llaves privadas que se suben viajan cifradas. En local, con `php -S`, viajan sin cifrar.
- El disco del contenedor de Render es efímero y la aplicación no escribe en él: los ZIP temporales se crean en `/tmp` y se borran antes de enviarse.
- Las credenciales de la BD **no** están en el repositorio. Viven en las variables de entorno de Render.
