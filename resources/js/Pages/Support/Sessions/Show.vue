<script setup>
import { computed } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';

const props = defineProps({ session: { type: Object, required: true } });
const page = usePage();
const flash = computed(() => page.props.flash ?? {});
const closeForm = useForm({ reason: '' });

function closeSession() {
  closeForm.patch(`/support/sessions/${props.session.id}/close`, { preserveScroll: true });
}
</script>

<template>
  <Head :title="`Sesión de soporte ${session.id} - DATAella`" />
  <main class="min-h-screen bg-[#f3f6f8] px-4 py-8 text-[#264762] sm:px-8">
    <div class="mx-auto flex max-w-4xl flex-col gap-5">
      <header class="border-b border-[#dbe4ea] pb-5">
        <Link href="/support/sessions" class="text-sm font-semibold text-[#790000] hover:underline">Volver a mis sesiones</Link>
        <h1 class="mt-3 text-2xl font-bold text-[#18364b]">{{ session.company?.name }} · {{ session.targetUser?.name }}</h1>
        <p class="mt-2 text-sm text-slate-600">Ticket {{ session.ticketReference }} · Autorizó {{ session.authorizedBy }}</p>
        <p class="mt-1 text-sm">{{ session.reason }}</p>
        <p class="mt-1 text-sm">Vence: {{ new Date(session.expiresAt).toLocaleString() }} · Estado: {{ session.status }}</p>
      </header>
      <p v-if="flash.success" role="status" class="rounded border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
        {{ flash.success }}
      </p>
      <section class="rounded-lg border border-[#dbe4ea] bg-white p-5 shadow-sm">
        <h2 class="text-lg font-bold text-[#18364b]">Módulos autorizados</h2>
        <ul class="mt-3 flex flex-col gap-3">
          <li v-for="module in session.modules" :key="module.id" class="rounded border border-slate-200 p-3">
            <Link
              :href="`/support/sessions/${session.id}/modules/${module.id}`"
              class="font-semibold text-[#790000] hover:underline"
            >{{ module.name }} · abrir en modo de solo lectura</Link>
            <p class="mt-1 text-sm text-slate-600">
              Acciones: {{ module.actions.map((action) => action.name).join(', ') || 'ninguna' }}
            </p>
          </li>
        </ul>
        <p v-if="!session.modules.length" class="mt-3 text-sm text-slate-600">No hay módulos autorizados.</p>
      </section>
      <section class="rounded-lg border border-[#dbe4ea] bg-white p-5 shadow-sm">
        <h2 class="text-lg font-bold text-[#18364b]">Historial de esta sesión</h2>
        <ol class="mt-3 flex flex-col gap-2">
          <li v-for="event in session.events" :key="event.id" class="border-b border-slate-100 pb-2 text-sm">
            {{ event.action }} · {{ event.actor }} · {{ new Date(event.occurredAt).toLocaleString() }}
            <p class="text-slate-600">{{ event.reason }}</p>
          </li>
        </ol>
      </section>
      <form v-if="session.status === 'active'" class="flex flex-col gap-2 rounded-lg border border-[#dbe4ea] bg-white p-5" @submit.prevent="closeSession">
        <label for="close-reason" class="text-sm font-semibold">Motivo para cerrar esta sesión</label>
        <input id="close-reason" v-model="closeForm.reason" required maxlength="1000" class="rounded border border-slate-300 px-3 py-2">
        <p v-if="closeForm.errors.reason" class="text-sm text-rose-700">{{ closeForm.errors.reason }}</p>
        <button type="submit" :disabled="closeForm.processing" class="w-fit rounded border border-rose-700 px-4 py-2 text-sm font-semibold text-rose-700">
          Cerrar sesión
        </button>
      </form>
    </div>
  </main>
</template>
