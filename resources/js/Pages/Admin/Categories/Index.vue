<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';

const props = defineProps({
  categories: {
    type: Object,
    required: true,
  },
  search: {
    type: String,
    default: '',
  },
});

const page = usePage();
const flash = computed(() => page.props.flash ?? {});
const exportUrl = computed(() => props.search === ''
  ? '/admin/categories/export'
  : `/admin/categories/export?search=${encodeURIComponent(props.search)}`);
const searchForm = useForm({ search: props.search });
const form = useForm({
  name_es: '',
  name_en: '',
  name_pt: '',
  price: '',
  observation: '',
});
const editingId = ref(null);

function searchCategories() {
  searchForm.get('/admin/categories', {
    preserveState: true,
    replace: true,
  });
}

function editCategory(category) {
  editingId.value = category.id;
  form.name_es = category.name_es;
  form.name_en = category.name_en;
  form.name_pt = category.name_pt;
  form.price = category.price;
  form.observation = category.observation ?? '';
  form.clearErrors();
}

function resetForm() {
  editingId.value = null;
  form.reset();
  form.clearErrors();
}

function saveCategory() {
  if (editingId.value === null) {
    form.post('/admin/categories', { onSuccess: resetForm });
    return;
  }

  form.put(`/admin/categories/${editingId.value}`, { onSuccess: resetForm });
}

function deleteCategory(category) {
  if (! window.confirm(`¿Eliminar la categoría «${category.name_es}»?`)) {
    return;
  }

  router.delete(`/admin/categories/${category.id}`);
}

function paginationLabel(label) {
  return label.replace('&laquo;', '‹').replace('&raquo;', '›');
}

</script>

<template>
  <Head title="Categorías - DATAella" />

  <main class="min-h-screen bg-[#f3f6f8] px-4 py-8 text-[#264762] sm:px-8">
    <div class="mx-auto flex max-w-6xl flex-col gap-6">
      <header class="flex flex-col gap-3 border-b border-[#dbe4ea] pb-5 sm:flex-row sm:items-end sm:justify-between">
        <div class="flex flex-col gap-1">
          <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">Administración DATAella</p>
          <h1 class="text-2xl font-bold text-[#18364b]">Categorías</h1>
          <p class="max-w-3xl text-sm text-[#627d91]">Gestiona las categorías y su valor para el catálogo comercial.</p>
        </div>
        <div class="flex flex-wrap gap-4 print:hidden">
          <Link href="/admin/products" class="text-sm font-semibold text-[#790000] hover:underline">Catálogo</Link>
          <Link href="/admin/actions" class="text-sm font-semibold text-[#790000] hover:underline">Acciones</Link>
          <Link href="/" class="text-sm font-semibold text-[#790000] hover:underline">Volver al portal</Link>
          <Link :href="exportUrl" target="_blank" class="rounded border border-[#790000] px-3 py-2 text-sm font-semibold text-[#790000] hover:bg-[#790000]/5">
            Imprimir / Guardar PDF
          </Link>
        </div>
      </header>

      <p v-if="flash.success" role="status" class="rounded border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 print:hidden">
        {{ flash.success }}
      </p>
      <p v-if="flash.error" role="alert" class="rounded border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-[#790000] print:hidden">
        {{ flash.error }}
      </p>

      <section class="rounded-sm border border-[#dbe4ea] bg-white p-5 shadow-sm print:hidden">
        <h2 class="mb-4 text-lg font-bold text-[#18364b]">{{ editingId === null ? 'Crear categoría' : 'Editar categoría' }}</h2>
        <form class="flex flex-col gap-4" @submit.prevent="saveCategory">
          <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
            <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
              Nombre en español
              <input v-model="form.name_es" required maxlength="255" class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm" />
              <span v-if="form.errors.name_es" role="alert" class="font-normal text-[#790000]">{{ form.errors.name_es }}</span>
            </label>
            <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
              Nombre en inglés
              <input v-model="form.name_en" required maxlength="255" class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm" />
              <span v-if="form.errors.name_en" role="alert" class="font-normal text-[#790000]">{{ form.errors.name_en }}</span>
            </label>
            <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
              Nombre en portugués
              <input v-model="form.name_pt" required maxlength="255" class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm" />
              <span v-if="form.errors.name_pt" role="alert" class="font-normal text-[#790000]">{{ form.errors.name_pt }}</span>
            </label>
          </div>
          <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
              Precio
              <input v-model="form.price" required type="number" min="0" max="9999999999.99" step="0.01" class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm" />
              <span v-if="form.errors.price" role="alert" class="font-normal text-[#790000]">{{ form.errors.price }}</span>
            </label>
            <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
              Observación
              <textarea v-model="form.observation" rows="2" maxlength="2000" class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm" />
              <span v-if="form.errors.observation" role="alert" class="font-normal text-[#790000]">{{ form.errors.observation }}</span>
            </label>
          </div>
          <div class="flex flex-wrap gap-3">
            <button type="submit" :disabled="form.processing" class="rounded bg-[#790000] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#5f0000] disabled:opacity-60">
              {{ form.processing ? 'Guardando...' : editingId === null ? 'Crear categoría' : 'Guardar cambios' }}
            </button>
            <button v-if="editingId !== null" type="button" class="rounded border border-[#cbd8e0] px-4 py-2.5 text-sm font-semibold" @click="resetForm">
              Cancelar edición
            </button>
          </div>
        </form>
      </section>

      <section class="overflow-hidden rounded-sm border border-[#dbe4ea] bg-white shadow-sm">
        <form class="flex flex-col gap-3 border-b border-[#e6edf1] p-5 sm:flex-row print:hidden" @submit.prevent="searchCategories">
          <label for="category-search" class="sr-only">Buscar categorías</label>
          <input id="category-search" v-model="searchForm.search" type="search" maxlength="100" placeholder="Buscar por nombre" class="min-w-0 flex-1 rounded border border-[#cbd8e0] px-3 py-2.5 text-sm outline-none focus:border-[#790000] focus:ring-2 focus:ring-[#790000]/15" />
          <button type="submit" :disabled="searchForm.processing" class="rounded border border-[#790000] px-4 py-2.5 text-sm font-semibold text-[#790000] hover:bg-[#790000]/5 disabled:opacity-60">
            Buscar
          </button>
        </form>

        <div class="overflow-x-auto">
          <table class="w-full min-w-[820px] border-collapse text-left text-sm">
            <thead class="bg-[#f7fafb] text-xs uppercase tracking-wide text-[#71899a]">
              <tr>
                <th scope="col" class="px-5 py-3 font-semibold">Español</th>
                <th scope="col" class="px-5 py-3 font-semibold">Inglés</th>
                <th scope="col" class="px-5 py-3 font-semibold">Portugués</th>
                <th scope="col" class="px-5 py-3 font-semibold">Precio</th>
                <th scope="col" class="px-5 py-3 font-semibold">Observación</th>
                <th scope="col" class="px-5 py-3 font-semibold">Productos</th>
                <th scope="col" class="px-5 py-3 text-right font-semibold print:hidden">Acciones</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[#edf1f3]">
              <tr v-for="category in categories.data" :key="category.id" class="hover:bg-[#fbfcfd]">
                <td class="px-5 py-4 font-semibold">{{ category.name_es }}</td>
                <td class="px-5 py-4">{{ category.name_en }}</td>
                <td class="px-5 py-4">{{ category.name_pt }}</td>
                <td class="px-5 py-4">{{ category.price }}</td>
                <td class="px-5 py-4 text-[#627d91]">{{ category.observation || '—' }}</td>
                <td class="px-5 py-4">{{ category.productsCount }}</td>
                <td class="px-5 py-4 text-right print:hidden">
                  <div class="flex justify-end gap-3">
                    <button type="button" class="font-semibold text-[#790000] hover:underline" @click="editCategory(category)">Editar</button>
                    <button type="button" class="font-semibold text-rose-700 hover:underline" @click="deleteCategory(category)">Eliminar</button>
                  </div>
                </td>
              </tr>
              <tr v-if="categories.data.length === 0">
                <td colspan="7" class="px-5 py-10 text-center text-sm text-[#71899a]">No hay categorías para mostrar.</td>
              </tr>
            </tbody>
          </table>
        </div>

        <nav v-if="categories.links.length > 3" aria-label="Paginación de categorías" class="flex flex-wrap items-center justify-center gap-1 border-t border-[#e6edf1] px-4 py-3 print:hidden">
          <template v-for="link in categories.links" :key="`${link.label}-${link.url}`">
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
