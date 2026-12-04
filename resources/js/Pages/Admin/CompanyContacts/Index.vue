<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';

const props = defineProps({
  company: {
    type: Object,
    required: true,
  },
  backUrl: {
    type: String,
    required: true,
  },
  contacts: {
    type: Object,
    required: true,
  },
  products: {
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
  email: '',
  phone: '',
  status: 'active',
  products: [],
});
const productAssignmentErrors = computed(() => Object.entries(form.errors)
  .filter(([field]) => field === 'products' || field.startsWith('products.'))
  .map(([, message]) => message));

const baseUrl = `/admin/companies/${props.company.id}/functional-users`;

function searchContacts() {
  searchForm.get(baseUrl, {
    preserveState: true,
    replace: true,
  });
}

function productAssignment(productId) {
  return form.products.find((assignment) => assignment.id === productId);
}

function isProductSelected(productId) {
  return productAssignment(productId) !== undefined;
}

function toggleProduct(product) {
  const index = form.products.findIndex((assignment) => assignment.id === product.id);

  if (index >= 0) {
    form.products.splice(index, 1);
    return;
  }

  form.products.push({ id: product.id, actions: [] });
}

function toggleAction(productId, actionId, checked) {
  const assignment = productAssignment(productId);

  if (!assignment) {
    return;
  }

  if (checked && !assignment.actions.includes(actionId)) {
    assignment.actions.push(actionId);
  } else if (!checked) {
    assignment.actions = assignment.actions.filter((id) => id !== actionId);
  }
}

function editContact(contact) {
  editingId.value = contact.id;
  form.name = contact.name;
  form.email = contact.email ?? '';
  form.phone = contact.phone ?? '';
  form.status = contact.status;
  form.products = contact.products.map((product) => ({
    id: product.id,
    actions: product.actions.map((action) => action.id),
  }));
  form.clearErrors();
}

function resetForm() {
  editingId.value = null;
  form.reset();
  form.clearErrors();
}

function saveContact() {
  if (editingId.value === null) {
    form.post(baseUrl, { onSuccess: resetForm });
    return;
  }

  form.put(`${baseUrl}/${editingId.value}`, { onSuccess: resetForm });
}

function deleteContact(contact) {
  if (!window.confirm(`¿Eliminar a ${contact.name} de ${props.company.name}?`)) {
    return;
  }

  router.delete(`${baseUrl}/${contact.id}`);
}

function productSummary(contact) {
  return contact.products.length
    ? contact.products.map((product) => `${product.name}${product.status === 'inactive' ? ' (inactivo)' : ''}`).join(', ')
    : 'Sin productos vinculados';
}

function actionSummary(contact) {
  const actions = contact.products.flatMap((product) => product.actions.map((action) => `${product.name}: ${action.name}`));

  return actions.length ? actions.join(', ') : '—';
}

function paginationLabel(label) {
  return label.replace('&laquo;', '‹').replace('&raquo;', '›');
}
</script>

<template>
  <Head :title="`Usuarios funcionales - ${company.name} - DATAella`" />

  <main class="min-h-screen bg-[#f3f6f8] px-4 py-8 text-[#264762] sm:px-8">
    <div class="mx-auto flex max-w-6xl flex-col gap-6">
      <header class="flex flex-col gap-3 border-b border-[#dbe4ea] pb-5">
        <Link :href="backUrl" class="w-fit text-sm font-semibold text-[#790000] hover:underline">Volver a la administración del cliente</Link>
        <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">Módulo Usuario</p>
        <h1 class="text-2xl font-bold text-[#18364b]">{{ company.name }}</h1>
        <p class="max-w-3xl text-sm text-[#627d91]">
          Directorio de personas del cliente. Estos registros funcionales no crean ni modifican cuentas de inicio de sesión.
        </p>
      </header>

      <p v-if="flash.success" role="status" class="rounded border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
        {{ flash.success }}
      </p>
      <p v-if="flash.error" role="alert" class="rounded border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-[#790000]">
        {{ flash.error }}
      </p>

      <section class="rounded-sm border border-[#dbe4ea] bg-white p-5 shadow-sm">
        <h2 class="mb-4 text-lg font-bold text-[#18364b]">{{ editingId === null ? 'Crear usuario del cliente' : 'Editar usuario del cliente' }}</h2>
        <form class="flex flex-col gap-5" @submit.prevent="saveContact">
          <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
            <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
              Nombre
              <input v-model="form.name" required maxlength="255" autocomplete="name" class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm" />
              <span v-if="form.errors.name" role="alert" class="font-normal text-[#790000]">{{ form.errors.name }}</span>
            </label>
            <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
              Correo electrónico
              <input v-model="form.email" type="email" maxlength="255" autocomplete="email" class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm" />
              <span v-if="form.errors.email" role="alert" class="font-normal text-[#790000]">{{ form.errors.email }}</span>
            </label>
            <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
              Teléfono
              <input v-model="form.phone" type="tel" maxlength="40" autocomplete="tel" class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm" />
              <span v-if="form.errors.phone" role="alert" class="font-normal text-[#790000]">{{ form.errors.phone }}</span>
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

          <fieldset class="flex flex-col gap-3 border-t border-[#e6edf1] pt-5">
            <legend class="px-1 font-bold text-[#18364b]">Productos y acciones asociadas</legend>
            <p class="text-xs text-[#71899a]">Las acciones disponibles están limitadas a las configuradas para cada producto personalizado de esta empresa.</p>
            <div v-if="products.length" class="grid grid-cols-1 gap-3 lg:grid-cols-2">
              <div v-for="product in products" :key="product.id" class="rounded border border-[#e1e9ee] p-4">
                <label class="flex items-start gap-3">
                  <input
                    type="checkbox"
                    :checked="isProductSelected(product.id)"
                    class="mt-1 rounded border-[#cbd8e0] text-[#790000] focus:ring-[#790000]"
                    @change="toggleProduct(product)"
                  />
                  <span class="flex min-w-0 flex-col gap-1">
                    <span class="font-semibold text-[#18364b]">{{ product.name }}</span>
                    <span class="text-xs text-[#71899a]">{{ product.productCode }} · {{ product.status === 'active' ? 'Activo' : 'Inactivo' }}</span>
                  </span>
                </label>

                <div v-if="isProductSelected(product.id)" class="mt-4 flex flex-col gap-2 border-t border-[#edf1f3] pt-3">
                  <p class="text-xs font-bold uppercase tracking-wide text-[#71899a]">Acciones</p>
                  <label v-for="action in product.actions" :key="action.id" class="flex items-center gap-2 text-sm">
                    <input
                      type="checkbox"
                      :checked="productAssignment(product.id)?.actions.includes(action.id)"
                      class="rounded border-[#cbd8e0] text-[#790000] focus:ring-[#790000]"
                      @change="toggleAction(product.id, action.id, $event.target.checked)"
                    />
                    <span>{{ action.name }}</span>
                  </label>
                  <p v-if="product.actions.length === 0" class="text-sm text-[#71899a]">Este producto no tiene acciones configuradas.</p>
                </div>
              </div>
            </div>
            <p v-else class="rounded border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">Primero asocia productos personalizados a este cliente.</p>
            <ul v-if="productAssignmentErrors.length" role="alert" class="list-inside list-disc text-sm text-[#790000]">
              <li v-for="(error, index) in productAssignmentErrors" :key="index">{{ error }}</li>
            </ul>
          </fieldset>

          <div class="flex flex-wrap gap-3 border-t border-[#e6edf1] pt-5">
            <button type="submit" :disabled="form.processing" class="rounded bg-[#790000] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#5f0000] disabled:opacity-60">
              {{ form.processing ? 'Guardando...' : editingId === null ? 'Crear usuario' : 'Guardar cambios' }}
            </button>
            <button v-if="editingId !== null" type="button" class="rounded border border-[#cbd8e0] px-4 py-2.5 text-sm font-semibold" @click="resetForm">
              Cancelar edición
            </button>
          </div>
        </form>
      </section>

      <section class="overflow-hidden rounded-sm border border-[#dbe4ea] bg-white shadow-sm">
        <form class="flex flex-col gap-3 border-b border-[#e6edf1] p-5 sm:flex-row" @submit.prevent="searchContacts">
          <label for="functional-user-search" class="sr-only">Buscar usuarios del cliente</label>
          <input id="functional-user-search" v-model="searchForm.search" type="search" maxlength="100" placeholder="Buscar por nombre, correo o teléfono" class="min-w-0 flex-1 rounded border border-[#cbd8e0] px-3 py-2.5 text-sm outline-none focus:border-[#790000] focus:ring-2 focus:ring-[#790000]/15" />
          <button type="submit" :disabled="searchForm.processing" class="rounded border border-[#790000] px-4 py-2.5 text-sm font-semibold text-[#790000] hover:bg-[#790000]/5 disabled:opacity-60">Buscar</button>
        </form>

        <div class="overflow-x-auto">
          <table class="w-full min-w-[850px] border-collapse text-left text-sm">
            <thead class="bg-[#f7fafb] text-xs uppercase tracking-wide text-[#71899a]">
              <tr>
                <th scope="col" class="px-5 py-3 font-semibold">Usuario</th>
                <th scope="col" class="px-5 py-3 font-semibold">Contacto</th>
                <th scope="col" class="px-5 py-3 font-semibold">Productos</th>
                <th scope="col" class="px-5 py-3 font-semibold">Acciones asociadas</th>
                <th scope="col" class="px-5 py-3 font-semibold">Estado</th>
                <th scope="col" class="px-5 py-3 text-right font-semibold">Acciones</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[#edf1f3]">
              <tr v-for="contact in contacts.data" :key="contact.id" class="hover:bg-[#fbfcfd]">
                <td class="px-5 py-4 font-semibold text-[#18364b]">{{ contact.name }}</td>
                <td class="px-5 py-4 text-[#627d91]">
                  <p>{{ contact.email || 'Sin correo' }}</p>
                  <p>{{ contact.phone || 'Sin teléfono' }}</p>
                </td>
                <td class="px-5 py-4 text-[#627d91]">{{ productSummary(contact) }}</td>
                <td class="px-5 py-4 text-[#627d91]">{{ actionSummary(contact) }}</td>
                <td class="px-5 py-4">{{ contact.status === 'active' ? 'Activo' : 'Inactivo' }}</td>
                <td class="px-5 py-4 text-right">
                  <div class="flex justify-end gap-3">
                    <button type="button" class="font-semibold text-[#790000] hover:underline" @click="editContact(contact)">Editar</button>
                    <button type="button" class="font-semibold text-rose-700 hover:underline" @click="deleteContact(contact)">Eliminar</button>
                  </div>
                </td>
              </tr>
              <tr v-if="contacts.data.length === 0">
                <td colspan="6" class="px-5 py-10 text-center text-sm text-[#71899a]">No hay usuarios registrados para este cliente.</td>
              </tr>
            </tbody>
          </table>
        </div>

        <nav v-if="contacts.links.length > 3" aria-label="Paginación de usuarios del cliente" class="flex flex-wrap items-center justify-center gap-1 border-t border-[#e6edf1] px-4 py-3">
          <template v-for="link in contacts.links" :key="`${link.label}-${link.url}`">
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
