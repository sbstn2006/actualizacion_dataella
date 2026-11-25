# Guía práctica de roles y accesos RBAC de DATAella

Esta guía explica qué controla cada capa de autorización y cómo inicializar de forma segura la primera cuenta Root. RBAC no crea usuarios, empresas, contratos ni asignaciones automáticamente.

## 1. Las capas de acceso

Para razonar sobre un acceso, revisa estas capas en orden:

1. **Cuenta activa:** una cuenta inactiva no obtiene permisos.
2. **Identidad:** indica si la cuenta es `dataella_employee`, `company_employee` o `white_label_end_user`.
3. **Rol y permisos de plataforma:** el rol otorga capacidades administrativas concretas; no es una jerarquía automática.
4. **Empresa y alcance:** las operaciones empresariales se limitan a una asociación y a un alcance autorizados. `users.idEmpresa` es un dato legacy y no debe copiarse a `company_id` por coincidencia.
5. **Contrato y cobertura:** la empresa debe tener cobertura vigente para el módulo.
6. **Asignación individual:** el módulo debe estar asignado a la persona. Las acciones dentro del módulo también pueden requerir concesiones propias.
7. **Autorización backend:** cada ruta y operación vuelve a comprobar los permisos. Un enlace visible o una tarjeta desbloqueada nunca sustituyen la comprobación del servidor.

Para un módulo empresarial, en forma resumida:

`cuenta activa + identidad de empresa + empresa correcta + cobertura vigente + asignación individual vigente`

Para una acción:

`acceso efectivo al módulo + asignación vigente de esa acción`

Pertenecer a un grupo empresarial no concede acceso por sí solo.

## 2. Roles disponibles

Los roles se definen en `app/Enums/RoleCode.php`; sus permisos, en `app/Enums/SystemPermissionCode.php`.

| Rol | Alcance principal |
| --- | --- |
| **Root** | Configuración global de plataforma y administración global autorizada. Es el único que puede otorgar o modificar roles privilegiados. |
| **Administrador DATAella** | Gestión de catálogo, clientes y usuarios internos dentro de los permisos y alcances concedidos. No hereda los permisos exclusivos de Root. |
| **Comercial DATAella** | Gestión comercial dentro de la cartera asignada; no equivale a administración global de clientes. |
| **Soporte DATAella** | Apertura de sesiones temporales de soporte sujetas a alcance, vencimiento y auditoría; no concede acceso permanente. |
| **Administrador de empresa** | Gestión de usuarios y concesiones dentro de su propia empresa. |
| **Usuario operativo** | Uso únicamente de los módulos y acciones asignados explícitamente; sin permisos administrativos globales. |

Cambiar un rol no asigna automáticamente una empresa, cobertura contractual, módulo ni acción.

## 3. Cómo inicializar el primer Root

El comando `rbac:bootstrap-root` es de un solo uso: solo inicializa Root si todavía no existe ningún usuario con ese rol. El comando requiere una cuenta existente y activa y registra una auditoría.

### Antes de ejecutarlo

1. Asegúrate de estar en el entorno correcto y de que Laravel apunta a la base de datos local o de pruebas autorizada. No ejecutes estos pasos contra producción sin el procedimiento de despliegue aprobado.
2. Comprueba que la terminal usa PHP 8.4.1 o superior (`php -v`) y confirma que las migraciones RBAC ya están aplicadas:

   ```bash
   php artisan migrate:status
   ```

   Si hay migraciones pendientes, no continúes hasta confirmar que esa base es local/de pruebas y que está autorizado ejecutarlas. Nunca uses `migrate:fresh`.
3. Carga el catálogo inicial de roles y permisos:

   ```bash
   php artisan db:seed --class="Database\Seeders\RbacSeeder"
   ```

   El seeder crea roles y permisos, **pero no convierte a ningún usuario en Root**.

4. Elige la cuenta exacta que será Root. El comando solo acepta una cuenta que:
   - exista y esté activa;
   - todavía no tenga rol;
   - no esté asociada a una empresa (`company_id` debe ser `null`);
   - no tenga una identidad no interna ya asignada. Si la identidad es `null` o `dataella_employee`, el comando puede clasificarla como empleado de DATAella.
5. Verifica que no exista ya un Root. El comando considera existente cualquier usuario que tenga asignado ese rol, incluso si su cuenta está inactiva. Si existe uno, no intentes inicializar otro con este comando; primero identifica y recupera el acceso a la cuenta Root ya registrada.

### Ejecutar el bootstrap

En la terminal del proyecto, sustituye los dos valores de ejemplo por el correo de la cuenta que verificaste y un identificador breve del operador para la auditoría:

```bash
php artisan rbac:bootstrap-root "CORREO_DE_TU_CUENTA" "inicializacion-local" --confirm
```

En PowerShell, si `php -v` no apunta a PHP 8.4.1+, usa explícitamente el ejecutable PHP 8.4 instalado; por ejemplo:

```powershell
& 'C:\php84\php.exe' artisan rbac:bootstrap-root "CORREO_DE_TU_CUENTA" "inicializacion-local" --confirm
```

El comando no cambia contraseñas ni modifica `.env`. Si termina correctamente, cierra la sesión e inicia sesión de nuevo para refrescarla. Root debe ver accesos administrativos como Configuración RBAC, Usuarios DATAella y Empresas, según las capacidades compartidas por Inertia.

### Si el comando se niega a continuar

- **“Root ya está inicializado”**: utiliza la cuenta Root existente para gestionar usuarios.
- **La cuenta ya tiene un rol**: el bootstrap no lo reemplaza. Si existe otro Root, este debe gestionar el cambio. No cambies `role_id` manualmente en SQL.
- **El comando dice que Root ya existe, pero no puedes entrar con esa cuenta**: no hay un comando de bootstrap alternativo. No borres ni cambies el rol por SQL; se requiere recuperar de manera controlada la cuenta Root ya registrada.
- **La cuenta está asociada a una empresa o tiene otra identidad**: no la conviertas a empleado interno por suposición. Primero confirma la clasificación correcta.
- **El rol Root no existe**: comprueba que el seeder RBAC se ejecutó en la base correcta.

## 4. Gestión después de inicializar Root

1. **Configuración RBAC:** `/admin/rbac/catalog`. Revisar roles y permisos; no es una pantalla para conceder módulos de clientes.
2. **Usuarios internos:** `/admin/users`. Clasificar únicamente cuentas que realmente sean personal de DATAella y asignarles el rol apropiado. Los cambios de rol están auditados y no se permite cambiar el propio rol.
3. **Empresas:** `/admin/companies`. Verificar y administrar las nuevas entidades empresariales explícitamente.
4. **Contratos y cobertura:** abrir una empresa y gestionar sus contratos, períodos y productos/módulos cubiertos.
5. **Usuarios y asignaciones de empresa:** asociar la persona con la empresa correcta y asignar módulos y acciones de forma individual desde la gestión de acceso de esa empresa.
6. **Soporte temporal:** conceder solo el alcance y duración necesarios; la sesión queda auditada y no sustituye una asignación permanente.

No supongas que un usuario antiguo pertenece a una empresa nueva por el valor de `idEmpresa`, el nombre o el correo. La clasificación y asociación requieren confirmación explícita.

## 5. Qué significa el estado de las tarjetas

El dashboard muestra la lista visual legacy y las entradas de módulos existentes:

- **Disponible:** la aplicación detecta una asignación individual efectiva y cobertura vigente. El backend vuelve a validarlo al abrir la ruta.
- **Bloqueado:** el módulo existe en el catálogo, pero a esa cuenta le falta cobertura, asignación individual o ambas.
- **Inactivo:** hay una entrada de catálogo, pero está desactivada.
- **Pendiente de configuración:** ese módulo visual legacy todavía no tiene una entrada correspondiente en el catálogo RBAC.

Las tarjetas legacy usan sus claves antiguas como código de módulo (`kanban`, `acciones`, `categoria`, `cliente`, `catalogo`, `cliente-personalizado`, `orden-de-compra`, `presupuesto`, `proyectos-dataella`, `reportes` y `proyectos-configuracion`). La entrada de catálogo debe tener el código correspondiente; el parecido del nombre no concede acceso.

Actualmente no hay una pantalla administrativa para crear entradas nuevas en el catálogo de módulos; `/admin/rbac/catalog` es de solo lectura y muestra roles y permisos globales. Por eso una tarjeta pendiente no se puede activar desde el dashboard. No inventes códigos ni asignes datos por coincidencia. Una tarjeta bloqueada no puede abrir el módulo, y las rutas directas siguen protegidas por Laravel. Los módulos que todavía no están integrados con datos reales muestran un estado informativo; no deben interpretarse como funcionalidad operativa.

Las identidades de marca blanca no deben recibir roles o asociaciones improvisadas. Deben conservar las restricciones específicas de su integración.
