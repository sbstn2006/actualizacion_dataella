<script setup>
import { reactive } from 'vue';
import { Link, router } from '@inertiajs/vue3';

const props = defineProps({
  presupuestos: { type: Object, required: true },
  companies: { type: Array, default: () => [] },
  filters: {
    type: Object,
    default: () => ({ idEmpresa: null, search: '' }),
  },
});

const filterForm = reactive({
  idEmpresa: props.filters?.idEmpresa ?? '',
  search: props.filters?.search ?? '',
});

function applyFilters() {
  router.get(
    '/presupuestos',
    {
      idEmpresa: filterForm.idEmpresa || undefined,
      search: filterForm.search || undefined,
    },
    { preserveState: true, replace: true }
  );
}

function resetFilters() {
  filterForm.idEmpresa = '';
  filterForm.search = '';
  router.get('/presupuestos', {}, { preserveState: true, replace: true });
}

function toggleActive(presupuesto) {
  router.patch(`/presupuestos/${presupuesto.id}/toggle-active`, {}, { preserveScroll: true });
}

function deletePresupuesto(presupuesto) {
  if (!window.confirm(`¿Eliminar el presupuesto #${presupuesto.id} (${presupuesto.nombre})?`)) {
    return;
  }
  router.delete(`/presupuestos/${presupuesto.id}`, { preserveScroll: true });
}

function formatMoney(val) {
  return Number(val || 0).toLocaleString('es-CO', {
    minimumFractionDigits: 0,
    maximumFractionDigits: 2,
  });
}
</script>

<template>
  <div class="space-y-6 p-6">
    <div class="flex items-center justify-end">
      <Link
        href="/presupuestos/crear"
        class="px-4 py-2 rounded bg-red-900 text-white text-sm font-semibold hover:bg-red-800"
      >
        CREAR PRESUPUESTOS
      </Link>
    </div>

    <div class="bg-white rounded-lg shadow p-6 space-y-6">
      <div class="flex items-center gap-3">
        <span class="inline-flex items-center justify-center w-10 h-10 rounded bg-red-900 text-white font-bold">
          P
        </span>
        <h1 class="text-xl font-semibold text-gray-800">Listar presupuesto</h1>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
        <div class="md:col-span-5">
          <label class="block text-xs font-medium text-gray-600 mb-1">Cliente</label>
          <select v-model="filterForm.idEmpresa" class="w-full border rounded px-3 py-2 text-sm">
            <option value="">Todos los clientes</option>
            <option v-for="c in companies" :key="c.id" :value="c.id">
              {{ c.name ?? c.nombre }}
            </option>
          </select>
        </div>

        <div class="md:col-span-4">
          <label class="block text-xs font-medium text-gray-600 mb-1">Buscar por nombre / representante</label>
          <input
            type="text"
            v-model="filterForm.search"
            @keyup.enter="applyFilters"
            placeholder="Buscar..."
            class="w-full border rounded px-3 py-2 text-sm"
          />
        </div>

        <div class="md:col-span-3 flex gap-2">
          <button
            type="button"
            @click="applyFilters"
            class="px-4 py-2 rounded bg-red-900 text-white text-sm font-medium"
          >
            Buscar
          </button>
          <button
            type="button"
            @click="resetFilters"
            class="px-4 py-2 rounded bg-amber-500 text-white text-sm font-medium"
          >
            Limpiar
          </button>
        </div>
      </div>

      <div class="overflow-x-auto">
        <table class="min-w-full text-sm text-left border-collapse">
          <thead>
            <tr class="border-b text-gray-600">
              <th class="py-3 px-2">Id</th>
              <th class="py-3 px-2">Compañía</th>
              <th class="py-3 px-2">Nombre</th>
              <th class="py-3 px-2">Vigencia</th>
              <th class="py-3 px-2">Forma pago</th>
              <th class="py-3 px-2">Representante</th>
              <th class="py-3 px-2">Total</th>
              <th class="py-3 px-2">Acepta presupuesto</th>
              <th class="py-3 px-2 text-center">Imprimir</th>
              <th class="py-3 px-2 text-center">Activar</th>
              <th class="py-3 px-2 text-center">Ver</th>
              <th class="py-3 px-2 text-center">Eliminar</th>
            </tr>
          </thead>
          <tbody class="divide-y">
            <tr v-for="p in presupuestos.data" :key="p.id" class="hover:bg-gray-50">
              <td class="py-3 px-2">{{ p.id }}</td>
              <td class="py-3 px-2">{{ p.company?.name ?? p.idEmpresa }}</td>
              <td class="py-3 px-2 font-medium">{{ p.nombre }}</td>
              <td class="py-3 px-2">{{ p.vigencia ?? '-' }}</td>
              <td class="py-3 px-2">{{ p.formaPago ?? '-' }}</td>
              <td class="py-3 px-2">{{ p.representante ?? '-' }}</td>
              <td class="py-3 px-2">{{ formatMoney(p.total) }}</td>
              <td class="py-3 px-2">{{ p.acepta_presupuesto ?? '' }}</td>

              <td class="py-3 px-2 text-center">
                <a
                  :href="`/presupuestos/${p.id}/pdf`"
                  target="_blank"
                  class="inline-flex items-center justify-center w-8 h-8 rounded bg-red-600 text-white text-xs font-semibold"
                  title="Imprimir PDF"
                >
                  PDF
                </a>
              </td>

              <td class="py-3 px-2 text-center">
                <button
                  type="button"
                  @click="toggleActive(p)"
                  class="inline-flex items-center justify-center w-8 h-8 rounded text-white text-xs font-semibold"
                  :class="Number(p.idEstado) === 1 ? 'bg-red-900' : 'bg-gray-400'"
                  :title="Number(p.idEstado) === 1 ? 'Activo (clic para desactivar)' : 'Inactivo (clic para activar)'"
                >
                  {{ Number(p.idEstado) === 1 ? '✓' : '○' }}
                </button>
              </td>

              <td class="py-3 px-2 text-center">
                <Link
                  :href="`/presupuestos/${p.id}`"
                  class="inline-flex items-center justify-center w-8 h-8 rounded bg-purple-700 text-white text-xs font-semibold"
                  title="Ver / Editar"
                >
                  Ver
                </Link>
              </td>

              <td class="py-3 px-2 text-center">
                <button
                  type="button"
                  @click="deletePresupuesto(p)"
                  class="inline-flex items-center justify-center w-8 h-8 rounded bg-red-600 text-white text-xs font-semibold"
                  title="Eliminar"
                >
                  ✕
                </button>
              </td>
            </tr>

            <tr v-if="!presupuestos.data || presupuestos.data.length === 0">
              <td colspan="12" class="py-6 text-center text-gray-500">
                No hay presupuestos registrados con los filtros actuales.
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>