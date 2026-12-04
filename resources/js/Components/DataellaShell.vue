<script setup>
import { computed, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import DashboardHero from './DashboardHero.vue';
import Icon from './Icon.vue';

const props = defineProps({
  moduleCatalog: {
    type: Array,
    default: () => [],
  },
});

const page = usePage();
const authUser = computed(() => page.props.auth?.user ?? null);
const hasGlobalModuleAccess = computed(() => authUser.value?.canConfigurePlatform === true);
const userName = computed(() => authUser.value?.name ?? 'Usuario');
const userEmail = computed(() => authUser.value?.email ?? '');
const isSupportUser = computed(() => authUser.value?.canOpenSupportSessions ?? false);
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
const catalogByCode = computed(() => new Map(
  props.moduleCatalog.map((module) => [module.code, module]),
));
const availableModuleCodes = computed(() => new Set(
  props.moduleCatalog
    .filter((module) => module.isAvailable)
    .map((module) => module.code),
));
const additionalModules = computed(() => props.moduleCatalog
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
      isConfigured: catalogModule !== undefined || hasGlobalModuleAccess.value,
      isActive: catalogModule?.isActive ?? hasGlobalModuleAccess.value,
      isAvailable: hasGlobalModuleAccess.value
        ? catalogModule?.isActive ?? true
        : catalogModule?.isAvailable === true,
    };
  }),
  ...props.moduleCatalog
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

const navigationSections = computed(() => [
  {
    label: 'INICIO',
    items: [{ label: 'Dashboard', icon: 'LayoutDashboard', key: 'dashboard' }],
  },
  ...legacySections,
  ...(additionalModules.value.length
    ? [{ label: 'OTROS MÓDULOS', items: additionalModules.value }]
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
  return catalogByCode.value.has(key)
    || (hasGlobalModuleAccess.value && legacyModuleCodes.has(key));
}

function isModuleActive(key) {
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

  if (canOpenNavigationItem(key)) {
    router.visit(`/modulo/${encodeURIComponent(key)}`);
  }
}

function handleLogout() {
  router.post('/logout');
}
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
                item.key === 'dashboard'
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
          v-if="authUser?.canManageUserAssignments && authUser?.companyId"
          :href="`/admin/companies/${authUser.companyId}/user-access`"
          class="mt-1 flex min-h-10 w-full items-center gap-3 rounded-lg px-3 text-left text-[13px] font-medium text-[#b6c8d7] transition-colors hover:bg-white/10 hover:text-white"
          :class="collapsed && 'justify-center px-0'"
          @click="mobileOpen = false"
        >
          <Icon name="Users" class="size-[17px] shrink-0 text-[#83a2b9]" />
          <span v-if="!collapsed" class="min-w-0 flex-1 truncate">Usuarios y asignaciones</span>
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
              DATAella <Icon name="ChevronRight" class="size-3 text-[#94a3b8]" /> Inicio
            </p>
            <h1 class="truncate text-xl font-bold tracking-tight text-[#17314d] sm:text-2xl">Dashboard</h1>
          </div>
        </div>

        <div class="relative flex items-center gap-2 border-l border-[#dce6ef] pl-2 sm:gap-4 sm:pl-4">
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

      <main class="mx-auto max-w-[1500px] p-4 sm:p-7">
        <DashboardHero :modules="moduleCards" @navigate="navigate" />
      </main>
    </div>
  </div>
</template>
