# DATAella

DATAella es una aplicación web empresarial construida con Laravel, Vue e Inertia. Administra empresas, contratos y cobertura, usuarios y permisos; también incluye flujos de soporte y gestión de proyectos.

Esta guía cubre una instalación local desde cero. No uses credenciales ni datos de producción en desarrollo.

## Requisitos

- Git.
- PHP 8.4.1 o superior para las dependencias actualmente bloqueadas. Aunque `composer.json` declara `^8.3`, el conjunto instalado exige PHP `>=8.4.1`; `composer check-platform-reqs` permite comprobar el runtime efectivo.
- Composer.
- Node.js 20.19+ o 22.12+, con npm.
- `pdo_sqlite` para la base local predeterminada. Si eliges MySQL/MariaDB, habilita también `pdo_mysql`.

## Inicio rápido local

Desde PowerShell, en la raíz del repositorio:

```powershell
composer install
npm ci

if (-not (Test-Path '.env')) {
    Copy-Item '.env.example' '.env'
}
if (-not (Test-Path 'database\database.sqlite')) {
    New-Item -ItemType File -Path 'database\database.sqlite' | Out-Null
}

php artisan key:generate
php artisan migrate
php artisan db:seed --class="Database\Seeders\RbacSeeder"
php artisan db:seed --class="Database\Seeders\ProjectModuleSeeder"
```

En macOS/Linux, los pasos equivalentes para preparar la configuración y SQLite son:

```bash
composer install
npm ci

[ -f .env ] || cp .env.example .env
[ -f database/database.sqlite ] || touch database/database.sqlite

php artisan key:generate
php artisan migrate
php artisan db:seed --class="Database\Seeders\RbacSeeder"
php artisan db:seed --class="Database\Seeders\ProjectModuleSeeder"
```

El ejemplo de entorno usa SQLite, sesiones, cola y caché en la base de datos. Las migraciones crean esas tablas. Si vas a usar MySQL/MariaDB, configura primero la conexión en `.env` y apunta solo a una base local desechable.

Inicia Laravel y Vite en terminales separadas:

```bash
php artisan serve
```

```bash
npm run dev
```

Abre `http://127.0.0.1:8000`. Para compilar los recursos de frontend:

```bash
npm run build
```

### Acceso local y correo OTP

No hay registro público ni credenciales predeterminadas. `DatabaseSeeder` crea una cuenta de muestra inactiva; por eso el arranque rápido carga los seeders de RBAC y proyectos por separado, no el seeder general. Para iniciar sesión, un administrador debe provisionar una cuenta activa mediante el procedimiento autorizado por el equipo. El comando `rbac:bootstrap-root` asigna el primer rol Root a una cuenta activa existente que cumpla sus requisitos; no crea usuarios. Consulta [RBAC-ROLES-Y-ACCESOS.md](./RBAC-ROLES-Y-ACCESOS.md).

El login requiere OTP por correo y, si la cuenta tiene un teléfono activo y verificado con consentimiento SMS vigente, también exige el desafío SMS aplicable. En local, `.env.example` apunta a SMTP en `127.0.0.1:1025`, pero este repositorio no incluye un servidor SMTP. Configura un servidor SMTP local antes de probar el inicio de sesión. No uses credenciales de producción en desarrollo.

## Base de datos y datos heredados

- Las migraciones versionadas crean el esquema actual de usuarios, empresas, RBAC, contratos/cobertura, asignaciones, soporte, catálogo administrativo, órdenes de compra y proyectos.
- Ejecutar `php artisan migrate` no importa datos legacy ni crea automáticamente una relación entre `companies` y el campo histórico `users.idEmpresa`.
- Las páginas heredadas `/catalogo` y `/presupuestos` dependen de tablas de negocio legacy que no crea el conjunto actual de migraciones. Necesitan una base con el esquema y datos correspondientes; no se consideran listas en una base SQLite recién creada.
- Los informes de proyectos consultan datos legacy de presupuestos solo cuando las tablas están disponibles; esa integración es opcional.
- No asocies empresas, usuarios, roles o permisos por coincidencia de IDs, nombres o emails, y no ejecutes migraciones o seeders contra una base con datos que deban conservarse.

`composer setup` ejecuta `php artisan migrate --force`. No lo uses sin revisar cuidadosamente `.env` y confirmar que el destino es una base local desechable.

## Funcionalidades y estado

Hay rutas, controladores y persistencia actuales para:

- Autenticación con OTP, administración de contactos telefónicos y controles RBAC.
- Empresas, usuarios y roles de empresa, contactos, productos personalizados, contratos, cobertura y asignaciones individuales de módulos y acciones.
- Acceso de soporte temporal con alcance y vigencia.
- Administración de acciones, categorías y productos.
- Órdenes de compra y sus líneas de detalle.
- Proyectos con configuración por empresa, tablero Kanban persistido, requerimientos, comentarios, archivos privados e informes.

La página de inicio funciona como portal de módulos; no implica que cada tarjeta visual sea una función de negocio integrada. Algunas pantallas/componentes heredados, como `ModuleCard.vue` y el acortador de URL de demostración, simulan operaciones y no guardan datos reales. El portal muestra un aviso para módulos autorizados que todavía no están integrados. Los flujos `/catalogo` y `/presupuestos` están conectados a datos legacy y requieren su esquema externo, según la sección anterior.

El acceso a proyectos para usuarios de empresa exige cobertura contractual y asignaciones explícitas. Las acciones de crear requerimientos, comentar y cargar archivos tienen permisos adicionales. La autorización se comprueba en el backend; ocultar una opción en la interfaz no concede ni revoca permisos.

## Arquitectura

La aplicación es un monolito Laravel. Las rutas web llaman controladores y servicios; Eloquent gestiona los modelos persistidos; Inertia entrega páginas Vue. La autorización y validación deben permanecer en el servidor.

| Ruta | Contenido |
|---|---|
| `app/Console/` | Comandos Artisan |
| `app/Enums/` | Roles, permisos, identidades y estados tipados |
| `app/Http/` | Controladores, middleware y validación |
| `app/Models/` | Modelos y relaciones Eloquent |
| `app/Services/` | Reglas de negocio, RBAC e integraciones |
| `database/migrations/` | Esquema versionado |
| `database/factories/`, `database/seeders/` | Datos de prueba y catálogos |
| `resources/js/Pages/` | Páginas Vue con Inertia |
| `resources/js/Components/` | Componentes Vue compartidos |
| `resources/views/` | Plantillas Blade, incluidos correos |
| `routes/web.php`, `routes/console.php` | Rutas HTTP y tareas programadas |
| `tests/Feature/`, `tests/Unit/` | Pruebas de integración y unitarias |

Para entender roles, permisos, cobertura y el bootstrap de Root, consulta la [guía RBAC](./RBAC-ROLES-Y-ACCESOS.md).

## Configuración e integraciones

`.env.example` es una plantilla, no contiene credenciales utilizables. Mantén `.env` local y fuera de Git.

| Área | Variables principales | Consideraciones |
|---|---|---|
| Aplicación | `APP_ENV`, `APP_KEY`, `APP_DEBUG`, `APP_URL` | `APP_DEBUG` solo debe estar activo en local |
| Base de datos | `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | SQLite es el valor de desarrollo del ejemplo |
| Email/OTP | `MAIL_*`, `OTP_EMAIL_DRIVER`, `MASTERBASE_*` | Usa SMTP local en desarrollo; Masterbase requiere configuración autorizada |
| SMS | `PHONE_VERIFICATION_DRIVER`, `INALAMBRIA_*`, `INALAMBRIA_SMS_ENABLED` | En local/testing el proveedor telefónico predeterminado es simulado; habilitar el proveedor real puede enviar SMS |
| Runtime | `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION`, `FILESYSTEM_DISK` | El ejemplo usa almacenamiento y servicios locales |

La verificación del teléfono tiene despachos que procesa una tarea programada. Consulta la agenda con:

```bash
php artisan schedule:list
```

El comando `phone-verification:process-dispatches` puede enviar SMS si hay despachos elegibles y el proveedor real está habilitado. Inicia `php artisan schedule:work` solo cuando lo necesites y después de confirmar el entorno y la configuración del proveedor. No ejecutes simultáneamente más de un scheduler para el mismo entorno.

Para preparar la aplicación en hosting compartido, consulta la [guía de despliegue para cPanel](./DEPLOYMENT-CPANEL.md) y la plantilla [.env.production.example](./.env.production.example).

## Pruebas

PHPUnit está configurado para usar MySQL/MariaDB en `127.0.0.1:3306`, base `dataella_test`. Crea una base **local, vacía y desechable** antes de ejecutar la suite; `RefreshDatabase` modifica su esquema y datos.

En PowerShell, establece las credenciales locales y ejecuta:

```powershell
$env:DB_CONNECTION = 'mysql'
$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = '3306'
$env:DB_DATABASE = 'dataella_test'
$env:DB_USERNAME = '<usuario-local>'
$env:DB_PASSWORD = '<contraseña-local>'
composer test
```

En macOS/Linux:

```bash
DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=dataella_test DB_USERNAME='<usuario-local>' DB_PASSWORD='<contraseña-local>' composer test
```

`composer test` ejecuta PHPUnit (`vendor/bin/phpunit`); no uses `php artisan test`, porque ese comando no está registrado en este proyecto. Para ejecutar una prueba específica, llama directamente a PHPUnit con la ruta o filtro, por ejemplo `php vendor/bin/phpunit tests/Feature`.

Nunca configures PHPUnit para apuntar a producción ni a una base local que quieras conservar.

## Contribuir

- Crea una rama por cambio y mantén el diff acotado.
- Sigue las convenciones del repositorio y los patrones de los archivos cercanos.
- Añade o actualiza pruebas para cambios de comportamiento y ejecuta las comprobaciones pertinentes.
- No infieras identidades, empresas o permisos desde datos legacy.
- No subas `.env`, credenciales, bases de datos, dumps, `vendor/`, `node_modules/` ni builds.
- Revisa los archivos modificados y abre un pull request para revisión; no integres directamente a `main` sin el acuerdo del equipo.
