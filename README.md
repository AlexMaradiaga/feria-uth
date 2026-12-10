# Feria del Ingenio UTH

Aplicación de evaluación con Laravel 12, Vue 3, Tailwind CSS 4 e Inertia 2. Google Sheets recibe las inscripciones. SharePoint contiene el catálogo. El administrador gestiona categorías, jurados, asignaciones, rúbrica y publicación. Cada juez ve sus asignaciones y registra sus evaluaciones.

## 1. Requisitos para Windows

- PHP 8.2 o superior, Composer 2 y Node.js 22 o 24 LTS con npm. Para producción, usa una versión de PHP con soporte vigente y los parches instalados.
- Habilita `pdo_sqlite`, `openssl`, `mbstring`, `curl`, `dom`, `xmlreader`, `libxml`, `zip` y `sodium`. Composer pide Sodium para instalar el paquete de Turso. SQLite local funciona con PDO y la extensión nativa de Turso solo se usa al conectar al servicio remoto.
- Comprueba que PowerShell encuentra las herramientas. Con XAMPP debes usar el mismo PHP para Composer y Artisan.

```powershell
php -v
php --ini
php -m
php -r "print_r(password_algos());"
composer --version
node --version
npm.cmd --version
```

La lista de algoritmos debe incluir `argon2id`. Con XAMPP el archivo que normalmente se edita es `C:\xampp\php\php.ini`. Quita el comentario de la extensión que requieras y confirma el cambio con `php -m`.

## 2. Levantar el sistema con SQLite local

Abre PowerShell en la carpeta `feria-uth` y ejecuta lo siguiente. Si ya hay un `.env` con claves configuradas, conserva ese archivo.

```powershell
composer install
npm.cmd ci
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
php artisan key:generate
if (-not (Test-Path database/database.sqlite)) { New-Item -ItemType File database/database.sqlite }
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

Ejecuta `key:generate` **solo al instalar una base vacía y antes de guardar cualquier dato cifrado**. Si tu `.env` ya tiene `APP_KEY`, omite ese comando. Copia el valor hexadecimal generado en `FERIA_FINGERPRINT_KEY` y revisa en `.env`:

```dotenv
APP_ENV=local
APP_URL=http://127.0.0.1:8000
APP_DEBUG=false
DB_CONNECTION=sqlite
HASH_DRIVER=argon2id
SESSION_DRIVER=database
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=false
MAIL_MAILER=log
FERIA_FINGERPRINT_KEY=PEGA_AQUI_EL_HEXADECIMAL
```

Para SQLite local, deja `DB_DATABASE` sin definir, o usa una ruta absoluta a tu archivo `.sqlite`. Luego:

```powershell
php artisan config:clear
php artisan migrate
php artisan feria:admin admin@ejemplo.test
php artisan feria:demo
npm.cmd run build
php artisan serve --host=127.0.0.1 --port=8000
```

Abre [el sistema local](http://127.0.0.1:8000/ingresar). Ingresa con el correo y la contraseña que definiste en el comando del administrador. Para trabajar con recarga de frontend, usa `npm.cmd run dev` en otra terminal mientras Artisan sigue corriendo.

### Probar con datos ficticios

1. En **Jurado**, crea una cuenta con un correo ficticio, por ejemplo `juez@ejemplo.test`. El panel local muestra un enlace de acceso para que el juez elija su contraseña.
2. Abre el enlace en una ventana privada de la misma computadora y define la contraseña del juez. Si ya existía la cuenta, pulsa **Generar enlace de acceso**. Con correo real configurado, el botón **Enviar enlace de acceso** envía el enlace al juez.
3. En la sesión del administrador, abre **Feria de demostración**, selecciona uno o ambos proyectos y asígnalos al juez. Hay un proyecto virtual y uno presencial.
4. En la sesión del juez entra a **Mis proyectos**, puntúa los criterios y envía la evaluación. El administrador puede reabrirla antes de publicar.
5. En el panel de administración pulsa **Publicar y notificar**. Ejecuta `php artisan feria:avisos` desde otra terminal y revisa el log de correo. Para procesar automáticamente los avisos cada minuto, ejecuta `php artisan schedule:work` en una terminal aparte. El correo de prueba se queda en el log.

## 3. Conectar la hoja de inscripciones

Pega el enlace en **Fuentes de la feria** y pulsa **Actualizar desde las hojas**. Si el enlace de Google entrega el CSV y el de SharePoint permite descargar el Excel sin iniciar sesión, Laravel puede leerlos directamente. Para archivos privados, configura el lector autorizado. Conserva las restricciones que establezca el propietario del archivo.

### Acceso autenticado a Google Sheets

1. En Google Cloud habilita **Google Sheets API**, crea una cuenta de servicio y guarda su JSON fuera de `public/`, del repositorio y de carpetas compartidas. En una instalación administrada usa un secreto montado por el proveedor.
2. Comparte la hoja con el correo de esa cuenta como **Lector**. Si la política de Google Workspace restringe el uso compartido, pide al administrador de Workspace que habilite ese acceso específico.
3. Configura, por ejemplo, `GOOGLE_SHEETS_CREDENTIALS=C:/Credenciales/feria-google.json` en `.env`. El servidor usa el alcance `spreadsheets.readonly`.
4. En **Ver ediciones → Nueva edición**, indica la facultad y pega los enlaces completos de Google Sheets y SharePoint. Laravel toma del enlace la pestaña seleccionada. Si el enlace no incluye pestaña, consulta la primera hoja normal del archivo.
5. Una vez configurado SharePoint, pulsa **Actualizar desde las hojas**. El sistema lee la hoja en el servidor. La lectura incluye las respuestas de la pestaña elegida, aunque haya filas ocultas por un filtro visual. Al finalizar se muestran los totales y los proyectos que requieren revisión.

Los encabezados aceptados están en `app/Services/RegistrationSync.php`. Incluyen **Modalidad de participación**, **Marca temporal**, **Asignatura**, **Título del proyecto**, **Número de teléfono**, **Correo electrónico**, **Nombre del coordinador** y **Descripción del proyecto**. Si cambia el encabezado de un formulario institucional, agrega su alias y ejecuta las pruebas. El proyecto virtual requiere un enlace HTTPS válido; la aplicación lo abre en una pestaña nueva. El proyecto presencial se puede evaluar sin enlace.

La deduplicación usa clase, modalidad, título, teléfono, correo, coordinador y descripción normalizados dentro de cada feria. El docente queda asociado a la inscripción. Si una respuesta ya tiene asignaciones, se conserva la versión evaluada. Las filas desaparecidas de la hoja se conservan para evitar perder notas por un cambio de origen. La marca temporal original sirve de referencia, así que debe conservarse en la hoja; los empates de fecha de envío se distinguen por la huella de la inscripción.

[Leer valores con la API de Google Sheets](https://developers.google.com/workspace/sheets/api/reference/rest/v4/spreadsheets.values/get)

## 4. Acceso autenticado al catálogo de SharePoint

1. Pide al administrador de Microsoft 365 una aplicación de Microsoft Entra con acceso de solo lectura al sitio o a la biblioteca del catálogo. Prioriza **Sites.Selected** y el permiso explícito **read** sobre el sitio. Si el archivo está alojado en el OneDrive personal de trabajo de una persona, TI debe confirmar si puede conceder ese acceso o mover una copia administrada del catálogo a una biblioteca institucional.
2. Pide a TI el identificador del tenant, el de la aplicación, su credencial, el ID de la biblioteca o disco y el ID del archivo. El enlace compartido abre Excel en el navegador; el backend usa los IDs de Microsoft Graph.
3. Configura `SHAREPOINT_TENANT_ID`, `SHAREPOINT_CLIENT_ID` y `SHAREPOINT_CLIENT_SECRET` para el lector institucional. Para vincular un archivo, coloca su enlace exacto en `FERIA_ENLACE_CATALOGO` y sus identificadores en `SHAREPOINT_DRIVE_ID` y `SHAREPOINT_ITEM_ID`. Ejecuta `php artisan feria:fuentes --feria=ID` con `FERIA_FACULTAD` y los dos enlaces de esa edición. Así los identificadores quedan guardados por edición. Cambiar el enlace desde el panel guarda el cambio de inmediato. Si cambia el archivo, TI debe vincular su nueva referencia de lectura. Si Graph redirige a otro host de descarga autorizado por TI, agrega el hostname exacto a `SHAREPOINT_DOWNLOAD_HOSTS`.
4. En la edición pulsa **Actualizar desde las hojas**. El lector identifica por encabezados el proyecto, la clase y la categoría en `CATEGORIAS`. Las categorías de celdas combinadas se aplican a las filas siguientes. Completa **Nombre del proyecto**, **Clase** y **Categoría** en cada participación del catálogo. Si dos proyectos de una misma clase pertenecen a categorías diferentes, registra cada uno en su fila. Si Google Sheets trae una modalidad vacía, el sistema consulta `PROYECTOS` y `CLASES`, y la completa solo si título, clase y coordinador coinciden y existe una sola modalidad. «Teledocencia» se interpreta como virtual.

Cada edición guarda sus dos enlaces cifrados y su facultad en la tabla `ferias`. En **Fuentes de la feria** puedes actualizar uno o ambos sin volver a desplegar. Registra la siguiente feria en **Ver ediciones → Nueva edición** para conservar el historial. Los docentes y jueces siguen trabajando con sus asignaciones por proyecto. La clase de cada inscripción proviene de Google Sheets y se contrasta con la clase del catálogo. Si falta una coincidencia o hay una diferencia de modalidad, corrige la hoja correspondiente y vuelve a sincronizar. Mientras se resuelve la diferencia, el proyecto queda pendiente de asignación. La edición **Feria de demostración** usa dos proyectos ficticios para probar el flujo sin permisos de Google o Microsoft.

[Descarga de archivos con Microsoft Graph](https://learn.microsoft.com/en-us/graph/api/driveitem-get-content?view=graph-rest-1.0) · [Permisos seleccionados](https://learn.microsoft.com/en-us/graph/permissions-selected-overview)

## 5. Utilizar Turso Cloud

### Qué contiene cada archivo SQL

| Archivo | Uso |
|---|---|
| `database/feria.sql` | Define las tablas de la feria. La migración de Laravel lo lee al instalar el sistema. |
| `database/turso-inicial.sql` | Crea el esquema completo en una base Turso vacía. Incluye las tablas de Laravel, las de la feria y el registro de migraciones iniciales. |

| Tabla de la feria | Qué guarda |
|---|---|
| `ferias` | Edición, hoja de inscripciones y rúbrica. |
| `categorias` | Categorías disponibles en cada edición. |
| `reglas_catalogo` | Relaciones para sugerir la categoría según la clase, el título y la modalidad. |
| `proyectos` | Participaciones con clase, modalidad, datos de inscripción y nota publicada. |
| `asignaciones` | Proyecto asignado a cada juez, sus puntajes y la fecha de envío. |
| `avisos_resultados` | Canal, estado e intentos del correo o SMS de cada resultado. |
| `eventos_auditoria` | Registro de quién realizó una acción sobre un proyecto, una asignación u otro registro. |

Laravel utiliza `users` para cuentas, `password_reset_tokens` para recuperación, `sessions` para sesiones, `cache` y `cache_locks` para caché y bloqueos, `jobs`, `job_batches` y `failed_jobs` para sus colas y `migrations` para saber qué migraciones aplicó. Los campos estándar conservan sus nombres. Los dos campos añadidos por la feria a `users` se llaman `rol` y `habilitado`.

### Si ya aplicaste la versión anterior

Obtén un respaldo y ejecuta `php artisan migrate` con la conexión a esa base. La migración de traducción renombra tablas y campos existentes y conserva los datos. Si la base sigue vacía, utiliza el script inicial actualizado. En Turso, comprueba primero la migración sobre una base de ensayo con el mismo esquema que la base real.

### Instalación nueva

**Para desarrollar en tu PC, usa SQLite en el archivo local. Para producción puedes conectar Laravel directamente a Turso.** Las dos bases son independientes. La siguiente instalación crea un entorno vacío. Si luego quieres trasladar usuarios y evaluaciones, hazlo como una migración de datos con respaldo y conserva `APP_KEY` y `FERIA_FINGERPRINT_KEY`.

SQL Server es otra opción técnica. Laravel incluye el adaptador `sqlsrv`, pero este proyecto usa un DDL de SQLite/libSQL. Para usar SQL Server localmente tendrías que mantener migraciones portables o un segundo esquema, revisar las operaciones de inserción idempotente y probar ambas conexiones. Poner `DB_CONNECTION=sqlsrv` por sí solo no realiza esa adaptación.

1. Instala e inicia sesión en la [CLI de Turso](https://docs.turso.tech/cli/installation). En Windows puedes ejecutar la CLI desde WSL.
2. Crea una base nueva, instala el esquema inicial y comprueba que estén las tablas. Ejecuta estos comandos desde la raíz del proyecto en WSL o Bash:

```bash
turso db create feria-uth
turso db shell feria-uth < database/turso-inicial.sql
turso db shell feria-uth "SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name;"
turso db show feria-uth --url
turso db tokens create feria-uth
```

El SQL contiene las tablas de Laravel y de la feria y el historial inicial de migraciones. No incluye usuarios, credenciales ni notas. Aplícalo una sola vez en una base vacía. Para regenerar el archivo después de añadir migraciones, ejecuta `php scripts/export-schema.php` con SQLite habilitado.

3. En el entorno PHP que se conectará a Turso, habilita `sodium` e instala la extensión nativa con el instalador documentado del controlador:

```bash
php -m
php artisan turso-php:install
php --ri libsql_php
```

Si tu copia de Composer aún no contiene el controlador, instálalo con `composer require 'tursodatabase/turso-driver-laravel:~1.7'` después de habilitar Sodium. Si el instalador no ofrece un binario adecuado para Windows, deja SQLite para el desarrollo local y usa el controlador en Linux o WSL. Verifica la extensión en el PHP que ejecuta Artisan y también en el proceso web de producción.

4. En el entorno remoto configura `DB_CONNECTION=libsql`, `DB_SYNC_URL=libsql://...` y `DB_AUTH_TOKEN` con los valores de Turso. Elimina la variable `DB_DATABASE` del entorno remoto para habilitar el modo directo. Ejecuta:

```bash
php artisan config:clear
php artisan migrate:status
php artisan feria:admin admin@tu-dominio.edu
```

Prueba en una base de ensayo que distintos jueces puedan enviar evaluaciones simultáneamente, que las sesiones persistan y que publicar dos veces genere un solo aviso. [Controlador de Laravel para libSQL](https://tursodatabase.github.io/turso-driver-laravel/user-manual/configuration/) · [CLI de Turso para cargar un esquema](https://docs.turso.tech/cli/db/shell)

## 6. Correo real, SMS y despliegue

- **Correo.** Cambia `MAIL_MAILER=smtp` y configura `MAIL_HOST`, `MAIL_PORT`, `MAIL_SCHEME`, `MAIL_USERNAME`, `MAIL_PASSWORD` y `MAIL_FROM_ADDRESS` con los datos del proveedor institucional. Comprueba el mecanismo de autenticación que admita el proveedor. El correo incluye proyecto, clase, modalidad y nota sobre 100. El promedio se publica una vez que todos los jueces asignados hayan enviado su evaluación.
- **SMS opcional.** Configura `TWILIO_ACCOUNT_SID`, `TWILIO_AUTH_TOKEN` y `TWILIO_FROM` con un remitente habilitado. El panel exige confirmar la autorización del contacto registrado. El SMS incluye el nombre resumido del proyecto, la clase, la modalidad y la nota. Prueba con un número propio antes de habilitarlo.
- **Estados.** El panel distingue pendientes y aceptados por el proveedor. La aceptación no certifica lectura ni entrega final. Si el envío queda en conciliación, consulta al proveedor antes de reenviarlo, porque una falla de conexión puede ocurrir después de que el proveedor aceptó el mensaje.
- **Producción.** Sirve únicamente `public/`, usa HTTPS, establece `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://tu-dominio` y `SESSION_SECURE_COOKIE=true`. Si el proxy termina TLS, configura sus IP de confianza en Laravel. Usa `npm.cmd run build` en Windows o `npm run build` en Linux. Programa `php artisan schedule:run` cada minuto y configura el transporte SMTP antes de crear jurados reales.

## 7. Protección aplicada y verificación

- Contraseñas con Argon2id en la configuración entregada, límites de intentos, sesión regenerada al ingresar y restablecimiento por enlace temporal. Al restablecer una contraseña se invalidan las sesiones de esa cuenta.
- Verificación de roles y de la asignación en el servidor, protección CSRF de Laravel, consultas parametrizadas y registro de acciones de administración y evaluación.
- Correo del estudiante, teléfono, coordinador y enlace cifrados en la base con Laravel. Se genera una huella HMAC para detectar duplicados sin usar esos datos directamente como clave. El jurado recibe solo los datos necesarios para evaluar. El almacenamiento local y los respaldos también deben quedar protegidos por permisos del sistema y cifrado de disco.
- Cabeceras restrictivas en producción y compilación sin mapas de código fuente. La minificación del frontend reduce el tamaño del código publicado. Los secretos y las validaciones sensibles se mantienen en Laravel.
- Protege y respalda `APP_KEY` y `FERIA_FINGERPRINT_KEY`. Cambiar la primera sin un plan de rotación impide descifrar datos previos; cambiar la segunda altera las identidades de sincronización. El correo de prueba en logs contiene enlaces de recuperación y debe limitarse al entorno local con datos ficticios.

```powershell
php artisan test
npm.cmd run build
composer audit
npm.cmd audit
```

Las pruebas usan SQLite en memoria. Cubren deduplicación por clase y modalidad, cifrado de contactos, discrepancia de catálogo, acceso del juez, recuperación, rango de notas y publicación sin duplicar avisos.


## PWA y HTTPS

Compila con `npm.cmd run build`. En Chrome o Edge, abre la feria y elige **Instalar aplicación** desde el icono de la barra de direcciones o el menú del navegador. En iOS, usa **Compartir → Agregar a inicio**. La instalación funciona con HTTPS y, para desarrollo en el mismo equipo, también con `http://127.0.0.1`. Las evaluaciones requieren conexión. El service worker guarda únicamente la pantalla pública que avisa que se perdió la conexión.

### HTTPS local en Windows

Usa un certificado de desarrollo confiable para `127.0.0.1`, emitido por la autoridad de tu entorno local, por ejemplo mediante mkcert. Mantén la clave y el certificado en una carpeta fuera del repositorio. Con mkcert configurado, puedes generarlos así:

```powershell
mkcert -cert-file "$env:LOCALAPPDATA/feria-local.pem" -key-file "$env:LOCALAPPDATA/feria-local-key.pem" 127.0.0.1 localhost
```

En una terminal, desde la raíz del proyecto:

```powershell
$env:APP_URL = 'https://127.0.0.1:8443'
$env:FERIA_EXIGIR_HTTPS = 'true'
$env:FERIA_PROXIES_HTTPS = '127.0.0.1'
$env:SESSION_COOKIE = 'feria_uth_https_session'
php artisan config:clear
php -d extension=sodium artisan serve --host=127.0.0.1 --port=8010
```

En una segunda terminal, desde el mismo directorio:

```powershell
node scripts/https-local.mjs "$env:LOCALAPPDATA/feria-local.pem" "$env:LOCALAPPDATA/feria-local-key.pem"
```

Abre `https://127.0.0.1:8443` e inicia sesión. Esta configuración de Node es para desarrollo local.

### HTTPS en producción

Configura un certificado válido y la redirección HTTP → HTTPS en el servidor web o proxy público. Publica únicamente la carpeta `public`. Configura `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://tu-dominio` y `SESSION_SECURE_COOKIE=true`. Cuando TLS termina en un proxy, agrega exclusivamente sus IP o rangos en `FERIA_PROXIES_HTTPS`. El proxy debe sobrescribir `X-Forwarded-Proto` y la aplicación debe aceptar tráfico directo únicamente desde infraestructura autorizada. PHP rechaza las peticiones sin HTTPS en producción.

TLS cifra el tráfico en tránsito. El navegador descifra las respuestas para presentar la interfaz. Por eso Preview y Response pueden mostrar los datos autorizados que recibe el usuario. Los datos de contacto siguen cifrados en almacenamiento. La compilación ofusca los módulos de las pantallas Vue y deja desactivados los mapas de código fuente. La autorización y las validaciones se ejecutan en Laravel.

## Desplegar en Render con Turso

### 1. Preparar FeriaUTH en Turso

Comprueba si ya existe el esquema. Una base sin filas en `users` puede tener todas las tablas instaladas.

```bash
turso db shell <nombre-de-la-base> "SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name;"
```

Si la base no tiene tablas, importa una sola vez `database/turso-inicial.sql`. Si ya tiene tablas, verifica que `asignaciones` incluya `motivo_nota_baja`. Si falta esa columna, aplica la migración pendiente o el cambio SQL equivalente antes de desplegar. Conserva la URL `libsql://...` y genera un token con permiso de escritura para esta base.

### 2. Crear el servicio

Crea un **Web Service** en Render, selecciona el repositorio y elige **Docker**. Usa `./Dockerfile`, el contexto de la raíz del proyecto y el comando de inicio incluido en la imagen. La imagen escucha en `PORT` y publica únicamente `public/`. Puedes dejar la comprobación de salud TCP predeterminada. El arranque comprueba la conexión y el esquema de Turso antes de iniciar Apache.

Configura estas variables en **Environment** de Render:

| Variable | Valor |
| --- | --- |
| `DB_CONNECTION` | `libsql` |
| `DB_SYNC_URL` | URL `libsql://...` de FeriaUTH |
| `DB_AUTH_TOKEN` | Token de escritura de FeriaUTH |
| `APP_KEY` | Clave Laravel estable. Para una instalación nueva genera una con `php artisan key:generate --show`. |
| `FERIA_FINGERPRINT_KEY` | Clave estable. Para una instalación nueva genera una con `php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'`. |
| `APP_URL` | Si usas un dominio personalizado, configura su URL HTTPS. En otro caso se toma `RENDER_EXTERNAL_URL`. |

Deja `DB_DATABASE` sin definir en Render para conectar en modo remoto. La configuración local sigue usando su archivo SQLite. Render se encarga de TLS en el balanceador. El arranque de Render habilita el encabezado de esquema reenviado para el tráfico del balanceador. Si tienes IP o rangos definidos para tus proxies, configúralos en `FERIA_PROXIES_HTTPS`.

Mantén `.env`, las claves, el token y los archivos SQLite fuera de Git. El build usa los archivos de dependencias bloqueados y no necesita los secretos. Para una base nueva, guarda de forma segura las dos claves generadas. Si transfieres datos cifrados desde SQLite, conserva las claves con que se cifraron los datos y se calcularon las huellas.

### 3. Primer ingreso

Turso recién inicializado contiene tablas vacías. Desde la Shell de Render, si tu plan la incluye, crea el administrador con `php artisan feria:admin admin@tu-dominio.edu`. Si no dispones de Shell, puedes ejecutar el mismo comando desde otra instalación Linux del proyecto con la extensión de Turso y las variables de Render configuradas. Después crea la edición del evento y sus jurados desde la interfaz. Las cuentas y evaluaciones locales requieren una migración de datos aparte si deseas conservarlas en producción.

El servicio web recibe evaluaciones y guarda las notificaciones en Turso. Para el envío automático de resultados programa `php artisan feria:avisos` en un servicio separado con las mismas variables de conexión y los datos del proveedor de correo o SMS.
