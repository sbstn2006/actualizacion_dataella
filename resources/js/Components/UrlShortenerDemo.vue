<script setup>
import { ref } from 'vue';

const longUrl = ref('');
const shortUrl = ref('');

function createDemoLink() {
  const code = Math.random().toString(36).slice(2, 8);
  shortUrl.value = `https://demo.dataella.test/${code}`;
}
</script>

<template>
  <section class="mx-auto flex max-w-4xl flex-col gap-6">
    <header>
      <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#19b6b1]">Producto de demostración</p>
      <h2 class="mt-2 text-2xl font-bold text-[#18364b]">Acortador de URL</h2>
      <p class="mt-2 max-w-2xl text-sm text-[#627d91]">
        Explora el flujo visual para generar un enlace corto. Esta demostración no guarda enlaces ni realiza redirecciones.
      </p>
    </header>

    <form class="flex flex-col gap-4 rounded-lg border border-[#dbe4ea] bg-white p-5 shadow-sm sm:p-7" @submit.prevent="createDemoLink">
      <label for="demo-long-url" class="flex flex-col gap-2 text-sm font-semibold text-[#264762]">
        URL de destino
        <input
          id="demo-long-url"
          v-model="longUrl"
          type="url"
          required
          maxlength="2048"
          placeholder="https://ejemplo.com/una/ruta/larga"
          class="rounded border border-[#cbd8e0] px-3 py-2.5 font-normal"
        >
      </label>

      <button
        type="submit"
        class="w-fit rounded bg-[#790000] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#5f0000]"
      >
        Generar enlace de muestra
      </button>

      <div v-if="shortUrl" role="status" class="flex flex-col gap-2 rounded bg-[#f3f6f8] p-4">
        <p class="text-xs font-semibold uppercase tracking-wide text-[#71899a]">Enlace de ejemplo</p>
        <output class="break-all font-semibold text-[#18364b]">{{ shortUrl }}</output>
        <p class="text-xs text-[#71899a]">Dominio reservado para pruebas; no es un enlace operativo.</p>
      </div>
    </form>
  </section>
</template>
