# DATAella

## Primer arranque después de clonar

Estos pasos son para una copia local de desarrollo. No conectes el proyecto ni sus pruebas a producción. Requisitos: Git, PHP 8.4.1 o superior con las extensiones de Laravel y `pdo_sqlite` (o el driver de la base elegida), Composer, Node.js 20.19+ o 22.12+ y npm.

1. Clona el repositorio y entra a su carpeta:

   ```bash
   git clone <url-del-repositorio>
   cd actualizacion_dataella
   ```

2. Instala las dependencias bloqueadas:

   ```bash
   composer install
   npm ci
   ```

3. Crea tu configuración local y genera una clave:

   ```powershell
   Copy-Item .env.example .env
   php artisan key:generate
   ```
   Configurar .env
   
   En macOS/Linux, usa `cp .env.example .env`. El ejemplo configura SQLite; si eliges MySQL/MariaDB, crea una base local desechable y configura sus valores en `.env` antes de migrar. Nunca copies credenciales compartidas ni uses una base con datos que deban conservarse.

4. Crea el esquema local y carga los roles/permisos:

   ```bash
   php artisan migrate
   php artisan db:seed --class="Database\Seeders\RbacSeeder"
   ```

5. Inicia Laravel y Vite en terminales separadas:

   ```bash
   php artisan serve
   ```

   ```bash
   npm run dev
   ```

   Abre `http://127.0.0.1:8000`.

**Inicio de sesión local:** no hay registro público ni se crea automáticamente una cuenta activa. `DatabaseSeeder` crea una cuenta de muestra inactiva por el estado predeterminado de `UserFactory`; no la uses como cuenta de acceso. Para probar autenticación, provisiona una cuenta activa mediante el procedimiento local autorizado por el equipo. El login requiere OTP por correo: el proveedor local exige un servidor SMTP local (por defecto `127.0.0.1:1025`), que no viene incluido en este repositorio. Configura uno antes de probar el login.

Para desarrollar flujos de verificación telefónica, puedes iniciar `php artisan schedule:work` en otra terminal después de confirmar que el entorno es local y que no hay despachos reales pendientes. No habilites Inalambria ni uses credenciales reales en una copia de desarrollo.

Las pruebas usan una base desechable separada; la configuración PHPUnit apunta a MariaDB/MySQL `dataella_test`. Consulta la sección de pruebas antes de ejecutarlas. No ejecutes migraciones o seeders contra una base persistente o de producción.

## 1. Descripción y propósito

DATAella es una aplicación web empresarial para administrar empresas, contratos, cobertura de productos y módulos, permisos de usuarios y acceso temporal de soporte. La aplicación combina un backend Laravel con una interfaz Vue basada en Inertia.

El sistema RBAC y las áreas administrativas están implementados. Varias pantallas heredadas de negocio todavía son prototipos y no deben considerarse conectadas a datos reales; se detallan en la sección 15.

## 2. Arquitectura y tecnologías

- PHP 8.4.1 o superior recomendado por las dependencias bloqueadas.
- Laravel 13 y Eloquent.
- Vue 3, Inertia.js 3 y Vite 8.
- Tailwind CSS 4.
- MySQL/MariaDB para pruebas y entornos que requieran compatibilidad con el esquema actual. Laravel también configura SQLite.
- PHPUnit para pruebas.

La aplicación es un monolito Laravel. Las rutas web invocan controladores y servicios de dominio; Inertia entrega páginas Vue. La autorización se aplica en el backend, no depende de ocultar enlaces.

## 3. Estructura del proyecto

| Ruta | Responsabilidad |
|---|---|
| `app/Console/` | Comandos Artisan, incluido el bootstrap explícito del primer Root |
| `app/Enums/` | Roles, identidades, estados y acciones tipadas |
| `app/Http/` | Controladores, middleware y validación de solicitudes |
| `app/Models/` | Modelos Eloquent y relaciones |
| `app/Services/` | Reglas de autenticación, verificación telefónica, RBAC, contratos y soporte |
| `bootstrap/`, `config/` | Arranque y configuración de Laravel |
| `database/migrations/` | Esquema versionado; no contiene un backfill de datos legacy |
| `database/factories/`, `database/seeders/` | Datos para pruebas y catálogo RBAC |
| `resources/js/Components/` | Componentes Vue compartidos |
| `resources/js/Pages/` | Páginas Vue renderizadas con Inertia |
| `resources/views/` | Plantillas Blade, incluidos correos |
| `routes/web.php`, `routes/console.php` | Rutas HTTP y tareas programadas |
| `scripts/windows/` | Ayudantes locales de Windows |
| `tests/Feature/`, `tests/Unit/` | Pruebas de integración y unitarias |
| `public/` | Front controller y recursos públicos |
| `storage/` | Logs y archivos de runtime; no se deben versionar datos locales |

`composer.lock` y `package-lock.json` fijan las dependencias. Se deben conservar al trabajar en equipo.

## 4. Funcionamiento general

Laravel atiende las rutas, valida solicitudes, consulta los modelos y delega las reglas de negocio a servicios. Inertia entrega las páginas Vue y comparte información mínima de la sesión. Vite compila el frontend.

Las áreas actuales de administración incluyen empresas, contratos y cobertura, asignaciones individuales, usuarios internos y sesiones temporales de soporte. Las pantallas prototipo no deben usarse como sustituto de controladores o consultas reales.

## 5. Autenticación, login, OTP y teléfono

El login usa email y contraseña. Una autenticación completa requiere un OTP enviado por correo; si la cuenta tiene un teléfono activo, verificado y con consentimiento SMS vigente, se requiere además el desafío SMS. La sesión autenticada se crea después de completar los factores aplicables.

La verificación del teléfono desde el perfil es un flujo independiente. Los códigos tienen vigencia y límites de intentos; los despachos SMS se guardan en un Outbox y el scheduler procesa la cola. En local/testing el proveedor telefónico predeterminado es simulado; fuera de esos entornos está deshabilitado salvo configuración explícita.

No ejecutar tareas del scheduler con credenciales reales en un entorno local. Si se habilita Inalambria y existen despachos elegibles, el procesamiento puede enviar SMS reales.

## 6. Arquitectura RBAC: identidades, roles y alcances

Las identidades del sistema son `dataella_employee`, `company_employee` y `white_label_end_user`. Los roles sembrados por `RbacSeeder` son:

- Root
- Administrador DATAella
- Comercial DATAella
- Soporte DATAella
- Administrador de empresa
- Usuario operativo

Los permisos se definen en `SystemPermissionCode` y se asignan a esos roles. Los roles no forman una jerarquía: Administrador DATAella no hereda los permisos exclusivos de Root. Las verificaciones de capacidades y alcances ocurren en backend. La cartera comercial y el alcance administrativo limitan las empresas que cada identidad puede gestionar.

La guía paso a paso de roles, alcance empresarial y bootstrap del primer Root está en [RBAC-ROLES-Y-ACCESOS.md](./RBAC-ROLES-Y-ACCESOS.md).

La tabla de empresas actual (`companies`) no se relaciona automáticamente con el campo legacy `users.idEmpresa`. No asignar `company_id`, roles o permisos por coincidencia de IDs, nombres o emails.

## 7. Contratos, productos, módulos y cobertura

Los contratos conservan sus períodos e historial. Un período se considera vigente dentro del intervalo semiabierto `[starts_at, ends_at)`. Las fuentes de cobertura pueden ser productos contratados que incluyen módulos o módulos contratados directamente.

La cobertura efectiva considera fuentes válidas y vigentes, deduplica módulos y conserva el origen. Cancelar o vencer una fuente no retira cobertura si otra fuente vigente sigue cubriendo el módulo. La cobertura empresarial por sí sola no concede acceso a usuarios.

## 8. Asignaciones individuales de módulos y acciones

Un administrador autorizado debe asignar explícitamente un módulo a cada usuario y, cuando corresponda, sus acciones. El módulo debe tener cobertura contractual; cada acción debe pertenecer al módulo y respetar la vigencia de la asignación del módulo.

Las concesiones, cambios y revocaciones conservan historial. Si se pierde la cobertura, la asignación deja de ser efectiva. Una renovación no la reactiva: se requiere una confirmación explícita. No se heredan permisos por pertenecer a un grupo empresarial.

## 9. Soporte temporal y restricciones

El soporte accede mediante una autorización temporal con empresa objetivo, motivo, alcance y vencimiento; la sesión puede revocarse y queda auditada. No modifica roles ni asignaciones permanentes, no permite autoasignarse privilegios y conserva la identidad del agente.

El alcance temporal no omite cobertura contractual ni asignaciones individuales. La interfaz actual muestra el alcance autorizado, pero todavía no consulta registros reales de negocio.

## 10. Flujo de autorización de módulos

El dashboard conserva las tarjetas visuales de los módulos legacy y también muestra las entradas existentes del catálogo RBAC. Los no autorizados aparecen bloqueados; los que no tengan una entrada de catálogo se identifican como pendientes de configuración. Actualmente no hay una pantalla para crear módulos: `/admin/rbac/catalog` es de solo lectura y gestiona roles y permisos. Esto no concede acceso. Al abrir `/modulo/{code}`, Laravel valida que:

1. La identidad sea un usuario de empresa.
2. El módulo exista y esté activo.
3. La empresa tenga cobertura actual.
4. El usuario tenga una asignación individual vigente.

Las acciones de backend también deben comprobar las acciones asignadas. Las rutas y controladores nuevos deben aplicar estas reglas en servidor; no basta con ocultar opciones en Vue. Los módulos desconocidos se rechazan.

## 11. Requisitos e instalación local

Instala Git, PHP 8.4.1+, Composer, Node.js 20.19+ (o 22.12+) y npm. Habilita las extensiones PHP requeridas por Laravel y el driver de base elegido, por ejemplo `pdo_mysql` para MariaDB.

```bash
git clone <url-del-repositorio>
cd actualizacion_dataella
composer install
npm ci
```

Crea tu configuración local sin compartirla:

```powershell
Copy-Item .env.example .env
```

Genera una clave local y configura una base de datos local desechable o autorizada:

```bash
php artisan key:generate
php artisan migrate
```

El `.env.example` usa SQLite por defecto; se necesita `pdo_sqlite` para ese driver. También puedes configurar MySQL/MariaDB localmente. Ejecuta las migraciones únicamente contra tu base local aprobada. No conectes el entorno de desarrollo a producción ni importes datos legacy automáticamente.

Para MySQL/MariaDB local, crea una base de desarrollo propia y configura sus datos en `.env`. PHPUnit usa por defecto una base separada llamada `dataella_test`; créala como base local desechable:

```sql
CREATE DATABASE dataella_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

En local, el catálogo inicial de roles y permisos se puede cargar con `php artisan db:seed --class="Database\Seeders\RbacSeeder"`. Este seeder no crea un usuario Root. Para inicializar uno en una base local desechable se requiere una cuenta activa existente, sin rol ni `company_id`:

```bash
php artisan rbac:bootstrap-root '<email-interno-local>' '<identificador-operador>' --confirm
```

## 12. Configuración de entorno y variables

`.env.example` es una plantilla con credenciales vacías. Copia el archivo a `.env` y proporciona valores propios/locales. No compartas `.env`, claves ni credenciales.

Las variables principales están organizadas en:

- Aplicación: `APP_ENV`, `APP_KEY`, `APP_DEBUG`, `APP_URL`.
- Base de datos: `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`.
- Email: `MAIL_*` y, para Masterbase, `MASTERBASE_CLIENT`, `MASTERBASE_USERNAME`, `MASTERBASE_PASSWORD`, `MASTERBASE_FROM_EMAIL`, `MASTERBASE_FROM_NAME`, `MASTERBASE_TIMEOUT_SECONDS`.
- OTP por correo: `OTP_EMAIL_DRIVER`; `local` se permite en local y los entornos no locales requieren Masterbase.
- Verificación telefónica: `PHONE_VERIFICATION_DRIVER`, `INALAMBRIA_SMS_ENABLED`, `INALAMBRIA_BASE_URL`, `INALAMBRIA_USERNAME`, `INALAMBRIA_PASSWORD`.

No hay variables de entorno exclusivas de RBAC. No copies credenciales entre entornos.

## 13. Iniciar la aplicación y ejecutar pruebas

En terminales separadas, desde la raíz:

```bash
php artisan serve
npm run dev
```

Para compilar assets de producción localmente: `npm run build`.

Las pruebas usan PHPUnit y `RefreshDatabase`. `phpunit.xml` apunta por defecto a MySQL en `127.0.0.1:3306`, base `dataella_test`. Antes de probar, crea una base **desechable** y configura las credenciales de tu MariaDB local en la sesión; nunca apuntes PHPUnit a una base con datos que deban conservarse.

```powershell
$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = '3306'
$env:DB_DATABASE = 'dataella_test'
$env:DB_USERNAME = '<usuario-local>'
$env:DB_PASSWORD = '<contraseña-local>'
& 'C:\php84\php.exe' 'vendor\bin\phpunit'
```

Para ejecutar un archivo puntual, añade su ruta al comando PHPUnit. En Windows, usa el ejecutable PHP 8.4 compatible con las dependencias.

El scheduler registra `phone-verification:process-dispatches --batch=20` cada minuto y procesa despachos de verificación telefónica y login. No crea solicitudes; puede enviar SMS si hay despachos en cola y el proveedor real está habilitado. Para consultar la agenda: `php artisan schedule:list`.

En Windows existe `scripts/windows/run-laravel-scheduler.vbs` para una tarea programada cada minuto con opción `IgnoreNew`; el script asume `C:\php84\php.exe` y escribe en `storage/logs/scheduler.log`. Ajusta localmente la ruta si es necesario. No ejecutes simultáneamente este programador y `schedule:work`; `start-dev.bat` ya inicia `schedule:work`. Antes de procesar colas, verifica que el entorno es local y no tiene despachos reales pendientes.

`DatabaseSeeder` incluye una cuenta de prueba. En producción no ejecutar ese seeder; para inicializar roles/permisos se usa solo `Database\Seeders\RbacSeeder`. El comando `rbac:bootstrap-root` requiere una cuenta existente activa, identificador de operador y confirmación explícita.

## 14. Convenciones para trabajar en equipo

- Crear una rama por cambio, por ejemplo `feature/contratos` o `fix/validacion-acceso`.
- Mantener cambios acotados, seguir los patrones cercanos y validar autorización en backend.
- Añadir o actualizar pruebas cuando cambie el comportamiento.
- Ejecutar la prueba más específica primero; ejecutar formato/lint cuando se modifique código.
- No modificar ni importar datos legacy para inferir identidades, empresas o permisos.
- No versionar `.env`, credenciales, dumps, bases locales, `vendor/`, `node_modules/` ni builds.
- Si se cambian dependencias, actualizar y entregar el lockfile correspondiente.
- Abrir un pull request con objetivo, cambios, riesgos y pruebas; solicitar revisión antes de integrar.

## 15. Estado actual y funciones pendientes

Implementados con backend: autenticación OTP, gestión de contactos telefónicos, administración RBAC, empresas, contratos/cobertura, asignaciones de módulos/acciones, sesiones temporales de soporte y órdenes de compra con líneas de detalle.

Pendientes de integración a datos reales: Kanban Proyectos, Acciones, Categoría, Cliente, Catálogo, Cliente personalizado, Dashboard, Presupuesto, Proyectos Dataella, Reportes y Proyectos Configuración. El componente heredado `DataellaShell.vue` conserva contenido de demostración y no es una fuente de datos real. La página actual informa cuando una asignación permite entrar a un módulo que aún no está integrado.

Los registros legacy requieren clasificación y asociación empresarial explícita. No existe un proceso automático de backfill. Los módulos de negocio y la lectura de datos reales por soporte no deben anunciarse como disponibles hasta contar con endpoints y autorización backend probados.

## 16. Git y pull requests

```bash
git switch -c feature/descripcion-breve
git status
git add <archivos-del-cambio>
git commit -m "Describe el cambio"
git push -u origin feature/descripcion-breve
```

Abre un pull request contra la rama acordada por el equipo. Revisa el diff, los archivos no rastreados y que no se incluyan `.env`, paquetes de despliegue, dumps o artefactos locales. No subir directamente a la rama principal sin la revisión acordada.