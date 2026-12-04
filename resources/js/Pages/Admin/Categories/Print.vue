<script setup>
import { Head, Link } from '@inertiajs/vue3';

defineProps({
  categories: {
    type: Array,
    required: true,
  },
  search: {
    type: String,
    default: '',
  },
});

function printCategories() {
  window.print();
}
</script>

<template>
  <Head title="Exportar categorías - DATAella" />

  <main class="min-h-screen bg-white px-4 py-8 text-[#264762] sm:px-8">
    <div class="mx-auto flex max-w-6xl flex-col gap-6">
      <header class="flex flex-wrap items-end justify-between gap-4 border-b border-[#dbe4ea] pb-5">
        <div>
          <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">DATAella</p>
          <h1 class="mt-1 text-2xl font-bold text-[#18364b]">Categorías</h1>
          <p v-if="search" class="mt-1 text-sm text-[#627d91]">Filtro: {{ search }}</p>
        </div>
        <div class="flex items-center gap-4 print:hidden">
          <Link href="/admin/categories" class="text-sm font-semibold text-[#790000] hover:underline">Volver a categorías</Link>
          <button type="button" class="rounded bg-[#790000] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#5f0000]" @click="printCategories">
            Imprimir / Guardar PDF
          </button>
        </div>
      </header>

      <p class="text-sm text-[#627d91] print:hidden">
        En el diálogo de impresión, selecciona «Guardar como PDF» para descargar una copia del catálogo completo.
      </p>

      <div class="overflow-x-auto">
        <table class="w-full min-w-[760px] border-collapse text-left text-sm">
          <thead class="bg-[#f7fafb] text-xs uppercase tracking-wide text-[#71899a]">
            <tr>
              <th scope="col" class="border-b border-[#dbe4ea] px-4 py-3 font-semibold">Español</th>
              <th scope="col" class="border-b border-[#dbe4ea] px-4 py-3 font-semibold">Inglés</th>
              <th scope="col" class="border-b border-[#dbe4ea] px-4 py-3 font-semibold">Portugués</th>
              <th scope="col" class="border-b border-[#dbe4ea] px-4 py-3 font-semibold">Precio</th>
              <th scope="col" class="border-b border-[#dbe4ea] px-4 py-3 font-semibold">Observación</th>
              <th scope="col" class="border-b border-[#dbe4ea] px-4 py-3 font-semibold">Productos</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-[#edf1f3]">
            <tr v-for="category in categories" :key="category.id">
              <td class="px-4 py-3 font-semibold">{{ category.name_es }}</td>
              <td class="px-4 py-3">{{ category.name_en }}</td>
              <td class="px-4 py-3">{{ category.name_pt }}</td>
              <td class="px-4 py-3">{{ category.price }}</td>
              <td class="px-4 py-3 text-[#627d91]">{{ category.observation || '—' }}</td>
              <td class="px-4 py-3">{{ category.productsCount }}</td>
            </tr>
            <tr v-if="categories.length === 0">
              <td colspan="6" class="px-4 py-10 text-center text-[#71899a]">No hay categorías para exportar.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </main>
</template>
