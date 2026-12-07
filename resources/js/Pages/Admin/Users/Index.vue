<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';

const props = defineProps({
  users: {
    type: Object,
    required: true,
  },
  unclassifiedUsers: {
    type: Object,
    default: null,
  },
  canClassifyUsers: {
    type: Boolean,
    default: false,
  },
  canManageCentralUsers: {
    type: Boolean,
    default: false,
  },
  unclassifiedSearch: {
    type: String,
    default: '',
  },
});

const page = usePage();
const flash = computed(() => page.props.flash ?? {});
const classifyingUserId = ref(null);
const searchForm = useForm({ unclassified_search: props.unclassifiedSearch });

function searchUnclassifiedUsers() {
  searchForm.get('/admin/users', {
    preserveScroll: true,
    preserveState: true,
    replace: true,
  });
}

function classifyAsEmployee(user) {
  classifyingUserId.value = user.id;
  router.patch(`/admin/users/${user.id}/classify-internal`, {}, {
    preserveScroll: true,
    onFinish: () => {
      classifyingUserId.value = null;
    },
  });
}

function paginationLabel(label) {
  return label.replace('&laquo;', '‹').replace('&raquo;', '›');
}
</script>

<template>
  <Head title="Usuarios internos - DATAella" />

  <main class="min-h-screen bg-[#f3f6f8] px-4 py-8 text-[#264762] sm:px-8">
    <div class="mx-auto flex max-w-6xl flex-col gap-6">
      <header class="flex flex-col gap-3 border-b border-[#dbe4ea] pb-5 sm:flex-row sm:items-end sm:justify-between">
        <div class="flex flex-col gap-1">
          <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">Administración DATAella</p>
          <h1 class="text-2xl font-bold text-[#18364b]">Usuarios internos</h1>
          <p class="max-w-3xl text-sm text-[#627d91]">
            Consulta las identidades confirmadas como empleados de DATAella y administra sus roles globales.
            Un rol no concede acceso a módulos de empresas clientes.
          </p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
          <Link v-if="canManageCentralUsers" href="/admin/central-users" class="rounded border border-[#790000] px-4 py-2 text-sm font-semibold text-[#790000] hover:bg-[#790000]/5">
            Administración global de usuarios
          </Link>
          <Link href="/" class="back-link">Volver al portal</Link>
        </div>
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

      <section class="overflow-hidden rounded-sm border border-[#dbe4ea] bg-white shadow-sm">
        <div class="flex flex-col gap-1 border-b border-[#e6edf1] px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <h2 class="text-lg font-bold text-[#18364b]">Empleados clasificados</h2>
            <p class="text-sm text-[#627d91]">Los cambios de rol requieren autorización de backend y quedan auditados.</p>
          </div>
          <span class="text-xs font-semibold text-[#627d91]">
            {{ users.from ?? 0 }}–{{ users.to ?? 0 }} de {{ users.total }}
          </span>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full min-w-[640px] border-collapse text-left text-sm">
            <thead class="bg-[#f7fafb] text-xs uppercase tracking-wide text-[#71899a]">
              <tr>
                <th scope="col" class="px-5 py-3 font-semibold">Usuario</th>
                <th scope="col" class="px-5 py-3 font-semibold">Estado</th>
                <th scope="col" class="px-5 py-3 font-semibold">Rol global</th>
                <th scope="col" class="px-5 py-3 text-right font-semibold">Acción</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[#edf1f3]">
              <tr v-for="user in users.data" :key="user.id" class="hover:bg-[#fbfcfd]">
                <td class="px-5 py-4">
                  <p class="font-semibold text-[#264762]">{{ user.name }}</p>
                  <p class="text-xs text-[#7b91a1]">{{ user.email }}</p>
                </td>
                <td class="px-5 py-4">
                  <span
                    :class="user.idEstado === 1
                      ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
                      : 'border-slate-200 bg-slate-100 text-slate-600'"
                    class="inline-flex rounded-full border px-2.5 py-1 text-xs font-semibold"
                  >
                    {{ user.idEstado === 1 ? 'Activo' : 'Inactivo' }}
                  </span>
                </td>
                <td class="px-5 py-4 text-[#455f73]">{{ user.role?.name ?? 'Sin rol' }}</td>
                <td class="px-5 py-4 text-right">
                  <Link
                    :href="`/admin/users/${user.id}`"
                    class="font-semibold text-[#790000] hover:underline"
                  >
                    Ver detalle
                  </Link>
                </td>
              </tr>
              <tr v-if="users.data.length === 0">
                <td colspan="4" class="px-5 py-10 text-center text-sm text-[#71899a]">
                  No hay empleados clasificados para mostrar.
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <nav
          v-if="users.links.length > 3"
          aria-label="Paginación de usuarios"
          class="flex flex-wrap items-center justify-center gap-1 border-t border-[#e6edf1] px-4 py-3"
        >
          <template v-for="link in users.links" :key="`${link.label}-${link.url}`">
            <Link
              v-if="link.url"
              :href="link.url"
              :aria-current="link.active ? 'page' : undefined"
              :class="link.active
                ? 'border-[#790000] bg-[#790000] text-white'
                : 'border-[#dbe4ea] bg-white text-[#455f73] hover:bg-[#f7fafb]'"
              class="rounded border px-3 py-1.5 text-xs font-semibold"
            >
              {{ paginationLabel(link.label) }}
            </Link>
            <span
              v-else
              class="rounded border border-[#e7ecef] px-3 py-1.5 text-xs text-[#a2b1bb]"
            >
              {{ paginationLabel(link.label) }}
            </span>
          </template>
        </nav>
      </section>

      <section
        v-if="canClassifyUsers && unclassifiedUsers"
        class="overflow-hidden rounded-sm border border-amber-200 bg-white shadow-sm"
      >
        <div class="border-b border-amber-100 bg-amber-50 px-5 py-4">
          <h2 class="text-lg font-bold text-[#5f4714]">Identidades sin clasificar</h2>
          <p class="text-sm text-[#796a47]">
            Root debe confirmar manualmente qué cuentas corresponden a empleados de DATAella. No se asigna ningún rol al clasificarlas.
          </p>
        </div>
        <form
          class="flex flex-col gap-3 border-b border-amber-100 p-5 sm:flex-row"
          @submit.prevent="searchUnclassifiedUsers"
        >
          <label for="unclassified-user-search" class="sr-only">Buscar identidad sin clasificar</label>
          <input
            id="unclassified-user-search"
            v-model="searchForm.unclassified_search"
            type="search"
            maxlength="100"
            placeholder="Buscar por nombre o correo"
            class="min-w-0 flex-1 rounded border border-[#cbd8e0] px-3 py-2.5 text-sm outline-none focus:border-[#790000] focus:ring-2 focus:ring-[#790000]/15"
          />
          <button
            type="submit"
            :disabled="searchForm.processing"
            class="rounded border border-amber-700 px-4 py-2.5 text-sm font-semibold text-amber-900 hover:bg-amber-50 disabled:opacity-60"
          >
            Buscar
          </button>
        </form>
        <div class="flex justify-end border-b border-[#e6edf1] px-5 py-3">
          <span class="text-xs font-semibold text-[#627d91]">
            {{ unclassifiedUsers.from ?? 0 }}–{{ unclassifiedUsers.to ?? 0 }} de {{ unclassifiedUsers.total }}
          </span>
        </div>
        <div v-if="unclassifiedUsers.data.length" class="divide-y divide-[#edf1f3]">
          <div
            v-for="user in unclassifiedUsers.data"
            :key="user.id"
            class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between"
          >
            <div>
              <p class="font-semibold text-[#264762]">{{ user.name }}</p>
              <p class="text-xs text-[#7b91a1]">{{ user.email }}</p>
            </div>
            <button
              type="button"
              :disabled="classifyingUserId === user.id"
              class="rounded border border-amber-700 px-3 py-2 text-xs font-semibold text-amber-900 transition hover:bg-amber-50 disabled:cursor-not-allowed disabled:opacity-60"
              @click="classifyAsEmployee(user)"
            >
              {{ classifyingUserId === user.id ? 'Guardando…' : 'Confirmar empleado DATAella' }}
            </button>
          </div>
        </div>
        <p v-else class="px-5 py-6 text-sm text-[#71899a]">
          {{ searchForm.unclassified_search
            ? 'No hay identidades que coincidan con la búsqueda.'
            : 'No hay identidades pendientes de clasificación.' }}
        </p>
        <nav
          v-if="unclassifiedUsers.links.length > 3"
          aria-label="Paginación de identidades sin clasificar"
          class="flex flex-wrap items-center justify-center gap-1 border-t border-[#e6edf1] px-4 py-3"
        >
          <template v-for="link in unclassifiedUsers.links" :key="`${link.label}-${link.url}`">
            <Link
              v-if="link.url"
              :href="link.url"
              :aria-current="link.active ? 'page' : undefined"
              :class="link.active
                ? 'border-[#790000] bg-[#790000] text-white'
                : 'border-[#dbe4ea] bg-white text-[#455f73] hover:bg-[#f7fafb]'"
              class="rounded border px-3 py-1.5 text-xs font-semibold"
            >
              {{ paginationLabel(link.label) }}
            </Link>
            <span
              v-else
              class="rounded border border-[#e7ecef] px-3 py-1.5 text-xs text-[#a2b1bb]"
            >
              {{ paginationLabel(link.label) }}
            </span>
          </template>
        </nav>
      </section>
    </div>
  </main>
</template>
