<script setup>
import { computed, reactive } from 'vue';
import { router, usePage } from '@inertiajs/vue3';

const props = defineProps({
  ordenes: { type: Object, required: true },
  companies: { type: Array, default: () => [] },
  presupuestos: { type: Array, default: () => [] },
  filters: { type: Object, default: () => ({ idCliente: null }) },
});

const page = usePage();
const validationErrors = computed(() => Object.values(page.props.errors ?? {}).flat());
const flash = computed(() => page.props.flash ?? {});

const form = reactive({
  idCliente: props.companies.length === 1 ? props.companies[0].id : '',
  idPresupuesto: '',
  referencia: '',
  observacion: '',
  rows: [
    {
      producto: '',
      valor: '',
      fecha_inicio: '',
      fecha_fin: '',
      estado: 'Activo',
      observacion: '',
    },
  ],
});

const listFilter = reactive({
  idCliente: props.filters?.idCliente ?? '',
});

function addRow() {
  form.rows.push({
    producto: '',
    valor: '',
    fecha_inicio: '',
    fecha_fin: '',
    estado: 'Activo',
    observacion: '',
  });
}

function removeLastRow() {
  if (form.rows.length > 1) {
    form.rows.pop();
  }
}

function resetForm() {
  form.idCliente = '';
  form.idPresupuesto = '';
  form.referencia = '';
  form.observacion = '';
  form.rows = [
    {
      producto: '',
      valor: '',
      fecha_inicio: '',
      fecha_fin: '',
      estado: 'Activo',
      observacion: '',
    },
  ];
}

function onSelectPresupuesto() {
  const selected = props.presupuestos.find((p) => Number(p.id) === Number(form.idPresupuesto));
  if (!selected) return;

  if (selected.idEmpresa) {
    form.idCliente = selected.idEmpresa;
  }

  if (Array.isArray(selected.grupos) && selected.grupos.length > 0) {
    form.rows = selected.grupos.map((g) => ({
      producto: g.observacion_edit || `Grupo #${g.idGrupo}`,
      valor: g.valor_total ?? g.valor_unitario ?? 0,
      fecha_inicio: '',
      fecha_fin: selected.vigencia ? String(selected.vigencia).slice(0, 10) : '',
      estado: 'Activo',
      observacion: g.observacion_edit || '',
    }));
  }
}

function saveOrden() {
  const rows = form.rows
    .filter((row) => row.producto.trim() !== '' || row.valor !== '')
    .map((row) => ({
      ...row,
      valor: row.valor !== '' ? Number(row.valor) : null,
      fecha_inicio: row.fecha_inicio || null,
      fecha_fin: row.fecha_fin || null,
      observacion: row.observacion || null,
    }));

  router.post(
    '/orden-de-compra',
    {
      idCliente: form.idCliente ? Number(form.idCliente) : null,
      idPresupuesto: form.idPresupuesto ? Number(form.idPresupuesto) : null,
      referencia: form.referencia || null,
      observacion: form.observacion || null,
      rows,
    },
    {
      preserveScroll: true,
      onSuccess: () => resetForm(),
    }
  );
}

function applyListFilter() {
  router.get(
    '/orden-de-compra',
    { idCliente: listFilter.idCliente || undefined },
    { preserveState: true, replace: true }
  );
}

function clearListFilter() {
  listFilter.idCliente = '';
  router.get('/orden-de-compra', {}, { preserveState: true, replace: true });
}
</script>

<template>
  <div class="space-y-6 p-6">
    <p v-if="flash.success" role="status" class="rounded bg-emerald-50 p-3 text-sm text-emerald-800">
      {{ flash.success }}
    </p>
    <div v-if="validationErrors.length" role="alert" class="rounded bg-rose-50 p-3 text-sm text-rose-800">
      <p v-for="(error, index) in validationErrors" :key="index">{{ error }}</p>
    </div>

    <!-- Bloque superior: Orden de compra -->
    <div class="bg-white rounded-lg shadow p-6 space-y-6">
      <div class="flex items-center gap-3">
        <span class="inline-flex items-center justify-center w-9 h-9 rounded bg-red-900 text-white font-bold">
          ✎
        </span>
        <h1 class="text-lg font-semibold text-gray-800">Orden de compra</h1>
      </div>

      <div class="flex flex-wrap items-end justify-between gap-4">
        <div class="w-full md:w-1/2">
          <select v-model="form.idCliente" class="w-full border-b py-2 text-sm bg-transparent" required>
            <option value="">Cliente</option>
            <option v-for="c in companies" :key="c.id" :value="c.id">
              {{ c.name }}
            </option>
          </select>
        </div>

        <div class="flex items-center gap-2">
          <button
            type="button"
            @click="addRow"
            class="px-3 py-2 rounded bg-rose-800 text-white text-xs font-semibold"
            title="Agregar fila"
          >
            +
          </button>
          <button
            type="button"
            @click="saveOrden"
            class="px-3 py-2 rounded bg-red-900 text-white text-xs font-semibold"
            title="Guardar orden"
          >
            ☁
          </button>
          <button
            type="button"
            @click="removeLastRow"
            class="px-3 py-2 rounded bg-red-600 text-white text-xs font-semibold"
            title="Quitar fila"
          >
            −
          </button>
          <button
            type="button"
            @click="resetForm"
            class="px-3 py-2 rounded bg-amber-500 text-white text-xs font-semibold"
            title="Limpiar formulario"
          >
            ⊘
          </button>
        </div>
      </div>

      <!-- Opcional: cargar desde presupuesto -->
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
          <label class="block text-xs text-gray-500 mb-1">Presupuesto asociado (opcional)</label>
          <select
            v-model="form.idPresupuesto"
            @change="onSelectPresupuesto"
            class="w-full border rounded px-3 py-2 text-sm bg-white"
          >
            <option value="">Seleccione un presupuesto...</option>
            <option v-for="p in presupuestos" :key="p.id" :value="p.id">
              #{{ p.id }} — {{ p.nombre }}
            </option>
          </select>
        </div>

        <div>
          <label class="block text-xs text-gray-500 mb-1">Referencia</label>
          <input
            type="text"
            v-model="form.referencia"
            maxlength="100"
            placeholder="Referencia de orden..."
            class="w-full border rounded px-3 py-2 text-sm"
          />
        </div>
      </div>

      <!-- Encabezados y filas de detalle -->
      <div class="overflow-x-auto">
        <table class="min-w-full text-sm text-left border-collapse">
          <thead>
            <tr class="border-b text-gray-500 text-xs">
              <th class="py-2 px-2">Productos</th>
              <th class="py-2 px-2">Valor</th>
              <th class="py-2 px-2">Fecha inicio</th>
              <th class="py-2 px-2">Fecha fin</th>
              <th class="py-2 px-2">Estado</th>
              <th class="py-2 px-2">Observacion</th>
            </tr>
          </thead>
          <tbody class="divide-y">
            <tr v-for="(row, idx) in form.rows" :key="idx">
              <td class="py-2 px-2">
                <input
                  type="text"
                  v-model="row.producto"
                  maxlength="160"
                  placeholder="Producto..."
                  class="w-full border-b py-1 text-sm focus:outline-none"
                />
              </td>
              <td class="py-2 px-2">
                <input
                  type="number"
                  min="0"
                  step="0.01"
                  v-model="row.valor"
                  placeholder="0"
                  class="w-full border-b py-1 text-sm focus:outline-none"
                />
              </td>
              <td class="py-2 px-2">
                <input
                  type="date"
                  v-model="row.fecha_inicio"
                  class="w-full border-b py-1 text-sm focus:outline-none"
                />
              </td>
              <td class="py-2 px-2">
                <input
                  type="date"
                  v-model="row.fecha_fin"
                  class="w-full border-b py-1 text-sm focus:outline-none"
                />
              </td>
              <td class="py-2 px-2">
                <input
                  type="text"
                  v-model="row.estado"
                  maxlength="30"
                  class="w-full border-b py-1 text-sm focus:outline-none"
                />
              </td>
              <td class="py-2 px-2">
                <input
                  type="text"
                  v-model="row.observacion"
                  maxlength="250"
                  placeholder="Detalle..."
                  class="w-full border-b py-1 text-sm focus:outline-none"
                />
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Observacion general -->
      <div>
        <textarea
          rows="3"
          maxlength="250"
          v-model="form.observacion"
          placeholder="Observacion"
          class="w-full border rounded p-3 text-sm focus:outline-none focus:border-red-900"
        ></textarea>
        <div class="text-right text-xs text-gray-400 mt-1">{{ form.observacion.length }} / 250</div>
      </div>
    </div>

    <!-- Bloque inferior: Listar orden -->
    <div class="bg-white rounded-lg shadow p-6 space-y-6">
      <div class="flex items-center gap-3">
        <span class="inline-flex items-center justify-center w-9 h-9 rounded bg-red-900 text-white font-bold">
          ≡
        </span>
        <h2 class="text-lg font-semibold text-gray-800">Listar orden</h2>
      </div>

      <div class="flex flex-wrap items-end gap-3">
        <div class="w-full md:w-1/2">
          <select v-model="listFilter.idCliente" class="w-full border-b py-2 text-sm bg-transparent">
            <option value="">Cliente</option>
            <option v-for="c in companies" :key="c.id" :value="c.id">
              {{ c.name }}
            </option>
          </select>
        </div>

        <button
          type="button"
          @click="applyListFilter"
          class="px-4 py-2 rounded bg-red-900 text-white text-xs font-semibold"
        >
          🔍
        </button>
        <button
          type="button"
          @click="clearListFilter"
          class="px-4 py-2 rounded bg-amber-500 text-white text-xs font-semibold"
        >
          ⊘
        </button>
      </div>

      <div class="overflow-x-auto">
        <table class="min-w-full text-sm text-left border-collapse">
          <thead>
            <tr class="border-b text-gray-500 text-xs">
              <th class="py-3 px-2">#ID</th>
              <th class="py-3 px-2">Cliente</th>
              <th class="py-3 px-2">Presupuesto</th>
              <th class="py-3 px-2">Referencia</th>
              <th class="py-3 px-2">Productos</th>
              <th class="py-3 px-2">Observación</th>
              <th class="py-3 px-2">Facturación</th>
              <th class="py-3 px-2">Estado</th>
            </tr>
          </thead>
          <tbody class="divide-y">
            <tr v-for="orden in ordenes.data" :key="orden.id" class="hover:bg-gray-50">
              <td class="py-3 px-2">{{ orden.id }}</td>
              <td class="py-3 px-2">{{ orden.company?.name ?? orden.idCliente }}</td>
              <td class="py-3 px-2">{{ orden.budget?.nombre ?? orden.legacy_budget_id ?? '-' }}</td>
              <td class="py-3 px-2">{{ orden.reference ?? '-' }}</td>
              <td class="py-3 px-2">
                <ul v-if="orden.items?.length" class="space-y-1">
                  <li v-for="item in orden.items" :key="item.id">
                    <span class="font-medium">{{ item.product }}</span>
                    <span v-if="item.amount !== null"> · {{ item.amount }}</span>
                    <span v-if="item.start_date || item.end_date">
                      ({{ item.start_date ?? '—' }} – {{ item.end_date ?? '—' }})
                    </span>
                    <span> · {{ item.status }}</span>
                    <span v-if="item.observation"> · {{ item.observation }}</span>
                  </li>
                </ul>
                <span v-else>-</span>
              </td>
              <td class="py-3 px-2">{{ orden.observation ?? '-' }}</td>
              <td class="py-3 px-2">
                {{ orden.billing_status ?? '-' }}
                <span v-if="orden.invoice_number">({{ orden.invoice_number }})</span>
              </td>
              <td class="py-3 px-2">{{ orden.status_id ?? '-' }}</td>
            </tr>
            <tr v-if="!ordenes.data || ordenes.data.length === 0">
              <td colspan="8" class="py-6 text-center text-gray-500">
                No hay órdenes de compra registradas.
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>