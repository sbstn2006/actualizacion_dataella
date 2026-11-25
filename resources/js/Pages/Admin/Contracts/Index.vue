<script setup>
import { computed } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';

const props = defineProps({
  company: {
    type: Object,
    required: true,
  },
  contracts: {
    type: Array,
    default: () => [],
  },
  canManage: {
    type: Boolean,
    default: false,
  },
});

const page = usePage();
const flash = computed(() => page.props.flash ?? {});
const form = useForm({
  name: '',
  reference: '',
  starts_at: localDateTime(),
  ends_at: localDateTimeFromDate(new Date(new Date().setFullYear(new Date().getFullYear() + 1))),
  status: 'active',
  reason: '',
});

function localDateTime() {
  return localDateTimeFromDate(new Date());
}

function localDateTimeFromDate(date) {
  const localDate = new Date(date);
  localDate.setMinutes(localDate.getMinutes() - localDate.getTimezoneOffset());

  return localDate.toISOString().slice(0, 16);
}

function createContract() {
  form.post(`/admin/companies/${props.company.id}/contracts`, {
    preserveScroll: true,
  });
}

function statusLabel(status) {
  return {
    draft: 'Borrador',
    active: 'Activo',
    scheduled: 'Programado',
    suspended: 'Suspendido',
    cancelled: 'Cancelado',
    expired: 'Vencido',
  }[status] ?? status;
}

function formatDate(value) {
  return new Date(value).toLocaleString();
}
</script>

<template>
  <Head :title="`Contratos - ${company.name} - DATAella`" />

  <main class="min-h-screen bg-[#f3f6f8] px-4 py-8 text-[#264762] sm:px-8">
    <div class="mx-auto flex max-w-6xl flex-col gap-6">
      <header class="flex flex-col gap-3 border-b border-[#dbe4ea] pb-5 sm:flex-row sm:items-end sm:justify-between">
        <div class="flex flex-col gap-2">
          <Link :href="`/admin/companies/${company.id}`" class="text-sm font-semibold text-[#790000] hover:underline">
            Volver a {{ company.name }}
          </Link>
          <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">Gestión comercial</p>
          <h1 class="text-2xl font-bold text-[#18364b]">Contratos y cobertura</h1>
          <p class="text-sm text-[#627d91]">
            Cada renovación crea un período nuevo; los períodos anteriores y sus fuentes se conservan.
          </p>
        </div>
      </header>

      <p v-if="flash.success" role="status" class="rounded border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
        {{ flash.success }}
      </p>
      <p v-if="flash.error" role="alert" class="rounded border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-[#790000]">
        {{ flash.error }}
      </p>

      <section v-if="canManage" class="rounded-sm border border-[#dbe4ea] bg-white p-5 shadow-sm sm:p-7">
        <h2 class="text-lg font-bold text-[#18364b]">Crear contrato</h2>
        <form class="mt-5 grid gap-4 md:grid-cols-2" @submit.prevent="createContract">
          <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
            Nombre
            <input v-model="form.name" required maxlength="255" class="rounded border border-[#cbd8e0] px-3 py-2.5" />
            <span v-if="form.errors.name" role="alert" class="font-normal text-[#790000]">{{ form.errors.name }}</span>
          </label>
          <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
            Referencia comercial (opcional)
            <input v-model="form.reference" maxlength="100" class="rounded border border-[#cbd8e0] px-3 py-2.5" />
            <span v-if="form.errors.reference" role="alert" class="font-normal text-[#790000]">{{ form.errors.reference }}</span>
          </label>
          <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
            Inicio inclusivo
            <input v-model="form.starts_at" type="datetime-local" required class="rounded border border-[#cbd8e0] px-3 py-2.5" />
            <span v-if="form.errors.starts_at" role="alert" class="font-normal text-[#790000]">{{ form.errors.starts_at }}</span>
          </label>
          <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
            Fin exclusivo
            <input v-model="form.ends_at" type="datetime-local" required class="rounded border border-[#cbd8e0] px-3 py-2.5" />
            <span v-if="form.errors.ends_at" role="alert" class="font-normal text-[#790000]">{{ form.errors.ends_at }}</span>
          </label>
          <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
            Estado inicial
            <select v-model="form.status" class="rounded border border-[#cbd8e0] bg-white px-3 py-2.5">
              <option value="active">Activo</option>
              <option value="draft">Borrador</option>
            </select>
            <span v-if="form.errors.status" role="alert" class="font-normal text-[#790000]">{{ form.errors.status }}</span>
          </label>
          <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73] md:col-span-2">
            Motivo (opcional)
            <textarea v-model="form.reason" rows="2" maxlength="5000" class="rounded border border-[#cbd8e0] px-3 py-2.5" />
            <span v-if="form.errors.reason" role="alert" class="font-normal text-[#790000]">{{ form.errors.reason }}</span>
          </label>
          <div class="md:col-span-2">
            <button
              type="submit"
              :disabled="form.processing"
              class="rounded bg-[#790000] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#5f0000] disabled:opacity-60"
            >
              Crear contrato
            </button>
          </div>
        </form>
      </section>

      <p v-else class="rounded border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">
        Vista comercial de solo consulta. No puedes crear ni modificar contratos.
      </p>

      <section class="overflow-hidden rounded-sm border border-[#dbe4ea] bg-white shadow-sm">
        <div class="border-b border-[#e6edf1] px-5 py-4">
          <h2 class="font-bold text-[#18364b]">Contratos de {{ company.name }}</h2>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full min-w-[640px] border-collapse text-left text-sm">
            <thead class="bg-[#f7fafb] text-xs uppercase tracking-wide text-[#71899a]">
              <tr>
                <th scope="col" class="px-5 py-3">Contrato</th>
                <th scope="col" class="px-5 py-3">Referencia</th>
                <th scope="col" class="px-5 py-3">Períodos</th>
                <th scope="col" class="px-5 py-3">Período más reciente</th>
                <th scope="col" class="px-5 py-3 text-right">Acción</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[#edf1f3]">
              <tr v-for="contract in contracts" :key="contract.id">
                <td class="px-5 py-4 font-semibold">{{ contract.name }}</td>
                <td class="px-5 py-4 text-[#627d91]">{{ contract.reference || '—' }}</td>
                <td class="px-5 py-4">{{ contract.periodCount }}</td>
                <td class="px-5 py-4">
                  <template v-if="contract.latestPeriod">
                    <span class="font-semibold">{{ statusLabel(contract.latestPeriod.status) }}</span>
                    <p class="mt-1 text-xs text-[#71899a]">
                      {{ formatDate(contract.latestPeriod.startsAt) }} — {{ formatDate(contract.latestPeriod.endsAt) }}
                    </p>
                  </template>
                  <span v-else class="text-[#71899a]">Sin períodos</span>
                </td>
                <td class="px-5 py-4 text-right">
                  <Link :href="`/admin/contracts/${contract.id}`" class="font-semibold text-[#790000] hover:underline">
                    Ver detalle
                  </Link>
                </td>
              </tr>
              <tr v-if="contracts.length === 0">
                <td colspan="5" class="px-5 py-10 text-center text-sm text-[#71899a]">
                  No hay contratos registrados para esta empresa.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </div>
  </main>
</template>
