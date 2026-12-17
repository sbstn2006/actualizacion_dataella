# Despliegue de DATAella en cPanel

Esta guía corresponde al paquete `DATAella-cPanel-<version>.zip`. La aplicación debe ejecutarse con PHP **8.4.1 o superior** y MariaDB/MySQL. No requiere Composer ni Node.js en el servidor: el ZIP incluye las dependencias de producción (`vendor/`) y los recursos de frontend ya compilados (`public/build/`).

## Antes de contratar o desplegar

Confirma con el proveedor de hosting:

- PHP 8.4.1 o superior disponible tanto para el dominio como para la terminal CLI.
- Extensión PDO MySQL (`pdo_mysql`) y extensiones PHP habituales requeridas por Composer/Laravel: ctype, DOM, fileinfo, filter, hash, mbstring, OpenSSL, session, tokenizer y XML. `curl` es necesario para las integraciones HTTP de email/SMS.
- Acceso a cPanel Terminal o SSH para ejecutar migraciones, seeders y el aprovisionamiento inicial de Root. El administrador de archivos por sí solo no basta para completar el primer despliegue.
- Posibilidad de configurar el document root del dominio a la carpeta `public/` de la aplicación.
- Cron Jobs para el scheduler de Laravel.
- MariaDB/MySQL compatible con las migraciones InnoDB del proyecto.
- Salida HTTPS a la API de Masterbase. Si se utilizarán verificaciones telefónicas reales, salida HTTPS a Inalambria.
- Disco y cuota suficientes para el ZIP, `vendor/`, logs y archivos privados de proyectos.

El paquete no contiene datos de clientes ni tablas históricas. Un esquema nuevo no incluye las tablas legacy `grupo`, `categoria`, `clasificaion_list`, `tipoproceso`, `presupuestos` ni `presupuesto_grupos`; las páginas que dependen de ellas no quedan operativas hasta que se planifique y ejecute una migración de datos/esquema aprobada.

## 1. Crear la base de datos en cPanel

En **MySQL Databases**:

1. Crea una base de datos exclusiva para DATAella.
2. Crea un usuario de base de datos exclusivo con contraseña larga, única y aleatoria.
3. Asígnalo a esa base con los privilegios requeridos para crear tablas e índices durante las migraciones.
4. Anota el nombre completo con prefijo de cPanel, el usuario completo, la contraseña y el host de base de datos que muestra el proveedor. En muchos planes el host es `localhost`, pero no lo supongas.
5. No uses el usuario `root` de MySQL ni compartas esta base con otros sistemas.

## 2. Cargar el ZIP de forma segura

1. Sube el archivo ZIP mediante **File Manager** o SFTP al directorio privado de la cuenta, por ejemplo `~/apps/`; no lo extraigas dentro de `public_html`.
2. Extrae el ZIP. La carpeta resultante debe contener `artisan`, `app/`, `bootstrap/`, `config/`, `database/`, `public/`, `resources/`, `routes/`, `storage/` y `vendor/`.
3. En **Domains**, configura el document root del dominio para que apunte exactamente a `~/apps/DATAella-cPanel/public`.
4. Comprueba desde el navegador que el dominio usa HTTPS antes de habilitar el login.

**Nunca configures el document root a la carpeta raíz del paquete.** Solo `public/` puede ser visible por HTTP. Si el proveedor obliga a usar `public_html` y no permite cambiar el document root ni apuntar a la carpeta `public/`, no publiques la aplicación copiando todo el proyecto dentro de `public_html`; solicita al proveedor una configuración segura o cambia de plan.

## 3. Preparar `.env` y permisos

Abre Terminal/SSH y cambia a la raíz del paquete (ajusta la ruta de ejemplo):

```bash
cd ~/apps/DATAella-cPanel
cp .env.production.example .env
chmod 600 .env
```

Edita `.env` con valores reales del servidor:

- `APP_URL`: URL HTTPS canónica del sitio, sin barra final.
- `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`: valores exactos de MySQL Databases en cPanel.
- `MASTERBASE_CLIENT`, `MASTERBASE_USERNAME`, `MASTERBASE_PASSWORD`, `MASTERBASE_FROM_EMAIL`: credenciales de producción autorizadas y remitente validado con el proveedor. El login requiere el envío de OTP por correo; sin estas credenciales no se puede considerar listo el inicio de sesión.
- `PHONE_VERIFICATION_DRIVER` y `INALAMBRIA_SMS_ENABLED`: déjalos en `disabled` y `false` hasta contar con credenciales, aprobación y pruebas de SMS real. Si la organización exige segundo factor SMS para cuentas con teléfono activo, verificado y con consentimiento, habilita Inalambria antes de activar esas cuentas.

No pegues valores secretos en tickets, chats ni comandos de terminal. El comando de generación de clave la escribirá en `.env`; genera una sola vez por entorno y conserva la misma clave en futuras publicaciones:

```bash
php -v
php artisan key:generate --force
```

`php -v` debe mostrar PHP 8.4.1 o superior. Si el PHP de CLI no coincide con la versión del dominio, usa la ruta de PHP 8.4 que indique el proveedor (en algunos servidores cPanel puede llamarse `/usr/local/bin/ea-php84`) para **todos** los comandos Artisan. Confirma la ruta con el hosting; no copies literalmente una ruta que no exista.

Prepara las carpetas escribibles por el usuario PHP/Apache. El propietario/grupo depende del proveedor:

```bash
mkdir -p storage/app/private storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chmod -R 775 storage bootstrap/cache
```

No uses permisos `777`. Si PHP no puede escribir, pide al proveedor que ajuste propietario/grupo o ACL de esas dos carpetas. Protege `.env` con permisos restrictivos y no la descargues ni la publiques.

## 4. Crear tablas y catálogos base

Desde la raíz del paquete y con `.env` revisado:

```bash
php artisan config:clear
php artisan migrate --force
php artisan db:seed --class="Database\Seeders\RbacSeeder" --force
php artisan db:seed --class="Database\Seeders\ProjectModuleSeeder" --force
php artisan migrate:status
```

Revisa el resultado y confirma que todas las migraciones aparecen ejecutadas. No uses `migrate:fresh`, `migrate:refresh`, `migrate:reset` ni `DatabaseSeeder` en producción. `DatabaseSeeder` crea un usuario de muestra inactivo y no es una cuenta administradora.

Las migraciones del repositorio crean el esquema moderno de usuarios, empresas, roles/permisos, contratos, asignaciones, soporte, productos/categorías administrativas, órdenes de compra y proyectos. No cargan datos de negocio ni realizan backfill de registros legacy.

## 5. Crear la primera cuenta Root

Una base nueva no tiene usuarios. El comando `rbac:bootstrap-root` existente solo asigna Root a una cuenta activa preexistente, por lo que para una instalación vacía se usa este comando de un solo uso:

```bash
php artisan rbac:provision-root --confirm
```

En la terminal interactiva introduce el nombre, correo e identificador de operador cuando se soliciten. La contraseña y su confirmación se escriben ocultas; usa una contraseña única de al menos 12 caracteres. No pases la contraseña como argumento, no la guardes en un script y no uses una terminal que registre la entrada.

Este comando solo crea la primera cuenta Root, exige `--confirm`, requiere que el rol Root ya esté sembrado, rechaza una segunda inicialización y registra el evento de auditoría. Si falla durante la auditoría, la transacción revierte también la creación del usuario. Guarda la contraseña en el gestor de contraseñas corporativo.

## 6. Cachés y comprobación inicial

Con `.env`, base de datos y Root listos:

```bash
php artisan optimize:clear
php artisan optimize
php artisan route:list --except-vendor
```

Comprueba también en el navegador:

- `https://<dominio>/up` responde correctamente.
- `/login` carga sin error de assets.
- Un inicio de sesión controlado entrega OTP al buzón autorizado y el código permite completar el acceso.
- La cuenta inicial tiene el rol Root y puede abrir el panel administrativo.

No habilites usuarios finales hasta comprobar correo, HTTPS, base, permisos de almacenamiento y registros de errores. Si hay un error, revisa `storage/logs/laravel.log` y los logs de PHP del hosting; no habilites `APP_DEBUG=true` en Internet.

## 7. Programar tareas periódicas

En **Cron Jobs** de cPanel crea un trabajo **Once Per Minute**. En el formulario de cPanel selecciona el intervalo y pega en el campo de comando la instrucción siguiente (sin los cinco campos de horario al inicio). Sustituye la ruta de PHP y la ruta completa de la aplicación por las indicadas por el proveedor. En un crontab tradicional, la línea completa queda así:

```cron
* * * * * /usr/local/bin/ea-php84 /home/CPANEL_USER/apps/DATAella-cPanel/artisan schedule:run >> /dev/null 2>&1
```

El scheduler actual procesa despachos de verificación telefónica y login. Con el proveedor SMS deshabilitado, no envía mensajes reales; al habilitar Inalambria, el comando puede enviar SMS. Asegúrate de que la política de consentimiento y la configuración del proveedor están validadas antes de habilitarlo. No configures un segundo scheduler para la misma instancia.

La cola está configurada como `sync` en `.env.production.example`; el código actual no requiere un worker residente para operaciones en cola.

## 8. Archivos privados y copias de seguridad

- Los adjuntos de proyectos se almacenan en `storage/app/private`, fuera del document root, y se sirven mediante una ruta autorizada.
- No crees un enlace público a `storage/app/private`, no copies adjuntos a `public/` y no compartas permisos de carpetas entre sitios.
- Configura copias de seguridad cifradas y periódicas de MariaDB y `storage/app/private`. Verifica periódicamente la restauración en un entorno separado.
- Conserva `.env` y la clave de aplicación en un gestor de secretos/backup restringido, separado del ZIP. No envíes credenciales ni dumps junto con el paquete.

## 9. Actualizaciones posteriores

1. Descarga y verifica el nuevo ZIP; respalda la base, `.env` y `storage/app/private`.
2. Descomprime la nueva versión en una carpeta de release nueva fuera de `public_html`.
3. Conserva el `.env`, la clave de aplicación y los archivos privados existentes; no sobrescribas datos de usuarios.
4. Apunta temporalmente el document root a la carpeta `public/` del release preparado.
5. Ejecuta primero `php artisan down`, después `php artisan migrate --force`, seeders requeridos solo si la entrega los indica, `php artisan optimize:clear` y `php artisan optimize`.
6. Verifica salud, login y logs; cambia el document root al nuevo release y ejecuta `php artisan up`.
7. Conserva el release anterior y el backup hasta terminar la verificación. No reviertas migraciones automáticamente: algunas son deliberadamente irreversibles o protegen datos.

Coordina el orden de mantenimiento con el proveedor si el plan no permite cambiar el document root o administrar symlinks.

## Límites importantes para una base vacía

- `/catalogo` utiliza tablas legacy como `grupo`, `categoria`, `clasificaion_list` y `tipoproceso`, que no se crean en las migraciones del paquete.
- `/presupuestos` utiliza las tablas legacy `presupuestos` y `presupuesto_grupos`, tampoco creadas por las migraciones actuales.
- Los informes de proyectos consultan presupuestos legacy solo si sus tablas existen; esta parte es opcional.
- Se necesita un proyecto independiente y aprobado para inventariar, mapear y migrar datos legacy. No restaures un dump de producción directamente sobre la nueva base ni relaciones usuarios/empresas por coincidencia de IDs.
- Un hosting compartido puede limitar procesos, memoria, cron, extensiones o salida HTTP. El paquete no elimina esas limitaciones; si el proveedor no cumple los requisitos, despliega en una plataforma compatible.
