<script setup>
import { computed } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';

const props = defineProps({
  user: {
    type: Object,
    required: true,
  },
  roles: {
    type: Array,
    default: () => [],
  },
  canAssignRoles: {
    type: Boolean,
    default: false,
  },
  canViewCompanyAccess: {
    type: Boolean,
    default: false,
  },
});

const page = usePage();
const flash = computed(() => page.props.flash ?? {});
const form = useForm({
  role_id: props.user.role?.id ?? '',
});

function updateRole() {
  form.patch(`/admin/users/${props.user.id}/role`, {
    preserveScroll: true,
  });
}
</script>

<template>
  <Head :title="`${user.name} - Usuarios internos - DATAella`" />

  <main class="min-h-screen bg-[#f3f6f8] px-4 py-8 text-[#264762] sm:px-8">
    <div class="mx-auto flex max-w-4xl flex-col gap-6">
      <header class="flex flex-col gap-3 border-b border-[#dbe4ea] pb-5 sm:flex-row sm:items-end sm:justify-between">
        <div class="flex flex-col gap-1">
          <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">Administración DATAella</p>
          <h1 class="text-2xl font-bold text-[#18364b]">Detalle de usuario</h1>
          <p class="text-sm text-[#627d91]">Consulta de identidad y asignación del rol global.</p>
        </div>
        <Link href="/admin/users" class="text-sm font-semibold text-[#790000] hover:underline">
          Volver a usuarios
        </Link>
        <Link
          v-if="canViewCompanyAccess"
          :href="`/admin/users/${user.id}/access`"
          class="text-sm font-semibold text-[#790000] hover:underline"
        >
          Ver alcances de empresa
        </Link>
      </header>

      <p
        v-if="flash.success"
        role="status"
        class="rounded border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800"
      >
        {{ flash.success }}
      </p>
      <p
        v-if="flash.error"
        role="alert"
        class="rounded border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-[#790000]"
      >
        {{ flash.error }}
      </p>

      <section class="rounded-sm border border-[#dbe4ea] bg-white p-5 shadow-sm sm:p-7">
        <div class="flex flex-col gap-5 sm:flex-row sm:items-start sm:justify-between">
          <div class="flex flex-col gap-1">
            <h2 class="text-xl font-bold text-[#18364b]">{{ user.name }}</h2>
            <p class="text-sm text-[#627d91]">{{ user.email }}</p>
          </div>
          <span
            :class="user.isActive
              ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
              : 'border-slate-200 bg-slate-100 text-slate-600'"
            class="inline-flex w-fit rounded-full border px-2.5 py-1 text-xs font-semibold"
          >
            {{ user.isActive ? 'Activo' : 'Inactivo' }}
          </span>
        </div>

        <dl class="mt-6 grid gap-4 border-t border-[#e6edf1] pt-5 sm:grid-cols-2">
          <div class="flex flex-col gap-1">
            <dt class="text-xs font-bold uppercase tracking-wide text-[#8195a3]">Tipo de identidad</dt>
            <dd class="text-sm font-medium text-[#455f73]">Empleado de DATAella</dd>
          </div>
          <div class="flex flex-col gap-1">
            <dt class="text-xs font-bold uppercase tracking-wide text-[#8195a3]">Rol global actual</dt>
            <dd class="text-sm font-medium text-[#455f73]">{{ user.role?.name ?? 'Sin rol asignado' }}</dd>
          </div>
        </dl>
      </section>

      <section class="rounded-sm border border-[#dbe4ea] bg-white p-5 shadow-sm sm:p-7">
        <div class="flex flex-col gap-2">
          <h2 class="text-lg font-bold text-[#18364b]">Asignar rol global</h2>
          <p class="text-sm text-[#627d91]">
            La operación se valida en el servidor, no puede usarse para cambiar tu propio rol y se registra en auditoría.
            Los permisos de rol no habilitan módulos de empresas clientes.
          </p>
        </div>

        <form v-if="canAssignRoles" class="mt-5 flex flex-col gap-4" @submit.prevent="updateRole">
          <label for="role_id" class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
            Rol de destino
            <select
              id="role_id"
              v-model.number="form.role_id"
              required
              class="w-full rounded border border-[#cbd8e0] bg-white px-3 py-2.5 text-sm text-[#264762] outline-none focus:border-[#790000] focus:ring-2 focus:ring-[#790000]/15"
            >
              <option disabled value="">Selecciona un rol</option>
              <option v-for="role in roles" :key="role.id" :value="role.id">
                {{ role.name }}
              </option>
            </select>
          </label>
          <p v-if="form.errors.role_id" role="alert" class="text-sm text-[#790000]">
            {{ form.errors.role_id }}
          </p>
          <div>
            <button
              type="submit"
              :disabled="form.processing || roles.length === 0"
              class="rounded bg-[#790000] px-4 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-[#5f0000] disabled:cursor-not-allowed disabled:opacity-60"
            >
              {{ form.processing ? 'Guardando…' : 'Guardar rol' }}
            </button>
          </div>
        </form>

        <p v-else-if="!user.isActive" class="mt-5 rounded border border-slate-200 bg-slate-50 p-4 text-sm text-[#627d91]">
          No se pueden asignar roles a una cuenta inactiva.
        </p>

        <p v-else class="mt-5 rounded border border-slate-200 bg-slate-50 p-4 text-sm text-[#627d91]">
          No puedes cambiar este rol. Se requiere autorización administrativa y no está permitido modificar el rol propio.
        </p>
      </section>
    </div>
  </main>
</template>
