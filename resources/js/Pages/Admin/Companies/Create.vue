<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';

const form = useForm({
  name: '',
  reason: '',
});

function createCompany() {
  form.post('/admin/companies');
}
</script>

<template>
  <Head title="Crear empresa - DATAella" />

  <main class="min-h-screen bg-[#f3f6f8] px-4 py-8 text-[#264762] sm:px-8">
    <div class="mx-auto flex max-w-3xl flex-col gap-6">
      <header class="flex flex-col gap-2 border-b border-[#dbe4ea] pb-5">
        <Link href="/admin/companies" class="text-sm font-semibold text-[#790000] hover:underline">
          Volver a empresas
        </Link>
        <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">Administración DATAella</p>
        <h1 class="text-2xl font-bold text-[#18364b]">Crear empresa</h1>
        <p class="text-sm text-[#627d91]">La creación está reservada a actores con alcance global autorizado.</p>
      </header>

      <form class="flex flex-col gap-5 rounded-sm border border-[#dbe4ea] bg-white p-5 shadow-sm sm:p-7" @submit.prevent="createCompany">
        <label for="company-name" class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
          Nombre de la empresa
          <input
            id="company-name"
            v-model="form.name"
            required
            maxlength="255"
            autocomplete="organization"
            class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm outline-none focus:border-[#790000] focus:ring-2 focus:ring-[#790000]/15"
          />
          <span v-if="form.errors.name" role="alert" class="font-normal text-[#790000]">{{ form.errors.name }}</span>
        </label>

        <label for="reason" class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
          Motivo (opcional)
          <textarea
            id="reason"
            v-model="form.reason"
            rows="3"
            maxlength="5000"
            class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm outline-none focus:border-[#790000] focus:ring-2 focus:ring-[#790000]/15"
          />
          <span v-if="form.errors.reason" role="alert" class="font-normal text-[#790000]">{{ form.errors.reason }}</span>
        </label>

        <div class="flex flex-wrap items-center gap-3">
          <button
            type="submit"
            :disabled="form.processing"
            class="rounded bg-[#790000] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#5f0000] disabled:cursor-not-allowed disabled:opacity-60"
          >
            {{ form.processing ? 'Guardando…' : 'Crear empresa' }}
          </button>
          <Link href="/admin/companies" class="text-sm font-semibold text-[#627d91] hover:underline">Cancelar</Link>
        </div>
      </form>
    </div>
  </main>
</template>
