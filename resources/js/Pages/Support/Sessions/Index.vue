<script setup>
import { computed } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';

const props = defineProps({
  sessions: { type: Array, default: () => [] },
  history: { type: Array, default: () => [] },
});
const page = usePage();
const flash = computed(() => page.props.flash ?? {});
const closeForms = {};

function closeSession(session) {
  closeForms[session.id]?.patch(`/support/sessions/${session.id}/close`, { preserveScroll: true });
}

for (const session of props.sessions) {
  closeForms[session.id] = useForm({ reason: '' });
}

function stateLabel(state) {
  return { active: 'Activa', expired: 'Vencida', revoked: 'Revocada', invalid: 'No válida', scheduled: 'Programada' }[state] ?? state;
}
</script>

<template>
  <Head title="Accesos temporales de soporte - DATAella" />
  <main class="min-h-screen bg-[#f3f6f8] px-4 py-8 text-[#264762] sm:px-8">
    <div class="mx-auto flex max-w-5xl flex-col gap-6">
      <header class="border-b border-[#dbe4ea] pb-5">
        <Link href="/" class="text-sm font-semibold text-[#790000] hover:underline">Volver al portal</Link>
        <p class="mt-3 text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">Soporte DATAella</p>
        <h1 class="mt-1 text-2xl font-bold text-[#18364b]">Mis accesos temporales</h1>
        <p class="mt-2 text-sm text-[#627d91]">La sesión conserva tu identidad y solo permite consultar el alcance aprobado.</p>
      </header>
      <p v-if="flash.success" role="status" class="rounded border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
        {{ flash.success }}
      </p>
      <section class="rounded-lg border border-[#dbe4ea] bg-white p-5 shadow-sm">
        <h2 class="text-lg font-bold text-[#18364b]">Sesiones</h2>
        <div class="mt-4 flex flex-col gap-3">
          <article v-for="session in sessions" :key="session.id" class="rounded border border-slate-200 p-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
              <div>
                <Link :href="`/support/sessions/${session.id}`" class="font-semibold text-[#790000] hover:underline">
                  {{ session.company?.name }} · {{ session.targetUser?.name }}
                </Link>
                <p class="mt-1 text-sm text-slate-600">Ticket {{ session.ticketReference }} · vence {{ new Date(session.expiresAt).toLocaleString() }}</p>
                <p class="mt-1 text-sm text-slate-700">{{ session.reason }}</p>
                <p class="mt-2 text-xs font-semibold uppercase">{{ stateLabel(session.status) }}</p>
                <ul class="mt-2 flex flex-wrap gap-2 text-xs">
                  <li v-for="module in session.modules" :key="module.id">
                    <Link
                      :href="`/support/sessions/${session.id}/modules/${module.id}`"
                      class="rounded bg-slate-100 px-2 py-1 text-[#264762] hover:bg-slate-200"
                    >{{ module.name }}</Link>
                  </li>
                </ul>
              </div>
              <form
                v-if="session.status === 'active'"
                class="flex flex-col gap-2"
                @submit.prevent="closeSession(session)"
              >
                <input
                  v-model="closeForms[session.id].reason"
                  required
                  maxlength="1000"
                  aria-label="Motivo de cierre"
                  placeholder="Motivo para cerrar"
                  class="rounded border border-slate-300 px-3 py-2 text-sm"
                >
                <button
                  type="submit"
                  :disabled="closeForms[session.id].processing"
                  class="rounded border border-rose-700 px-3 py-2 text-sm font-semibold text-rose-700 disabled:opacity-50"
                >
                  Cerrar sesión
                </button>
                <span v-if="closeForms[session.id].errors.reason" class="text-sm text-rose-700">
                  {{ closeForms[session.id].errors.reason }}
                </span>
              </form>
            </div>
          </article>
          <p v-if="!sessions.length" class="text-sm text-slate-600">No tienes sesiones de soporte autorizadas.</p>
        </div>
      </section>
      <section class="rounded-lg border border-[#dbe4ea] bg-white p-5 shadow-sm">
        <h2 class="text-lg font-bold text-[#18364b]">Historial</h2>
        <ol class="mt-3 flex flex-col gap-2">
          <li v-for="event in history" :key="event.id" class="border-b border-slate-100 pb-2 text-sm">
            {{ event.action }} · {{ event.module ?? 'Sesión' }} · {{ new Date(event.occurredAt).toLocaleString() }}
            <p class="text-slate-600">{{ event.reason }}</p>
          </li>
          <li v-if="!history.length" class="text-sm text-slate-600">No hay eventos registrados.</li>
        </ol>
      </section>
    </div>
  </main>
</template>
