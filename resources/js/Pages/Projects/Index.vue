<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';

const props = defineProps({
  projects: { type: Object, required: true },
  companies: { type: Array, default: () => [] },
  companyProducts: { type: Array, default: () => [] },
  legacyBudgets: { type: Array, default: () => [] },
  legacyBudgetsAvailable: { type: Boolean, default: false },
  managerOptions: { type: Array, default: () => [] },
  canManage: { type: Boolean, default: false },
  filters: { type: Object, default: () => ({ companyId: null, status: null }) },
  statusOptions: { type: Array, default: () => [] },
  priorityOptions: { type: Array, default: () => [] },
});

const page = usePage();
const flash = computed(() => page.props.flash ?? {});
const createOpen = ref(false);
const filterForm = reactive({
  companyId: props.filters.companyId ?? '',
  status: props.filters.status ?? '',
});
const projectForm = useForm({
  company_id: props.filters.companyId ?? props.companies[0]?.id ?? '',
  name: '',
  description: '',
  status: 'planning',
  priority: 'normal',
  starts_at: '',
  due_at: '',
  legacy_budget_id: '',
  manager_user_id: '',
  company_product_ids: [],
});

const columns = computed(() => props.statusOptions.map((status) => ({
  ...status,
  projects: props.projects.data.filter((project) => project.status === status.value),
})));
const selectedCompanyProducts = computed(() => props.companyProducts
  .filter((product) => String(product.companyId) === String(projectForm.company_id)));
const selectedCompanyEnabled = computed(() => props.companies
  .some((company) => String(company.id) === String(projectForm.company_id) && company.projectsEnabled));
const selectedCompanyBudgets = computed(() => props.legacyBudgets
  .filter((budget) => String(budget.companyId) === String(projectForm.company_id)));
const selectedCompanyManagers = computed(() => props.managerOptions
  .filter((manager) => manager.companyId === null || String(manager.companyId) === String(projectForm.company_id)));

watch(() => projectForm.company_id, () => {
  projectForm.company_product_ids = [];
  projectForm.legacy_budget_id = '';
  projectForm.manager_user_id = '';
});

function applyFilters() {
  router.get('/projects', {
    company_id: filterForm.companyId || undefined,
    status: filterForm.status || undefined,
  }, { preserveState: true, replace: true });
}

function resetFilters() {
  filterForm.companyId = '';
  filterForm.status = '';
  router.get('/projects', {}, { preserveState: true, replace: true });
}

function submitProject() {
  projectForm.post('/projects', {
    preserveScroll: true,
    onSuccess: () => {
      projectForm.reset('name', 'description', 'starts_at', 'due_at', 'legacy_budget_id', 'manager_user_id', 'company_product_ids');
      createOpen.value = false;
    },
  });
}

function toggleProduct(productId) {
  const selectedIds = new Set(projectForm.company_product_ids);
  if (selectedIds.has(productId)) {
    selectedIds.delete(productId);
  } else {
    selectedIds.add(productId);
  }
  projectForm.company_product_ids = [...selectedIds];
}

function updateProjectStatus(project, status) {
  router.patch(`/projects/${project.id}/status`, { status }, { preserveScroll: true });
}

function priorityLabel(priority) {
  return props.priorityOptions.find((option) => option.value === priority)?.label ?? priority;
}

function paginationLabel(label) {
  return label.replace('&laquo;', '‹').replace('&raquo;', '›');
}
</script>

<template>
  <Head title="Proyectos - DATAella" />

  <main class="min-h-screen bg-[#f3f6f8] px-4 py-8 text-[#264762] sm:px-8">
    <div class="mx-auto flex max-w-[1600px] flex-col gap-6">
      <header class="flex flex-col gap-4 border-b border-[#dbe4ea] pb-5 lg:flex-row lg:items-end lg:justify-between">
        <div class="flex flex-col gap-2">
          <Link href="/" class="back-link">Volver al portal</Link>
          <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">Gestión DATAella</p>
          <h1 class="text-2xl font-bold text-[#18364b]">Proyectos</h1>
          <p class="max-w-3xl text-sm text-[#627d91]">
            Organiza iniciativas por empresa, sigue su estado y documenta los requerimientos del equipo.
          </p>
        </div>
        <div class="flex flex-wrap gap-2">
          <Link
            v-if="canManage"
            href="/project-configurations"
            class="rounded border border-[#dbe4ea] bg-white px-4 py-2.5 text-sm font-semibold text-[#455f73] hover:bg-[#f7fafb]"
          >
            Configuración
          </Link>
          <Link
            v-if="canManage"
            href="/project-reports"
            class="rounded border border-[#dbe4ea] bg-white px-4 py-2.5 text-sm font-semibold text-[#455f73] hover:bg-[#f7fafb]"
          >
            Informes
          </Link>
          <button
            v-if="canManage"
            type="button"
            class="rounded bg-[#790000] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#5f0000]"
            @click="createOpen = !createOpen"
          >
            {{ createOpen ? 'Cerrar formulario' : 'Nuevo proyecto' }}
          </button>
        </div>
      </header>

      <p v-if="flash.success" role="status" class="rounded border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
        {{ flash.success }}
      </p>

      <section v-if="createOpen && canManage" class="rounded border border-[#dbe4ea] bg-white p-5 shadow-sm">
        <h2 class="text-lg font-bold text-[#18364b]">Crear proyecto</h2>
        <form class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3" @submit.prevent="submitProject">
          <label class="flex flex-col gap-1 text-sm font-semibold">
            Empresa
            <select v-model="projectForm.company_id" required class="rounded border border-[#cbd8e0] px-3 py-2.5 font-normal">
              <option value="" disabled>Selecciona una empresa</option>
              <option v-for="company in companies" :key="company.id" :value="company.id">{{ company.name }}</option>
            </select>
            <span v-if="projectForm.errors.company_id" class="text-xs font-normal text-rose-700">{{ projectForm.errors.company_id }}</span>
          </label>
          <p v-if="!selectedCompanyEnabled" class="rounded border border-amber-200 bg-amber-50 px-3 py-2 text-sm font-normal text-amber-900 md:col-span-2 xl:col-span-2">
            Esta empresa no tiene activo el módulo de proyectos. Habilítalo desde Configuración para crear proyectos.
          </p>

          <label class="flex flex-col gap-1 text-sm font-semibold md:col-span-2">
            Nombre del proyecto
            <input v-model="projectForm.name" required maxlength="180" class="rounded border border-[#cbd8e0] px-3 py-2.5 font-normal" />
            <span v-if="projectForm.errors.name" class="text-xs font-normal text-rose-700">{{ projectForm.errors.name }}</span>
          </label>

          <label class="flex flex-col gap-1 text-sm font-semibold md:col-span-2 xl:col-span-3">
            Descripción
            <textarea v-model="projectForm.description" rows="3" maxlength="10000" class="rounded border border-[#cbd8e0] px-3 py-2.5 font-normal" />
            <span v-if="projectForm.errors.description" class="text-xs font-normal text-rose-700">{{ projectForm.errors.description }}</span>
          </label>

          <label class="flex flex-col gap-1 text-sm font-semibold">
            Estado
            <select v-model="projectForm.status" class="rounded border border-[#cbd8e0] px-3 py-2.5 font-normal">
              <option v-for="status in statusOptions" :key="status.value" :value="status.value">{{ status.label }}</option>
            </select>
          </label>
          <label class="flex flex-col gap-1 text-sm font-semibold">
            Prioridad
            <select v-model="projectForm.priority" class="rounded border border-[#cbd8e0] px-3 py-2.5 font-normal">
              <option v-for="priority in priorityOptions" :key="priority.value" :value="priority.value">{{ priority.label }}</option>
            </select>
          </label>
          <label class="flex flex-col gap-1 text-sm font-semibold">
            Fecha de inicio
            <input v-model="projectForm.starts_at" type="date" class="rounded border border-[#cbd8e0] px-3 py-2.5 font-normal" />
          </label>
          <label class="flex flex-col gap-1 text-sm font-semibold">
            Fecha de vencimiento
            <input v-model="projectForm.due_at" type="date" class="rounded border border-[#cbd8e0] px-3 py-2.5 font-normal" />
            <span v-if="projectForm.errors.due_at" class="text-xs font-normal text-rose-700">{{ projectForm.errors.due_at }}</span>
          </label>
          <label v-if="legacyBudgetsAvailable" class="flex flex-col gap-1 text-sm font-semibold">
            Presupuesto relacionado (opcional)
            <select v-model="projectForm.legacy_budget_id" class="rounded border border-[#cbd8e0] px-3 py-2.5 font-normal">
              <option value="">Sin presupuesto relacionado</option>
              <option v-for="budget in selectedCompanyBudgets" :key="budget.id" :value="budget.id">
                #{{ budget.id }} · {{ budget.name }}
              </option>
            </select>
            <span v-if="projectForm.errors.legacy_budget_id" class="text-xs font-normal text-rose-700">{{ projectForm.errors.legacy_budget_id }}</span>
          </label>
          <p v-else class="rounded border border-amber-200 bg-amber-50 px-3 py-2 text-sm font-normal text-amber-900">
            La tabla local de presupuestos heredados no está disponible; los proyectos funcionarán sin esta relación.
          </p>

          <label class="flex flex-col gap-1 text-sm font-semibold">
            Responsable (opcional)
            <select v-model="projectForm.manager_user_id" class="rounded border border-[#cbd8e0] px-3 py-2.5 font-normal">
              <option value="">Sin responsable asignado</option>
              <option v-for="manager in selectedCompanyManagers" :key="manager.id" :value="manager.id">
                {{ manager.name }}{{ manager.companyId === null ? ' · DATAella' : '' }}
              </option>
            </select>
            <span v-if="projectForm.errors.manager_user_id" class="text-xs font-normal text-rose-700">{{ projectForm.errors.manager_user_id }}</span>
          </label>

          <fieldset class="flex flex-col gap-2 md:col-span-2 xl:col-span-3">
            <legend class="text-sm font-semibold">Productos y servicios asociados</legend>
            <div v-if="selectedCompanyProducts.length" class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
              <label
                v-for="product in selectedCompanyProducts"
                :key="product.id"
                class="flex items-center gap-2 rounded border border-[#e6edf1] px-3 py-2 text-sm"
              >
                <input
                  type="checkbox"
                  :checked="projectForm.company_product_ids.includes(product.id)"
                  @change="toggleProduct(product.id)"
                />
                <span>{{ product.name }}</span>
              </label>
            </div>
            <p v-else class="text-sm text-[#71899a]">No hay productos activos asociados a esta empresa.</p>
            <span v-if="projectForm.errors.company_product_ids" class="text-xs text-rose-700">{{ projectForm.errors.company_product_ids }}</span>
          </fieldset>

          <div class="flex flex-wrap items-center gap-3 md:col-span-2 xl:col-span-3">
            <button
              type="submit"
              :disabled="projectForm.processing || !companies.length || !selectedCompanyEnabled"
              class="rounded bg-[#790000] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#5f0000] disabled:opacity-60"
            >
              {{ projectForm.processing ? 'Guardando…' : 'Guardar proyecto' }}
            </button>
            <p v-if="projectForm.errors.status || projectForm.errors.priority" class="text-sm text-rose-700">
              {{ projectForm.errors.status || projectForm.errors.priority }}
            </p>
          </div>
        </form>
      </section>

      <section class="rounded border border-[#dbe4ea] bg-white p-4 shadow-sm">
        <form class="grid grid-cols-1 items-end gap-3 md:grid-cols-3" @submit.prevent="applyFilters">
          <label class="flex flex-col gap-1 text-xs font-semibold text-[#627d91]">
            Empresa
            <select v-model="filterForm.companyId" class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm font-normal text-[#264762]">
              <option value="">Todas las empresas disponibles</option>
              <option v-for="company in companies" :key="company.id" :value="company.id">{{ company.name }}</option>
            </select>
          </label>
          <label class="flex flex-col gap-1 text-xs font-semibold text-[#627d91]">
            Estado
            <select v-model="filterForm.status" class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm font-normal text-[#264762]">
              <option value="">Todos los estados</option>
              <option v-for="status in statusOptions" :key="status.value" :value="status.value">{{ status.label }}</option>
            </select>
          </label>
          <div class="flex gap-2">
            <button type="submit" class="rounded bg-[#18364b] px-4 py-2.5 text-sm font-semibold text-white">Filtrar</button>
            <button type="button" class="rounded border border-[#dbe4ea] px-4 py-2.5 text-sm font-semibold" @click="resetFilters">Limpiar</button>
          </div>
        </form>
      </section>

      <p v-if="!canManage" class="rounded border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">
        Puedes consultar los proyectos de tu empresa, agregar requerimientos y participar en sus comentarios.
      </p>

      <section class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-5">
        <div
          v-for="column in columns"
          :key="column.value"
          class="flex min-h-72 flex-col gap-3 rounded border border-[#dbe4ea] bg-[#f8fafb] p-3"
        >
          <header class="flex items-center justify-between border-b border-[#dbe4ea] pb-2">
            <h2 class="text-xs font-bold uppercase tracking-wide text-[#455f73]">{{ column.label }}</h2>
            <span class="rounded-full bg-white px-2 py-0.5 text-xs font-bold text-[#627d91]">{{ column.projects.length }}</span>
          </header>

          <article
            v-for="project in column.projects"
            :key="project.id"
            class="flex flex-col gap-3 rounded border border-[#e2e8f0] bg-white p-3 shadow-sm"
          >
            <div class="flex items-start justify-between gap-2">
              <Link :href="`/projects/${project.id}`" class="font-semibold text-[#18364b] hover:text-[#790000] hover:underline">
                {{ project.name }}
              </Link>
              <span class="shrink-0 rounded-full bg-[#790000]/10 px-2 py-1 text-[10px] font-bold text-[#790000]">
                {{ priorityLabel(project.priority) }}
              </span>
            </div>
            <p class="text-xs text-[#627d91]">{{ project.companyName }}</p>
            <p v-if="project.description" class="line-clamp-3 text-xs leading-relaxed text-[#627d91]">{{ project.description }}</p>
            <div class="flex items-center justify-between border-t border-[#edf1f3] pt-2 text-xs text-[#71899a]">
              <span>{{ project.requirementsCount }} requerimientos</span>
              <span v-if="project.dueAt">Vence {{ project.dueAt }}</span>
            </div>
            <label v-if="canManage" class="flex flex-col gap-1 text-[11px] font-semibold text-[#627d91]">
              Mover proyecto
              <select
                :value="project.status"
                class="rounded border border-[#dbe4ea] px-2 py-1.5 text-xs"
                @change="updateProjectStatus(project, $event.target.value)"
              >
                <option v-for="status in statusOptions" :key="status.value" :value="status.value">{{ status.label }}</option>
              </select>
            </label>
          </article>

          <p v-if="column.projects.length === 0" class="flex flex-1 items-center justify-center rounded border border-dashed border-[#cbd8e0] p-5 text-center text-xs text-[#71899a]">
            No hay proyectos en esta etapa.
          </p>
        </div>
      </section>

      <nav
        v-if="projects.links && projects.links.length > 3"
        aria-label="Paginación de proyectos"
        class="flex flex-wrap items-center justify-center gap-1"
      >
        <template v-for="link in projects.links" :key="`${link.label}-${link.url}`">
          <Link
            v-if="link.url"
            :href="link.url"
            :aria-current="link.active ? 'page' : undefined"
            :class="link.active ? 'border-[#790000] bg-[#790000] text-white' : 'border-[#dbe4ea] bg-white text-[#455f73] hover:bg-[#f7fafb]'"
            class="rounded border px-3 py-1.5 text-xs font-semibold"
          >
            {{ paginationLabel(link.label) }}
          </Link>
          <span v-else class="rounded border border-[#e7ecef] px-3 py-1.5 text-xs text-[#a2b1bb]">
            {{ paginationLabel(link.label) }}
          </span>
        </template>
      </nav>
    </div>
  </main>
</template>
