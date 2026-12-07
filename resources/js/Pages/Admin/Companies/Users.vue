<script setup>
import { computed, reactive } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';

const props = defineProps({
  company: { type: Object, required: true },
  actorUserId: { type: Number, required: true },
  users: { type: Array, default: () => [] },
  roles: { type: Array, default: () => [] },
  availableProducts: { type: Array, default: () => [] },
  pagination: { type: Object, default: () => ({ data: [], links: [], from: 0, to: 0, total: 0 }) },
  search: { type: String, default: '' },
});

const page = usePage();
const flash = computed(() => page.props.flash ?? {});
const search = reactive({ value: props.search });
const searchForm = useForm({ search: props.search });
const userForms = reactive({});
const roleForms = reactive({});

const createUserForm = useForm({
  name: '',
  email: '',
  password: '',
  password_confirmation: '',
  company_role_id: '',
});
const createRoleForm = useForm({
  name: '',
  description: '',
  product_ids: [],
  module_action_ids: [],
});

const filteredUsers = computed(() => {
  const query = search.value.trim().toLocaleLowerCase();

  if (!query) {
    return props.users;
  }

  return props.users.filter((user) => [
    user.name,
    user.email,
    user.companyRoleName,
  ].some((value) => value?.toLocaleLowerCase().includes(query)));
});

function actionsFor(productIds) {
  return props.availableProducts
    .filter((product) => productIds.includes(product.id))
    .flatMap((product) => product.modules.flatMap((module) => module.actions.map((action) => ({
      ...action,
      moduleName: module.name,
      productName: product.name,
    }))));
}

function userForm(user) {
  userForms[user.id] ??= useForm({
    name: user.name,
    email: user.email,
    password: '',
    password_confirmation: '',
    company_role_id: user.companyRoleId ?? '',
    idEstado: user.idEstado,
  });

  return userForms[user.id];
}

function roleForm(role) {
  roleForms[role.id] ??= useForm({
    name: role.name,
    description: role.description ?? '',
    product_ids: [...role.productIds],
    module_action_ids: [...role.moduleActionIds],
  });

  return roleForms[role.id];
}

function createUser() {
  createUserForm.post(`/admin/companies/${props.company.id}/users`, {
    preserveScroll: true,
    onSuccess: () => createUserForm.reset(),
  });
}

function updateUser(user) {
  const form = userForm(user);
  form.put(`/admin/companies/${props.company.id}/users/${user.id}`, {
    preserveScroll: true,
    onSuccess: () => form.reset('password', 'password_confirmation'),
  });
}

function searchUsers() {
  searchForm.search = search.value;
  searchForm.get(`/admin/companies/${props.company.id}/users`, {
    preserveScroll: true,
    preserveState: true,
    replace: true,
  });
}

function createRole() {
  const allowedActionIds = new Set(actionsFor(createRoleForm.product_ids).map((action) => action.id));
  createRoleForm.module_action_ids = createRoleForm.module_action_ids
    .filter((actionId) => allowedActionIds.has(actionId));
  createRoleForm.post(`/admin/companies/${props.company.id}/users/roles`, {
    preserveScroll: true,
    onSuccess: () => createRoleForm.reset(),
  });
}

function updateRole(role) {
  const form = roleForm(role);
  const allowedActionIds = new Set(actionsFor(form.product_ids).map((action) => action.id));
  form.module_action_ids = form.module_action_ids.filter((actionId) => allowedActionIds.has(actionId));
  form.put(`/admin/companies/${props.company.id}/users/roles/${role.id}`, {
    preserveScroll: true,
  });
}

function toggleRole(role) {
  useForm({ status: role.status === 'active' ? 'inactive' : 'active' })
    .patch(`/admin/companies/${props.company.id}/users/roles/${role.id}/status`, {
      preserveScroll: true,
    });
}

function productNames(role) {
  return props.availableProducts
    .filter((product) => role.productIds.includes(product.id))
    .map((product) => product.name)
    .join(', ');
}
</script>

<template>
  <Head :title="`Usuarios y roles - ${company.name} - DATAella`" />

  <main class="min-h-screen bg-[#f3f6f8] px-4 py-8 text-[#264762] sm:px-8">
    <div class="mx-auto flex max-w-6xl flex-col gap-6">
      <header class="flex flex-col gap-3 border-b border-[#dbe4ea] pb-5">
        <Link :href="`/admin/companies/${company.id}`" class="back-link">Volver a la empresa</Link>
        <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">Administración de empresa</p>
        <h1 class="text-2xl font-bold text-[#18364b]">Usuarios y roles de {{ company.name }}</h1>
        <p class="max-w-3xl text-sm text-[#627d91]">
          La empresa se determina por tu sesión. Los usuarios reciben los módulos y acciones del rol al asignarlo;
          editar después la definición del rol no modifica los accesos ya aplicados.
        </p>
      </header>

      <p v-if="flash.success" role="status" class="rounded border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
        {{ flash.success }}
      </p>
      <p v-if="flash.error" role="alert" class="rounded border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-[#790000]">
        {{ flash.error }}
      </p>

      <section class="rounded-sm border border-[#dbe4ea] bg-white p-5 shadow-sm sm:p-7">
        <h2 class="text-lg font-bold text-[#18364b]">Crear usuario de empresa</h2>
        <p class="mt-1 text-sm text-[#627d91]">
          Rol global asignado por el sistema: Usuario operativo. La empresa no puede cambiarse desde este formulario.
        </p>
        <form class="mt-5 grid gap-4 md:grid-cols-2" @submit.prevent="createUser">
          <label class="flex flex-col gap-2 text-sm font-semibold">
            Nombre
            <input v-model="createUserForm.name" required maxlength="255" class="rounded border border-[#cbd8e0] px-3 py-2.5">
            <span v-if="createUserForm.errors.name" role="alert" class="font-normal text-[#790000]">{{ createUserForm.errors.name }}</span>
          </label>
          <label class="flex flex-col gap-2 text-sm font-semibold">
            Correo
            <input v-model="createUserForm.email" type="email" required maxlength="255" autocomplete="email" class="rounded border border-[#cbd8e0] px-3 py-2.5">
            <span v-if="createUserForm.errors.email" role="alert" class="font-normal text-[#790000]">{{ createUserForm.errors.email }}</span>
          </label>
          <label class="flex flex-col gap-2 text-sm font-semibold">
            Contraseña inicial
            <input v-model="createUserForm.password" type="password" required minlength="12" autocomplete="new-password" class="rounded border border-[#cbd8e0] px-3 py-2.5">
            <span v-if="createUserForm.errors.password" role="alert" class="font-normal text-[#790000]">{{ createUserForm.errors.password }}</span>
          </label>
          <label class="flex flex-col gap-2 text-sm font-semibold">
            Confirmar contraseña
            <input v-model="createUserForm.password_confirmation" type="password" required minlength="12" autocomplete="new-password" class="rounded border border-[#cbd8e0] px-3 py-2.5">
          </label>
          <label class="flex flex-col gap-2 text-sm font-semibold md:col-span-2">
            Rol funcional
            <select v-model="createUserForm.company_role_id" required class="rounded border border-[#cbd8e0] px-3 py-2.5">
              <option value="" disabled>Selecciona un rol empresarial</option>
              <option v-for="role in roles.filter((item) => item.status === 'active')" :key="role.id" :value="role.id">
                {{ role.name }} · {{ productNames(role) || 'sin productos' }}
              </option>
            </select>
            <span v-if="createUserForm.errors.company_role_id" role="alert" class="font-normal text-[#790000]">{{ createUserForm.errors.company_role_id }}</span>
          </label>
          <div class="md:col-span-2">
            <button type="submit" :disabled="createUserForm.processing || roles.length === 0" class="rounded bg-[#790000] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#5f0000] disabled:opacity-60">
              Crear usuario y asignar accesos
            </button>
            <p v-if="roles.length === 0" class="mt-2 text-sm text-amber-800">Crea primero un rol con productos contratados vigentes.</p>
          </div>
        </form>
      </section>

      <section class="rounded-sm border border-[#dbe4ea] bg-white p-5 shadow-sm sm:p-7">
        <h2 class="text-lg font-bold text-[#18364b]">Crear rol personalizado</h2>
        <p class="mt-1 text-sm text-[#627d91]">Solo aparecen productos con cobertura contractual vigente para esta empresa.</p>
        <form class="mt-5 flex flex-col gap-5" @submit.prevent="createRole">
          <div class="grid gap-4 md:grid-cols-2">
            <label class="flex flex-col gap-2 text-sm font-semibold">
              Nombre del rol
              <input v-model="createRoleForm.name" required maxlength="120" class="rounded border border-[#cbd8e0] px-3 py-2.5">
              <span v-if="createRoleForm.errors.name" role="alert" class="font-normal text-[#790000]">{{ createRoleForm.errors.name }}</span>
            </label>
            <label class="flex flex-col gap-2 text-sm font-semibold">
              Descripción
              <input v-model="createRoleForm.description" maxlength="2000" class="rounded border border-[#cbd8e0] px-3 py-2.5">
              <span v-if="createRoleForm.errors.description" role="alert" class="font-normal text-[#790000]">{{ createRoleForm.errors.description }}</span>
            </label>
          </div>
          <fieldset class="flex flex-col gap-3">
            <legend class="text-sm font-bold text-[#455f73]">Productos habilitados</legend>
            <label v-for="product in availableProducts" :key="product.id" class="flex items-start gap-3 rounded border border-[#e6edf1] p-3 text-sm">
              <input v-model="createRoleForm.product_ids" type="checkbox" :value="product.id" class="mt-1 accent-[#790000]">
              <span><span class="font-semibold">{{ product.name }}</span><span class="block text-xs text-[#71899a]">{{ product.modules.map((module) => module.name).join(', ') || 'Sin módulos configurados' }}</span></span>
            </label>
            <p v-if="availableProducts.length === 0" class="text-sm text-amber-800">
              No hay productos con cobertura vigente. Puedes crear un rol sin productos para habilitar la cuenta de administrador de empresa; no concederá accesos a módulos.
            </p>
            <span v-if="createRoleForm.errors.product_ids" role="alert" class="text-sm text-[#790000]">{{ createRoleForm.errors.product_ids }}</span>
          </fieldset>
          <fieldset v-if="actionsFor(createRoleForm.product_ids).length" class="flex flex-col gap-3">
            <legend class="text-sm font-bold text-[#455f73]">Acciones permitidas</legend>
            <label v-for="action in actionsFor(createRoleForm.product_ids)" :key="action.id" class="flex items-center gap-3 rounded border border-[#e6edf1] px-3 py-2 text-sm">
              <input v-model="createRoleForm.module_action_ids" type="checkbox" :value="action.id" class="accent-[#790000]">
              <span>{{ action.productName }} · {{ action.moduleName }} · {{ action.name }}</span>
            </label>
            <span v-if="createRoleForm.errors.module_action_ids" role="alert" class="text-sm text-[#790000]">{{ createRoleForm.errors.module_action_ids }}</span>
          </fieldset>
          <div>
            <button type="submit" :disabled="createRoleForm.processing" class="rounded bg-[#790000] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#5f0000] disabled:opacity-60">
              Crear rol
            </button>
          </div>
        </form>
      </section>

      <section class="flex flex-col gap-4">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
          <div>
            <h2 class="text-lg font-bold text-[#18364b]">Roles empresariales</h2>
            <p class="text-sm text-[#627d91]">Cambiar una definición no altera las instantáneas de acceso existentes.</p>
          </div>
        </div>
        <article v-for="role in roles" :key="role.id" class="rounded-sm border border-[#dbe4ea] bg-white p-5 shadow-sm sm:p-7">
          <form class="flex flex-col gap-4" @submit.prevent="updateRole(role)">
            <div class="grid gap-4 md:grid-cols-2">
              <label class="flex flex-col gap-2 text-sm font-semibold">Nombre
                <input v-model="roleForm(role).name" required maxlength="120" class="rounded border border-[#cbd8e0] px-3 py-2.5">
                <span v-if="roleForm(role).errors.name" role="alert" class="font-normal text-[#790000]">{{ roleForm(role).errors.name }}</span>
              </label>
              <label class="flex flex-col gap-2 text-sm font-semibold">Descripción
                <input v-model="roleForm(role).description" maxlength="2000" class="rounded border border-[#cbd8e0] px-3 py-2.5">
              </label>
            </div>
            <fieldset class="flex flex-wrap gap-3">
              <legend class="mb-2 text-sm font-bold text-[#455f73]">Productos · {{ role.usersCount }} usuarios</legend>
              <label v-for="product in availableProducts" :key="product.id" class="flex items-center gap-2 rounded border border-[#e6edf1] px-3 py-2 text-sm">
                <input v-model="roleForm(role).product_ids" type="checkbox" :value="product.id" class="accent-[#790000]">
                {{ product.name }}
              </label>
              <span v-if="roleForm(role).errors.product_ids" role="alert" class="text-sm text-[#790000]">{{ roleForm(role).errors.product_ids }}</span>
            </fieldset>
            <fieldset v-if="actionsFor(roleForm(role).product_ids).length" class="grid gap-2 sm:grid-cols-2">
              <legend class="mb-1 text-sm font-bold text-[#455f73]">Acciones</legend>
              <label v-for="action in actionsFor(roleForm(role).product_ids)" :key="action.id" class="flex items-center gap-2 text-sm">
                <input v-model="roleForm(role).module_action_ids" type="checkbox" :value="action.id" class="accent-[#790000]">
                {{ action.productName }} · {{ action.moduleName }} · {{ action.name }}
              </label>
              <span v-if="roleForm(role).errors.module_action_ids" role="alert" class="text-sm text-[#790000]">{{ roleForm(role).errors.module_action_ids }}</span>
            </fieldset>
            <div class="flex flex-wrap items-center gap-3">
              <button type="submit" :disabled="roleForm(role).processing" class="rounded bg-[#790000] px-4 py-2 text-sm font-semibold text-white hover:bg-[#5f0000] disabled:opacity-60">Guardar rol</button>
              <button type="button" class="rounded border border-[#cbd8e0] px-4 py-2 text-sm font-semibold hover:bg-[#f3f6f8]" @click="toggleRole(role)">
                {{ role.status === 'active' ? 'Desactivar rol' : 'Activar rol' }}
              </button>
              <span class="text-xs text-[#71899a]">{{ role.status === 'active' ? 'Activo' : 'Inactivo' }}</span>
            </div>
          </form>
        </article>
        <p v-if="roles.length === 0" class="rounded border border-[#dbe4ea] bg-white p-5 text-sm text-[#71899a]">Aún no hay roles personalizados.</p>
      </section>

      <section class="flex flex-col gap-4">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
          <div>
            <h2 class="text-lg font-bold text-[#18364b]">Usuarios de {{ company.name }}</h2>
            <p class="text-sm text-[#627d91]">La lista está limitada a esta empresa.</p>
          </div>
          <form class="flex items-end gap-2" @submit.prevent="searchUsers">
            <label class="flex flex-col gap-1 text-sm font-semibold">
              Buscar usuario
              <input v-model="search.value" type="search" maxlength="100" placeholder="Nombre, correo o rol" class="rounded border border-[#cbd8e0] px-3 py-2">
            </label>
            <button type="submit" class="rounded border border-[#790000] px-3 py-2 text-sm font-semibold text-[#790000] hover:bg-[#790000]/5">Buscar</button>
          </form>
        </div>
        <article v-for="user in filteredUsers" :key="user.id" class="rounded-sm border border-[#dbe4ea] bg-white p-5 shadow-sm sm:p-7">
          <header class="mb-4 flex flex-wrap items-start justify-between gap-3 border-b border-[#edf1f3] pb-4">
            <div>
              <h3 class="font-bold text-[#18364b]">{{ user.name }}</h3>
              <p class="mt-1 text-sm text-[#627d91]">{{ user.email }} · Rol global: {{ user.globalRole ?? 'Sin rol' }}</p>
              <p class="text-sm text-[#627d91]">Rol funcional: {{ user.companyRoleName ?? 'Sin rol' }}</p>
              <p class="text-xs text-[#71899a]">Productos asignados: {{ user.products.length ? user.products.join(', ') : 'Sin productos' }}</p>
            </div>
            <span class="rounded-full px-3 py-1 text-xs font-semibold" :class="user.idEstado === 1 ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-100 text-slate-600'">
              {{ user.idEstado === 1 ? 'Activo' : 'Inactivo' }}
            </span>
          </header>
          <form v-if="user.id !== actorUserId" class="grid gap-4 md:grid-cols-2" @submit.prevent="updateUser(user)">
            <label class="flex flex-col gap-2 text-sm font-semibold">Nombre
              <input v-model="userForm(user).name" required maxlength="255" class="rounded border border-[#cbd8e0] px-3 py-2.5">
              <span v-if="userForm(user).errors.name" role="alert" class="font-normal text-[#790000]">{{ userForm(user).errors.name }}</span>
            </label>
            <label class="flex flex-col gap-2 text-sm font-semibold">Correo
              <input v-model="userForm(user).email" type="email" required maxlength="255" class="rounded border border-[#cbd8e0] px-3 py-2.5">
              <span v-if="userForm(user).errors.email" role="alert" class="font-normal text-[#790000]">{{ userForm(user).errors.email }}</span>
            </label>
            <label class="flex flex-col gap-2 text-sm font-semibold">Nueva contraseña (opcional)
              <input v-model="userForm(user).password" type="password" minlength="12" autocomplete="new-password" class="rounded border border-[#cbd8e0] px-3 py-2.5">
              <span v-if="userForm(user).errors.password" role="alert" class="font-normal text-[#790000]">{{ userForm(user).errors.password }}</span>
            </label>
            <label class="flex flex-col gap-2 text-sm font-semibold">Confirmar nueva contraseña
              <input v-model="userForm(user).password_confirmation" type="password" minlength="12" autocomplete="new-password" class="rounded border border-[#cbd8e0] px-3 py-2.5">
            </label>
            <label class="flex flex-col gap-2 text-sm font-semibold">Rol funcional
              <select v-model="userForm(user).company_role_id" required class="rounded border border-[#cbd8e0] px-3 py-2.5">
                <option v-for="role in roles.filter((item) => item.status === 'active')" :key="role.id" :value="role.id">{{ role.name }}</option>
              </select>
              <span v-if="userForm(user).errors.company_role_id" role="alert" class="font-normal text-[#790000]">{{ userForm(user).errors.company_role_id }}</span>
            </label>
            <label class="flex flex-col gap-2 text-sm font-semibold">Estado
              <select v-model="userForm(user).idEstado" required class="rounded border border-[#cbd8e0] px-3 py-2.5">
                <option :value="1">Activo</option>
                <option :value="2">Inactivo</option>
              </select>
            </label>
            <div class="md:col-span-2">
              <button type="submit" :disabled="userForm(user).processing" class="rounded border border-[#790000] px-4 py-2.5 text-sm font-semibold text-[#790000] hover:bg-[#790000]/5 disabled:opacity-60">Guardar usuario</button>
            </div>
          </form>
          <p v-else class="text-sm text-[#71899a]">No puedes cambiar tu propia cuenta ni tu rol.</p>
        </article>
        <p v-if="filteredUsers.length === 0" class="rounded border border-[#dbe4ea] bg-white p-5 text-sm text-[#71899a]">No se encontraron usuarios para la búsqueda.</p>
        <nav v-if="pagination.links?.length > 3" aria-label="Paginación de usuarios" class="flex flex-wrap items-center justify-center gap-1 rounded-sm border border-[#dbe4ea] bg-white px-4 py-3">
          <template v-for="link in pagination.links" :key="`${link.label}-${link.url}`">
            <Link
              v-if="link.url"
              :href="link.url"
              :aria-current="link.active ? 'page' : undefined"
              :class="link.active ? 'border-[#790000] bg-[#790000] text-white' : 'border-[#dbe4ea] bg-white text-[#455f73] hover:bg-[#f7fafb]'"
              class="rounded border px-3 py-1.5 text-xs font-semibold"
              preserve-scroll
            >
              {{ link.label.replace('&laquo;', '‹').replace('&raquo;', '›') }}
            </Link>
            <span v-else class="rounded border border-[#e7ecef] px-3 py-1.5 text-xs text-[#a2b1bb]">{{ link.label }}</span>
          </template>
        </nav>
      </section>
    </div>
  </main>
</template>
