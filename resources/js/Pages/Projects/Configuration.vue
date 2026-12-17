<script setup>
import { computed } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';

const props = defineProps({
  companies: { type: Array, default: () => [] },
  configurations: { type: Array, default: () => [] },
});

const page = usePage();
const flash = computed(() => page.props.flash ?? {});
const configurationByCompany = computed(() => new Map(
  props.configurations.map((configuration) => [configuration.companyId, configuration]),
));

function isEnabled(companyId) {
  return configurationByCompany.value.get(companyId)?.status === 'active';
}

function toggleCompany(company) {
  const status = isEnabled(company.id) ? 'inactive' : 'active';
  router.put(`/project-configurations/${company.id}`, { status }, { preserveScroll: true });
}
</script>

<template>
  <Head title="Configuración de proyectos - DATAella" />

  <main class="min-h-screen bg-[#f3f6f8] px-4 py-8 text-[#264762] sm:px-8">
    <div class="mx-auto flex max-w-6xl flex-col gap-6">
      <header class="flex flex-col gap-3 border-b border-[#dbe4ea] pb-5 sm:flex-row sm:items-end sm:justify-between">
        <div class="flex flex-col gap-2">
          <Link href="/projects" class="back-link">Volver a proyectos</Link>
          <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">Administración DATAella</p>
          <h1 class="text-2xl font-bold text-[#18364b]">Configuración de proyectos</h1>
          <p class="max-w-3xl text-sm text-[#627d91]">
            Habilita o pausa la creación de proyectos por empresa. Al deshabilitarla, los proyectos y archivos existentes se conservan.
          </p>
        </div>
      </header>

      <p v-if="flash.success" role="status" class="rounded border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
        {{ flash.success }}
      </p>

      <section class="overflow-hidden rounded border border-[#dbe4ea] bg-white shadow-sm">
        <div class="overflow-x-auto">
          <table class="w-full min-w-[640px] border-collapse text-left text-sm">
            <thead class="bg-[#f7fafb] text-xs uppercase tracking-wide text-[#71899a]">
              <tr>
                <th scope="col" class="px-5 py-3 font-semibold">Empresa</th>
                <th scope="col" class="px-5 py-3 font-semibold">NIT</th>
                <th scope="col" class="px-5 py-3 font-semibold">Acceso a proyectos</th>
                <th scope="col" class="px-5 py-3 text-right font-semibold">Acción</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[#edf1f3]">
              <tr v-for="company in companies" :key="company.id" class="hover:bg-[#fbfcfd]">
                <td class="px-5 py-4 font-semibold text-[#264762]">{{ company.name }}</td>
                <td class="px-5 py-4 text-[#627d91]">{{ company.nit || '—' }}</td>
                <td class="px-5 py-4">
                  <span
                    :class="isEnabled(company.id)
                      ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
                      : 'border-slate-200 bg-slate-100 text-slate-600'"
                    class="inline-flex rounded-full border px-2.5 py-1 text-xs font-semibold"
                  >
                    {{ isEnabled(company.id) ? 'Activo' : 'Inactivo' }}
                  </span>
                </td>
                <td class="px-5 py-4 text-right">
                  <button
                    type="button"
                    class="rounded border border-[#790000] px-3 py-2 text-xs font-semibold text-[#790000] hover:bg-[#790000]/5"
                    @click="toggleCompany(company)"
                  >
                    {{ isEnabled(company.id) ? 'Deshabilitar' : 'Habilitar' }}
                  </button>
                </td>
              </tr>
              <tr v-if="companies.length === 0">
                <td colspan="4" class="px-5 py-10 text-center text-sm text-[#71899a]">
                  No hay empresas dentro del alcance autorizado.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </div>
  </main>
</template>
