<script setup>
import { computed, reactive } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';

const props = defineProps({
  users: { type: Object, required: true },
  companies: { type: Array, default: () => [] },
  roles: { type: Array, default: () => [] },
  companyGlobalRoles: { type: Array, default: () => [] },
  search: { type: String, default: '' },
  actorUserId: { type: Number, required: true },
  canManageUsers: { type: Boolean, default: false },
});

const page = usePage();
const flash = computed(() => page.props.flash ?? {});
const forms = reactive({});
const globalRoleForms = reactive({});

const createForm = useForm({
  name: '',
  email: '',
  password: '',
  password_confirmation: '',
  identity_type: 'dataella_employee',
  company_id: '',
  role_id: '',
});
const searchForm = useForm({ search: props.search });

function userForm(user) {
  forms[user.id] ??= useForm({
    name: user.name,
    email: user.email,
    password: '',
    password_confirmation: '',
    idEstado: user.idEstado,
  });

  return forms[user.id];
}

function globalRoleForm(user) {
  globalRoleForms[user.id] ??= useForm({ role_id: user.globalRoleId });

  return globalRoleForms[user.id];
}

function updateCompanyGlobalRole(user) {
  globalRoleForm(user).patch(`/admin/central-users/${user.id}/company-global-role`, {
    preserveScroll: true,
  });
}

function createUser() {
  if (createForm.identity_type !== 'dataella_employee') {
    createForm.role_id = '';
  }
  if (createForm.identity_type === 'dataella_employee') {
    createForm.company_id = '';
  }

  createForm.post('/admin/central-users', {
    preserveScroll: true,
    onSuccess: () => createForm.reset(),
  });
}

function updateUser(user) {
  const form = userForm(user);
  form.put(`/admin/central-users/${user.id}`, {
    preserveScroll: true,
    onSuccess: () => form.reset('password', 'password_confirmation'),
  });
}

function cancelEdit(userId) {
  delete forms[userId];
}

function searchUsers() {
  searchForm.get('/admin/central-users', {
    preserveScroll: true,
    preserveState: true,
    replace: true,
  });
}

function identityLabel(identityType, globalRoleCode) {
  if (identityType === 'company_employee') {
    return globalRoleCode === 'company_administrator'
      ? 'Administrador de empresa'
      : 'Usuario de empresa';
  }

  return {
    dataella_employee: 'Empleado de DATAella',
    white_label_end_user: 'Usuario final white-label',
  }[identityType] ?? 'Sin clasificar';
}

function paginationLabel(label) {
  return label.replace('&laquo;', '‹').replace('&raquo;', '›');
}
</script>

<template>
  <Head title="Administración central de usuarios - DATAella" />

  <main class="min-h-screen bg-[#f3f6f8] px-4 py-8 text-[#264762] sm:px-8">
    <div class="mx-auto flex max-w-7xl flex-col gap-6">
      <header class="flex flex-col gap-3 border-b border-[#dbe4ea] pb-5 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">Administración central DATAella</p>
          <h1 class="text-2xl font-bold text-[#18364b]">Usuarios globales</h1>
          <p class="mt-1 max-w-3xl text-sm text-[#627d91]">
            Administra identidades, empresas y estados. Los roles globales de empleados DATAella conservan el flujo RBAC auditado;
            los roles funcionales empresariales siguen aislados por empresa.
          </p>
        </div>
        <Link href="/" class="back-link">Volver al portal</Link>
      </header>

      <p v-if="flash.success" role="status" class="rounded border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ flash.success }}</p>
      <p v-if="flash.error" role="alert" class="rounded border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-[#790000]">{{ flash.error }}</p>

      <section v-if="canManageUsers" class="rounded-sm border border-[#dbe4ea] bg-white p-5 shadow-sm sm:p-7">
        <h2 class="text-lg font-bold text-[#18364b]">Crear identidad</h2>
        <form class="mt-5 grid gap-4 md:grid-cols-2" @submit.prevent="createUser">
          <label class="flex flex-col gap-2 text-sm font-semibold">Nombre
            <input v-model="createForm.name" required maxlength="255" class="rounded border border-[#cbd8e0] px-3 py-2.5">
            <span v-if="createForm.errors.name" role="alert" class="font-normal text-[#790000]">{{ createForm.errors.name }}</span>
          </label>
          <label class="flex flex-col gap-2 text-sm font-semibold">Correo
            <input v-model="createForm.email" type="email" required maxlength="255" class="rounded border border-[#cbd8e0] px-3 py-2.5">
            <span v-if="createForm.errors.email" role="alert" class="font-normal text-[#790000]">{{ createForm.errors.email }}</span>
          </label>
          <label class="flex flex-col gap-2 text-sm font-semibold">Contraseña inicial
            <input v-model="createForm.password" type="password" required minlength="12" autocomplete="new-password" class="rounded border border-[#cbd8e0] px-3 py-2.5">
            <span v-if="createForm.errors.password" role="alert" class="font-normal text-[#790000]">{{ createForm.errors.password }}</span>
          </label>
          <label class="flex flex-col gap-2 text-sm font-semibold">Confirmar contraseña
            <input v-model="createForm.password_confirmation" type="password" required minlength="12" autocomplete="new-password" class="rounded border border-[#cbd8e0] px-3 py-2.5">
          </label>
          <label class="flex flex-col gap-2 text-sm font-semibold">Tipo de identidad
            <select v-model="createForm.identity_type" required class="rounded border border-[#cbd8e0] px-3 py-2.5">
              <option value="dataella_employee">Empleado de DATAella</option>
              <option value="company_employee">Administrador de empresa</option>
              <option value="white_label_end_user">Usuario final white-label</option>
            </select>
            <span v-if="createForm.errors.identity_type" role="alert" class="font-normal text-[#790000]">{{ createForm.errors.identity_type }}</span>
          </label>
          <label v-if="createForm.identity_type !== 'dataella_employee'" class="flex flex-col gap-2 text-sm font-semibold">Empresa
            <select v-model="createForm.company_id" required class="rounded border border-[#cbd8e0] px-3 py-2.5">
              <option value="" disabled>Selecciona una empresa</option>
              <option v-for="company in companies" :key="company.id" :value="company.id">{{ company.name }}</option>
            </select>
            <span v-if="createForm.errors.company_id" role="alert" class="font-normal text-[#790000]">{{ createForm.errors.company_id }}</span>
          </label>
          <label v-if="createForm.identity_type === 'dataella_employee'" class="flex flex-col gap-2 text-sm font-semibold">Rol global
            <select v-model="createForm.role_id" required class="rounded border border-[#cbd8e0] px-3 py-2.5">
              <option value="" disabled>Selecciona un rol global</option>
              <option v-for="role in roles" :key="role.id" :value="role.id">{{ role.name }}</option>
            </select>
            <span v-if="createForm.errors.role_id" role="alert" class="font-normal text-[#790000]">{{ createForm.errors.role_id }}</span>
          </label>
          <p v-if="createForm.identity_type === 'company_employee'" class="rounded bg-sky-50 p-3 text-sm text-sky-900 md:col-span-2">
            Se asignará automáticamente el rol global Administrador de empresa y acceso únicamente al Acortador de URL (Demo), si la empresa tiene ese producto en un contrato con cobertura vigente. Los empleados y sus roles funcionales se crean desde Usuarios y roles de empresa.
          </p>
          <p v-if="createForm.identity_type === 'white_label_end_user'" class="rounded bg-amber-50 p-3 text-sm text-amber-900 md:col-span-2">
            El registro white-label queda asociado a la empresa; el inicio de sesión para este tipo de identidad aún no está habilitado.
          </p>
          <div class="md:col-span-2">
            <button type="submit" :disabled="createForm.processing" class="rounded bg-[#790000] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#5f0000] disabled:opacity-60">Crear identidad</button>
          </div>
        </form>
      </section>

      <section class="overflow-hidden rounded-sm border border-[#dbe4ea] bg-white shadow-sm">
        <div class="flex flex-col gap-3 border-b border-[#e6edf1] px-5 py-4 sm:flex-row sm:items-end sm:justify-between">
          <div>
            <h2 class="text-lg font-bold text-[#18364b]">Directorio global</h2>
            <p class="text-sm text-[#627d91]">{{ users.from ?? 0 }}–{{ users.to ?? 0 }} de {{ users.total }} identidades</p>
          </div>
          <form class="flex gap-2" @submit.prevent="searchUsers">
            <label class="sr-only" for="central-user-search">Buscar usuario, correo o empresa</label>
            <input id="central-user-search" v-model="searchForm.search" type="search" maxlength="100" placeholder="Buscar usuario, correo o empresa" class="min-w-0 rounded border border-[#cbd8e0] px-3 py-2 text-sm">
            <button type="submit" class="rounded border border-[#790000] px-3 py-2 text-sm font-semibold text-[#790000] hover:bg-[#790000]/5">Buscar</button>
          </form>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full min-w-[900px] border-collapse text-left text-sm">
            <thead class="bg-[#f7fafb] text-xs uppercase tracking-wide text-[#71899a]">
              <tr>
                <th scope="col" class="px-5 py-3 font-semibold">Identidad</th>
                <th scope="col" class="px-5 py-3 font-semibold">Tipo</th>
                <th scope="col" class="px-5 py-3 font-semibold">Empresa</th>
                <th scope="col" class="px-5 py-3 font-semibold">Rol global / funcional</th>
                <th scope="col" class="px-5 py-3 font-semibold">Estado</th>
                <th scope="col" class="px-5 py-3 text-right font-semibold">Acciones</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[#edf1f3]">
              <tr v-for="user in users.data" :key="user.id" class="align-top hover:bg-[#fbfcfd]">
                <td class="px-5 py-4">
                  <p class="font-semibold text-[#264762]">{{ user.name }}</p>
                  <p class="text-xs text-[#7b91a1]">{{ user.email }}</p>
                </td>
                <td class="px-5 py-4">{{ identityLabel(user.identityType, user.globalRoleCode) }}</td>
                <td class="px-5 py-4">{{ user.companyName ?? '—' }}</td>
                <td class="px-5 py-4">
                  <p>{{ user.roleName ?? 'Sin rol global' }}</p>
                  <p v-if="user.companyRoleName" class="text-xs text-[#71899a]">{{ user.companyRoleName }}</p>
                  <p v-if="user.companyRoleProducts.length" class="text-xs text-[#71899a]">{{ user.companyRoleProducts.join(', ') }}</p>
                  <form v-if="canManageUsers && user.identityType === 'company_employee'" class="mt-2 flex flex-wrap gap-2" @submit.prevent="updateCompanyGlobalRole(user)">
                    <select v-model="globalRoleForm(user).role_id" class="rounded border border-[#cbd8e0] px-2 py-1 text-xs">
                      <option v-for="role in companyGlobalRoles" :key="role.id" :value="role.id">{{ role.name }}</option>
                    </select>
                    <button type="submit" :disabled="globalRoleForm(user).processing" class="text-xs font-semibold text-[#790000] hover:underline disabled:opacity-60">Guardar rol global</button>
                    <span v-if="globalRoleForm(user).errors.role_id" role="alert" class="basis-full text-xs text-[#790000]">{{ globalRoleForm(user).errors.role_id }}</span>
                  </form>
                </td>
                <td class="px-5 py-4">
                  <span :class="user.idEstado === 1 ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-100 text-slate-600'" class="rounded-full px-2.5 py-1 text-xs font-semibold">
                    {{ user.idEstado === 1 ? 'Activo' : 'Inactivo' }}
                  </span>
                </td>
                <td class="px-5 py-4 text-right">
                  <Link v-if="user.identityType === 'dataella_employee'" :href="`/admin/users/${user.id}`" class="mr-3 font-semibold text-[#790000] hover:underline">Rol global</Link>
                  <Link v-if="user.companyId" :href="`/admin/companies/${user.companyId}/users`" class="mr-3 font-semibold text-[#790000] hover:underline">Usuarios y roles de empresa</Link>
                  <button v-if="canManageUsers && user.id !== actorUserId" type="button" class="font-semibold text-[#455f73] hover:underline" @click="forms[user.id] ? cancelEdit(user.id) : userForm(user)">Editar</button>
                  <span v-else class="text-xs text-[#71899a]">Tu cuenta</span>
                </td>
              </tr>
              <tr v-for="user in users.data.filter((item) => forms[item.id] && canManageUsers)" :key="`edit-${user.id}`">
                <td colspan="6" class="bg-[#f9fbfc] px-5 py-4">
                  <form class="grid gap-3 md:grid-cols-4" @submit.prevent="updateUser(user)">
                    <label class="flex flex-col gap-1 text-xs font-semibold">Nombre
                      <input v-model="userForm(user).name" required class="rounded border border-[#cbd8e0] px-3 py-2 text-sm">
                    </label>
                    <label class="flex flex-col gap-1 text-xs font-semibold">Correo
                      <input v-model="userForm(user).email" type="email" required class="rounded border border-[#cbd8e0] px-3 py-2 text-sm">
                    </label>
                    <label class="flex flex-col gap-1 text-xs font-semibold">Nueva contraseña (opcional)
                      <input v-model="userForm(user).password" type="password" minlength="12" class="rounded border border-[#cbd8e0] px-3 py-2 text-sm">
                    </label>
                    <label class="flex flex-col gap-1 text-xs font-semibold">Confirmar contraseña
                      <input v-model="userForm(user).password_confirmation" type="password" minlength="12" class="rounded border border-[#cbd8e0] px-3 py-2 text-sm">
                    </label>
                    <label class="flex flex-col gap-1 text-xs font-semibold">Estado
                      <select v-model="userForm(user).idEstado" class="rounded border border-[#cbd8e0] px-3 py-2 text-sm">
                        <option :value="1">Activo</option>
                        <option :value="2">Inactivo</option>
                      </select>
                    </label>
                    <div class="flex items-end gap-2 md:col-span-3">
                      <button type="submit" :disabled="userForm(user).processing" class="rounded bg-[#790000] px-3 py-2 text-sm font-semibold text-white disabled:opacity-60">Guardar</button>
                      <button type="button" class="rounded border border-[#cbd8e0] px-3 py-2 text-sm font-semibold" @click="cancelEdit(user.id)">Cancelar</button>
                    </div>
                    <div v-if="Object.keys(userForm(user).errors).length" role="alert" class="text-sm text-[#790000] md:col-span-4">
                      <p v-for="(error, field) in userForm(user).errors" :key="field">{{ error }}</p>
                    </div>
                  </form>
                </td>
              </tr>
              <tr v-if="users.data.length === 0">
                <td colspan="6" class="px-5 py-10 text-center text-sm text-[#71899a]">No se encontraron identidades.</td>
              </tr>
            </tbody>
          </table>
        </div>

        <nav v-if="users.links.length > 3" aria-label="Paginación de usuarios" class="flex flex-wrap items-center justify-center gap-1 border-t border-[#e6edf1] px-4 py-3">
          <template v-for="link in users.links" :key="`${link.label}-${link.url}`">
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
