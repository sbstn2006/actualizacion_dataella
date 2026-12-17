<script setup>
import { reactive } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';

const props = defineProps({
  companies: { type: Array, default: () => [] },
  filters: { type: Object, default: () => ({ companyId: null }) },
  projectsByStatus: { type: Array, default: () => [] },
  productsByStatus: { type: Array, default: () => [] },
  ordersByStatus: { type: Array, default: () => [] },
  legacyBudgets: { type: Object, default: () => ({ available: false, byStatus: [] }) },
  projects: { type: Object, required: true },
});

const filterForm = reactive({
  companyId: props.filters.companyId ?? '',
});

function applyFilters() {
  router.get('/project-reports', {
    company_id: filterForm.companyId || undefined,
  }, { preserveState: true, replace: true });
}

function resetFilters() {
  filterForm.companyId = '';
  router.get('/project-reports', {}, { preserveState: true, replace: true });
}

function total(items) {
  return items.reduce((sum, item) => sum + item.total, 0);
}

function priorityLabel(priority) {
  return {
    low: 'Baja',
    normal: 'Normal',
    high: 'Alta',
    urgent: 'Urgente',
  }[priority] ?? priority;
}

function statusLabel(status) {
  return {
    planning: 'Por iniciar',
    in_progress: 'En progreso',
    review: 'En revisión',
    completed: 'Completado',
    cancelled: 'Cancelado',
  }[status] ?? status;
}

function paginationLabel(label) {
  return label.replace('&laquo;', '‹').replace('&raquo;', '›');
}
</script>

<template>
  <Head title="Informes de proyectos - DATAella" />

  <main class="min-h-screen bg-[#f3f6f8] px-4 py-8 text-[#264762] sm:px-8">
    <div class="mx-auto flex max-w-6xl flex-col gap-6">
      <header class="flex flex-col gap-4 border-b border-[#dbe4ea] pb-5 sm:flex-row sm:items-end sm:justify-between">
        <div class="flex flex-col gap-2">
          <Link href="/projects" class="back-link">Volver a proyectos</Link>
          <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">Análisis operativo</p>
          <h1 class="text-2xl font-bold text-[#18364b]">Informes</h1>
          <p class="max-w-3xl text-sm text-[#627d91]">
            Resumen de proyectos, productos y órdenes dentro del alcance autorizado.
          </p>
        </div>
        <a
          :href="`/project-reports/export${filters.companyId ? `?company_id=${filters.companyId}` : ''}`"
          class="w-fit rounded bg-[#790000] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#5f0000]"
        >
          Descargar CSV de proyectos
        </a>
      </header>

      <section class="rounded border border-[#dbe4ea] bg-white p-4 shadow-sm">
        <form class="grid grid-cols-1 items-end gap-3 md:grid-cols-3" @submit.prevent="applyFilters">
          <label class="flex flex-col gap-1 text-xs font-semibold text-[#627d91]">
            Empresa
            <select v-model="filterForm.companyId" class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm font-normal text-[#264762]">
              <option value="">Todas las empresas disponibles</option>
              <option v-for="company in companies" :key="company.id" :value="company.id">{{ company.name }}</option>
            </select>
          </label>
          <div class="flex gap-2 md:col-span-2">
            <button type="submit" class="rounded bg-[#18364b] px-4 py-2.5 text-sm font-semibold text-white">Filtrar</button>
            <button type="button" class="rounded border border-[#dbe4ea] px-4 py-2.5 text-sm font-semibold" @click="resetFilters">Limpiar</button>
          </div>
        </form>
      </section>

      <section class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <article class="rounded border border-[#dbe4ea] bg-white p-5 shadow-sm">
          <div class="flex items-center justify-between gap-3">
            <h2 class="font-bold text-[#18364b]">Proyectos por estado</h2>
            <span class="rounded-full bg-[#790000]/10 px-2.5 py-1 text-xs font-bold text-[#790000]">{{ total(projectsByStatus) }} total</span>
          </div>
          <dl class="mt-4 flex flex-col divide-y divide-[#edf1f3]">
            <div v-for="item in projectsByStatus" :key="item.status" class="flex justify-between gap-4 py-2.5 text-sm">
              <dt>{{ item.label }}</dt>
              <dd class="font-semibold">{{ item.total }}</dd>
            </div>
            <p v-if="projectsByStatus.length === 0" class="py-4 text-sm text-[#71899a]">No hay proyectos en este alcance.</p>
          </dl>
        </article>

        <article class="rounded border border-[#dbe4ea] bg-white p-5 shadow-sm">
          <div class="flex items-center justify-between gap-3">
            <h2 class="font-bold text-[#18364b]">Productos de clientes</h2>
            <span class="rounded-full bg-[#790000]/10 px-2.5 py-1 text-xs font-bold text-[#790000]">{{ total(productsByStatus) }} total</span>
          </div>
          <dl class="mt-4 flex flex-col divide-y divide-[#edf1f3]">
            <div v-for="item in productsByStatus" :key="item.status" class="flex justify-between gap-4 py-2.5 text-sm">
              <dt>{{ item.label }}</dt>
              <dd class="font-semibold">{{ item.total }}</dd>
            </div>
            <p v-if="productsByStatus.length === 0" class="py-4 text-sm text-[#71899a]">No hay productos en este alcance.</p>
          </dl>
        </article>

        <article class="rounded border border-[#dbe4ea] bg-white p-5 shadow-sm">
          <div class="flex items-center justify-between gap-3">
            <h2 class="font-bold text-[#18364b]">Órdenes de compra</h2>
            <span class="rounded-full bg-[#790000]/10 px-2.5 py-1 text-xs font-bold text-[#790000]">{{ total(ordersByStatus) }} total</span>
          </div>
          <dl class="mt-4 flex flex-col divide-y divide-[#edf1f3]">
            <div v-for="item in ordersByStatus" :key="item.status" class="flex justify-between gap-4 py-2.5 text-sm">
              <dt>{{ item.label }}</dt>
              <dd class="font-semibold">{{ item.total }}</dd>
            </div>
            <p v-if="ordersByStatus.length === 0" class="py-4 text-sm text-[#71899a]">No hay órdenes de compra en este alcance.</p>
          </dl>
        </article>

        <article class="rounded border border-[#dbe4ea] bg-white p-5 shadow-sm">
          <div class="flex items-center justify-between gap-3">
            <h2 class="font-bold text-[#18364b]">Presupuestos heredados</h2>
            <span v-if="legacyBudgets.available" class="rounded-full bg-[#790000]/10 px-2.5 py-1 text-xs font-bold text-[#790000]">
              {{ total(legacyBudgets.byStatus) }} total
            </span>
          </div>
          <template v-if="legacyBudgets.available">
            <dl class="mt-4 flex flex-col divide-y divide-[#edf1f3]">
              <div v-for="item in legacyBudgets.byStatus" :key="item.status" class="flex justify-between gap-4 py-2.5 text-sm">
                <dt>{{ item.label }}</dt>
                <dd class="font-semibold">{{ item.total }}</dd>
              </div>
              <p v-if="legacyBudgets.byStatus.length === 0" class="py-4 text-sm text-[#71899a]">No hay presupuestos en este alcance.</p>
            </dl>
          </template>
          <p v-else class="mt-4 rounded border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">
            La base local no contiene las tablas heredadas de presupuestos; este indicador queda deshabilitado sin afectar los proyectos.
          </p>
        </article>
      </section>

      <section class="overflow-hidden rounded border border-[#dbe4ea] bg-white shadow-sm">
        <div class="border-b border-[#e6edf1] px-5 py-4">
          <h2 class="font-bold text-[#18364b]">Detalle de proyectos</h2>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full min-w-[760px] border-collapse text-left text-sm">
            <thead class="bg-[#f7fafb] text-xs uppercase tracking-wide text-[#71899a]">
              <tr>
                <th scope="col" class="px-5 py-3 font-semibold">Proyecto</th>
                <th scope="col" class="px-5 py-3 font-semibold">Empresa</th>
                <th scope="col" class="px-5 py-3 font-semibold">Estado</th>
                <th scope="col" class="px-5 py-3 font-semibold">Prioridad</th>
                <th scope="col" class="px-5 py-3 font-semibold">Requerimientos</th>
                <th scope="col" class="px-5 py-3 font-semibold">Vencimiento</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[#edf1f3]">
              <tr v-for="project in projects.data" :key="project.id" class="hover:bg-[#fbfcfd]">
                <td class="px-5 py-4 font-semibold">
                  <Link :href="`/projects/${project.id}`" class="text-[#790000] hover:underline">{{ project.name }}</Link>
                </td>
                <td class="px-5 py-4">{{ project.companyName }}</td>
                <td class="px-5 py-4">{{ statusLabel(project.status) }}</td>
                <td class="px-5 py-4">{{ priorityLabel(project.priority) }}</td>
                <td class="px-5 py-4">{{ project.requirementsCount }}</td>
                <td class="px-5 py-4">{{ project.dueAt || '—' }}</td>
              </tr>
              <tr v-if="projects.data.length === 0">
                <td colspan="6" class="px-5 py-10 text-center text-sm text-[#71899a]">No hay proyectos registrados.</td>
              </tr>
            </tbody>
          </table>
        </div>
        <nav v-if="projects.links && projects.links.length > 3" aria-label="Paginación de proyectos" class="flex flex-wrap justify-center gap-1 border-t border-[#e6edf1] px-4 py-3">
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
            <span v-else class="rounded border border-[#e7ecef] px-3 py-1.5 text-xs text-[#a2b1bb]">{{ paginationLabel(link.label) }}</span>
          </template>
        </nav>
      </section>
    </div>
  </main>
</template>
