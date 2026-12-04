<script setup>
import { Head, Link } from '@inertiajs/vue3';

const props = defineProps({
  presupuesto: {
    type: Object,
    required: true,
  },
});

function formatMoney(value) {
  return Number(value || 0).toLocaleString('es-CO', {
    minimumFractionDigits: 0,
    maximumFractionDigits: 2,
  });
}
</script>

<template>
  <Head :title="`Presupuesto #${props.presupuesto.id} - DATAella`" />

  <main class="min-h-screen bg-[#f3f6f8] px-4 py-8 text-[#264762] sm:px-8">
    <div class="mx-auto flex max-w-6xl flex-col gap-6">
      <header class="flex flex-col gap-3 border-b border-[#dbe4ea] pb-5 sm:flex-row sm:items-end sm:justify-between">
        <div class="flex flex-col gap-2">
          <Link
            :href="`/presupuestos?idEmpresa=${props.presupuesto.company.id}`"
            class="inline-flex w-fit items-center gap-2 rounded-lg bg-[#18364b] px-4 py-2 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-[#102b46] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#19b6b1] focus-visible:ring-offset-2"
          >
            <span aria-hidden="true">←</span>
            Volver a presupuestos
          </Link>
          <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">Detalle de presupuesto</p>
          <h1 class="text-2xl font-bold text-[#18364b]">
            #{{ props.presupuesto.id }} · {{ props.presupuesto.nombre }}
          </h1>
        </div>
        <span
          :class="props.presupuesto.estado === 1
            ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
            : 'border-slate-200 bg-slate-100 text-slate-600'"
          class="inline-flex w-fit rounded-full border px-3 py-1 text-xs font-semibold"
        >
          {{ props.presupuesto.estado === 1 ? 'Activo' : 'Inactivo' }}
        </span>
      </header>

      <section class="grid grid-cols-1 gap-4 rounded-lg border border-[#dbe4ea] bg-white p-5 shadow-sm sm:grid-cols-2 lg:grid-cols-3">
        <div>
          <p class="text-xs font-semibold uppercase text-[#71899a]">Cliente o lead</p>
          <p class="mt-1 font-semibold">{{ props.presupuesto.company.name }}</p>
          <p class="text-sm text-[#627d91]">NIT: {{ props.presupuesto.company.nit || '—' }}</p>
        </div>
        <div>
          <p class="text-xs font-semibold uppercase text-[#71899a]">Representante</p>
          <p class="mt-1">{{ props.presupuesto.representante || '—' }}</p>
        </div>
        <div>
          <p class="text-xs font-semibold uppercase text-[#71899a]">Correo</p>
          <p class="mt-1">{{ props.presupuesto.correo || '—' }}</p>
        </div>
        <div>
          <p class="text-xs font-semibold uppercase text-[#71899a]">Vigencia</p>
          <p class="mt-1">{{ props.presupuesto.vigencia || '—' }}</p>
        </div>
        <div>
          <p class="text-xs font-semibold uppercase text-[#71899a]">Forma de pago</p>
          <p class="mt-1">{{ props.presupuesto.formaPago || '—' }}</p>
        </div>
        <div>
          <p class="text-xs font-semibold uppercase text-[#71899a]">Proyecto</p>
          <p class="mt-1">{{ props.presupuesto.nombreProyecto || '—' }}</p>
        </div>
        <div v-if="props.presupuesto.observacion" class="sm:col-span-2 lg:col-span-3">
          <p class="text-xs font-semibold uppercase text-[#71899a]">Observaciones</p>
          <p class="mt-1 whitespace-pre-line">{{ props.presupuesto.observacion }}</p>
        </div>
      </section>

      <section class="overflow-hidden rounded-lg border border-[#dbe4ea] bg-white shadow-sm">
        <h2 class="border-b border-[#e6edf1] px-5 py-4 font-bold text-[#18364b]">Partidas del presupuesto</h2>
        <div class="overflow-x-auto">
          <table class="w-full min-w-[760px] border-collapse text-left text-sm">
            <thead class="bg-[#f7fafb] text-xs uppercase tracking-wide text-[#71899a]">
              <tr>
                <th scope="col" class="px-5 py-3 font-semibold">Grupo</th>
                <th scope="col" class="px-5 py-3 font-semibold">Cantidad</th>
                <th scope="col" class="px-5 py-3 font-semibold">Valor unitario</th>
                <th scope="col" class="px-5 py-3 font-semibold">Descuento</th>
                <th scope="col" class="px-5 py-3 font-semibold">Meses</th>
                <th scope="col" class="px-5 py-3 text-right font-semibold">Total</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[#edf1f3]">
              <tr v-for="item in props.presupuesto.items" :key="item.id">
                <td class="px-5 py-4">#{{ item.groupId }}</td>
                <td class="px-5 py-4">{{ item.quantity }}</td>
                <td class="px-5 py-4">{{ formatMoney(item.unitValue) }}</td>
                <td class="px-5 py-4">
                  {{ item.discountPercent }}% ({{ formatMoney(item.discountValue) }})
                </td>
                <td class="px-5 py-4">{{ item.months ?? '—' }}</td>
                <td class="px-5 py-4 text-right font-semibold">{{ formatMoney(item.total) }}</td>
              </tr>
              <tr v-if="props.presupuesto.items.length === 0">
                <td colspan="6" class="px-5 py-8 text-center text-[#71899a]">
                  Este presupuesto no tiene partidas.
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <dl class="ml-auto flex max-w-sm flex-col gap-2 border-t border-[#e6edf1] p-5 text-sm">
          <div class="flex justify-between gap-6">
            <dt>Subtotal</dt>
            <dd>{{ formatMoney(props.presupuesto.subtotal) }}</dd>
          </div>
          <div class="flex justify-between gap-6">
            <dt>Descuento global</dt>
            <dd>{{ props.presupuesto.descuento }}% ({{ formatMoney(props.presupuesto.valorDescuento) }})</dd>
          </div>
          <div class="flex justify-between gap-6">
            <dt>IVA</dt>
            <dd>{{ formatMoney(props.presupuesto.iva) }}</dd>
          </div>
          <div class="flex justify-between gap-6 border-t border-[#e6edf1] pt-2 text-base font-bold text-[#18364b]">
            <dt>Total</dt>
            <dd>{{ formatMoney(props.presupuesto.total) }}</dd>
          </div>
        </dl>
      </section>
    </div>
  </main>
</template>
