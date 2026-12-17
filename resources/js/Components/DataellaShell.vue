<script setup>
import { computed, onMounted, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import DashboardHero from './DashboardHero.vue';
import Icon from './Icon.vue';
import ModalAddSolution from './ModalAddSolution.vue';
import UrlShortenerDemo from './UrlShortenerDemo.vue';

const props = defineProps({
  moduleCatalog: {
    type: Array,
    default: () => [],
  },
  activeModule: {
    type: String,
    default: 'dashboard',
  },
  moduleName: {
    type: String,
    default: '',
  },
});

const page = usePage();
const authUser = computed(() => page.props.auth?.user ?? null);
const moduleCatalog = computed(() => props.moduleCatalog.length
  ? props.moduleCatalog
  : page.props.moduleCatalog ?? []);
const hasGlobalModuleAccess = computed(() => authUser.value?.canConfigurePlatform === true);
const hasCatalogAccess = computed(() => authUser.value?.canManageCatalog === true);
const hasClientAccess = computed(() => authUser.value?.canViewCompanies === true);
const hasClientProductAccess = computed(() => authUser.value?.canManageClientProducts === true);
const hasBudgetAccess = computed(() => authUser.value?.canManageBudgets === true);
const userName = computed(() => authUser.value?.name ?? 'Usuario');
const userEmail = computed(() => authUser.value?.email ?? '');
const hasProjectManagementAccess = computed(() => authUser.value?.canManageProjects === true);
const hasProjectReportAccess = computed(() => authUser.value?.canViewProjectReports === true);
const isSupportUser = computed(() => authUser.value?.canOpenSupportSessions ?? false);
const isCompanyAdministrator = computed(() => authUser.value?.globalRoleCode === 'company_administrator');
const addSolutionOpen = ref(false);
const pinnedModuleCodes = ref([]);
const pinnedPreferenceError = ref('');
const hasAdminAccess = computed(() => Boolean(
  authUser.value?.canConfigurePlatform
    || authUser.value?.canManageDataellaUsers
    || authUser.value?.canViewCompanies
    || (authUser.value?.canManageUserAssignments && authUser.value?.companyId)
    || isSupportUser.value,
));

const legacySections = [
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
      { label: 'Cliente personalizado', icon: 'ContactRound', key: 'cliente-personalizado' },
      { label: 'Orden de compra', icon: 'ShoppingCart', key: 'orden-de-compra' },
      { label: 'Presupuesto', icon: 'FileText', key: 'presupuesto' },
      { label: 'Proyectos Dataella', icon: 'BriefcaseBusiness', key: 'proyectos-dataella' },
      { label: 'Reportes', icon: 'FileBarChart', key: 'reportes' },
      { label: 'Proyectos Configuración', icon: 'Settings2', key: 'proyectos-configuracion' },
    ],
  },
];

const legacyModules = legacySections.flatMap((section) => section.items);
const legacyModuleCodes = new Set(legacyModules.map((module) => module.key));
const catalogAdminModuleCodes = new Set(['acciones', 'categoria', 'catalogo']);

function hasDirectModuleAccess(key) {
  return (hasCatalogAccess.value && catalogAdminModuleCodes.has(key))
    || (key === 'cliente' && hasClientAccess.value)
    || (key === 'cliente-personalizado' && hasClientProductAccess.value)
    || (key === 'presupuesto' && hasBudgetAccess.value)
    || (['kanban', 'proyectos-dataella'].includes(key)
      && (hasProjectManagementAccess.value
        || moduleCatalog.value.some((module) => module.code === 'proyectos-dataella' && module.isAvailable)))
    || (key === 'reportes' && hasProjectReportAccess.value)
    || (key === 'proyectos-configuracion' && hasProjectManagementAccess.value);
}

const catalogByCode = computed(() => new Map(
  moduleCatalog.value.map((module) => [module.code, module]),
));
const availableModuleCodes = computed(() => new Set(
  moduleCatalog.value
    .filter((module) => module.isAvailable)
    .map((module) => module.code),
));
const additionalModules = computed(() => moduleCatalog.value
  .filter((module) => !legacyModuleCodes.has(module.code) && module.code !== 'dashboard')
  .map((module) => ({
    label: module.name,
    icon: 'Blocks',
    key: module.code,
  })));
const moduleCards = computed(() => [
  ...legacyModules.map((legacyModule) => {
    const catalogModule = catalogByCode.value.get(legacyModule.key);

    return {
      code: legacyModule.key,
      label: catalogModule?.name ?? legacyModule.label,
      icon: legacyModule.icon,
      isConfigured: hasDirectModuleAccess(legacyModule.key)
        || catalogModule !== undefined
        || hasGlobalModuleAccess.value,
      isActive: hasDirectModuleAccess(legacyModule.key)
        || (catalogModule?.isActive ?? hasGlobalModuleAccess.value),
      isAvailable: hasDirectModuleAccess(legacyModule.key)
        || (hasGlobalModuleAccess.value
        ? catalogModule?.isActive ?? true
        : catalogModule?.isAvailable === true),
    };
  }),
  ...moduleCatalog.value
    .filter((module) => !legacyModuleCodes.has(module.code) && module.code !== 'dashboard')
    .map((module) => ({
      code: module.code,
      label: module.name,
      icon: 'Blocks',
      isConfigured: true,
      isActive: module.isActive === true,
      isAvailable: hasGlobalModuleAccess.value
        ? module.isActive === true
        : module.isAvailable === true,
    })),
]);
const availableSolutions = computed(() => moduleCards.value
  .filter((module) => module.isAvailable)
  .map((module) => ({
    key: module.code,
    label: module.label,
    icon: module.icon,
    badge: 'Disponible',
  })));
const pinnedSolutions = computed(() => availableSolutions.value
  .filter((module) => pinnedModuleCodes.value.includes(module.key)));
const moduleByPage = {
  'Catalogo/Index': 'catalogo',
  'Admin/Actions/Index': 'acciones',
  'Admin/Categories/Index': 'categoria',
  'Admin/Products/Index': 'catalogo',
  'Admin/Companies/Index': 'cliente',
  'Admin/Companies/Create': 'cliente',
  'Admin/Companies/Show': 'cliente',
  'Admin/Companies/Users': 'usuario',
  'Admin/Companies/UserAccess': 'usuario',
  'Admin/Companies/UserDirectory': 'usuario',
  'Admin/Companies/SupportSessions': 'support-sessions',
  'Admin/CompanyProducts/Directory': 'cliente-personalizado',
  'Admin/CompanyProducts/Index': 'cliente-personalizado',
  'Admin/CompanyContacts/Index': 'usuario',
  'Presupuestos/Index': 'presupuesto',
  'Presupuestos/Create': 'presupuesto',
  'Presupuestos/Show': 'presupuesto',
  'Projects/Index': 'proyectos-dataella',
  'Projects/Show': 'proyectos-dataella',
  'Projects/Configuration': 'proyectos-configuracion',
  'Projects/Reports': 'reportes',
};
const titleByPage = {
  'Catalogo/Index': 'Catálogo y productos',
  'Admin/Actions/Index': 'Acciones',
  'Admin/Categories/Index': 'Categoría',
  'Admin/Products/Index': 'Catálogo',
  'Admin/Companies/Index': 'Clientes y empresas',
  'Admin/Companies/Create': 'Crear empresa',
  'Admin/Companies/Show': 'Empresa',
  'Admin/CompanyProducts/Directory': 'Cliente personalizado',
  'Admin/CompanyProducts/Index': 'Cliente personalizado',
  'Admin/CompanyContacts/Index': 'Usuarios del cliente',
  'Admin/Companies/UserAccess': 'Usuarios y asignaciones',
  'Admin/Companies/Users': 'Usuarios y roles de empresa',
  'Admin/Companies/SupportSessions': 'Accesos temporales de soporte',
  'Admin/Contracts/Index': 'Contratos',
  'Admin/Contracts/Show': 'Contrato',
  'Admin/Rbac/Catalog': 'Configuración RBAC',
  'Admin/Users/Index': 'Usuarios DATAella',
  'Admin/Users/Show': 'Usuario DATAella',
  'Admin/Users/Access': 'Accesos de usuario',
  'Presupuestos/Index': 'Presupuestos',
  'Presupuestos/Create': 'Crear presupuesto',
  'Presupuestos/Show': 'Detalle presupuesto',
  'Projects/Index': 'Proyectos Dataella',
  'Projects/Show': 'Detalle del proyecto',
  'Projects/Configuration': 'Proyectos Configuración',
  'Projects/Reports': 'Reportes de proyectos',
};
const currentActiveModule = computed(() => {
  if (props.activeModule !== 'dashboard') {
    return props.activeModule;
  }

  return page.component === 'Inicio'
    ? 'dashboard'
    : moduleByPage[page.component] ?? '';
});
const shellTitle = computed(() => props.moduleName
  || titleByPage[page.component]
  || (currentActiveModule.value === 'dashboard' ? 'Dashboard' : 'DATAella'));

const navigationSections = computed(() => [
  {
    label: 'INICIO',
    items: [{ label: 'Dashboard', icon: 'LayoutDashboard', key: 'dashboard' }],
  },
  ...legacySections
    .map((section) => ({
      ...section,
      items: section.items.filter((item) => canOpenNavigationItem(item.key)),
    }))
    .filter((section) => section.items.length > 0),
  ...(additionalModules.value.filter((module) => canOpenNavigationItem(module.key)).length
    ? [{
        label: 'OTROS MÓDULOS',
        items: additionalModules.value.filter((module) => canOpenNavigationItem(module.key)),
      }]
    : []),
  ...(isSupportUser.value
    ? [{
        label: 'SOPORTE',
        items: [{ label: 'Accesos temporales', icon: 'Eye', key: 'support-sessions' }],
      }]
    : []),
]);

const collapsed = ref(false);
const mobileOpen = ref(false);
const userMenuOpen = ref(false);
const userInitials = computed(() => userName.value
  .split(' ')
  .filter(Boolean)
  .slice(0, 2)
  .map((part) => part[0].toUpperCase())
  .join(''));

function canOpenNavigationItem(key) {
  if (key === 'dashboard') {
    return true;
  }

  if (hasDirectModuleAccess(key)) {
    return true;
  }

  if (key === 'support-sessions') {
    return isSupportUser.value;
  }

  if (hasGlobalModuleAccess.value) {
    const module = catalogByCode.value.get(key);

    return module ? module.isActive : legacyModuleCodes.has(key);
  }

  return availableModuleCodes.value.has(key);
}

function isModuleConfigured(key) {
  if (hasDirectModuleAccess(key)) {
    return true;
  }

  return catalogByCode.value.has(key)
    || (hasGlobalModuleAccess.value && legacyModuleCodes.has(key));
}

function isModuleActive(key) {
  if (hasDirectModuleAccess(key)) {
    return true;
  }

  const module = catalogByCode.value.get(key);

  return module ? module.isActive : hasGlobalModuleAccess.value && legacyModuleCodes.has(key);
}

function navigate(key) {
  mobileOpen.value = false;
  userMenuOpen.value = false;

  if (key === 'dashboard') {
    router.visit('/');
    return;
  }

  if (key === 'support-sessions' && isSupportUser.value) {
    router.visit('/support/sessions');
    return;
  }

  const projectRoutes = {
    kanban: '/projects',
    'proyectos-dataella': '/projects',
    'proyectos-configuracion': '/project-configurations',
    reportes: '/project-reports',
  };

  if (projectRoutes[key] && canOpenNavigationItem(key)) {
    router.visit(projectRoutes[key]);
    return;
  }

  if (canOpenNavigationItem(key)) {
    router.visit(`/modulo/${encodeURIComponent(key)}`);
  }
}

function handleLogout() {
  router.post('/logout');
}

function loadPinnedSolutions() {
  const storageKey = `dataella:pinned-modules:${authUser.value?.id ?? 'guest'}`;
  let stored;

  try {
    stored = window.localStorage.getItem(storageKey);
  } catch (error) {
    pinnedPreferenceError.value = 'No se pudieron leer tus soluciones favoritas en este navegador.';
    console.error('No fue posible leer las soluciones favoritas.', error);
    return;
  }

  if (!stored) {
    return;
  }

  try {
    const savedCodes = JSON.parse(stored);

    if (!Array.isArray(savedCodes)) {
      pinnedPreferenceError.value = 'La lista local de soluciones favoritas no tiene un formato válido.';
      return;
    }

    const availableCodes = new Set(availableSolutions.value.map((module) => module.key));
    pinnedModuleCodes.value = savedCodes.filter((code) => typeof code === 'string' && availableCodes.has(code));
  } catch (error) {
    pinnedPreferenceError.value = 'No se pudieron cargar tus soluciones favoritas guardadas.';
    console.error('No fue posible interpretar las soluciones favoritas guardadas.', error);
  }
}

function updatePinnedSolutions(modules) {
  const availableCodes = new Set(availableSolutions.value.map((module) => module.key));
  const codes = modules
    .map((module) => module.key)
    .filter((code) => availableCodes.has(code));
  const storageKey = `dataella:pinned-modules:${authUser.value?.id ?? 'guest'}`;

  pinnedModuleCodes.value = codes;
  pinnedPreferenceError.value = '';

  try {
    window.localStorage.setItem(storageKey, JSON.stringify(codes));
  } catch (error) {
    pinnedPreferenceError.value = 'No se pudieron guardar tus soluciones favoritas en este navegador.';
    console.error('No fue posible guardar las soluciones favoritas.', error);
  }
}

onMounted(loadPinnedSolutions);
</script>

<template>
  <div class="min-h-screen bg-[#ededed] text-[#222]">
    <aside
      :class="[
        'fixed inset-y-0 left-0 z-40 flex flex-col border-r border-black bg-black text-white transition-all duration-300',
        collapsed ? 'w-[84px]' : 'w-[272px]',
        mobileOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'
      ]"
    >
      <div class="flex h-[82px] items-center border-b border-white/10 px-5">
        <div class="flex min-w-0 items-center gap-3">
          <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[#19b6b1] text-[17px] font-black tracking-tight">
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
              :key="item.key"
              type="button"
              :title="!canOpenNavigationItem(item.key)
                ? (!isModuleConfigured(item.key)
                  ? 'Pendiente de configuración RBAC'
                  : (isModuleActive(item.key) ? 'Bloqueado: requiere acceso vigente' : 'Módulo inactivo'))
                : (collapsed ? item.label : undefined)"
              :disabled="!canOpenNavigationItem(item.key)"
              :aria-disabled="!canOpenNavigationItem(item.key)"
              @click="navigate(item.key)"
              :class="[
                'group flex min-h-10 w-full items-center gap-3 rounded-lg px-3 text-left text-[13px] font-medium transition-colors',
                item.key === currentActiveModule
                  ? 'bg-[#1c4d6f] text-white shadow-sm'
                  : 'text-[#b6c8d7] hover:bg-white/10 hover:text-white',
                !canOpenNavigationItem(item.key) && 'cursor-not-allowed opacity-60 hover:bg-transparent hover:text-[#b6c8d7]',
                collapsed && 'justify-center px-0'
              ]"
            >
              <Icon
                :name="canOpenNavigationItem(item.key) ? item.icon : 'LockKeyhole'"
                :class="[
                  'size-[17px] shrink-0',
                  item.key === 'dashboard' ? 'text-[#4ce0d3]' : 'text-[#83a2b9]'
                ]"
              />
              <span v-if="!collapsed" class="min-w-0 flex-1 truncate">
                {{ item.label }}
              </span>
              <Icon
                v-if="!canOpenNavigationItem(item.key) && !collapsed"
                name="LockKeyhole"
                class="size-3.5 shrink-0 text-[#7795ad]"
              />
            </button>
          </div>
        </div>

        <p v-if="!collapsed && hasAdminAccess" class="mb-2 mt-7 px-3 text-[10px] font-bold uppercase tracking-[0.15em] text-[#7795ad]">
          ADMINISTRACIÓN
        </p>
        <Link
          v-if="authUser?.canConfigurePlatform"
          href="/admin/rbac/catalog"
          class="mt-1 flex min-h-10 w-full items-center gap-3 rounded-lg px-3 text-left text-[13px] font-medium text-[#b6c8d7] transition-colors hover:bg-white/10 hover:text-white"
          :class="collapsed && 'justify-center px-0'"
          @click="mobileOpen = false"
        >
          <Icon name="Settings2" class="size-[17px] shrink-0 text-[#83a2b9]" />
          <span v-if="!collapsed" class="min-w-0 flex-1 truncate">Configuración RBAC</span>
        </Link>
        <Link
          v-if="authUser?.canManageDataellaUsers"
          href="/admin/users"
          class="mt-1 flex min-h-10 w-full items-center gap-3 rounded-lg px-3 text-left text-[13px] font-medium text-[#b6c8d7] transition-colors hover:bg-white/10 hover:text-white"
          :class="collapsed && 'justify-center px-0'"
          @click="mobileOpen = false"
        >
          <Icon name="UsersRound" class="size-[17px] shrink-0 text-[#83a2b9]" />
          <span v-if="!collapsed" class="min-w-0 flex-1 truncate">Usuarios DATAella</span>
        </Link>
        <Link
          v-if="authUser?.canManageCatalog"
          href="/catalogo"
          class="mt-1 flex min-h-10 w-full items-center gap-3 rounded-lg px-3 text-left text-[13px] font-medium text-[#b6c8d7] transition-colors hover:bg-white/10 hover:text-white"
          :class="collapsed && 'justify-center px-0'"
          @click="mobileOpen = false"
        >
          <Icon name="Blocks" class="size-[17px] shrink-0 text-[#83a2b9]" />
          <span v-if="!collapsed" class="min-w-0 flex-1 truncate">Catálogo y productos</span>
        </Link>
        <Link
          v-if="authUser?.canViewCompanies"
          href="/admin/companies"
          class="mt-1 flex min-h-10 w-full items-center gap-3 rounded-lg px-3 text-left text-[13px] font-medium text-[#b6c8d7] transition-colors hover:bg-white/10 hover:text-white"
          :class="collapsed && 'justify-center px-0'"
          @click="mobileOpen = false"
        >
          <Icon name="Building2" class="size-[17px] shrink-0 text-[#83a2b9]" />
          <span v-if="!collapsed" class="min-w-0 flex-1 truncate">Empresas, contratos y cobertura</span>
        </Link>
        <Link
          v-if="authUser?.canManageCompanyDirectory"
          href="/admin/company-users"
          class="mt-1 flex min-h-10 w-full items-center gap-3 rounded-lg px-3 text-left text-[13px] font-medium text-[#b6c8d7] transition-colors hover:bg-white/10 hover:text-white"
          :class="collapsed && 'justify-center px-0'"
          @click="mobileOpen = false"
        >
          <Icon name="UsersRound" class="size-[17px] shrink-0 text-[#83a2b9]" />
          <span v-if="!collapsed" class="min-w-0 flex-1 truncate">Usuarios y roles por empresa</span>
        </Link>
        <Link
          v-if="authUser?.canManageUserAssignments && authUser?.companyId && !isCompanyAdministrator"
          :href="`/admin/companies/${authUser.companyId}/user-access`"
          class="mt-1 flex min-h-10 w-full items-center gap-3 rounded-lg px-3 text-left text-[13px] font-medium text-[#b6c8d7] transition-colors hover:bg-white/10 hover:text-white"
          :class="collapsed && 'justify-center px-0'"
          @click="mobileOpen = false"
        >
          <Icon name="Users" class="size-[17px] shrink-0 text-[#83a2b9]" />
          <span v-if="!collapsed" class="min-w-0 flex-1 truncate">Usuarios y asignaciones</span>
        </Link>
        <Link
          v-if="authUser?.canManageUserAssignments && authUser?.companyId"
          :href="`/admin/companies/${authUser.companyId}/users`"
          class="mt-1 flex min-h-10 w-full items-center gap-3 rounded-lg px-3 text-left text-[13px] font-medium text-[#b6c8d7] transition-colors hover:bg-white/10 hover:text-white"
          :class="collapsed && 'justify-center px-0'"
          @click="mobileOpen = false"
        >
          <Icon name="UsersRound" class="size-[17px] shrink-0 text-[#83a2b9]" />
          <span v-if="!collapsed" class="min-w-0 flex-1 truncate">Usuarios y roles de empresa</span>
        </Link>
        <Link
          v-if="authUser?.canManageFunctionalUsers && authUser?.companyId && !isCompanyAdministrator"
          :href="`/admin/companies/${authUser.companyId}/functional-users`"
          class="mt-1 flex min-h-10 w-full items-center gap-3 rounded-lg px-3 text-left text-[13px] font-medium text-[#b6c8d7] transition-colors hover:bg-white/10 hover:text-white"
          :class="collapsed && 'justify-center px-0'"
          @click="mobileOpen = false"
        >
          <Icon name="UsersRound" class="size-[17px] shrink-0 text-[#83a2b9]" />
          <span v-if="!collapsed" class="min-w-0 flex-1 truncate">Usuarios funcionales</span>
        </Link>
        <Link
          v-if="authUser?.canOpenSupportSessions"
          href="/support/sessions"
          class="mt-1 flex min-h-10 w-full items-center gap-3 rounded-lg px-3 text-left text-[13px] font-medium text-[#b6c8d7] transition-colors hover:bg-white/10 hover:text-white"
          :class="collapsed && 'justify-center px-0'"
          @click="mobileOpen = false"
        >
          <Icon name="Eye" class="size-[17px] shrink-0 text-[#83a2b9]" />
          <span v-if="!collapsed" class="min-w-0 flex-1 truncate">Accesos temporales</span>
        </Link>
      </nav>

      <div class="border-t border-white/10 p-3">
        <button
          type="button"
          @click="collapsed = !collapsed"
          class="flex h-10 w-full items-center justify-center gap-2 rounded-lg text-xs font-medium text-[#9bb2c5] transition hover:bg-white/10 hover:text-white"
        >
          <Icon :name="collapsed ? 'PanelLeftOpen' : 'PanelLeftClose'" class="size-4" />
          <span v-if="!collapsed">Contraer menú</span>
        </button>
        <button
          type="button"
          @click="handleLogout"
          :class="[
            'mt-1 flex h-10 w-full items-center justify-center gap-2 rounded-lg text-xs font-medium text-[#d6a4a4] transition hover:bg-[#790000]/30 hover:text-white',
            collapsed && 'px-0'
          ]"
        >
          <Icon name="LogOut" class="size-4" />
          <span v-if="!collapsed">Cerrar sesión</span>
        </button>
      </div>
    </aside>

    <div
      v-if="mobileOpen"
      class="fixed inset-0 z-30 bg-black/50 backdrop-blur-xs lg:hidden"
      @click="mobileOpen = false"
    />

    <div :class="['min-h-screen transition-[padding] duration-300', collapsed ? 'lg:pl-[84px]' : 'lg:pl-[272px]']">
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
          <div>
            <p class="mb-1 hidden items-center gap-2 text-[11px] font-medium text-[#7790a5] sm:flex">
              DATAella <Icon name="ChevronRight" class="size-3 text-[#94a3b8]" /> {{ shellTitle }}
            </p>
            <h1 class="truncate text-xl font-bold tracking-tight text-[#17314d] sm:text-2xl">{{ shellTitle }}</h1>
          </div>
        </div>

        <div class="relative flex items-center gap-2 border-l border-[#dce6ef] pl-2 sm:gap-4 sm:pl-4">
          <button
            type="button"
            aria-label="Anclar soluciones favoritas"
            class="inline-flex items-center gap-2 rounded border border-[#dbe4ea] px-3 py-2 text-xs font-semibold text-[#790000] transition hover:bg-[#790000]/5"
            @click="addSolutionOpen = true"
          >
            <Icon name="Pin" class="size-4" />
            <span class="hidden sm:inline">Anclar soluciones</span>
          </button>
          <div class="flex size-9 items-center justify-center rounded-full bg-[#d9f4f1] text-xs font-bold text-[#147f7b] shadow-xs">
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
            <div
              v-if="userMenuOpen"
              class="absolute right-0 top-full z-50 mt-2 w-52 rounded-sm border border-[#e2e8f0] bg-white p-1 text-xs shadow-xl"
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
      </header>

      <p
        v-if="pinnedPreferenceError"
        role="alert"
        class="mx-4 mt-4 rounded border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900 sm:mx-7"
      >
        {{ pinnedPreferenceError }}
      </p>
      <slot v-if="$slots.default" />
      <main v-else class="mx-auto max-w-[1500px] p-4 sm:p-7">
        <DashboardHero
          v-if="activeModule === 'dashboard'"
          :modules="moduleCards"
          :pinned-modules="pinnedSolutions"
          @navigate="navigate"
        />
        <UrlShortenerDemo
          v-else-if="activeModule === 'url-shortener-demo'"
        />
        <section v-else class="mx-auto flex max-w-5xl flex-col gap-6 rounded-lg border border-amber-200 bg-amber-50 p-5 text-amber-950">
          <div>
            <h2 class="font-bold">Módulo autorizado, pero aún no integrado</h2>
            <p class="mt-2 text-sm">
              La autorización y cobertura están vigentes, pero este módulo todavía no está conectado a servicios de datos reales.
              No se muestran registros de demostración ni se habilitan operaciones.
            </p>
          </div>
          <Link href="/" class="w-fit text-sm font-semibold text-[#790000] hover:underline">
            Volver al dashboard
          </Link>
        </section>
      </main>
    </div>

    <ModalAddSolution
      :is-open="addSolutionOpen"
      :available-modules="availableSolutions"
      :currently-pinned="pinnedSolutions"
      @update-pinned="updatePinnedSolutions"
      @close="addSolutionOpen = false"
    />
  </div>
</template>
