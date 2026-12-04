<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';

const props = defineProps({
  company: {
    type: Object,
    required: true,
  },
  companyProducts: {
    type: Object,
    required: true,
  },
  products: {
    type: Array,
    required: true,
  },
  actions: {
    type: Array,
    required: true,
  },
  search: {
    type: String,
    default: '',
  },
});

const page = usePage();
const flash = computed(() => page.props.flash ?? {});
const searchForm = useForm({ search: props.search });
const editingId = ref(null);
const detailFields = ref([{ label: '', value: '' }]);
const form = useForm({
  product_id: '',
  custom_name: '',
  configuration: [],
  actions: [],
  status: 'active',
});

const baseUrl = `/admin/companies/${props.company.id}/custom-products`;

function searchProducts() {
  searchForm.get(baseUrl, {
    preserveState: true,
    replace: true,
  });
}

function addDetailField() {
  detailFields.value.push({ label: '', value: '' });
}

function removeDetailField(index) {
  detailFields.value.splice(index, 1);
}

function editCompanyProduct(companyProduct) {
  editingId.value = companyProduct.id;
  form.product_id = companyProduct.productId;
  form.custom_name = companyProduct.customName ?? '';
  form.configuration = companyProduct.configuration ?? [];
  form.actions = companyProduct.actions.map((action) => action.id);
  form.status = companyProduct.status;
  detailFields.value = form.configuration.length
    ? form.configuration.map((field) => ({ label: field.label, value: field.value ?? '' }))
    : [{ label: '', value: '' }];
  form.clearErrors();
}

function resetForm() {
  editingId.value = null;
  form.reset();
  form.clearErrors();
  detailFields.value = [{ label: '', value: '' }];
}

function saveCompanyProduct() {
  form.configuration = detailFields.value
    .filter((field) => field.label.trim() !== '' || field.value.trim() !== '')
    .map((field) => ({
      label: field.label.trim(),
      value: field.value,
    }));

  if (editingId.value === null) {
    form.post(baseUrl, { onSuccess: resetForm });
    return;
  }

  form.put(`${baseUrl}/${editingId.value}`, { onSuccess: resetForm });
}

function deleteCompanyProduct(companyProduct) {
  if (! window.confirm(`¿Eliminar «${companyProduct.customName || companyProduct.productName}» de ${props.company.name}?`)) {
    return;
  }

  router.delete(`${baseUrl}/${companyProduct.id}`);
}

function configurationLabel(configuration) {
  return configuration.length
    ? configuration.map((field) => `${field.label}: ${field.value || '—'}`).join(' · ')
    : '—';
}

function actionLabel(companyProduct) {
  return companyProduct.actions.map((action) => action.name).join(', ') || '—';
}

function paginationLabel(label) {
  return label.replace('&laquo;', '‹').replace('&raquo;', '›');
}
</script>

<template>
  <Head :title="`Productos personalizados - ${company.name} - DATAella`" />

  <main class="min-h-screen bg-[#f3f6f8] px-4 py-8 text-[#264762] sm:px-8">
    <div class="mx-auto flex max-w-6xl flex-col gap-6">
      <header class="flex flex-col gap-3 border-b border-[#dbe4ea] pb-5 sm:flex-row sm:items-end sm:justify-between">
        <div class="flex flex-col gap-1">
          <div class="flex flex-wrap gap-4">
            <Link href="/admin/custom-products" class="w-fit text-sm font-semibold text-[#790000] hover:underline">
              Buscar otro cliente
            </Link>
            <Link :href="`/admin/companies/${company.id}`" class="w-fit text-sm font-semibold text-[#790000] hover:underline">
              Volver a {{ company.name }}
            </Link>
          </div>
          <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">Cliente personalizado</p>
          <h1 class="text-2xl font-bold text-[#18364b]">{{ company.name }}</h1>
          <p class="max-w-3xl text-sm text-[#627d91]">Productos, información específica y acciones asociadas a este cliente.</p>
        </div>
      </header>

      <p v-if="flash.success" role="status" class="rounded border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
        {{ flash.success }}
      </p>
      <p v-if="flash.error" role="alert" class="rounded border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-[#790000]">
        {{ flash.error }}
      </p>

      <section class="rounded-sm border border-[#dbe4ea] bg-white p-5 shadow-sm">
        <h2 class="mb-4 text-lg font-bold text-[#18364b]">
          {{ editingId === null ? 'Asociar producto al cliente' : 'Editar producto personalizado' }}
        </h2>
        <form class="flex flex-col gap-5" @submit.prevent="saveCompanyProduct">
          <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
            <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
              Producto del catálogo
              <select v-model="form.product_id" required class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm">
                <option value="" disabled>Seleccionar producto</option>
                <option v-for="product in products" :key="product.id" :value="product.id">
                  {{ product.name }} ({{ product.code }})
                </option>
              </select>
              <span v-if="form.errors.product_id" role="alert" class="font-normal text-[#790000]">{{ form.errors.product_id }}</span>
            </label>
            <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
              Nombre personalizado
              <input v-model="form.custom_name" maxlength="255" class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm" />
              <span v-if="form.errors.custom_name" role="alert" class="font-normal text-[#790000]">{{ form.errors.custom_name }}</span>
            </label>
            <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
              Estado
              <select v-model="form.status" required class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm">
                <option value="active">Activo</option>
                <option value="inactive">Inactivo</option>
              </select>
              <span v-if="form.errors.status" role="alert" class="font-normal text-[#790000]">{{ form.errors.status }}</span>
            </label>
          </div>

          <div class="flex flex-col gap-3 border-t border-[#e6edf1] pt-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
              <div>
                <h3 class="font-bold text-[#18364b]">Información específica</h3>
                <p class="text-xs text-[#71899a]">Agrega pares de campo y valor propios de este producto para el cliente.</p>
              </div>
              <button type="button" class="rounded border border-[#cbd8e0] px-3 py-2 text-sm font-semibold hover:bg-[#f3f6f8]" @click="addDetailField">
                + Agregar campo
              </button>
            </div>
            <div v-for="(field, index) in detailFields" :key="index" class="grid grid-cols-1 items-start gap-3 sm:grid-cols-[1fr_2fr_auto]">
              <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
                Campo
                <input v-model="field.label" maxlength="100" class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm" />
                <span v-if="form.errors[`configuration.${index}.label`]" role="alert" class="font-normal text-[#790000]">
                  {{ form.errors[`configuration.${index}.label`] }}
                </span>
              </label>
              <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
                Valor
                <input v-model="field.value" maxlength="1000" class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm" />
                <span v-if="form.errors[`configuration.${index}.value`]" role="alert" class="font-normal text-[#790000]">
                  {{ form.errors[`configuration.${index}.value`] }}
                </span>
              </label>
              <button v-if="detailFields.length > 1" type="button" class="mt-7 text-sm font-semibold text-[#790000] hover:underline" @click="removeDetailField(index)">
                Quitar
              </button>
            </div>
            <span v-if="form.errors.configuration" role="alert" class="text-sm text-[#790000]">{{ form.errors.configuration }}</span>
          </div>

          <fieldset class="flex flex-col gap-3 border-t border-[#e6edf1] pt-5">
            <legend class="px-1 font-bold text-[#18364b]">Acciones asociadas</legend>
            <div v-if="actions.length" class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
              <label v-for="action in actions" :key="action.id" class="flex items-center gap-2 rounded border border-[#e6edf1] px-3 py-2 text-sm">
                <input v-model="form.actions" type="checkbox" :value="action.id" class="rounded border-[#cbd8e0] text-[#790000] focus:ring-[#790000]" />
                <span>{{ action.name_es }} / {{ action.name_en }} / {{ action.name_pt }}</span>
              </label>
            </div>
            <p v-else class="text-sm text-[#71899a]">Aún no hay acciones en el catálogo.</p>
            <span v-if="form.errors.actions" role="alert" class="text-sm text-[#790000]">{{ form.errors.actions }}</span>
            <span v-if="form.errors['actions.0']" role="alert" class="text-sm text-[#790000]">{{ form.errors['actions.0'] }}</span>
          </fieldset>

          <div class="flex flex-wrap gap-3 border-t border-[#e6edf1] pt-5">
            <button type="submit" :disabled="form.processing" class="rounded bg-[#790000] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#5f0000] disabled:opacity-60">
              {{ form.processing ? 'Guardando...' : editingId === null ? 'Asociar producto' : 'Guardar cambios' }}
            </button>
            <button v-if="editingId !== null" type="button" class="rounded border border-[#cbd8e0] px-4 py-2.5 text-sm font-semibold" @click="resetForm">
              Cancelar edición
            </button>
          </div>
        </form>
      </section>

      <section class="overflow-hidden rounded-sm border border-[#dbe4ea] bg-white shadow-sm">
        <form class="flex flex-col gap-3 border-b border-[#e6edf1] p-5 sm:flex-row" @submit.prevent="searchProducts">
          <label for="custom-product-search" class="sr-only">Buscar productos personalizados</label>
          <input id="custom-product-search" v-model="searchForm.search" type="search" maxlength="100" placeholder="Buscar por producto o nombre personalizado" class="min-w-0 flex-1 rounded border border-[#cbd8e0] px-3 py-2.5 text-sm outline-none focus:border-[#790000] focus:ring-2 focus:ring-[#790000]/15" />
          <button type="submit" :disabled="searchForm.processing" class="rounded border border-[#790000] px-4 py-2.5 text-sm font-semibold text-[#790000] hover:bg-[#790000]/5 disabled:opacity-60">Buscar</button>
        </form>

        <div class="overflow-x-auto">
          <table class="w-full min-w-[980px] border-collapse text-left text-sm">
            <thead class="bg-[#f7fafb] text-xs uppercase tracking-wide text-[#71899a]">
              <tr>
                <th scope="col" class="px-5 py-3 font-semibold">Producto</th>
                <th scope="col" class="px-5 py-3 font-semibold">Nombre personalizado</th>
                <th scope="col" class="px-5 py-3 font-semibold">Información específica</th>
                <th scope="col" class="px-5 py-3 font-semibold">Acciones asociadas</th>
                <th scope="col" class="px-5 py-3 font-semibold">Estado</th>
                <th scope="col" class="px-5 py-3 text-right font-semibold">Acciones</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[#edf1f3]">
              <tr v-for="companyProduct in companyProducts.data" :key="companyProduct.id" class="hover:bg-[#fbfcfd]">
                <td class="px-5 py-4">
                  <p class="font-semibold">{{ companyProduct.productName }}</p>
                  <p class="font-mono text-xs text-[#71899a]">{{ companyProduct.productCode }}</p>
                </td>
                <td class="px-5 py-4">{{ companyProduct.customName || '—' }}</td>
                <td class="px-5 py-4 text-[#627d91]">{{ configurationLabel(companyProduct.configuration) }}</td>
                <td class="px-5 py-4 text-[#627d91]">{{ actionLabel(companyProduct) }}</td>
                <td class="px-5 py-4">{{ companyProduct.status === 'active' ? 'Activo' : 'Inactivo' }}</td>
                <td class="px-5 py-4 text-right">
                  <div class="flex justify-end gap-3">
                    <button type="button" class="font-semibold text-[#790000] hover:underline" @click="editCompanyProduct(companyProduct)">Editar</button>
                    <button type="button" class="font-semibold text-rose-700 hover:underline" @click="deleteCompanyProduct(companyProduct)">Eliminar</button>
                  </div>
                </td>
              </tr>
              <tr v-if="companyProducts.data.length === 0">
                <td colspan="6" class="px-5 py-10 text-center text-sm text-[#71899a]">Este cliente todavía no tiene productos personalizados.</td>
              </tr>
            </tbody>
          </table>
        </div>

        <nav v-if="companyProducts.links.length > 3" aria-label="Paginación de productos personalizados" class="flex flex-wrap items-center justify-center gap-1 border-t border-[#e6edf1] px-4 py-3">
          <template v-for="link in companyProducts.links" :key="`${link.label}-${link.url}`">
            <Link v-if="link.url" :href="link.url" :aria-current="link.active ? 'page' : undefined" :class="link.active ? 'border-[#790000] bg-[#790000] text-white' : 'border-[#dbe4ea] bg-white text-[#455f73] hover:bg-[#f7fafb]'" class="rounded border px-3 py-1.5 text-xs font-semibold">
              {{ paginationLabel(link.label) }}
            </Link>
            <span v-else class="rounded border border-[#e7ecef] px-3 py-1.5 text-xs text-[#a2b1bb]">{{ paginationLabel(link.label) }}</span>
          </template>
        </nav>
      </section>
    </div>
  </main>
</template>
