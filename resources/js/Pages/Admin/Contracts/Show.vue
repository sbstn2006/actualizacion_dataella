<script setup>
import { computed, reactive, ref } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';

const props = defineProps({
  company: {
    type: Object,
    required: true,
  },
  contract: {
    type: Object,
    required: true,
  },
  coverage: {
    type: Array,
    default: () => [],
  },
  canManage: {
    type: Boolean,
    default: false,
  },
  products: {
    type: Array,
    default: () => [],
  },
  modules: {
    type: Array,
    default: () => [],
  },
  currencies: {
    type: Array,
    default: () => [],
  },
});

const page = usePage();
const flash = computed(() => page.props.flash ?? {});
const currencyDisplayNames = new Intl.DisplayNames(['es'], { type: 'currency' });
const currencyOptions = computed(() => props.currencies
  .map((code) => ({
    code,
    name: currencyDisplayNames.of(code) ?? code,
  }))
  .sort((first, second) => first.name.localeCompare(second.name, 'es')));
const productForms = reactive({});
const moduleForms = reactive({});
const eventForms = reactive({});
const openedCancelForm = ref(null);
const latestRenewablePeriod = computed(() => props.contract.periods.find((period) => period.canRenew) ?? null);
const renewForm = useForm({
  starts_at: '',
  ends_at: '',
  reason: '',
});

if (latestRenewablePeriod.value) {
  renewForm.starts_at = localDateTime(latestRenewablePeriod.value.endsAt);
  renewForm.ends_at = localDateTime(addOneYear(latestRenewablePeriod.value.endsAt));
}

function localDateTime(value = new Date()) {
  const date = new Date(value);
  date.setMinutes(date.getMinutes() - date.getTimezoneOffset());

  return date.toISOString().slice(0, 16);
}

function addOneYear(value) {
  const date = new Date(value);
  date.setFullYear(date.getFullYear() + 1);

  return date;
}

function productForm(periodId) {
  productForms[periodId] ??= useForm({
    product_id: '',
    quantity: 1,
    unit_price: '',
    currency: '',
  });

  return productForms[periodId];
}

function clearCurrencyWithoutPrice(periodId) {
  const form = productForm(periodId);

  if (form.unit_price === '') {
    form.currency = '';
  }
}

function moduleForm(periodId) {
  moduleForms[periodId] ??= useForm({
    module_id: '',
    reason: '',
  });

  return moduleForms[periodId];
}

function eventForm(key) {
  eventForms[key] ??= useForm({ reason: '' });

  return eventForms[key];
}

function submitProduct(period) {
  const form = productForm(period.id);
  form.post(`/admin/contracts/${props.contract.id}/periods/${period.id}/products`, {
    preserveScroll: true,
    onSuccess: () => form.reset(),
  });
}

function submitModule(period) {
  const form = moduleForm(period.id);
  form.post(`/admin/contracts/${props.contract.id}/periods/${period.id}/modules`, {
    preserveScroll: true,
    onSuccess: () => form.reset(),
  });
}

function submitPeriodAction(period, action) {
  const key = `period-${period.id}-${action}`;
  const form = eventForm(key);
  form.patch(`/admin/contracts/${props.contract.id}/periods/${period.id}/${action}`, {
    preserveScroll: true,
    onSuccess: () => form.reset(),
  });
}

function submitRenewal() {
  renewForm.post(`/admin/contracts/${props.contract.id}/renew`, {
    preserveScroll: true,
  });
}

function toggleCancellation(key) {
  openedCancelForm.value = openedCancelForm.value === key ? null : key;
}

function submitLineCancellation(period, line, type) {
  const key = `${type}-${period.id}-${line.id}`;
  const form = eventForm(key);
  const path = type === 'product' ? 'products' : 'modules';
  form.patch(`/admin/contracts/${props.contract.id}/periods/${period.id}/${path}/${line.id}/cancel`, {
    preserveScroll: true,
    onSuccess: () => {
      form.reset();
      openedCancelForm.value = null;
    },
  });
}

function statusLabel(status) {
  return {
    draft: 'Borrador',
    active: 'Activo',
    scheduled: 'Programado',
    suspended: 'Suspendido',
    cancelled: 'Cancelado',
    expired: 'Vencido',
  }[status] ?? status;
}

function actionLabel(action) {
  return {
    created: 'Creación',
    activated: 'Activación',
    renewed: 'Renovación',
    suspended: 'Suspensión',
    resumed: 'Reanudación',
    cancelled: 'Cancelación',
    added: 'Línea agregada',
  }[action] ?? action;
}

function formatDate(value) {
  return new Date(value).toLocaleString();
}
</script>

<template>
  <Head :title="`${contract.name} - Contratos - DATAella`" />

  <main class="min-h-screen bg-[#f3f6f8] px-4 py-8 text-[#264762] sm:px-8">
    <div class="mx-auto flex max-w-6xl flex-col gap-6">
      <header class="flex flex-col gap-3 border-b border-[#dbe4ea] pb-5">
        <Link :href="`/admin/companies/${company.id}/contracts`" class="back-link">
          Volver a contratos de {{ company.name }}
        </Link>
        <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">Gestión comercial</p>
        <div class="flex flex-wrap items-end justify-between gap-3">
          <div>
            <h1 class="text-2xl font-bold text-[#18364b]">{{ contract.name }}</h1>
            <p class="mt-1 text-sm text-[#627d91]">
              {{ company.name }} · Referencia {{ contract.reference || 'no indicada' }}
            </p>
          </div>
          <span
            v-if="!canManage"
            class="rounded-full border border-sky-200 bg-sky-50 px-3 py-1 text-xs font-semibold text-sky-900"
          >
            Solo consulta
          </span>
        </div>
      </header>

      <p v-if="flash.success" role="status" class="rounded border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
        {{ flash.success }}
      </p>

      <section class="rounded-sm border border-[#dbe4ea] bg-white p-5 shadow-sm sm:p-7">
        <div>
          <h2 class="text-lg font-bold text-[#18364b]">Cobertura efectiva de módulos</h2>
          <p class="mt-1 text-sm text-[#627d91]">
            Se deduplica cada módulo y se conserva la lista completa de fuentes. Esta cobertura empresarial no concede acceso individual.
          </p>
        </div>
        <div v-if="coverage.length" class="mt-5 grid gap-3 md:grid-cols-2">
          <article v-for="module in coverage" :key="module.id" class="rounded border border-[#dbe4ea] bg-[#fbfcfd] p-4">
            <h3 class="font-bold text-[#18364b]">{{ module.name }} <span class="text-xs font-normal text-[#71899a]">({{ module.code }})</span></h3>
            <ul class="mt-3 flex flex-col gap-2 text-sm text-[#627d91]">
              <li v-for="source in module.sources" :key="`${source.type}-${source.sourceId}`" class="border-l-2 border-[#19b6b1] pl-3">
                <span class="font-semibold text-[#264762]">{{ source.label }}</span>
                <span> · {{ source.contract }} · período #{{ source.periodId }}</span>
              </li>
            </ul>
          </article>
        </div>
        <p v-else class="mt-5 rounded border border-slate-200 bg-slate-50 p-4 text-sm text-[#627d91]">
          No hay módulos con una fuente contractual vigente en este momento.
        </p>
      </section>

      <section v-if="latestRenewablePeriod && canManage" class="rounded-sm border border-[#dbe4ea] bg-white p-5 shadow-sm sm:p-7">
        <h2 class="text-lg font-bold text-[#18364b]">Renovar contrato</h2>
        <p class="mt-1 text-sm text-[#627d91]">
          Se crea otro período y se copian las líneas no canceladas. Las asignaciones individuales no se crean ni se reactivan.
        </p>
        <form class="mt-4 grid gap-4 md:grid-cols-2" @submit.prevent="submitRenewal">
          <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
            Inicio inclusivo
            <input v-model="renewForm.starts_at" type="datetime-local" required class="rounded border border-[#cbd8e0] px-3 py-2.5" />
            <span v-if="renewForm.errors.starts_at" role="alert" class="font-normal text-[#790000]">{{ renewForm.errors.starts_at }}</span>
          </label>
          <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
            Fin exclusivo
            <input v-model="renewForm.ends_at" type="datetime-local" required class="rounded border border-[#cbd8e0] px-3 py-2.5" />
            <span v-if="renewForm.errors.ends_at" role="alert" class="font-normal text-[#790000]">{{ renewForm.errors.ends_at }}</span>
          </label>
          <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73] md:col-span-2">
            Motivo (opcional)
            <textarea v-model="renewForm.reason" rows="2" maxlength="5000" class="rounded border border-[#cbd8e0] px-3 py-2.5" />
            <span v-if="renewForm.errors.reason" role="alert" class="font-normal text-[#790000]">{{ renewForm.errors.reason }}</span>
          </label>
          <div class="md:col-span-2">
            <button type="submit" :disabled="renewForm.processing" class="rounded bg-[#790000] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#5f0000] disabled:opacity-60">
              Crear renovación
            </button>
          </div>
        </form>
      </section>

      <section class="flex flex-col gap-5">
        <h2 class="text-lg font-bold text-[#18364b]">Historial de períodos</h2>
        <article v-for="period in contract.periods" :key="period.id" class="rounded-sm border border-[#dbe4ea] bg-white p-5 shadow-sm sm:p-7">
          <header class="flex flex-col gap-3 border-b border-[#e6edf1] pb-4 sm:flex-row sm:items-start sm:justify-between">
            <div>
              <div class="flex flex-wrap items-center gap-2">
                <h3 class="text-base font-bold text-[#18364b]">Período #{{ period.id }}</h3>
                <span class="rounded-full border border-[#dbe4ea] bg-[#f7fafb] px-2.5 py-1 text-xs font-semibold">
                  {{ statusLabel(period.status) }}
                </span>
              </div>
              <p class="mt-2 text-sm text-[#627d91]">
                {{ formatDate(period.startsAt) }} incluido — {{ formatDate(period.endsAt) }} excluido
              </p>
            </div>
            <div v-if="canManage" class="flex flex-wrap gap-2">
              <button
                v-if="period.canActivate"
                type="button"
                :disabled="eventForm(`period-${period.id}-activate`).processing"
                class="rounded border border-emerald-700 px-3 py-2 text-xs font-semibold text-emerald-800 hover:bg-emerald-50 disabled:opacity-60"
                @click="submitPeriodAction(period, 'activate')"
              >
                Activar
              </button>
              <button
                v-if="period.canSuspend"
                type="button"
                class="rounded border border-amber-700 px-3 py-2 text-xs font-semibold text-amber-800 hover:bg-amber-50"
                @click="toggleCancellation(`period-${period.id}-suspend`)"
              >
                Suspender
              </button>
              <button
                v-if="period.canResume"
                type="button"
                class="rounded border border-emerald-700 px-3 py-2 text-xs font-semibold text-emerald-800 hover:bg-emerald-50"
                @click="submitPeriodAction(period, 'resume')"
              >
                Reanudar
              </button>
              <button
                v-if="period.canCancel"
                type="button"
                class="rounded border border-[#790000] px-3 py-2 text-xs font-semibold text-[#790000] hover:bg-[#790000]/5"
                @click="toggleCancellation(`period-${period.id}-cancel`)"
              >
                Cancelar período
              </button>
            </div>
          </header>

          <div
            v-if="openedCancelForm === `period-${period.id}-suspend` || openedCancelForm === `period-${period.id}-cancel`"
            class="mt-4 rounded border border-amber-200 bg-amber-50 p-4"
          >
            <form class="flex flex-col gap-3" @submit.prevent="submitPeriodAction(period, openedCancelForm.endsWith('suspend') ? 'suspend' : 'cancel')">
              <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
                Motivo
                <textarea
                  v-model="eventForm(openedCancelForm).reason"
                  required
                  minlength="3"
                  rows="2"
                  maxlength="5000"
                  class="rounded border border-[#cbd8e0] px-3 py-2"
                />
              </label>
              <span v-if="eventForm(openedCancelForm).errors.reason" role="alert" class="text-sm text-[#790000]">
                {{ eventForm(openedCancelForm).errors.reason }}
              </span>
              <button type="submit" class="w-fit rounded bg-[#790000] px-3 py-2 text-xs font-semibold text-white">
                Confirmar operación
              </button>
            </form>
          </div>

          <div class="mt-5 grid gap-5 xl:grid-cols-2">
            <section class="flex flex-col gap-3">
              <div class="flex items-center justify-between gap-3">
                <h4 class="font-bold text-[#18364b]">Productos contratados</h4>
                <span class="text-xs text-[#71899a]">Snapshots de módulos al contratar</span>
              </div>
              <article v-for="item in period.products" :key="item.id" class="rounded border border-[#dbe4ea] p-4">
                <div class="flex items-start justify-between gap-3">
                  <div>
                    <h5 class="font-semibold">{{ item.name }} <span class="text-xs font-normal text-[#71899a]">({{ item.code }})</span></h5>
                    <p class="mt-1 text-xs text-[#627d91]">
                      Cantidad: {{ item.quantity }}
                      <span v-if="item.unitPrice"> · {{ item.unitPrice }} {{ item.currency }}</span>
                    </p>
                  </div>
                  <span v-if="item.cancelled" class="text-xs font-semibold text-[#790000]">Cancelado</span>
                  <button
                    v-else-if="canManage"
                    type="button"
                    class="text-xs font-semibold text-[#790000] hover:underline"
                    @click="toggleCancellation(`product-${period.id}-${item.id}`)"
                  >
                    Cancelar producto
                  </button>
                </div>
                <p class="mt-3 text-xs font-semibold text-[#627d91]">Módulos congelados en esta línea</p>
                <p class="mt-1 text-sm text-[#627d91]">
                  {{ item.modules.length ? item.modules.map((module) => module.name).join(', ') : 'Sin módulos asociados al producto' }}
                </p>
                <form
                  v-if="openedCancelForm === `product-${period.id}-${item.id}`"
                  class="mt-3 flex flex-col gap-2 border-t border-[#edf1f3] pt-3"
                  @submit.prevent="submitLineCancellation(period, item, 'product')"
                >
                  <label class="text-xs font-semibold text-[#455f73]">
                    Motivo obligatorio
                    <textarea v-model="eventForm(`product-${period.id}-${item.id}`).reason" required minlength="3" rows="2" maxlength="5000" class="mt-1 w-full rounded border border-[#cbd8e0] px-3 py-2" />
                  </label>
                  <span v-if="eventForm(`product-${period.id}-${item.id}`).errors.reason" role="alert" class="text-xs text-[#790000]">
                    {{ eventForm(`product-${period.id}-${item.id}`).errors.reason }}
                  </span>
                  <button type="submit" class="w-fit rounded bg-[#790000] px-3 py-2 text-xs font-semibold text-white">Confirmar cancelación</button>
                </form>
              </article>
              <p v-if="period.products.length === 0" class="text-sm text-[#71899a]">Sin líneas de producto.</p>
            </section>

            <section class="flex flex-col gap-3">
              <h4 class="font-bold text-[#18364b]">Módulos contratados directamente</h4>
              <article v-for="item in period.directModules" :key="item.id" class="rounded border border-[#dbe4ea] p-4">
                <div class="flex items-center justify-between gap-3">
                  <div>
                    <h5 class="font-semibold">{{ item.name }}</h5>
                    <p class="text-xs text-[#71899a]">{{ item.code }}</p>
                  </div>
                  <span v-if="item.cancelled" class="text-xs font-semibold text-[#790000]">Cancelado</span>
                  <button
                    v-else-if="canManage"
                    type="button"
                    class="text-xs font-semibold text-[#790000] hover:underline"
                    @click="toggleCancellation(`module-${period.id}-${item.id}`)"
                  >
                    Cancelar módulo
                  </button>
                </div>
                <form
                  v-if="openedCancelForm === `module-${period.id}-${item.id}`"
                  class="mt-3 flex flex-col gap-2 border-t border-[#edf1f3] pt-3"
                  @submit.prevent="submitLineCancellation(period, item, 'module')"
                >
                  <label class="text-xs font-semibold text-[#455f73]">
                    Motivo obligatorio
                    <textarea v-model="eventForm(`module-${period.id}-${item.id}`).reason" required minlength="3" rows="2" maxlength="5000" class="mt-1 w-full rounded border border-[#cbd8e0] px-3 py-2" />
                  </label>
                  <span v-if="eventForm(`module-${period.id}-${item.id}`).errors.reason" role="alert" class="text-xs text-[#790000]">
                    {{ eventForm(`module-${period.id}-${item.id}`).errors.reason }}
                  </span>
                  <button type="submit" class="w-fit rounded bg-[#790000] px-3 py-2 text-xs font-semibold text-white">Confirmar cancelación</button>
                </form>
              </article>
              <p v-if="period.directModules.length === 0" class="text-sm text-[#71899a]">Sin módulos directos.</p>
            </section>
          </div>

          <section v-if="canManage && period.canAddLines" class="mt-5 grid gap-5 border-t border-[#e6edf1] pt-5 xl:grid-cols-2">
            <form class="flex flex-col gap-3 rounded border border-[#dbe4ea] p-4" @submit.prevent="submitProduct(period)">
              <h4 class="font-bold text-[#18364b]">Agregar producto</h4>
              <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
                Producto
                <select v-model.number="productForm(period.id).product_id" required class="rounded border border-[#cbd8e0] bg-white px-3 py-2.5">
                  <option disabled value="">Selecciona un producto activo</option>
                  <option v-for="product in products" :key="product.id" :value="product.id">{{ product.name }} — {{ product.code }}</option>
                </select>
                <span v-if="productForm(period.id).errors.product_id" role="alert" class="font-normal text-[#790000]">{{ productForm(period.id).errors.product_id }}</span>
              </label>
              <div class="grid gap-3 sm:grid-cols-3">
                <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
                  Cantidad
                  <input v-model.number="productForm(period.id).quantity" type="number" min="1" max="65535" required class="rounded border border-[#cbd8e0] px-3 py-2.5" />
                  <span v-if="productForm(period.id).errors.quantity" role="alert" class="font-normal text-[#790000]">{{ productForm(period.id).errors.quantity }}</span>
                </label>
                <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
                  Precio unitario
                  <input v-model="productForm(period.id).unit_price" type="number" min="0" step="0.01" class="rounded border border-[#cbd8e0] px-3 py-2.5" @input="clearCurrencyWithoutPrice(period.id)" />
                  <span v-if="productForm(period.id).errors.unit_price" role="alert" class="font-normal text-[#790000]">{{ productForm(period.id).errors.unit_price }}</span>
                </label>
                <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
                  Moneda
                  <select
                    v-model="productForm(period.id).currency"
                    :required="productForm(period.id).unit_price !== ''"
                    :disabled="productForm(period.id).unit_price === ''"
                    class="rounded border border-[#cbd8e0] bg-white px-3 py-2.5 disabled:cursor-not-allowed disabled:bg-[#f3f6f8] disabled:text-[#71899a]"
                  >
                    <option value="">Selecciona una moneda</option>
                    <option v-for="currency in currencyOptions" :key="currency.code" :value="currency.code">
                      {{ currency.name }} ({{ currency.code }})
                    </option>
                  </select>
                  <span v-if="productForm(period.id).errors.currency" role="alert" class="font-normal text-[#790000]">{{ productForm(period.id).errors.currency }}</span>
                </label>
              </div>
              <button type="submit" :disabled="productForm(period.id).processing || products.length === 0" class="w-fit rounded bg-[#790000] px-4 py-2.5 text-sm font-semibold text-white disabled:opacity-60">
                Agregar producto
              </button>
            </form>

            <form class="flex flex-col gap-3 rounded border border-[#dbe4ea] p-4" @submit.prevent="submitModule(period)">
              <h4 class="font-bold text-[#18364b]">Contratar módulo directamente</h4>
              <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
                Módulo
                <select v-model.number="moduleForm(period.id).module_id" required class="rounded border border-[#cbd8e0] bg-white px-3 py-2.5">
                  <option disabled value="">Selecciona un módulo activo</option>
                  <option v-for="module in modules" :key="module.id" :value="module.id">{{ module.name }} — {{ module.code }}</option>
                </select>
                <span v-if="moduleForm(period.id).errors.module_id" role="alert" class="font-normal text-[#790000]">{{ moduleForm(period.id).errors.module_id }}</span>
              </label>
              <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
                Motivo o referencia (opcional)
                <textarea v-model="moduleForm(period.id).reason" rows="2" maxlength="5000" class="rounded border border-[#cbd8e0] px-3 py-2.5" />
                <span v-if="moduleForm(period.id).errors.reason" role="alert" class="font-normal text-[#790000]">{{ moduleForm(period.id).errors.reason }}</span>
              </label>
              <button type="submit" :disabled="moduleForm(period.id).processing || modules.length === 0" class="w-fit rounded bg-[#790000] px-4 py-2.5 text-sm font-semibold text-white disabled:opacity-60">
                Contratar módulo
              </button>
            </form>
          </section>

          <section class="mt-5 border-t border-[#e6edf1] pt-5">
            <h4 class="font-bold text-[#18364b]">Historial de operaciones</h4>
            <ul class="mt-3 flex flex-col gap-2 text-sm">
              <li v-for="(event, index) in period.events" :key="`${event.action}-${index}`" class="flex flex-col gap-1 border-l-2 border-[#cbd8e0] pl-3 sm:flex-row sm:items-start sm:justify-between">
                <span><strong>{{ actionLabel(event.action) }}</strong> · {{ event.actor || 'Sistema' }}</span>
                <span class="text-xs text-[#71899a]">{{ formatDate(event.at) }}<span v-if="event.reason"> · {{ event.reason }}</span></span>
              </li>
            </ul>
            <p v-if="period.events.length === 0" class="mt-2 text-sm text-[#71899a]">Sin eventos registrados.</p>
          </section>
        </article>
        <p v-if="contract.periods.length === 0" class="rounded border border-slate-200 bg-slate-50 p-4 text-sm text-[#627d91]">
          El contrato todavía no tiene períodos de vigencia.
        </p>
      </section>
    </div>
  </main>
</template>
