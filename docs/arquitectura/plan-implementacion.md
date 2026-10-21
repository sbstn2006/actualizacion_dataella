# Dataella — Documento de Diseño de Arquitectura y Plan de Implementación

**Código del Documento:** ARQ-DATAELLA-2026-F2  
**Versión:** 1.0  
**Fecha:** Octubre 2026  
**Estado:** Propuesta Técnica y Plan de Arquitectura  
**Plataforma Objetivo:** PHP 8.4 | Laravel 13 | Vue 3 | Inertia.js | Tailwind CSS 4 | MySQL/MariaDB (`dataella_dev`)  

---

## 1. Resumen Ejecutivo y Fuentes de Verdad

Este documento establece la arquitectura técnica, el modelo de datos, los flujos de seguridad y el plan de implementación por fases para la reconstrucción de la plataforma empresarial **Dataella**.

### 1.1 Fuentes Consultadas
1. **Manual Técnico y Operativo de Dataella** (`manual_dataella.docx`):
   - Documenta componentes Vue heredados (`InvoiceComponent`, `OrdenDeCompraComponent`, `ProductComponent`, `UsersComponent`, `LandingComponent`, `Tracking4x4Component`, `EncuestasComponent`, `GestionOportunidadesComponent`, `GestionOportunidadesConfiguracionComponent`).
   - Detalla funciones del controlador legado (`MainController.php`) y rutas dinámicas (`/actions_module` con `gnrl_06` y `gnrl_07`).
2. **Especificación de Requisitos de Software (SRS-DATAELLA-2026)** (`documento SRS de la actualizacion de la plataforma Dataella.pdf`):
   - Requisitos mandatorios: Gestión de usuarios (`RF-001`), Presupuestos con PDF (`RF-002`), Órdenes de compra con vigencia (`RF-003`), Autenticación 2FA vía SMS/WhatsApp (`RF-011`, `RS-001`), Restricción por orden de compra activa (`RS-002`), Registro de auditoría (`RS-030`).
3. **Esquema de Base de Datos Heredada** (`gerente1_dataella.sql`):
   - 108 tablas analizadas: 37 tablas de respaldo histórico (`_bk_*`, `_copy`) y 71 tablas operativas.
   - 75 restricciones de clave foránea (FK) comprobadas.
   - 6 funciones almacenadas MariaDB analizadas (`insertcopymenu`, `nombreregistrado`, `sumvalor`, `updatemensajesec`, `updatesecuencerequerimiento`, `updatesecuencetarea`).
4. **Apuntes de Requerimientos Dataella** (`Apuntes de DATAELLA.txt`):
   - Doble opt-in para login, anclaje de módulos en vista principal (`proceso_ancla`), vinculación entre orden de compra y módulos habilitados a usuarios.
5. **Base de Código y Entorno Técnico Actual** (`actualizacion_dataella`):
   - Laravel 13.36.0, PHP 8.4.26, Vue 3.5.44, Inertia.js 3.5/3.9, Vite 8.3.4, Tailwind CSS 4.0.0.

---

## 2. Arquitectura del Sistema: Monolito Modular

Se adopta una arquitectura de **Monolito Modular** en Laravel 13 con frontend reactivo impulsado por **Inertia.js** y **Vue 3**. Esta arquitectura evita la complejidad operativa, latencia de red y costos de infraestructura de microservicios, al tiempo que garantiza una separación limpia de responsabilidades por dominios.

### 2.1 Principios de Diseño
- **No sobreingeniería (YAGNI / KISS):** Se prescinde del patrón *Repository genérico* para cada entidad. Eloquent ORM se utiliza de forma idiomática con *Query Scopes*, *DTOs (Data Transfer Objects)* y *Services* únicamente donde existe lógica de negocio densa o coordinaciones externas (ej. cálculo de presupuestos, pasarelas 2FA, generación de PDF).
- **Autorización 100% Server-Side:** Ninguna regla de autorización depende del frontend. La interfaz Vue solo adapta la experiencia visual mediante directivas condicionales; cada endpoint HTTP valida permisos mediante *Policies* y *Middleware*.
- **Erradicación de Endpoints Genéricos Inseguros:** Se elimina de raíz la ruta legada `/actions_module` que aceptaba nombres de tabla y métodos genéricos (`gnrl_06`, `gnrl_07`). Cada operación dispone de rutas RESTful explícitas, *Form Requests* fuertemente tipados y validación exhaustiva.
- **Independencia del Motor de BD:** Las 6 funciones almacenadas detectadas en MariaDB se sustituyen por eventos de Eloquent, transacciones (`DB::transaction`) y servicios en PHP 8.4, garantizando portabilidad, testabilidad en SQLite en memoria y versionamiento en código.

### 2.2 Estructura de Directorios del Backend (`app/`)
```text
app/
├── Modules/ (o app/Domain/)
│   ├── Auth/                       # Autenticación, 2FA (SMS/WhatsApp), Recuperación
│   │   ├── Contracts/              # SmsGatewayInterface, WhatsAppGatewayInterface
│   │   ├── Services/               # TwoFactorAuthenticationService, MockSmsGateway
│   │   ├── DTOs/                   # LoginCredentialsDTO, TwoFactorChallengeDTO
│   │   └── Events/                 # UserLoggedIn, TwoFactorFailed, PasswordResetRequested
│   ├── AccessControl/              # Empresas, Usuarios, Procesos, Acciones y Menús
│   │   ├── Models/                 # Empresa, EmpresaPadre, Proceso, Accion, MenuUsuario
│   │   ├── Services/               # PermissionRegistryService, MenuBuilderService
│   │   └── Policies/               # EmpresaPolicy, UserPolicy, ModuleAccessPolicy
│   ├── Commercial/                 # Presupuestos, Items, Pagos y Órdenes de Compra
│   │   ├── Models/                 # Presupuesto, PresupuestoGrupo, OrdenDeCompra, Pago
│   │   ├── Services/               # BudgetCalculationService, PurchaseOrderValidityService, PdfExportService
│   │   ├── Enums/                  # EstadoPresupuesto, EstadoOrdenCompra, EstadoFacturacion
│   │   └── Policies/               # PresupuestoPolicy, OrdenDeCompraPolicy
│   ├── Projects/                   # Proyectos, Requerimientos, Tareas y Actas
│   │   ├── Models/                 # Proyecto, RequerimientoProyecto, RequerimientoTarea, Acta
│   │   ├── Services/               # RequirementSequenceService, TaskHistoryService
│   │   └── Policies/               # ProyectoPolicy, RequerimientoPolicy, TareaPolicy
│   ├── DynamicConfig/              # Metadatos de Vistas, Pestañas y Menús dinámicos
│   │   ├── Models/                 # ConfigProyecto, ConfigProyectoVista, Pestana, PestanaMenu
│   │   └── Services/               # DynamicMetadataResolverService
│   ├── Opportunities/              # Gestión de Oportunidades, Tracking 4x4 y Marcas
│   │   ├── Models/                 # RolGestion, RolGestionMarca, Tracking4x4Graph
│   │   └── Services/               # OpportunityMetricsService, TrackingMetricsService
│   └── Audit/                      # Bitácora de eventos críticos y seguridad (RS-030)
│       ├── Models/                 # SecurityAuditLog
│       ├── Listeners/              # LogSecurityEventListener
│       └── Services/               # AuditLoggerService
├── Http/
│   ├── Controllers/                # Delgados: solo orquestan Request -> Service -> Inertia/Response
│   │   ├── Auth/
│   │   ├── Commercial/
│   │   ├── Projects/
│   │   └── ...
│   ├── Middleware/
│   │   ├── HandleInertiaRequests.php  # Compartir datos globales (usuario, permisos, menús anclados)
│   │   ├── EnforceTwoFactorAuth.php   # Verifica si la sesión completó el desafío 2FA
│   │   ├── VerifyTenantScope.php      # Aísla consultas a la empresa del usuario
│   │   └── CheckModuleAccess.php      # Verifica orden de compra activa y permiso de acción
│   └── Requests/                      # Validaciones estrictas por caso de uso
└── Services/
    └── Pdf/                        # Envoltura de generación PDF aislada
```

### 2.3 Estructura de Directorios del Frontend (`resources/js/`)
```text
resources/js/
├── Components/
│   ├── UI/                         # Botones, Badges, Modales, Tablas paginadas, Dropdowns
│   ├── Forms/                      # InputText, InputSelect, DatePicker, Toggle, FormError
│   └── Charts/                     # Gráficas de Tracking 4x4 y Oportunidades
├── Layouts/
│   ├── AppLayout.vue               # Layout principal: Sidebar dinámico, Topbar, Anclajes, Perfil
│   ├── GuestLayout.vue             # Layout limpio para Login, 2FA y Recuperación
│   └── ProjectLayout.vue           # Layout específico de navegación por pestañas de proyecto
├── Pages/
│   ├── Auth/
│   │   ├── Login.vue               # Entrada de correo y contraseña
│   │   ├── TwoFactorChallenge.vue  # Formulario de ingreso de código SMS/WhatsApp con temporizador
│   │   └── ForgotPassword.vue
│   ├── Dashboard/
│   │   └── Index.vue               # Vista principal refactorizada con módulos anclados (RF-010)
│   ├── Commercial/
│   │   ├── Presupuestos/           # Listado, Creador, Editor, Vista previa PDF
│   │   └── OrdenesCompra/          # Listado, Asociación cliente-productos, Vigencias
│   ├── Projects/
│   │   ├── Index.vue               # Catálogo de proyectos por empresa
│   │   ├── Show.vue                # Detalle del proyecto y vistas dinámicas
│   │   └── Requirements/           # Árbol de requerimientos y tareas dependientes
│   └── Opportunities/
│       ├── Index.vue               # Tablero de oportunidades
│       └── Tracking4x4.vue         # Métricas comerciales 4x4
└── Composables/
    ├── usePermissions.js           # Helper para verificar acciones permitidas en la vista
    ├── useNotification.js          # Notificaciones toast reactivas
    └── useTimer.js                 # Temporizador de expiración y reenvío para 2FA
```

---

## 3. Matriz de Trazabilidad de Requisitos

| ID Req. | Módulo | Funcionalidad | Rol(es) Autorizado(s) | Tablas Heredadas | Endpoints / Páginas Propuestas | Estrategia de Pruebas | Estado |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| **RF-011 / RS-001** | Auth | Login con doble token (SMS/WhatsApp) y reenvío con temporizador | Todos los usuarios activos | `users`, `user_two_factor_tokens` (nueva) | `GET /login`, `POST /login`, `GET /two-factor`, `POST /two-factor`, `POST /two-factor/resend` | Feature: credenciales válidas redirigen a 2FA; código inválido bloquea tras 3 intentos; código expirado es rechazado. | **Confirmado** (SRS §4.2, Apuntes) |
| **RF-001** | AccessControl | Gestión de usuarios administrativos y asignación por cliente | Administrador | `users`, `empresa`, `proceso_usuario`, `accionxusuarioxproceso` | `GET /admin/users`, `POST /admin/users`, `PUT /admin/users/{id}`, `POST /admin/users/{id}/permissions` | Feature: sólo Admin crea usuarios; se valida unicidad de email; se restringe asignación a procesos no contratados. | **Confirmado** (SRS §4.1, Manual §4) |
| **RF-002** | Commercial | Generación de presupuestos con cálculo de IVA, descuentos y exportación PDF | Administrador, Comercial | `presupuestos`, `presupuestosGrupos`, `grupo`, `presupuestos_termino`, `empresa` | `GET /presupuestos`, `POST /presupuestos`, `GET /presupuestos/{id}/pdf`, `POST /presupuestos/{id}/duplicate` | Unit: cálculo matemático de subtotales, cuotas y descuentos. Feature: exportación PDF devuelve `application/pdf` con cabeceras correctas. | **Confirmado** (SRS §4.1, Manual §1) |
| **RF-003 / RS-002** | Commercial | Órdenes de compra vinculadas a presupuestos y control de fechas de vigencia | Administrador, Comercial | `orden_de_compra`, `presupuestos`, `empresa` | `GET /ordenes-compra`, `POST /ordenes-compra`, `PUT /ordenes-compra/{id}/estado` | Unit: validación de rango `fechaInicio <= fechaFin`. Feature: expiración de fecha bloquea acceso a módulos del cliente. | **Confirmado** (SRS §4.1, Apuntes) |
| **RF-010** | Dashboard | Vista principal estética con anclaje modular configurable | Todos los usuarios | `proceso`, `proceso_ancla`, `menu_usuario`, `users` | `GET /dashboard`, `POST /dashboard/anclas` | Feature: usuario solo visualiza módulos con orden de compra activa y asignación; anclaje persiste orden preferido. | **Confirmado** (SRS §4.2, Apuntes) |
| **Proyectos** | Projects | Gestión de proyectos, actas de reunión, archivos y presupuestos asignados | Administrador, Gestor de Proyecto | `proyecto`, `proyecto_acta`, `proyecto_acta_historial`, `proyecto_archivo`, `proyecto_user` | `GET /proyectos`, `POST /proyectos`, `GET /proyectos/{id}`, `POST /proyectos/{id}/actas` | Feature: usuario de Empresa A no puede leer proyectos de Empresa B (Tenant isolation). | **Confirmado** (Esquema SQL, Apuntes) |
| **Requerimientos** | Projects | Requerimientos con dependencias (predecesoras), tareas, comentarios y horas | Gestor, Operador | `requerimiento_proyecto`, `requerimiento_tarea`, `requerimiento_tarea_comentario`, `requerimiento_tarea_historial` | `GET /proyectos/{id}/requerimientos`, `POST /requerimientos`, `POST /tareas`, `PUT /tareas/{id}/estado` | Unit: secuenciador asigna consecutivo incremental sin colisiones. Feature: actualización de estado registra historial. | **Confirmado** (Esquema SQL) |
| **Metadatos Vistas** | DynamicConfig | Configuración jerárquica de vistas, pestañas y menús por proyecto | Administrador | `config_proyecto`, `config_proyecto_vista`, `config_proyecto_pestana`, `config_proyecto_pestana_menu`, `proyecto_*` | `GET /proyectos/{id}/config`, `POST /proyectos/{id}/vistas` | Feature: resolución jerárquica de pestañas según metadatos del proyecto. | **Confirmado** (Esquema SQL, Manual) |
| **Oportunidades** | Opportunities | Tableros comerciales, gestión de roles de venta y marcas/submarcas | Comercial, Administrador | `rol_gestion`, `rol_gestion_marca`, `rol_gestion_submarca`, `4x4graph` | `GET /oportunidades`, `POST /oportunidades/roles`, `GET /oportunidades/tracking-4x4` | Feature: filtrado de oportunidades por marca y asignación de rol comercial. | **Confirmado** (Manual §8-9, Esquema SQL) |
| **Encuestas & Landings** | DynamicForms | Formularios dinámicos parametrizados por producto | Operador, Público | Parámetros dinámicos en `proceso` o tablas satélite | `GET /forms/{slug}`, `POST /forms/{slug}/submit` | Feature: validación de esquema dinámico sin ejecutar consultas SQL crudas. | **Pendiente de Aclaración** (Manual §5-7) |
| **RS-030** | Audit | Registro inmutable de eventos críticos de seguridad | Sistema / Auditor | `security_audit_logs` (nueva propuesta) | `GET /admin/audit-logs` | Feature: cada login, fallo de 2FA y cambio de orden de compra genera registro con IP, User-Agent y timestamp. | **Confirmado** (SRS §5.4) |

---

## 4. Análisis Profundo de la Base de Datos Heredada

### 4.1 Categorización de Tablas
De las **108 tablas** detectadas en `gerente1_dataella.sql`:

1. **Tablas de Respaldo Histórico (37 tablas a aislar / excluir):**
   - Tablas con sufijos temporales como `categoria_bk_2024_02_16`, `grupo_bk_2024_03_07`, `grupobk13012022`, `proceso_bk_2024_03_08`, `proyecto_bk_2026_07_29`, `proyector2_bk_2026_07_29`, `requerimiento_proyecto_bk_2026_07_29`, etc.
   - *Dictamen:* Estas tablas fueron creadas manualmente en MariaDB como respaldos en caliente. **No deben formar parte del esquema de Laravel** ni generar modelos Eloquent.
2. **Tablas Principales del Núcleo Operativo (71 tablas):**
   - **Organización y Acceso (13 tablas):** `empresa_padre`, `empresa`, `users`, `password_resets`, `proceso`, `proceso_ancla`, `proceso_empresa`, `proceso_usuario`, `accion`, `accionxproceso`, `accionxusuarioxproceso`, `categoria`, `menu_categoria`, `menu_usuario`.
   - **Comercial y Facturación (7 tablas):** `presupuestos`, `presupuestosGrupos`, `grupo`, `presupuestos_termino`, `pagos`, `orden_de_compra`, `estado`.
   - **Proyectos y Tareas (28 tablas):** `proyecto`, `proyecto_acta`, `proyecto_acta_historial`, `proyecto_archivo`, `proyecto_pestana`, `proyecto_pestana_menu`, `proyecto_presupuesto`, `proyecto_proceso_empresa`, `proyecto_user`, `proyecto_user_client`, `proyecto_vista`, `config_proyecto`, `config_proyecto_vista`, `config_proyecto_pestana`, `config_proyecto_pestana_menu`, `requerimiento_proyecto`, `requerimiento_proyecto_comentario`, `requerimiento_tarea`, `requerimiento_tarea_comentario`, `requerimiento_tarea_historial`, `requerimiento_tarea_reunion`, `requerimiento_area_gestion`, `requerimiento_estado`, `requerimiento_prioridad`, `requerimiento_seccion`.
   - **Oportunidades y Tracking (11 tablas):** `rol_gestion`, `rol_gestion_marca`, `rol_gestion_marca_item`, `rol_gestion_submarca`, `rol_gestion_submarca_item`, `rol_gestion_asigna_submarca`, `4x4graph`, `v_users_tipologia`, `v_users_tipologia_redeb`.
   - **Geografía y Catálogos Auxiliares (5 tablas):** `city`, `country`, `mail_cliente`, `dataella_download`, `clasificaion_list`.
   - **Tablas de Desarrollo/Prueba legadas:** `fechPrueba`, `proyector`, `proyector2`, `requerimiento_tarea_copy`, `requerimiento_tarea_load`, `menu_usuario_copia`. *Deben revisarse antes de migrar datos.*

### 4.2 Hallazgos de Seguridad en el Esquema
- **Credenciales en la tabla `empresa`:**
  Columnas: `passwdDb`, `userDb`, `passwdDb_alternate`, `userDb_alternate`, `PassSendMail`, `PassSendSms`.
  *Riesgo:* Almacenamiento en texto plano en la versión anterior.
  *Propuesta de Remediación:* Estas columnas no deben contener credenciales en texto plano. En caso de requerirse almacenamiento en base de datos para integraciones dinámicas, deben manejarse con el cast `'encrypted'` nativo de Laravel (`Crypt::encryptString`).
- **Token 2FA en `users.confirm_code`:**
  *Riesgo:* Un solo campo sin expiración ni contador de reintentos permite ataques de fuerza bruta.
  *Propuesta de Remediación:* Crear una tabla dedicada `user_two_factor_tokens` (`user_id`, `token_hash`, `channel`, `expires_at`, `attempts`, `verified_at`).

### 4.3 Análisis y Reemplazo de Funciones Almacenadas
1. `insertcopymenu(cateval, idUsuarioval)`:
   - *Lógica legada:* Verifica si la categoría existe en `menu_usuario`; si no, calcula `MAX(posicion) + 1` e inserta.
   - *Solución Laravel:* `MenuBuilderService` ejecutado dentro de una transacción Eloquent o con `firstOrCreate`.
2. `nombreregistrado(name, surname)`:
   - *Lógica legada:* `CONCAT(name, ' ', surname)`.
   - *Solución Laravel:* Accessor nativo en `User.php`: `protected function fullName(): Attribute { ... }`.
3. `sumvalor(startvalue)`:
   - *Lógica legada:* Retorna `0 + startvalue`. Operación trivial que no requiere función de base de datos.
4. `updatemensajesec`, `updatesecuencerequerimiento`, `updatesecuencetarea`:
   - *Lógica legada:* Calculan el consecutivo numérico (`MAX(consecutivo) + 1`) para mensajes, requerimientos o tareas agrupados por proyecto.
   - *Solución Laravel:* Evento de modelo `creating` en Eloquent con bloqueo pesimista en base de datos (`lockForUpdate`) para evitar colisiones concurrentes en transacciones de alta velocidad.

---

## 5. Diseño de Autenticación, 2FA y Autorización

### 5.1 Flujo de Autenticación en Dos Pasos (2FA)

```mermaid
sequenceDiagram
    actor Usuario
    participant Front as Frontend (Vue/Inertia)
    participant Auth as AuthController
    participant Service as TwoFactorService
    participant Gateway as Sms/WhatsApp Gateway
    participant DB as MariaDB (dataella_dev)

    Usuario->>Front: Ingresa Email y Password
    Front->>Auth: POST /login (LoginRequest)
    Auth->>DB: Verifica credenciales (Hash::check)
    alt Credenciales Inválidas
        Auth-->>Front: 422 Error de credenciales
    else Credenciales Válidas
        Auth->>Service: generateChallenge(User)
        Service->>DB: Guarda Token Hasheado (expira en 5 min, attempts=0)
        Service->>Gateway: sendToken(phone, code, channel)
        Auth-->>Front: Redirección a /two-factor-challenge (sesión intermedia 2FA)
    end

    Usuario->>Front: Ingresa código de 6 dígitos
    Front->>Auth: POST /two-factor-challenge (code)
    Auth->>Service: verifyToken(User, code)
    alt Código Erróneo (< 3 intentos)
        Service->>DB: attempts = attempts + 1
        Auth-->>Front: Error: Código incorrecto
    else Código Erróneo (>= 3 intentos) o Expirado
        Service->>DB: Invalida token
        Auth-->>Front: Error: Token bloqueado. Solicite uno nuevo.
    else Código Válido
        Service->>DB: Marca token como verificado
        Auth->>Auth: Inicia sesión completa (Auth::login)
        Auth->>DB: Registra evento en security_audit_logs
        Auth-->>Front: Redirección a /dashboard
    end
```

### 5.2 Estructura del Desafío 2FA
- **Longitud del código:** 6 dígitos numéricos aleatorios generados criptográficamente (`random_int(100000, 999999)`).
- **Almacenamiento seguro:** Se almacena el hash del código (`hash('sha256', $code)`), nunca el código en claro.
- **Ventana de expiración:** 300 segundos (5 minutos).
- **Control de fuerza bruta (Rate Limiting / Throttling):**
  - Máximo 3 intentos por código antes de invalidarlo automáticamente.
  - Límite de solicitud de reenvío: mínimo 60 segundos entre envíos para prevenir spam y sobrecostos en pasarelas.
- **Abstracción de Pasarelas de Notificación:**
  ```php
  interface NotificationGatewayInterface {
      public function sendToken(string $recipientPhone, string $code): bool;
  }
  ```
  - `MockNotificationGateway`: Driver activo para desarrollo local y pruebas (registra el código en `storage/logs/laravel.log`).
  - `SmsNotificationGateway` y `WhatsAppNotificationGateway`: Drivers para producción según las APIs contratadas por la organización.

### 5.3 Modelo de Autorización Multi-nivel
1. **Nivel 1 — Ámbito de Organización (Tenant Isolation):**
   - Cada usuario pertenece a un `idEmpresa`.
   - Global Scope de Eloquent o Middleware `VerifyTenantScope` que previene el acceso cruzado a datos de otras empresas, salvo para usuarios con rol `SuperAdmin`.
2. **Nivel 2 — Vigencia de Orden de Compra (RS-002):**
   - Middleware `CheckPurchaseOrderValidity`: Verifica si la empresa del usuario tiene una `orden_de_compra` activa y dentro de rango de fechas para el módulo solicitado. Si la orden está vencida o inactiva, la solicitud se rechaza con código HTTP 403 Forbidden.
3. **Nivel 3 — Permiso Granular por Módulo y Acción:**
   - La tabla `accionxusuarioxproceso` vincula al usuario con acciones permitidas (`listar`, `crear`, `modificar`, `eliminar`, `exportar_pdf`).
   - Laravel Policies (`$this->authorize('update', $presupuesto)`) validan la presencia de la acción antes de ejecutar cualquier cambio.

---

## 6. Estrategia de Pruebas Automatizadas

Se establece una pirámide de pruebas automatizadas ejecutable 100% en local mediante SQLite en memoria (`:memory:`) o la base de desarrollo local `dataella_dev`, sin tocar producción ni servicios externos.

### 6.1 Pruebas Unitarias (`tests/Unit/`)
- `BudgetCalculatorTest`: Cálculos de subtotal, descuentos porcentuales y fijos, e IVA del 19%.
- `PurchaseOrderValidityTest`: Verificación de condiciones de vigencia (`hoy` entre `fechaInicio` y `fechaFin`, estados comerciales válidos).
- `TwoFactorTokenSecurityTest`: Generación de hash, validación de ventana temporal y control de expiración.
- `RequirementSequenceTest`: Algoritmo de consecutivo incremental para requerimientos y tareas.

### 6.2 Pruebas de Integración y Feature (`tests/Feature/`)
- `AuthenticationFlowTest`:
  - Inicio de sesión con credenciales válidas redirige a pantalla 2FA.
  - Acceso a `/dashboard` sin completar 2FA es interceptado por middleware y redirige a `/two-factor-challenge`.
  - Envío de código 2FA correcto autentica e inicia sesión.
- `TwoFactorNegativeCasesTest`:
  - Código erróneo incrementa intentos.
  - Al tercer intento fallido, el token queda revocado.
  - Código expirado (> 5 minutos) genera respuesta 422.
  - Reenvío de token bloqueado si no han pasado 60 segundos.
- `TenantIsolationTest`:
  - Usuario de la Empresa A intenta consultar un proyecto de la Empresa B mediante `GET /proyectos/{id_b}` $\to$ Recibe 403 o 404.
- `ModuleAccessControlTest`:
  - Usuario perteneciente a empresa con orden de compra vencida intenta acceder a Presupuestos $\to$ Recibe 403 con mensaje de vigencia expirada.
  - Usuario sin acción de creación intenta `POST /presupuestos` $\to$ Recibe 403.
- `PdfGenerationTest`:
  - Invocación de `GET /presupuestos/{id}/pdf` genera flujo binario PDF sin errores.

---

## 7. Plan de Desarrollo Secuencial por Fases

```mermaid
flowchart TD
    Fase1["Fase 1: Estabilización del Entorno (Completada)"] --> Fase2["Fase 2: Arquitectura y Diseño (Actual)"]
    Fase2 --> Fase3["Fase 3: Autenticación, 2FA y Auditoría Base"]
    Fase3 --> Fase4["Fase 4: Empresas, Usuarios y Control de Acceso (RBAC)"]
    Fase4 --> Fase5["Fase 5: Dominio Comercial (Presupuestos, PDF y Órdenes)"]
    Fase5 --> Fase6["Fase 6: Gestión de Proyectos, Requerimientos y Metadatos"]
    Fase6 --> Fase7["Fase 7: Oportunidades, Tracking 4x4 y Endurecimiento"]
```

### Detalle de Fases y Criterios de Transición

#### Fase 3: Autenticación, 2FA y Auditoría Base
- **Entregables:**
  - Migración extendida de `users` y tabla `user_two_factor_tokens`.
  - Migración de `security_audit_logs`.
  - `TwoFactorService` con `MockNotificationGateway`.
  - Controladores y vistas Vue para Login, Desafío 2FA y Recuperación de contraseña.
  - Middleware `EnforceTwoFactorAuth`.
- **Criterio de Aceptación:** Flujo completo de login con 2FA operativo, cubierto por pruebas automatizadas con 100% de éxito.

#### Fase 4: Empresas, Usuarios y Control de Acceso (RBAC)
- **Entregables:**
  - Migraciones para `empresa_padre`, `empresa`, `proceso`, `proceso_usuario`, `accion`, `accionxusuarioxproceso`.
  - Modelos Eloquent con relaciones y casts tipados.
  - Middleware `VerifyTenantScope` y `CheckModuleAccess`.
  - Panel administrativo de usuarios y asignación de módulos.
- **Criterio de Aceptación:** Aislamiento multi-empresa verificado; asignación granular de módulos y acciones funcional.

#### Fase 5: Dominio Comercial (Presupuestos, PDF y Órdenes de Compra)
- **Entregables:**
  - Migraciones de `presupuestos`, `presupuestosGrupos`, `grupo`, `presupuestos_termino`, `pagos`, `orden_de_compra`.
  - Servicio de costeo comercial y servicio de exportación PDF.
  - Middleware de control de vigencia de órdenes de compra.
  - Vistas Vue para Presupuestos y Órdenes de Compra con Tailwind CSS.
- **Criterio de Aceptación:** Creación de presupuesto, cálculo de valores, descarga de PDF y emisión de orden de compra con vigencia restrictiva verificada.

#### Fase 6: Gestión de Proyectos, Requerimientos y Metadatos
- **Entregables:**
  - Migraciones de `proyecto`, `config_proyecto_*`, `proyecto_*`, `requerimiento_proyecto`, `requerimiento_tarea`.
  - Reemplazo de las funciones almacenadas de secuenciación por eventos Eloquent.
  - Interfaz interactiva de proyectos, árbol de dependencias y tareas.
- **Criterio de Aceptación:** Gestión completa de requerimientos y tareas por proyecto sin colisiones de consecutivos.

#### Fase 7: Oportunidades, Tracking 4x4 y Endurecimiento Final
- **Entregables:**
  - Módulos de `rol_gestion`, marcas/submarcas y gráficas 4x4.
  - Conectores reales para pasarelas SMS/WhatsApp configurados por variables de entorno.
  - Pruebas de regresión completas y auditoría de seguridad OWASP.
- **Criterio de Aceptación:** Validación UAT con los coordinadores del proyecto y verificación de cero vulnerabilidades críticas.

---

## 8. Decisiones Pendientes y Gestión de Riesgos

### 8.1 Decisiones Pendientes de Validación con el Equipo Dataella
1. **Conexión a Bases de Datos Externas por Cliente:**
   - La tabla `empresa` incluye campos `host`, `dbname_clnt`, etc. Se requiere confirmar si la plataforma moderna mantendrá conexiones externas dinámicas a bases de datos de clientes o si toda la operación se consolida en `dataella_dev`.
2. **Proveedor Real de SMS y WhatsApp:**
   - Para la Fase 3 se utilizará un mock de notificaciones. Se debe coordinar con el equipo técnico de Dataella las credenciales y contratos API de los proveedores oficiales (Twilio, Infobip, Meta WhatsApp Cloud API, etc.).
3. **Alcance de Encuestas y Landings Dinámicas:**
   - Validar si estos módulos entran en la primera versión productiva o si se prioriza el núcleo comercial y de proyectos.

### 8.2 Matriz de Riesgos Técnicos
| Riesgo | Probabilidad | Impacto | Mitigación |
| :--- | :--- | :--- | :--- |
| **Incompatibilidad de caracteres Latin1 heredados** | Media | Alto | Limpieza y conversión a `utf8mb4` durante la migración de datos históricos. |
| **Agotamiento de llamadas en pasarela SMS/WhatsApp** | Media | Medio | Throttling estricto de 60 segundos para reenvío y expiración de 5 minutos por código. |
| **Regresiones en lógica de órdenes de compra** | Baja | Alto | Suite de pruebas de feature dedicadas a casos de borde de vigencia de fechas. |
| **Contaminación de esquema por tablas `_bk`** | Baja | Medio | Aislamiento explícito de las 37 tablas temporales del dump SQL. |

---

*Fin del documento de arquitectura. No se ha modificado la base de datos ni se ha accedido a producción.*
