<script setup>
import { ref, computed } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import Icon from './Icon.vue';
import DashboardHero from './DashboardHero.vue';
import ModuleCard from './ModuleCard.vue';
import KanbanBoard from './KanbanBoard.vue';
import ModalAddSolution from './ModalAddSolution.vue';

const props = defineProps({
  initialModule: {
    type: String,
    default: 'dashboard',
  },
});

// Usuario autenticado compartido por Laravel vía Inertia
const page = usePage();
const authUser = computed(() => page.props.auth?.user ?? null);

// Iniciales del nombre para el avatar
const userInitials = computed(() => {
  const name = authUser.value?.name ?? '';
  return name
    .split(' ')
    .filter(Boolean)
    .slice(0, 2)
    .map((n) => n[0].toUpperCase())
    .join('');
});

// Nombre corto para mostrar en el header
const userName = computed(() => authUser.value?.name ?? 'Usuario');
const userEmail = computed(() => authUser.value?.email ?? '');
const isSupportUser = computed(() => authUser.value?.canOpenSupportSessions ?? false);
const isUserAdminPage = computed(() => page.url?.startsWith('/admin/users') ?? false);
const isCompanyAdminPage = computed(() => page.url?.startsWith('/admin/companies') ?? false);
const isContractAdminPage = computed(() => page.url?.includes('/contracts') ?? false);
const isUserAccessPage = computed(() => page.url?.includes('/user-access') ?? false);
const isSupportSessionsPage = computed(() => page.url?.startsWith('/support/sessions') ?? false);

const sections = [
  {
    label: 'ADMINISTRATIVO',
    items: [
      { label: 'Kanban Proyectos', icon: 'BriefcaseBusiness', key: 'kanban' },
    ],
  },
  {
    label: 'SISTEMA',
    items: [
      { label: 'Acciones', icon: 'ClipboardCheck', key: 'acciones' },
      { label: 'Categoría', icon: 'Tags', key: 'categoria' },
      { label: 'Cliente', icon: 'Building2', key: 'cliente' },
      { label: 'Catálogo', icon: 'Blocks', key: 'catalogo' },
      { label: 'cliente personalizado', icon: 'ContactRound', key: 'cliente-personalizado' },
      { label: 'Orden De Compra', icon: 'ShoppingCart', key: 'orden-de-compra' },
      { label: 'Dashboard', icon: 'LayoutDashboard', key: 'dashboard' },
      { label: 'Presupuesto', icon: 'FileText', key: 'presupuesto' },
      { label: 'Proyectos Dataella', icon: 'BriefcaseBusiness', key: 'proyectos-dataella' },
      { label: 'Reportes', icon: 'FileBarChart', key: 'reportes' },
      { label: 'Proyectos Configuración', icon: 'Settings2', key: 'proyectos-configuracion' },
    ],
  },
];
const navigationSections = computed(() => isSupportUser.value
  ? [...sections, {
      label: 'SOPORTE',
      items: [{ label: 'Accesos temporales', icon: 'Eye', key: 'support-sessions' }],
    }]
  : sections);

const collapsed = ref(false);
const mobileOpen = ref(false);
const active = ref(props.initialModule || 'dashboard');
const showAddModal = ref(false);
const userMenuOpen = ref(false);
const globalSearch = ref('');
const activeProjectTab = ref('Proyectos');

// Pinned solutions in dashboard
const pinnedSolutions = ref([
  { key: 'proyectos-dataella', label: 'Proyectos Dataella', icon: 'BriefcaseBusiness', badge: 'Activo' },
  { key: 'orden-de-compra', label: 'Orden De Compra', icon: 'ShoppingCart', badge: '3 vigentes' },
  { key: 'presupuesto', label: 'Presupuesto', icon: 'FileText', badge: 'Nuevo' },
  { key: 'kanban', label: 'Kanban Proyectos', icon: 'BriefcaseBusiness', badge: 'En curso' },
]);

const activeItem = computed(() => {
  return sections
    .flatMap((s) => s.items)
    .find((item) => (item.key ?? item.label) === active.value) || { label: 'Dashboard', key: 'dashboard' };
});

const activeLabel = computed(() => {
  if (isUserAdminPage.value) return 'Usuarios internos';
  if (isUserAccessPage.value) return 'Usuarios y accesos';
  if (isContractAdminPage.value) return 'Contratos y cobertura';
  if (isSupportSessionsPage.value) return 'Accesos temporales';
  if (isCompanyAdminPage.value) return 'Empresas';

  return activeItem.value.label;
});
const isDashboard = computed(() => active.value === 'dashboard'
  && !isUserAdminPage.value
  && !isCompanyAdminPage.value
  && !isUserAccessPage.value
  && !isContractAdminPage.value);

function navigate(key, label) {
  if (key === 'support-sessions') {
    router.visit('/support/sessions');
    return;
  }

  active.value = key;
  mobileOpen.value = false;
  userMenuOpen.value = false;
}

function handleLogout() {
  router.post('/logout');
}

// Module Fields Dictionary (from v0)
const moduleFields = {
  Acciones: ['Nombre en español', 'Nombre en ingles', 'Nombre en portugues', 'Observación'],
  Categoría: ['Nombre en español', 'Nombre en ingles', 'Nombre en portugues', 'Precio', 'Observación'],
  Cliente: ['NIT', 'Nombre', 'País', 'Ciudad', 'Teléfono', 'Prefijo', 'Dirección', 'Web', 'Prefactura', 'Tipo factura', 'Correo facturación', 'Descuento', 'Estado facturación', 'Estado comercial', 'Observación'],
  Catálogo: ['Nombre en español', 'Nombre en ingles', 'Nombre en portugues', 'Clasificación', 'Precio', 'Categoría', 'Tipo', 'Rango', 'Unidad medida', 'Observación'],
  'cliente personalizado': ['Cliente', 'Catálogo', 'Producto en español', 'Producto en portugues', 'Producto en ingles', 'Nombre personalizado', 'Solución', 'Acciones', 'Categoría', 'Tipo', 'Observación'],
  Usuario: ['Nombre', 'Apellido', 'Teléfono', 'Correo electrónico', 'Cliente', 'Productos', 'Acciones / Producto', 'Observación'],
  'Orden De Compra': ['Cliente', 'Productos', 'Valor', 'Fecha inicio', 'Fecha fin', 'Estado', 'Observación'],
  Presupuesto: ['Cliente', 'Nombre del presupuesto', 'Vigencia', 'Forma de pago', 'Cuotas', 'Descuento (%)', 'Subtotal', 'IVA (19%)', 'Total', 'Observación'],
  'Proyectos Dataella': ['Nombre del proyecto', 'Cliente / Empresa', 'Líder técnico', 'Presupuesto asignado', 'Fecha inicio', 'Fecha estimada fin', 'Estado', 'Observación'],
  'Proyectos Configuración': ['Proyecto', 'Vista / Plataforma', 'Pestaña', 'Menú', 'Entidad asociada', 'Estado', 'Observación'],
  Reportes: ['Tipo de reporte', 'Rango de fechas', 'Cliente / Empresa', 'Módulo', 'Formato de salida', 'Observación'],
};

// Demonstration Records
const recordNames = {
  Acciones: [
    { id: 1, name: 'listar', observation: 'Permite visualizar listas y catálogos', active: true },
    { id: 2, name: 'modificar', observation: 'Edición y actualización de registros', active: true },
    { id: 3, name: 'activar', observation: 'Cambio de estado activo/inactivo', active: true },
    { id: 4, name: 'administrar', observation: 'Acceso total de configuración', active: true },
  ],
  Categoría: [
    { id: 1, name: 'Sin Categoría', observation: 'Elementos generales sin clasificación', active: true },
    { id: 2, name: 'Soluciones estándar', observation: 'Módulos base de la plataforma BPM', active: true },
    { id: 3, name: 'Te Acompañamos', observation: 'Servicios de consultoría y soporte', active: true },
    { id: 4, name: 'Te Ofrecemos', observation: 'Módulos premium y extensiones', active: true },
  ],
  Cliente: [
    { id: 1, name: 'Euroetika S.A.S.', observation: 'Cliente corporativo farmacéutico', active: true },
    { id: 2, name: 'Redeban Multicolor', observation: 'Entidad financiera transaccional', active: true },
    { id: 3, name: 'Gerente de Negocios', observation: 'Empresa matriz administradora', active: true },
    { id: 4, name: 'Banco Comercial Corp', observation: 'Módulo de reportería activo', active: true },
  ],
  Catálogo: [
    { id: 1, name: 'Tracking 4x4 Comercial', observation: 'Módulo de analítica y pipeline comercial', active: true },
    { id: 2, name: 'Gestión de Oportunidades', observation: 'CRM para registro de cotizaciones', active: true },
    { id: 3, name: 'Encuestas Dinámicas', observation: 'Captura y tabulación de formularios', active: true },
    { id: 4, name: 'Landing Pages', observation: 'Páginas públicas de captación de leads', active: true },
  ],
  'cliente personalizado': [
    { id: 1, name: 'Euroetika - Tracking 4x4', observation: 'Vigencia anual activa', active: true },
    { id: 2, name: 'Redeban - Portal Entidades', observation: 'Conexión transaccional', active: true },
    { id: 3, name: 'Gerente - Tableros BI', observation: 'Configuración global', active: true },
  ],
  Usuario: [
    { id: 1, name: 'Ana Martínez', observation: 'Administradora principal del sistema', active: true },
    { id: 2, name: 'Carlos Mendoza', observation: 'Líder comercial y presupuestos', active: true },
    { id: 3, name: 'Jim Ramírez', observation: 'Ingeniero de soporte y proyectos', active: true },
    { id: 4, name: 'Joseph Caro', observation: 'Desarrollador y analista QA', active: true },
  ],
  'Orden De Compra': [
    { id: 1, name: 'OC-2026-001 (Euroetika)', observation: 'Vigente hasta 31/12/2026', active: true },
    { id: 2, name: 'OC-2026-002 (Redeban)', observation: 'Renovación semestral en proceso', active: true },
    { id: 3, name: 'OC-2026-003 (Banco Corp)', observation: 'Aprobada por gerencia', active: true },
  ],
  Presupuesto: [
    { id: 1, name: 'PRE-2026-01 (Modernización Dataella)', observation: 'Presupuesto base aprobado', active: true },
    { id: 2, name: 'PRE-2026-02 (Infraestructura Redeban)', observation: 'En revisión comercial', active: true },
    { id: 3, name: 'PRE-2026-03 (Consultoría Euroetika)', observation: 'Pendiente firma orden', active: true },
  ],
  'Proyectos Dataella': [
    { id: 1, name: 'Actualizacion_Dataella', observation: 'Migración a PHP 8.4, Laravel 13, Vue 3', active: true },
    { id: 2, name: 'PROYECTO_REUNION_EUROETIKA', observation: 'Seguimiento de actas e integración', active: true },
    { id: 3, name: 'Tableros - GerenteDeNegocios', observation: 'Dashboards directivos e indicadores', active: true },
    { id: 4, name: 'Portal Entidades - REDEBAN', observation: 'Gestión transaccional y usuarios', active: true },
  ],
  'Proyectos Configuración': [
    { id: 1, name: 'Euroetika - Vista Principal', observation: 'Pestañas dinámicas configuradas', active: true },
    { id: 2, name: 'Redeban - Menú Operativo', observation: 'Restricción por orden de compra', active: true },
  ],
  Reportes: [
    { id: 1, name: 'Reporte General de Órdenes de Compra', observation: 'Consolidado anual de vigencias', active: true },
    { id: 2, name: 'Reporte de Actividad y Logins 2FA', observation: 'Bitácora de seguridad mensual', active: true },
    { id: 3, name: 'Reporte de Presupuestos y Facturación', observation: 'Detalle financiero con IVA', active: true },
  ],
};

const currentFields = computed(() => {
  return moduleFields[activeLabel.value] ?? ['Cliente', 'Nombre', 'Estado', 'Observación'];
});

const currentItems = computed(() => {
  return recordNames[activeLabel.value] ?? [
    { id: 1, name: 'Registro de demostración', observation: 'Módulo parametrizado', active: true },
    { id: 2, name: 'Solución estándar', observation: 'Sin observación', active: true },
    { id: 3, name: 'Pendiente de revisión', observation: 'Validación en curso', active: true },
  ];
});

const hasForm = computed(() => {
  return (
    activeLabel.value !== 'Reportes' &&
    activeLabel.value !== 'Proyectos Configuración' &&
    activeLabel.value !== 'kanban'
  );
});

const isWide = computed(() => currentFields.value.length > 8);
</script>

<template>
  <div class="min-h-screen bg-[#ededed] text-[#222]">
    <!-- SIDEBAR -->
    <aside
      :class="[
        'fixed inset-y-0 left-0 z-40 flex flex-col border-r border-black bg-black text-white transition-all duration-300',
        collapsed ? 'w-[84px]' : 'w-[272px]',
        mobileOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'
      ]"
    >
      <!-- Sidebar Header / Brand -->
      <div class="flex h-[82px] items-center border-b border-white/10 px-5">
        <div class="flex min-w-0 items-center gap-3">
          <div
            class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[#19b6b1] text-[17px] font-black tracking-tight"
          >
            D<span class="text-[#102b46]">e</span>
          </div>
          <div v-if="!collapsed" class="min-w-0">
            <p class="truncate text-[17px] font-bold tracking-tight">DATAella</p>
            <p class="truncate text-[10px] font-medium uppercase tracking-[0.17em] text-[#8aa5bd]">
              {{ userName }}
            </p>
          </div>
        </div>
        <button
          type="button"
          aria-label="Cerrar menú móvil"
          class="ml-auto rounded-md p-1 text-[#8aa5bd] hover:bg-white/10 lg:hidden"
          @click="mobileOpen = false"
        >
          <Icon name="X" class="size-5" />
        </button>
      </div>

      <!-- Navigation Items -->
      <nav class="flex-1 overflow-y-auto px-3 py-5 [scrollbar-width:none] [-ms-overflow-style:none] [&::-webkit-scrollbar]:hidden">
        <div v-for="section in navigationSections" :key="section.label" class="mb-6">
          <p
            v-if="!collapsed"
            class="mb-2 px-3 text-[10px] font-bold uppercase tracking-[0.15em] text-[#7795ad]"
          >
            {{ section.label }}
          </p>
          <div class="flex flex-col gap-1">
            <button
              v-for="item in section.items"
              :key="item.label"
              type="button"
              :title="collapsed ? item.label : undefined"
              @click="navigate(item.key ?? item.label, item.label)"
              :class="[
                'group flex min-h-10 w-full items-center gap-3 rounded-lg px-3 text-left text-[13px] font-medium transition-colors',
                active === (item.key ?? item.label)
                  ? 'bg-[#1c4d6f] text-white shadow-sm'
                  : 'text-[#b6c8d7] hover:bg-white/10 hover:text-white',
                collapsed && 'justify-center px-0'
              ]"
            >
              <Icon
                :name="item.icon"
                :class="[
                  'size-[17px] shrink-0',
                  active === (item.key ?? item.label)
                    ? 'text-[#4ce0d3]'
                    : 'text-[#83a2b9] group-hover:text-[#d5e9f1]'
                ]"
              />
              <span v-if="!collapsed" class="min-w-0 flex-1 truncate">
                {{ item.label }}
              </span>
            </button>
          </div>
        </div>
        <Link
          v-if="authUser?.canManageDataellaUsers"
          href="/admin/users"
          :title="collapsed ? 'Usuarios internos' : undefined"
          :class="[
            'group mt-2 flex min-h-10 w-full items-center gap-3 rounded-lg px-3 text-left text-[13px] font-medium transition-colors',
            isUserAdminPage
              ? 'bg-[#1c4d6f] text-white shadow-sm'
              : 'text-[#b6c8d7] hover:bg-white/10 hover:text-white',
            collapsed && 'justify-center px-0'
          ]"
          @click="mobileOpen = false"
        >
          <Icon
            name="UsersRound"
            :class="[
              'size-[17px] shrink-0',
              isUserAdminPage ? 'text-[#4ce0d3]' : 'text-[#83a2b9] group-hover:text-[#d5e9f1]'
            ]"
          />
          <span v-if="!collapsed" class="min-w-0 flex-1 truncate">Usuarios internos</span>
        </Link>
        <Link
          v-if="authUser?.canViewCompanies"
          href="/admin/companies"
          :title="collapsed ? 'Empresas' : undefined"
          :class="[
            'group mt-2 flex min-h-10 w-full items-center gap-3 rounded-lg px-3 text-left text-[13px] font-medium transition-colors',
            isCompanyAdminPage
              ? 'bg-[#1c4d6f] text-white shadow-sm'
              : 'text-[#b6c8d7] hover:bg-white/10 hover:text-white',
            collapsed && 'justify-center px-0'
          ]"
          @click="mobileOpen = false"
        >
          <Icon
            name="Building2"
            :class="[
              'size-[17px] shrink-0',
              isCompanyAdminPage ? 'text-[#4ce0d3]' : 'text-[#83a2b9] group-hover:text-[#d5e9f1]'
            ]"
          />
          <span v-if="!collapsed" class="min-w-0 flex-1 truncate">Empresas</span>
        </Link>
        <Link
          v-if="authUser?.canManageUserAssignments && authUser?.companyId"
          :href="`/admin/companies/${authUser.companyId}/user-access`"
          :title="collapsed ? 'Usuarios y accesos' : undefined"
          :class="[
            'group mt-2 flex min-h-10 w-full items-center gap-3 rounded-lg px-3 text-left text-[13px] font-medium transition-colors',
            isUserAccessPage
              ? 'bg-[#1c4d6f] text-white shadow-sm'
              : 'text-[#b6c8d7] hover:bg-white/10 hover:text-white',
            collapsed && 'justify-center px-0'
          ]"
        >
          <Icon
            name="Users"
            :class="[
              'size-[17px] shrink-0',
              isUserAccessPage ? 'text-[#4ce0d3]' : 'text-[#83a2b9] group-hover:text-[#d5e9f1]'
            ]"
          />
          <span v-if="!collapsed" class="min-w-0 flex-1 truncate">Usuarios y accesos</span>
        </Link>
      </nav>

      <!-- Sidebar Footer -->
      <div class="border-t border-white/10 p-3">
        <button
          type="button"
          @click="collapsed = !collapsed"
          class="flex h-10 w-full items-center justify-center gap-2 rounded-lg text-xs font-medium text-[#9bb2c5] hover:bg-white/10 hover:text-white transition"
        >
          <Icon :name="collapsed ? 'PanelLeftOpen' : 'PanelLeftClose'" class="size-4" />
          <span v-if="!collapsed">Contraer menú</span>
        </button>

        <button
          type="button"
          @click="handleLogout"
          :class="[
            'mt-1 flex h-10 w-full items-center justify-center gap-2 rounded-lg text-xs font-medium text-[#d6a4a4] hover:bg-[#790000]/30 hover:text-white transition',
            collapsed && 'px-0'
          ]"
        >
          <Icon name="LogOut" class="size-4" />
          <span v-if="!collapsed">Cerrar sesión</span>
        </button>
      </div>
    </aside>

    <!-- Mobile Overlay -->
    <div
      v-if="mobileOpen"
      @click="mobileOpen = false"
      class="fixed inset-0 z-30 bg-black/50 backdrop-blur-xs lg:hidden"
    />

    <!-- MAIN WRAPPER -->
    <div
      :class="[
        'min-h-screen transition-[padding] duration-300',
        collapsed ? 'lg:pl-[84px]' : 'lg:pl-[272px]'
      ]"
    >
      <!-- HEADER -->
      <header class="sticky top-0 z-30 flex h-[82px] items-center justify-between gap-4 border-b border-[#e3e3e3] bg-white px-4 backdrop-blur-md sm:px-7">
        <div class="flex min-w-0 items-center gap-3">
          <button
            type="button"
            aria-label="Abrir menú móvil"
            class="rounded-lg p-2 text-[#547089] hover:bg-slate-100 lg:hidden"
            @click="mobileOpen = true"
          >
            <Icon name="Menu" class="size-5" />
          </button>

          <div class="min-w-0">
            <!-- Breadcrumbs -->
            <div class="mb-1 hidden items-center gap-2 text-[11px] font-medium text-[#7790a5] sm:flex">
              <button
                type="button"
                @click="navigate('dashboard', 'Dashboard')"
                class="transition-colors hover:text-[#790000]"
              >
                DATAella
              </button>
              <Icon name="ChevronRight" class="size-3 text-[#94a3b8]" />
              <button
                type="button"
                @click="navigate('dashboard', 'Dashboard')"
                class="transition-colors hover:text-[#790000]"
              >
                Inicio
              </button>
              <template v-if="!isDashboard">
                <Icon name="ChevronRight" class="size-3 text-[#94a3b8]" />
                <span class="font-semibold text-[#790000]">{{ activeLabel }}</span>
              </template>
            </div>

            <!-- Page Title -->
            <h1 class="truncate text-xl font-bold tracking-tight text-[#17314d] sm:text-2xl">
              {{ isDashboard ? 'Inicio' : activeLabel }}
            </h1>
          </div>
        </div>

        <!-- Header Actions -->
        <div class="flex items-center gap-2 sm:gap-4">
          <!-- Search box -->
          <div class="hidden w-56 items-center gap-2 rounded-lg border border-[#dce6ef] bg-[#fcfdfe] px-3 py-2 text-xs text-[#89a0b1] md:flex focus-within:border-[#790000]">
            <Icon name="Search" class="size-4 shrink-0 text-[#89a0b1]" />
            <input
              v-model="globalSearch"
              type="text"
              placeholder="Buscar en DATAella..."
              class="w-full bg-transparent text-xs text-[#334155] placeholder:text-[#89a0b1] focus:outline-none"
            />
            <kbd class="ml-auto rounded border border-[#dce6ef] bg-white px-1.5 py-0.5 text-[10px] text-[#94a3b8]">⌘K</kbd>
          </div>

          <!-- Help Button -->
          <button
            type="button"
            aria-label="Ayuda del sistema"
            title="Ayuda del sistema"
            class="hidden rounded-lg p-2.5 text-[#68839a] hover:bg-[#f6f8fb] sm:block transition"
          >
            <Icon name="CircleHelp" class="size-[19px]" />
          </button>

          <!-- Notifications -->
          <button
            type="button"
            aria-label="Notificaciones"
            title="Notificaciones"
            class="relative rounded-lg p-2.5 text-[#68839a] hover:bg-[#f6f8fb] transition"
          >
            <Icon name="Bell" class="size-[19px]" />
            <span class="absolute right-2 top-2 size-2 rounded-full bg-[#f0786b] ring-2 ring-white" />
          </button>

          <!-- User Profile -->
          <div class="relative flex items-center gap-2 border-l border-[#dce6ef] pl-2 sm:pl-4">
            <div
              class="flex size-9 items-center justify-center rounded-full bg-[#d9f4f1] text-xs font-bold text-[#147f7b] shadow-xs"
            >
              {{ userInitials || 'U' }}
            </div>
            <div class="hidden text-right sm:block">
              <p class="text-xs font-semibold text-[#264762]">{{ userName }}</p>
              <p class="text-[10px] text-[#7f97aa]">{{ userEmail }}</p>
            </div>

            <div class="relative">
              <button
                type="button"
                aria-label="Menú de usuario"
                @click="userMenuOpen = !userMenuOpen"
                class="rounded-md p-1.5 text-[#7d96a8] transition-colors hover:bg-[#f5e6e6] hover:text-[#790000]"
              >
                <Icon name="ChevronDown" class="size-4" />
              </button>

              <!-- Dropdown -->
              <div
                v-if="userMenuOpen"
                class="absolute right-0 top-full mt-2 w-48 rounded-sm border border-[#e2e8f0] bg-white p-1 text-xs shadow-xl z-50"
              >
                <div class="border-b border-[#f1f5f9] px-3 py-2 text-[#64748b]">
                  <p class="font-bold text-[#1e293b]">{{ userEmail }}</p>
                </div>
                <Link
                  href="/perfil/telefono"
                  class="flex w-full items-center gap-2 rounded px-3 py-2 text-left font-medium text-[#264762] hover:bg-slate-50"
                  @click="userMenuOpen = false"
                >
                  Teléfono y SMS
                </Link>
                <button
                  type="button"
                  @click="handleLogout"
                  class="flex w-full items-center gap-2 rounded px-3 py-2 text-left font-medium text-[#dc2626] hover:bg-rose-50"
                >
                  <Icon name="LogOut" class="size-3.5" />
                  Cerrar sesión
                </button>
              </div>
            </div>
          </div>
        </div>
      </header>

      <!-- MAIN CONTENT -->
      <main class="mx-auto max-w-[1500px] p-4 sm:p-7">
        <!-- 1. DASHBOARD VIEW -->
        <DashboardHero
          v-if="isDashboard"
          :pinned-solutions="pinnedSolutions"
          @navigate="navigate"
          @add-solution="showAddModal = true"
        />

        <!-- 2. KANBAN PROYECTOS VIEW -->
        <KanbanBoard
          v-else-if="active === 'kanban'"
        />

        <!-- 3. OTHER BUSINESS MODULES -->
        <div v-else class="flex flex-col gap-6 text-[#45566a]">
          <!-- Sub-tabs bar for Proyectos Dataella -->
          <div
            v-if="activeLabel === 'Proyectos Dataella'"
            class="flex items-center justify-center gap-1 rounded-sm bg-[#790000] p-2 text-[11px] font-bold uppercase text-white shadow-sm overflow-x-auto"
          >
            <button
              v-for="tab in ['Proyectos', 'Requerimientos', 'Diagrama de procesos', 'Proyector']"
              :key="tab"
              type="button"
              @click="activeProjectTab = tab"
              :class="[
                'rounded px-6 py-2.5 transition',
                activeProjectTab === tab ? 'bg-white/20 text-white shadow-inner font-extrabold' : 'text-white/80 hover:bg-white/10 hover:text-white'
              ]"
            >
              {{ tab }}
            </button>
          </div>

          <!-- Form Card -->
          <ModuleCard
            v-if="hasForm"
            :title="activeLabel === 'Proyectos Dataella' ? 'Lista de proyectos' : activeLabel === 'Orden De Compra' ? 'Orden de compra' : 'Registro y edición'"
            :fields="currentFields"
            :wide="isWide"
          />

          <!-- Records Table Card -->
          <ModuleCard
            :title="
              activeLabel === 'Reportes' ? 'Reportes' :
              activeLabel === 'Proyectos Configuración' ? 'Lista de entidades' :
              activeLabel === 'Proyectos Dataella' ? 'Lista de proyectos' :
              activeLabel === 'Orden De Compra' ? 'Listar orden' : 'Lista de registros'
            "
            :items="currentItems"
            :is-table="true"
          />
        </div>
      </main>
    </div>

    <!-- Pinned Solutions Modal -->
    <ModalAddSolution
      :is-open="showAddModal"
      :currently-pinned="pinnedSolutions"
      @close="showAddModal = false"
      @update-pinned="pinnedSolutions = $event"
    />
  </div>
</template>
