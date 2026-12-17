<script setup>
import { computed, reactive, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';

const props = defineProps({
  items: { type: Object, required: true },
  filters: { type: Object, default: () => ({ search: '' }) },
  categorias: { type: Array, default: () => [] },
  clasificaciones: { type: Array, default: () => [] },
  tiposProceso: { type: Array, default: () => [] },
});

const page = usePage();
const editingId = ref(null);
const searchText = ref(props.filters?.search ?? '');
const validationErrors = computed(() => Object.values(page.props.errors ?? {}).flat());
const flash = computed(() => page.props.flash ?? {});

const form = reactive({
  grupoES: '',
  grupoEN: '',
  grupoPT: '',
  clasificacion: '',
  precio: '',
  idCategoria: '',
  idTipo: '',
  rango: '',
  unidad_medida: '',
  observacion: '',
});

function resetForm() {
  editingId.value = null;
  form.grupoES = '';
  form.grupoEN = '';
  form.grupoPT = '';
  form.clasificacion = '';
  form.precio = '';
  form.idCategoria = '';
  form.idTipo = '';
  form.rango = '';
  form.unidad_medida = '';
  form.observacion = '';
}

function startEdit(row) {
  editingId.value = row.id;
  form.grupoES = row.grupoES ?? '';
  form.grupoEN = row.grupoEN ?? '';
  form.grupoPT = row.grupoPT ?? '';
  form.clasificacion = row.clasificacion ?? '';
  form.precio = row.precio ?? '';
  form.idCategoria = row.idCategoria ?? '';
  form.idTipo = row.idTipo ?? '';
  form.rango = row.rango ?? '';
  form.unidad_medida = row.unidad_medida ?? '';
  form.observacion = row.observacion ?? '';
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

function saveItem() {
  const payload = {
    grupoES: form.grupoES,
    grupoEN: form.grupoEN || null,
    grupoPT: form.grupoPT || null,
    clasificacion: form.clasificacion || null,
    precio: form.precio !== '' ? Number(form.precio) : 0,
    idCategoria: form.idCategoria !== '' ? Number(form.idCategoria) : null,
    idTipo: form.idTipo !== '' ? Number(form.idTipo) : null,
    rango: form.rango || null,
    unidad_medida: form.unidad_medida || null,
    observacion: form.observacion || null,
  };

  if (editingId.value) {
    router.put(`/catalogo/${editingId.value}`, payload, {
      preserveScroll: true,
      onSuccess: () => resetForm(),
    });
  } else {
    router.post('/catalogo', payload, {
      preserveScroll: true,
      onSuccess: () => resetForm(),
    });
  }
}

function onSearch() {
  router.get(
    '/catalogo',
    { search: searchText.value || undefined },
    { preserveState: true, replace: true }
  );
}

function paginationLabel(label) {
  return label.replace('&laquo;', '‹').replace('&raquo;', '›');
}
</script>

<template>
  <div class="space-y-6 p-6">
    <Head title="Catálogo" />

    <p v-if="flash.success" role="status" class="rounded bg-emerald-50 p-3 text-sm text-emerald-800">
      {{ flash.success }}
    </p>
    <div v-if="validationErrors.length" role="alert" class="rounded bg-rose-50 p-3 text-sm text-rose-800">
      <p v-for="(error, index) in validationErrors" :key="index">{{ error }}</p>
    </div>

    <!-- Registro y edición -->
    <div class="bg-white rounded-lg shadow p-6 space-y-6">
      <div class="flex items-center gap-3">
        <span class="inline-flex items-center justify-center w-9 h-9 rounded bg-red-900 text-white font-bold">
          ✎
        </span>
        <h1 class="text-lg font-semibold text-gray-800">Registro y edición</h1>
      </div>

      <form @submit.prevent="saveItem" class="space-y-5">
        <div class="space-y-6">
          <!-- Fila 1: 3 idiomas -->
          <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
            <div>
              <input
                type="text"
                maxlength="60"
                v-model="form.grupoES"
                placeholder="Nombre en español"
                class="w-full border-0 border-b border-gray-300 bg-transparent px-0 py-2 text-sm text-gray-800 placeholder-gray-400 focus:border-red-900 focus:ring-0"
              />
              <div class="mt-1 text-right text-xs text-gray-400">
                {{ (form.grupoES || '').length }} / 60
              </div>
            </div>

            <div>
              <input
                type="text"
                maxlength="60"
                v-model="form.grupoEN"
                placeholder="Nombre en ingles"
                class="w-full border-0 border-b border-gray-300 bg-transparent px-0 py-2 text-sm text-gray-800 placeholder-gray-400 focus:border-red-900 focus:ring-0"
              />
              <div class="mt-1 text-right text-xs text-gray-400">
                {{ (form.grupoEN || '').length }} / 60
              </div>
            </div>

            <div>
              <input
                type="text"
                maxlength="60"
                v-model="form.grupoPT"
                placeholder="Nombre en portugues"
                class="w-full border-0 border-b border-gray-300 bg-transparent px-0 py-2 text-sm text-gray-800 placeholder-gray-400 focus:border-red-900 focus:ring-0"
              />
              <div class="mt-1 text-right text-xs text-gray-400">
                {{ (form.grupoPT || '').length }} / 60
              </div>
            </div>
          </div>

          <!-- Fila 2: Clasificación y Precio -->
          <div class="grid grid-cols-1 md:grid-cols-2 gap-8 items-end">
            <div>
              <label class="block text-xs text-gray-400 mb-1">Clasificación</label>
              <select
                v-model="form.clasificacion"
                class="w-full border-0 border-b border-gray-300 bg-transparent px-0 py-2 text-sm text-gray-800 focus:border-red-900 focus:ring-0"
              >
                <option value="">Seleccionar clasificacion...</option>
                <option v-for="clf in clasificaciones" :key="clf.id" :value="clf.clasificacion ?? clf.nombre ?? clf.id">
                  {{ clf.nombre ?? clf.descripcion ?? `Clasificación #${clf.id}` }}
                </option>
              </select>
            </div>

            <div>
              <input
                type="number"
                step="any"
                v-model="form.precio"
                placeholder="Precio"
                class="w-full border-0 border-b border-gray-300 bg-transparent px-0 py-2 text-sm text-gray-800 placeholder-gray-400 focus:border-red-900 focus:ring-0"
              />
            </div>
          </div>

          <!-- Fila 3: Categoría y Tipo -->
          <div class="grid grid-cols-1 md:grid-cols-2 gap-8 items-end">
            <div>
              <select
                v-model="form.idCategoria"
                class="w-full border-0 border-b border-gray-300 bg-transparent px-0 py-2 text-sm text-gray-800 focus:border-red-900 focus:ring-0"
              >
                <option value="">Categoría</option>
                <option v-for="cat in categorias" :key="cat.id" :value="cat.id">
                  {{ cat.nombreCategoria ?? cat.categoria ?? cat.nombre ?? cat.name ?? `Categoría #${cat.id}` }}
                </option>
              </select>
            </div>

            <div>
              <select
                v-model="form.idTipo"
                class="w-full border-0 border-b border-gray-300 bg-transparent px-0 py-2 text-sm text-gray-800 focus:border-red-900 focus:ring-0"
              >
                <option value="">Tipo</option>
                <option v-for="tipo in tiposProceso" :key="tipo.id" :value="tipo.id">
                  {{ tipo.nombreTipo ?? tipo.tipoProceso ?? tipo.descripcion ?? `Tipo #${tipo.id}` }}
                </option>
              </select>
            </div>
          </div>

          <!-- Fila 4: Rango y Unidad medida -->
          <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
            <div>
              <input
                type="text"
                v-model="form.rango"
                placeholder="Rango"
                class="w-full border-0 border-b border-gray-300 bg-transparent px-0 py-2 text-sm text-gray-800 placeholder-gray-400 focus:border-red-900 focus:ring-0"
              />
            </div>

            <div>
              <input
                type="text"
                v-model="form.unidad_medida"
                placeholder="Unidad medida"
                class="w-full border-0 border-b border-gray-300 bg-transparent px-0 py-2 text-sm text-gray-800 placeholder-gray-400 focus:border-red-900 focus:ring-0"
              />
            </div>
          </div>

          <!-- Fila 5: Observación -->
          <div>
            <textarea
              rows="4"
              maxlength="250"
              v-model="form.observacion"
              placeholder="Observación"
              class="w-full rounded border border-gray-300 bg-white p-3 text-sm text-gray-800 placeholder-gray-400 focus:border-red-900 focus:ring-0"
            ></textarea>
            <div class="mt-1 text-right text-xs text-gray-400">
              {{ (form.observacion || '').length }} / 250
            </div>
          </div>

          <!-- Botones -->
          <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
            <button
              type="button"
              @click="resetForm"
              class="inline-flex items-center gap-1.5 rounded bg-slate-600 px-4 py-2 text-xs font-semibold uppercase tracking-wide text-white hover:bg-slate-700"
            >
              Cancelar
            </button>
            <button
              type="button"
              @click="submitForm"
              class="inline-flex items-center gap-1.5 rounded bg-red-900 px-4 py-2 text-xs font-semibold uppercase tracking-wide text-white hover:bg-red-950"
            >
              Guardar
            </button>
          </div>
        </div>
      </form>
    </div>

    <!-- Lista de registros -->
    <div class="bg-white rounded-lg shadow p-6 space-y-6">
      <div class="flex items-center gap-3">
        <span class="inline-flex items-center justify-center w-9 h-9 rounded bg-red-900 text-white font-bold">
          ≡
        </span>
        <h2 class="text-lg font-semibold text-gray-800">Lista de registros</h2>
      </div>

      <div>
        <input
          type="text"
          v-model="searchText"
          @input="onSearch"
          placeholder="Busqueda por nombre en español..."
          class="w-full border-b py-2 text-sm focus:outline-none focus:border-red-900"
        />
      </div>

      <div class="overflow-x-auto">
        <table class="min-w-full text-sm text-left border-collapse">
          <thead>
            <tr class="border-b text-gray-500 text-xs">
              <th class="py-3 px-3">#ID</th>
              <th class="py-3 px-3">Nombre</th>
              <th class="py-3 px-3 text-center">Registrado por</th>
              <th class="py-3 px-3 text-center">Acción</th>
            </tr>
          </thead>
          <tbody class="divide-y">
            <tr v-for="row in items.data" :key="row.id" class="hover:bg-gray-50">
              <td class="py-3 px-3 text-gray-600">{{ row.id }}</td>
              <td class="py-3 px-3 text-gray-800">{{ row.grupoES }}</td>
              <td class="py-3 px-3 text-center">
                <span
                  class="inline-flex items-center justify-center w-7 h-7 rounded-full bg-gray-400 text-white text-xs font-semibold"
                  :title="`Usuario ID: ${row.idUsuario ?? '-'}`"
                >
                  {{ String(row.idUsuario ?? 'U').slice(0, 1).toUpperCase() }}
                </span>
              </td>
              <td class="py-3 px-3 text-center">
                <button
                  type="button"
                  @click="startEdit(row)"
                  class="inline-flex items-center justify-center w-7 h-7 rounded-full bg-amber-500 text-white text-xs"
                  title="Editar"
                >
                  ✎
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <nav v-if="items.links?.length > 3" aria-label="Paginación del catálogo" class="flex flex-wrap justify-center gap-1">
        <template v-for="link in items.links" :key="`${link.label}-${link.url}`">
          <Link
            v-if="link.url"
            :href="link.url"
            :aria-current="link.active ? 'page' : undefined"
            :class="link.active ? 'border-red-900 bg-red-900 text-white' : 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50'"
            class="rounded border px-3 py-1.5 text-xs font-semibold"
          >
            {{ paginationLabel(link.label) }}
          </Link>
          <span v-else class="rounded border border-gray-200 px-3 py-1.5 text-xs text-gray-400">
            {{ paginationLabel(link.label) }}
          </span>
        </template>
      </nav>
    </div>
  </div>
</template>