<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';

const props = defineProps({
  actions: {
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
const searchForm = useForm({ search: props.search });
const form = useForm({
  name_es: '',
  name_en: '',
  name_pt: '',
  observation: '',
});
const editingId = ref(null);

function searchActions() {
  searchForm.get('/admin/actions', {
    preserveState: true,
    replace: true,
  });
}

function editAction(action) {
  editingId.value = action.id;
  form.name_es = action.name_es;
  form.name_en = action.name_en;
  form.name_pt = action.name_pt;
  form.observation = action.observation ?? '';
  form.clearErrors();
}

function resetForm() {
  editingId.value = null;
  form.reset();
  form.clearErrors();
}

function saveAction() {
  if (editingId.value === null) {
    form.post('/admin/actions', { onSuccess: resetForm });
    return;
  }

  form.put(`/admin/actions/${editingId.value}`, { onSuccess: resetForm });
}

function deleteAction(action) {
  if (! window.confirm(`¿Eliminar la acción «${action.name_es}»?`)) {
    return;
  }

  router.delete(`/admin/actions/${action.id}`);
}

function paginationLabel(label) {
  return label.replace('&laquo;', '‹').replace('&raquo;', '›');
}
</script>

<template>
  <Head title="Acciones - DATAella" />

  <main class="min-h-screen bg-[#f3f6f8] px-4 py-8 text-[#264762] sm:px-8">
    <div class="mx-auto flex max-w-6xl flex-col gap-6">
      <header class="flex flex-col gap-3 border-b border-[#dbe4ea] pb-5 sm:flex-row sm:items-end sm:justify-between">
        <div class="flex flex-col gap-1">
          <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">Administración DATAella</p>
          <h1 class="text-2xl font-bold text-[#18364b]">Acciones</h1>
          <p class="max-w-3xl text-sm text-[#627d91]">
            Catálogo funcional de acciones, independiente de las acciones internas del sistema RBAC.
          </p>
        </div>
        <div class="flex flex-wrap gap-4">
          <Link href="/admin/products" class="text-sm font-semibold text-[#790000] hover:underline">
            Catálogo
          </Link>
          <Link href="/admin/categories" class="text-sm font-semibold text-[#790000] hover:underline">
            Categorías
          </Link>
          <Link href="/" class="text-sm font-semibold text-[#790000] hover:underline">
            Volver al portal
          </Link>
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
          {{ editingId === null ? 'Crear acción' : 'Editar acción' }}
        </h2>
        <form class="flex flex-col gap-4" @submit.prevent="saveAction">
          <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
            <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
              Nombre en español
              <input v-model="form.name_es" required maxlength="15" class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm" />
              <span v-if="form.errors.name_es" role="alert" class="font-normal text-[#790000]">{{ form.errors.name_es }}</span>
            </label>
            <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
              Nombre en inglés
              <input v-model="form.name_en" required maxlength="15" class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm" />
              <span v-if="form.errors.name_en" role="alert" class="font-normal text-[#790000]">{{ form.errors.name_en }}</span>
            </label>
            <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
              Nombre en portugués
              <input v-model="form.name_pt" required maxlength="15" class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm" />
              <span v-if="form.errors.name_pt" role="alert" class="font-normal text-[#790000]">{{ form.errors.name_pt }}</span>
            </label>
          </div>
          <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
            Observación
            <textarea v-model="form.observation" rows="2" maxlength="250" class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm" />
            <span v-if="form.errors.observation" role="alert" class="font-normal text-[#790000]">{{ form.errors.observation }}</span>
          </label>
          <div class="flex flex-wrap gap-3">
            <button type="submit" :disabled="form.processing" class="rounded bg-[#790000] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#5f0000] disabled:opacity-60">
              {{ form.processing ? 'Guardando...' : editingId === null ? 'Crear acción' : 'Guardar cambios' }}
            </button>
            <button v-if="editingId !== null" type="button" class="rounded border border-[#cbd8e0] px-4 py-2.5 text-sm font-semibold" @click="resetForm">
              Cancelar edición
            </button>
          </div>
        </form>
      </section>

      <section class="overflow-hidden rounded-sm border border-[#dbe4ea] bg-white shadow-sm">
        <form class="flex flex-col gap-3 border-b border-[#e6edf1] p-5 sm:flex-row" @submit.prevent="searchActions">
          <label for="action-search" class="sr-only">Buscar acciones</label>
          <input id="action-search" v-model="searchForm.search" type="search" maxlength="100" placeholder="Buscar por nombre" class="min-w-0 flex-1 rounded border border-[#cbd8e0] px-3 py-2.5 text-sm outline-none focus:border-[#790000] focus:ring-2 focus:ring-[#790000]/15" />
          <button type="submit" :disabled="searchForm.processing" class="rounded border border-[#790000] px-4 py-2.5 text-sm font-semibold text-[#790000] hover:bg-[#790000]/5 disabled:opacity-60">
            Buscar
          </button>
        </form>

        <div class="overflow-x-auto">
          <table class="w-full min-w-[760px] border-collapse text-left text-sm">
            <thead class="bg-[#f7fafb] text-xs uppercase tracking-wide text-[#71899a]">
              <tr>
                <th scope="col" class="px-5 py-3 font-semibold">Español</th>
                <th scope="col" class="px-5 py-3 font-semibold">Inglés</th>
                <th scope="col" class="px-5 py-3 font-semibold">Portugués</th>
                <th scope="col" class="px-5 py-3 font-semibold">Observación</th>
                <th scope="col" class="px-5 py-3 text-right font-semibold">Acciones</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[#edf1f3]">
              <tr v-for="action in actions.data" :key="action.id" class="hover:bg-[#fbfcfd]">
                <td class="px-5 py-4 font-semibold">{{ action.name_es }}</td>
                <td class="px-5 py-4">{{ action.name_en }}</td>
                <td class="px-5 py-4">{{ action.name_pt }}</td>
                <td class="px-5 py-4 text-[#627d91]">{{ action.observation || '—' }}</td>
                <td class="px-5 py-4 text-right">
                  <div class="flex justify-end gap-3">
                    <button type="button" class="font-semibold text-[#790000] hover:underline" @click="editAction(action)">Editar</button>
                    <button type="button" class="font-semibold text-rose-700 hover:underline" @click="deleteAction(action)">Eliminar</button>
                  </div>
                </td>
              </tr>
              <tr v-if="actions.data.length === 0">
                <td colspan="5" class="px-5 py-10 text-center text-sm text-[#71899a]">No hay acciones para mostrar.</td>
              </tr>
            </tbody>
          </table>
        </div>

        <nav v-if="actions.links.length > 3" aria-label="Paginación de acciones" class="flex flex-wrap items-center justify-center gap-1 border-t border-[#e6edf1] px-4 py-3">
          <template v-for="link in actions.links" :key="`${link.label}-${link.url}`">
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
