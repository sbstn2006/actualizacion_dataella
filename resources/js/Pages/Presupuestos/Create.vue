<script setup>
import { computed, reactive, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';

const props = defineProps({
  companies: { type: Array, default: () => [] },
  catalogGroups: { type: Array, default: () => [] },
  defaultRepresentative: { type: String, default: '' },
  submitUrl: { type: String, default: '/presupuestos' },
});

const IVA_RATE = 0.19;

const form = reactive({
  entityType: 'client', // 'client' | 'lead'
  idEmpresa: props.companies.find((company) => company.commercial_status === 'client' && company.status === 'active')?.id ?? '',
  nombre: '',
  nombre_proyecto: '',
  vigencia: '',
  representante: props.defaultRepresentative,
  correo: '',
  formaPago: 'N',
  cantidadCuotas: 0,
  descuento: 0,
  observacion: '',
  submitting: false,
  items: [
    {
      idGrupo: '',
      cantidad: 1,
      valor_unitario: 0,
      porcentajeDescuento: 0,
      observacion_edit: '',
    },
  ],
});

const availableCompanies = computed(() => props.companies.filter((company) => (
  company.status === 'active'
  && company.commercial_status === (form.entityType === 'lead' ? 'lead' : 'client')
)));

watch(() => form.entityType, () => {
  if (!availableCompanies.value.some((company) => Number(company.id) === Number(form.idEmpresa))) {
    form.idEmpresa = availableCompanies.value[0]?.id ?? '';
  }
});

function addItem() {
  form.items.push({
    idGrupo: '',
    cantidad: 1,
    valor_unitario: 0,
    porcentajeDescuento: 0,
    observacion_edit: '',
  });
}

function removeItem(index) {
  if (form.items.length > 1) {
    form.items.splice(index, 1);
  }
}

function onSelectGroup(item) {
  const found = props.catalogGroups.find((g) => Number(g.id) === Number(item.idGrupo));
  if (found && found.valor_unitario !== undefined) {
    item.valor_unitario = Number(found.valor_unitario) || 0;
  }
}

function itemLineTotal(item) {
  const qty = Number(item.cantidad) || 0;
  const unit = Number(item.valor_unitario) || 0;
  const discPct = Number(item.porcentajeDescuento) || 0;
  const gross = qty * unit;
  const discVal = gross * (discPct / 100);
  return Math.max(0, gross - discVal);
}

const subtotal = computed(() =>
  form.items.reduce((acc, item) => acc + itemLineTotal(item), 0)
);

const discountAmount = computed(() => {
  const pct = Number(form.descuento) || 0;
  return subtotal.value * (pct / 100);
});

const taxableBase = computed(() => Math.max(0, subtotal.value - discountAmount.value));
const ivaAmount = computed(() => taxableBase.value * IVA_RATE);
const totalAmount = computed(() => taxableBase.value + ivaAmount.value);

function formatMoney(val) {
  return Number(val || 0).toLocaleString('es-CO', {
    minimumFractionDigits: 0,
    maximumFractionDigits: 2,
  });
}

function submit() {
  if (form.submitting) return;
  form.submitting = true;

  const targetUrl = typeof route === 'function' ? route('presupuestos.store') : props.submitUrl;

  router.post(
    targetUrl,
    {
      idEmpresa: form.idEmpresa ? Number(form.idEmpresa) : null,
      nombre: form.nombre,
      nombre_proyecto: form.nombre_proyecto || null,
      vigencia: form.vigencia || null,
      representante: form.representante || null,
      correo: form.correo || null,
      formaPago: form.formaPago || 'N',
      cantidadCuotas: Number(form.cantidadCuotas) || 0,
      descuento: Number(form.descuento) || 0,
      observacion: form.observacion || null,
      items: form.items.map((item) => ({
        idGrupo: item.idGrupo ? Number(item.idGrupo) : null,
        cantidad: Number(item.cantidad) || 0,
        valor_unitario: Number(item.valor_unitario) || 0,
        porcentajeDescuento: Number(item.porcentajeDescuento) || 0,
        descuento: Number(item.porcentajeDescuento) || 0,
        observacion_edit: item.observacion_edit || null,
      })),
    },
    {
      preserveScroll: true,
      onFinish: () => {
        form.submitting = false;
      },
    }
  );
}
</script>

<template>
  <form @submit.prevent="submit" class="space-y-6 p-6 bg-white rounded-lg shadow">
    <div class="flex items-center justify-between border-b pb-4">
      <h2 class="text-xl font-semibold">Crear presupuesto</h2>

      <div class="flex items-center gap-6">
        <div class="flex gap-4">
          <label class="inline-flex items-center gap-2 cursor-pointer">
            <input type="radio" value="client" v-model="form.entityType" />
            <span>Cliente</span>
          </label>
          <label class="inline-flex items-center gap-2 cursor-pointer">
            <input type="radio" value="lead" v-model="form.entityType" />
            <span>Lead</span>
          </label>
        </div>

        <Link
          href="/presupuestos"
          class="inline-flex items-center gap-2 rounded-lg bg-[#18364b] px-4 py-2 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-[#102b46] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#19b6b1] focus-visible:ring-offset-2"
        >
          <span aria-hidden="true">←</span>
          Volver al listado
        </Link>
      </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
      <div>
        <label class="block text-sm font-medium mb-1">
          {{ form.entityType === 'lead' ? 'Lead / Empresa' : 'Cliente' }}
        </label>
        <select v-model="form.idEmpresa" class="w-full border rounded px-3 py-2" required>
          <option value="">Seleccione...</option>
          <option v-for="c in availableCompanies" :key="c.id" :value="c.id">
            {{ c.name ?? c.nombre }}
          </option>
        </select>
        <p v-if="availableCompanies.length === 0" class="mt-1 text-xs text-gray-600">
          No hay {{ form.entityType === 'lead' ? 'leads' : 'clientes' }} activos dentro de tu alcance.
        </p>
      </div>

      <div>
        <label class="block text-sm font-medium mb-1">Nombre del presupuesto</label>
        <input type="text" v-model="form.nombre" class="w-full border rounded px-3 py-2" required />
      </div>

      <div>
        <label class="block text-sm font-medium mb-1">Proyecto</label>
        <input type="text" v-model="form.nombre_proyecto" class="w-full border rounded px-3 py-2" />
      </div>

      <div>
        <label class="block text-sm font-medium mb-1">Vigencia</label>
        <input type="date" v-model="form.vigencia" class="w-full border rounded px-3 py-2" />
      </div>

      <div>
        <label class="block text-sm font-medium mb-1">Representante</label>
        <input type="text" v-model="form.representante" class="w-full border rounded px-3 py-2" />
      </div>

      <div>
        <label class="block text-sm font-medium mb-1">Descuento global (%)</label>
        <input
          type="number"
          min="0"
          max="100"
          step="0.01"
          v-model.number="form.descuento"
          class="w-full border rounded px-3 py-2"
        />
      </div>

      <div>
        <label class="block text-sm font-medium mb-1">Forma de pago</label>
        <input type="text" v-model="form.formaPago" class="w-full border rounded px-3 py-2" />
      </div>

      <div>
        <label class="block text-sm font-medium mb-1">Correo</label>
        <input type="email" v-model="form.correo" class="w-full border rounded px-3 py-2" />
      </div>
    </div>

    <div class="space-y-3">
      <div class="flex items-center justify-between">
        <h3 class="font-medium text-base">Lista de productos / ítems</h3>
        <button type="button" @click="addItem" class="px-3 py-1.5 text-sm rounded bg-gray-800 text-white">
          + Agregar ítem
        </button>
      </div>

      <div
        v-for="(item, idx) in form.items"
        :key="idx"
        class="grid grid-cols-1 md:grid-cols-12 gap-2 items-end border p-3 rounded"
      >
        <div class="md:col-span-4">
          <label class="block text-xs font-medium mb-1">Producto / Grupo (ID)</label>
          <select
            v-if="catalogGroups.length > 0"
            v-model="item.idGrupo"
            @change="onSelectGroup(item)"
            class="w-full border rounded px-2 py-1.5 text-sm"
            required
          >
            <option value="">Seleccione...</option>
            <option v-for="g in catalogGroups" :key="g.id" :value="g.id">
              {{ g.nombre ?? g.name ?? `Grupo #${g.id}` }}
            </option>
          </select>
          <input
            v-else
            type="number"
            min="1"
            v-model.number="item.idGrupo"
            placeholder="ID Grupo"
            class="w-full border rounded px-2 py-1.5 text-sm"
            required
          />
        </div>

        <div class="md:col-span-2">
          <label class="block text-xs font-medium mb-1">Cantidad</label>
          <input
            type="number"
            min="0.01"
            step="any"
            v-model.number="item.cantidad"
            class="w-full border rounded px-2 py-1.5 text-sm"
            required
          />
        </div>

        <div class="md:col-span-2">
          <label class="block text-xs font-medium mb-1">Valor unitario</label>
          <input
            type="number"
            min="0"
            step="any"
            v-model.number="item.valor_unitario"
            class="w-full border rounded px-2 py-1.5 text-sm"
            required
          />
        </div>

        <div class="md:col-span-2">
          <label class="block text-xs font-medium mb-1">Valor total</label>
          <div class="px-2 py-1.5 text-sm font-medium bg-gray-50 border rounded">
            {{ formatMoney(itemLineTotal(item)) }}
          </div>
        </div>

        <div class="md:col-span-2 flex justify-end">
          <button
            type="button"
            @click="removeItem(idx)"
            class="px-2.5 py-1.5 text-xs rounded border text-red-600 hover:bg-red-50"
            :disabled="form.items.length === 1"
          >
            Quitar
          </button>
        </div>
      </div>
    </div>

    <div>
      <label class="block text-sm font-medium mb-1">Observación</label>
      <textarea
        rows="3"
        v-model="form.observacion"
        class="w-full border rounded px-3 py-2"
      ></textarea>
    </div>

    <div class="border-t pt-4 flex flex-col items-end space-y-1 text-sm">
      <div>Subtotal: <strong>${{ formatMoney(subtotal) }}</strong></div>
      <div>Descuento: <strong>-${{ formatMoney(discountAmount) }}</strong></div>
      <div>IVA (19%): <strong>${{ formatMoney(ivaAmount) }}</strong></div>
      <div class="text-base">Total: <strong>${{ formatMoney(totalAmount) }}</strong></div>
    </div>

    <div class="flex justify-end gap-3 pt-2">
      <button
        type="submit"
        :disabled="form.submitting"
        class="px-5 py-2 rounded bg-red-900 text-white font-medium disabled:opacity-60"
      >
        {{ form.submitting ? 'Guardando...' : 'Guardar presupuesto' }}
      </button>
    </div>
  </form>
</template>