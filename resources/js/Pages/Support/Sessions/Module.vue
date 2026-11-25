<script setup>
import { Head, Link } from '@inertiajs/vue3';

defineProps({
  session: { type: Object, required: true },
  company: { type: Object, required: true },
  targetUser: { type: Object, required: true },
  module: { type: Object, required: true },
  actions: { type: Array, default: () => [] },
});
</script>

<template>
  <Head :title="`${module.name} - Soporte temporal - DATAella`" />
  <main class="min-h-screen bg-[#f3f6f8] px-4 py-8 text-[#264762] sm:px-8">
    <div class="mx-auto flex max-w-4xl flex-col gap-5">
      <header class="border-b border-[#dbe4ea] pb-5">
        <Link :href="`/support/sessions/${session.id}`" class="text-sm font-semibold text-[#790000] hover:underline">
          Volver a la sesión
        </Link>
        <p class="mt-3 text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">Acceso temporal · Solo lectura</p>
        <h1 class="mt-1 text-2xl font-bold text-[#18364b]">{{ module.name }}</h1>
        <p class="mt-2 text-sm text-slate-600">{{ company.name }} · Usuario objetivo: {{ targetUser.name }}</p>
        <p class="mt-1 text-sm text-slate-600">Ticket {{ session.ticketReference }} · vence {{ new Date(session.expiresAt).toLocaleString() }}</p>
      </header>
      <section class="rounded-lg border border-[#dbe4ea] bg-white p-5 shadow-sm">
        <h2 class="text-lg font-bold text-[#18364b]">Alcance de acciones</h2>
        <ul class="mt-3 flex flex-col gap-2">
          <li v-for="action in actions" :key="action.id" class="rounded bg-slate-50 px-3 py-2 text-sm">
            {{ action.name }}
          </li>
          <li v-if="!actions.length" class="text-sm text-slate-600">No hay acciones individuales vigentes en este módulo.</li>
        </ul>
        <p class="mt-4 rounded border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">
          La aplicación no expone registros de negocio para este módulo en esta vista. No se ejecutan operaciones de escritura ni se amplían permisos.
        </p>
      </section>
    </div>
  </main>
</template>
