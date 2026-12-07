<script setup>
import { computed } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';

const props = defineProps({
  companies: { type: Object, required: true },
  search: { type: String, default: '' },
});

const page = usePage();
const flash = computed(() => page.props.flash ?? {});
const searchForm = useForm({ search: props.search });

function searchCompanies() {
  searchForm.get('/admin/company-users', {
    preserveState: true,
    preserveScroll: true,
    replace: true,
  });
}

function paginationLabel(label) {
  return label.replace('&laquo;', '‹').replace('&raquo;', '›');
}
</script>

<template>
  <Head title="Usuarios y roles por empresa - DATAella" />

  <main class="min-h-screen bg-[#f3f6f8] px-4 py-8 text-[#264762] sm:px-8">
    <div class="mx-auto flex max-w-6xl flex-col gap-6">
      <header class="flex flex-col gap-3 border-b border-[#dbe4ea] pb-5 sm:flex-row sm:items-end sm:justify-between">
        <div class="flex flex-col gap-1">
          <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">Administración DATAella</p>
          <h1 class="text-2xl font-bold text-[#18364b]">Usuarios y roles por empresa</h1>
          <p class="max-w-3xl text-sm text-[#627d91]">
            Selecciona una empresa para administrar sus cuentas de acceso y roles funcionales. Los contratos, la cobertura
            y los datos generales de las empresas se gestionan desde el apartado Empresas.
          </p>
        </div>
        <Link href="/" class="back-link">Volver al portal</Link>
      </header>

      <p v-if="flash.success" role="status" class="rounded border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
        {{ flash.success }}
      </p>
      <p v-if="flash.error" role="alert" class="rounded border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-[#790000]">
        {{ flash.error }}
      </p>

      <section class="overflow-hidden rounded-sm border border-[#dbe4ea] bg-white shadow-sm">
        <form class="flex flex-col gap-3 border-b border-[#e6edf1] p-5 sm:flex-row" @submit.prevent="searchCompanies">
          <label for="company-user-search" class="sr-only">Buscar empresa</label>
          <input
            id="company-user-search"
            v-model="searchForm.search"
            type="search"
            maxlength="100"
            placeholder="Buscar por nombre o NIT"
            class="min-w-0 flex-1 rounded border border-[#cbd8e0] px-3 py-2.5 text-sm outline-none focus:border-[#790000] focus:ring-2 focus:ring-[#790000]/15"
          >
          <button
            type="submit"
            :disabled="searchForm.processing"
            class="rounded border border-[#790000] px-4 py-2.5 text-sm font-semibold text-[#790000] hover:bg-[#790000]/5 disabled:opacity-60"
          >
            Buscar empresa
          </button>
        </form>

        <div class="overflow-x-auto">
          <table class="w-full min-w-[560px] border-collapse text-left text-sm">
            <thead class="bg-[#f7fafb] text-xs uppercase tracking-wide text-[#71899a]">
              <tr>
                <th scope="col" class="px-5 py-3 font-semibold">Empresa</th>
                <th scope="col" class="px-5 py-3 font-semibold">Estado</th>
                <th scope="col" class="px-5 py-3 text-right font-semibold">Administración de usuarios</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[#edf1f3]">
              <tr v-for="company in companies.data" :key="company.id" class="hover:bg-[#fbfcfd]">
                <td class="px-5 py-4 font-semibold text-[#264762]">{{ company.name }}</td>
                <td class="px-5 py-4">
                  <span
                    :class="company.status === 'active'
                      ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
                      : 'border-slate-200 bg-slate-100 text-slate-600'"
                    class="inline-flex rounded-full border px-2.5 py-1 text-xs font-semibold"
                  >
                    {{ company.status === 'active' ? 'Activa' : 'Inactiva' }}
                  </span>
                </td>
                <td class="px-5 py-4 text-right">
                  <Link
                    :href="`/admin/companies/${company.id}/users`"
                    class="inline-flex rounded border border-[#790000] px-3 py-2 text-sm font-semibold text-[#790000] hover:bg-[#790000]/5"
                  >
                    Usuarios y roles
                  </Link>
                </td>
              </tr>
              <tr v-if="companies.data.length === 0">
                <td colspan="3" class="px-5 py-10 text-center text-sm text-[#71899a]">
                  No hay empresas dentro de los alcances autorizados.
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <nav
          v-if="companies.links.length > 3"
          aria-label="Paginación de empresas"
          class="flex flex-wrap items-center justify-center gap-1 border-t border-[#e6edf1] px-4 py-3"
        >
          <template v-for="link in companies.links" :key="`${link.label}-${link.url}`">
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
            <span v-else class="rounded border border-[#e7ecef] px-3 py-1.5 text-xs text-[#a2b1bb]">
              {{ paginationLabel(link.label) }}
            </span>
          </template>
        </nav>
      </section>
    </div>
  </main>
</template>
