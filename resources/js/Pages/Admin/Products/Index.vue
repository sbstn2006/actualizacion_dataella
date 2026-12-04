<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';

const props = defineProps({
  products: {
    type: Object,
    required: true,
  },
  categories: {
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
const form = useForm({
  name: '',
  code: '',
  description: '',
  category_id: '',
  classification: '',
  price: '',
  type: '',
  product_range: '',
  unit: '',
  status: 'active',
});

function searchProducts() {
  searchForm.get('/admin/products', {
    preserveState: true,
    replace: true,
  });
}

function editProduct(product) {
  editingId.value = product.id;
  form.name = product.name;
  form.code = product.code;
  form.description = product.description ?? '';
  form.category_id = product.categoryId || '';
  form.classification = product.classification ?? '';
  form.price = product.price ?? '';
  form.type = product.type ?? '';
  form.product_range = product.range ?? '';
  form.unit = product.unit ?? '';
  form.status = product.status;
  form.clearErrors();
}

function resetForm() {
  editingId.value = null;
  form.reset();
  form.clearErrors();
}

function saveProduct() {
  if (editingId.value === null) {
    form.post('/admin/products', { onSuccess: resetForm });
    return;
  }

  form.put(`/admin/products/${editingId.value}`, { onSuccess: resetForm });
}

function deleteProduct(product) {
  if (! window.confirm(`¿Eliminar el producto «${product.name}»?`)) {
    return;
  }

  router.delete(`/admin/products/${product.id}`);
}

function paginationLabel(label) {
  return label.replace('&laquo;', '‹').replace('&raquo;', '›');
}
</script>

<template>
  <Head title="Catálogo - DATAella" />

  <main class="min-h-screen bg-[#f3f6f8] px-4 py-8 text-[#264762] sm:px-8">
    <div class="mx-auto flex max-w-7xl flex-col gap-6">
      <header class="flex flex-col gap-3 border-b border-[#dbe4ea] pb-5 sm:flex-row sm:items-end sm:justify-between">
        <div class="flex flex-col gap-1">
          <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">Administración DATAella</p>
          <h1 class="text-2xl font-bold text-[#18364b]">Catálogo</h1>
          <p class="max-w-3xl text-sm text-[#627d91]">Productos compartidos por DATAella, clasificados sin alterar sus contratos ni asignaciones actuales.</p>
        </div>
        <div class="flex flex-wrap gap-4">
          <Link href="/admin/categories" class="text-sm font-semibold text-[#790000] hover:underline">Categorías</Link>
          <Link href="/admin/actions" class="text-sm font-semibold text-[#790000] hover:underline">Acciones</Link>
          <Link href="/" class="text-sm font-semibold text-[#790000] hover:underline">Volver al portal</Link>
        </div>
      </header>

      <p v-if="flash.success" role="status" class="rounded border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
        {{ flash.success }}
      </p>
      <p v-if="flash.error" role="alert" class="rounded border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-[#790000]">
        {{ flash.error }}
      </p>

      <section class="rounded-sm border border-[#dbe4ea] bg-white p-5 shadow-sm">
        <h2 class="mb-4 text-lg font-bold text-[#18364b]">{{ editingId === null ? 'Crear producto' : 'Editar producto' }}</h2>
        <form class="flex flex-col gap-4" @submit.prevent="saveProduct">
          <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
            <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
              Nombre
              <input v-model="form.name" required maxlength="255" class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm" />
              <span v-if="form.errors.name" role="alert" class="font-normal text-[#790000]">{{ form.errors.name }}</span>
            </label>
            <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
              Código
              <input v-model="form.code" required maxlength="100" class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm" />
              <span v-if="form.errors.code" role="alert" class="font-normal text-[#790000]">{{ form.errors.code }}</span>
            </label>
            <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
              Categoría
              <select v-model="form.category_id" required class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm">
                <option value="" disabled>Seleccionar categoría</option>
                <option v-for="category in categories" :key="category.id" :value="category.id">{{ category.name_es }}</option>
              </select>
              <span v-if="form.errors.category_id" role="alert" class="font-normal text-[#790000]">{{ form.errors.category_id }}</span>
            </label>
            <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
              Clasificación
              <input v-model="form.classification" required maxlength="100" class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm" />
              <span v-if="form.errors.classification" role="alert" class="font-normal text-[#790000]">{{ form.errors.classification }}</span>
            </label>
            <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
              Precio
              <input v-model="form.price" required type="number" min="0" max="9999999999.99" step="0.01" class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm" />
              <span v-if="form.errors.price" role="alert" class="font-normal text-[#790000]">{{ form.errors.price }}</span>
            </label>
            <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
              Tipo
              <input v-model="form.type" required maxlength="100" class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm" />
              <span v-if="form.errors.type" role="alert" class="font-normal text-[#790000]">{{ form.errors.type }}</span>
            </label>
            <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
              Rango
              <input v-model="form.product_range" required maxlength="100" class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm" />
              <span v-if="form.errors.product_range" role="alert" class="font-normal text-[#790000]">{{ form.errors.product_range }}</span>
            </label>
            <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
              Unidad de medida
              <input v-model="form.unit" required maxlength="50" class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm" />
              <span v-if="form.errors.unit" role="alert" class="font-normal text-[#790000]">{{ form.errors.unit }}</span>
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
          <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
            Descripción
            <textarea v-model="form.description" rows="2" class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm" />
            <span v-if="form.errors.description" role="alert" class="font-normal text-[#790000]">{{ form.errors.description }}</span>
          </label>
          <div class="flex flex-wrap gap-3">
            <button type="submit" :disabled="form.processing" class="rounded bg-[#790000] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#5f0000] disabled:opacity-60">
              {{ form.processing ? 'Guardando...' : editingId === null ? 'Crear producto' : 'Guardar cambios' }}
            </button>
            <button v-if="editingId !== null" type="button" class="rounded border border-[#cbd8e0] px-4 py-2.5 text-sm font-semibold" @click="resetForm">
              Cancelar edición
            </button>
          </div>
        </form>
      </section>

      <section class="overflow-hidden rounded-sm border border-[#dbe4ea] bg-white shadow-sm">
        <form class="flex flex-col gap-3 border-b border-[#e6edf1] p-5 sm:flex-row" @submit.prevent="searchProducts">
          <label for="product-search" class="sr-only">Buscar productos</label>
          <input id="product-search" v-model="searchForm.search" type="search" maxlength="100" placeholder="Buscar por nombre, código, clasificación o tipo" class="min-w-0 flex-1 rounded border border-[#cbd8e0] px-3 py-2.5 text-sm outline-none focus:border-[#790000] focus:ring-2 focus:ring-[#790000]/15" />
          <button type="submit" :disabled="searchForm.processing" class="rounded border border-[#790000] px-4 py-2.5 text-sm font-semibold text-[#790000] hover:bg-[#790000]/5 disabled:opacity-60">Buscar</button>
        </form>

        <div class="overflow-x-auto">
          <table class="w-full min-w-[1050px] border-collapse text-left text-sm">
            <thead class="bg-[#f7fafb] text-xs uppercase tracking-wide text-[#71899a]">
              <tr>
                <th scope="col" class="px-4 py-3 font-semibold">Producto</th>
                <th scope="col" class="px-4 py-3 font-semibold">Código</th>
                <th scope="col" class="px-4 py-3 font-semibold">Categoría</th>
                <th scope="col" class="px-4 py-3 font-semibold">Clasificación</th>
                <th scope="col" class="px-4 py-3 font-semibold">Precio</th>
                <th scope="col" class="px-4 py-3 font-semibold">Tipo / rango / unidad</th>
                <th scope="col" class="px-4 py-3 font-semibold">Estado</th>
                <th scope="col" class="px-4 py-3 text-right font-semibold">Acciones</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[#edf1f3]">
              <tr v-for="product in products.data" :key="product.id" class="hover:bg-[#fbfcfd]">
                <td class="px-4 py-4 font-semibold">{{ product.name }}</td>
                <td class="px-4 py-4 font-mono text-xs">{{ product.code }}</td>
                <td class="px-4 py-4">{{ product.categoryName || '—' }}</td>
                <td class="px-4 py-4">{{ product.classification || '—' }}</td>
                <td class="px-4 py-4">{{ product.price || '—' }}</td>
                <td class="px-4 py-4">{{ [product.type, product.range, product.unit].filter(Boolean).join(' / ') || '—' }}</td>
                <td class="px-4 py-4">{{ product.status === 'active' ? 'Activo' : 'Inactivo' }}</td>
                <td class="px-4 py-4 text-right">
                  <div class="flex justify-end gap-3">
                    <button type="button" class="font-semibold text-[#790000] hover:underline" @click="editProduct(product)">Editar</button>
                    <button type="button" class="font-semibold text-rose-700 hover:underline" @click="deleteProduct(product)">Eliminar</button>
                  </div>
                </td>
              </tr>
              <tr v-if="products.data.length === 0">
                <td colspan="8" class="px-5 py-10 text-center text-sm text-[#71899a]">No hay productos para mostrar.</td>
              </tr>
            </tbody>
          </table>
        </div>

        <nav v-if="products.links.length > 3" aria-label="Paginación de productos" class="flex flex-wrap items-center justify-center gap-1 border-t border-[#e6edf1] px-4 py-3">
          <template v-for="link in products.links" :key="`${link.label}-${link.url}`">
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
