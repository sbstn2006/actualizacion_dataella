<script setup>
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';

defineProps({
  activeModule: {
    type: String,
    default: 'dashboard',
  },
  moduleName: {
    type: String,
    default: '',
  },
  availableModules: {
    type: Array,
    default: () => [],
  },
});

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
</script>

<template>
  <Head title="Portal Empresarial - DATAella" />
  <main class="min-h-screen bg-[#f3f6f8] px-4 py-8 text-[#264762] sm:px-8">
    <div class="mx-auto flex max-w-5xl flex-col gap-6">
      <header class="flex flex-wrap items-center justify-between gap-4 border-b border-[#dbe4ea] pb-5">
        <div>
          <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">DATAella</p>
          <h1 class="mt-1 text-2xl font-bold text-[#18364b]">
            {{ activeModule === 'dashboard' ? 'Portal de acceso' : moduleName }}
          </h1>
          <p class="mt-1 text-sm text-[#627d91]">Sesión iniciada como {{ user?.name ?? 'usuario' }}</p>
        </div>
        <Link href="/logout" method="post" as="button" class="rounded border border-slate-300 px-3 py-2 text-sm font-semibold">
          Cerrar sesión
        </Link>
      </header>

      <section
        v-if="activeModule !== 'dashboard'"
        class="rounded-lg border border-amber-200 bg-amber-50 p-5 text-amber-950"
      >
        <h2 class="font-bold">Módulo autorizado, pero aún no integrado</h2>
        <p class="mt-2 text-sm">
          La autorización y cobertura están vigentes, pero este módulo todavía no está conectado a servicios de datos reales.
          No se muestran registros de demostración ni se habilitan operaciones.
        </p>
        <Link href="/" class="mt-4 inline-flex text-sm font-semibold text-[#790000] hover:underline">
          Volver al portal
        </Link>
      </section>

      <template v-else>
        <section class="rounded-lg border border-[#dbe4ea] bg-white p-5 shadow-sm">
          <h2 class="text-lg font-bold text-[#18364b]">Accesos administrativos disponibles</h2>
          <div class="mt-4 flex flex-wrap gap-3">
            <Link
              v-if="user?.canConfigurePlatform"
              href="/admin/rbac/catalog"
              class="rounded border border-[#790000] px-4 py-2 text-sm font-semibold text-[#790000] hover:bg-[#790000]/5"
            >
              Configuración RBAC
            </Link>
            <Link
              v-if="user?.canViewCompanies"
              href="/admin/companies"
              class="rounded border border-[#790000] px-4 py-2 text-sm font-semibold text-[#790000] hover:bg-[#790000]/5"
            >
              Empresas, contratos y cobertura
            </Link>
            <Link
              v-if="user?.canManageDataellaUsers"
              href="/admin/users"
              class="rounded border border-[#790000] px-4 py-2 text-sm font-semibold text-[#790000] hover:bg-[#790000]/5"
            >
              Usuarios DATAella
            </Link>
            <Link
              v-if="user?.canManageUserAssignments && user?.companyId"
              :href="`/admin/companies/${user.companyId}/user-access`"
              class="rounded border border-[#790000] px-4 py-2 text-sm font-semibold text-[#790000] hover:bg-[#790000]/5"
            >
              Usuarios y asignaciones de mi empresa
            </Link>
            <Link
              v-if="user?.canOpenSupportSessions"
              href="/support/sessions"
              class="rounded border border-[#790000] px-4 py-2 text-sm font-semibold text-[#790000] hover:bg-[#790000]/5"
            >
              Accesos temporales de soporte
            </Link>
          </div>
        </section>

        <section class="rounded-lg border border-[#dbe4ea] bg-white p-5 shadow-sm">
          <h2 class="text-lg font-bold text-[#18364b]">Módulos con asignación individual vigente</h2>
          <ul v-if="availableModules.length" class="mt-3 flex flex-col gap-3">
            <li v-for="module in availableModules" :key="module.id" class="rounded border border-slate-200 p-3">
              <Link :href="`/modulo/${encodeURIComponent(module.code)}`" class="font-semibold text-[#790000] hover:underline">
                {{ module.name }}
              </Link>
              <p class="mt-1 text-sm text-slate-600">
                Acciones asignadas: {{ module.actions.map((action) => action.name).join(', ') || 'ninguna' }}
              </p>
            </li>
          </ul>
          <p v-else class="mt-2 text-sm text-slate-600">
            No hay módulos con cobertura contractual y asignación individual vigentes.
          </p>
          <p class="mt-4 text-xs text-slate-500">
            El acceso se vuelve a validar en el servidor al abrir cada módulo. La pertenencia a un grupo empresarial no concede acceso.
          </p>
        </section>
      </template>
    </div>
  </main>
</template>
