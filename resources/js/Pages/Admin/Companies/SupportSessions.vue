<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';

const props = defineProps({
  company: { type: Object, required: true },
  targetUsers: { type: Array, default: () => [] },
  supportUsers: { type: Array, default: () => [] },
  sessions: { type: Array, default: () => [] },
  history: { type: Array, default: () => [] },
});

const page = usePage();
const flash = computed(() => page.props.flash ?? {});
const form = useForm({
  support_user_id: '',
  target_user_id: '',
  module_ids: [],
  action_ids: [],
  ticket_reference: '',
  reason: '',
});
const modules = ref([]);
const scopeLoading = ref(false);
const scopeError = ref('');
const revokeForms = reactive({});

for (const session of props.sessions) {
  revokeForms[session.id] = useForm({ reason: '' });
}

watch(() => form.target_user_id, async (targetUserId) => {
  form.module_ids = [];
  form.action_ids = [];
  modules.value = [];
  scopeError.value = '';

  if (!targetUserId) return;

  scopeLoading.value = true;
  try {
    const response = await fetch(
      `/admin/companies/${props.company.id}/support-sessions/targets/${targetUserId}/scope`,
      { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } },
    );
    if (!response.ok) throw new Error('No fue posible consultar las asignaciones vigentes del usuario.');
    modules.value = (await response.json()).modules;
  } catch (error) {
    scopeError.value = error instanceof Error ? error.message : 'Ocurrió un error al consultar las asignaciones.';
  } finally {
    scopeLoading.value = false;
  }
});

function createSession() {
  form.post(`/admin/companies/${props.company.id}/support-sessions`, {
    preserveScroll: true,
    onSuccess: () => {
      form.reset();
      modules.value = [];
    },
  });
}

function revokeSession(session) {
  revokeForms[session.id].patch(
    `/admin/companies/${props.company.id}/support-sessions/${session.id}/revoke`,
    { preserveScroll: true },
  );
}

function stateLabel(state) {
  return {
    active: 'Activa',
    expired: 'Vencida',
    revoked: 'Revocada',
    scheduled: 'Programada',
    invalid: 'No válida',
  }[state] ?? state;
}

function eventLabel(action) {
  return {
    created: 'Autorización creada',
    revoked: 'Acceso revocado',
    viewed: 'Detalle consultado',
    module_accessed: 'Módulo consultado',
    access_denied: 'Acceso denegado',
  }[action] ?? action;
}
</script>

<template>
  <Head :title="`Soporte temporal - ${company.name} - DATAella`" />
  <main class="min-h-screen bg-[#f3f6f8] px-4 py-8 text-[#264762] sm:px-8">
    <div class="mx-auto flex max-w-6xl flex-col gap-6">
      <header class="flex flex-col gap-2 border-b border-[#dbe4ea] pb-5">
        <Link :href="`/admin/companies/${company.id}`" class="text-sm font-semibold text-[#790000] hover:underline">
          Volver a {{ company.name }}
        </Link>
        <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">Autorización temporal</p>
        <h1 class="text-2xl font-bold text-[#18364b]">Acceso de soporte - {{ company.name }}</h1>
        <p class="text-sm text-[#627d91]">
          Solo lectura, máximo una hora, sujeto a las asignaciones individuales y cobertura vigentes del usuario objetivo.
        </p>
      </header>

      <p v-if="flash.success" role="status" class="rounded border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
        {{ flash.success }}
      </p>

      <section class="rounded-lg border border-[#dbe4ea] bg-white p-5 shadow-sm">
        <h2 class="text-lg font-bold text-[#18364b]">Autorizar una sesión</h2>
        <form class="mt-4 grid gap-4 md:grid-cols-2" @submit.prevent="createSession">
          <label class="flex flex-col gap-1 text-sm font-semibold">
            Usuario de Soporte DATAella
            <select v-model="form.support_user_id" required class="rounded border border-slate-300 px-3 py-2">
              <option value="" disabled>Selecciona soporte</option>
              <option v-for="user in supportUsers" :key="user.id" :value="user.id">{{ user.name }} - {{ user.email }}</option>
            </select>
            <span v-if="form.errors.support_user_id" class="text-rose-700">{{ form.errors.support_user_id }}</span>
          </label>
          <label class="flex flex-col gap-1 text-sm font-semibold">
            Usuario objetivo
            <select v-model="form.target_user_id" required class="rounded border border-slate-300 px-3 py-2">
              <option value="" disabled>Selecciona un usuario activo</option>
              <option v-for="user in targetUsers" :key="user.id" :value="user.id">{{ user.name }} - {{ user.email }}</option>
            </select>
            <span v-if="form.errors.target_user_id" class="text-rose-700">{{ form.errors.target_user_id }}</span>
          </label>

          <div class="md:col-span-2">
            <p class="text-sm font-semibold">Módulos asignados actualmente al usuario</p>
            <p v-if="scopeLoading" class="mt-2 text-sm text-slate-600">Consultando cobertura y asignaciones…</p>
            <p v-else-if="scopeError" role="alert" class="mt-2 text-sm text-rose-700">{{ scopeError }}</p>
            <p v-else-if="form.target_user_id && modules.length === 0" class="mt-2 text-sm text-slate-600">
              No hay módulos con cobertura y asignación individual vigentes.
            </p>
            <div v-else class="mt-2 grid gap-3 md:grid-cols-2">
              <fieldset v-for="module in modules" :key="module.id" class="rounded border border-slate-200 p-3">
                <label class="flex items-center gap-2 text-sm font-semibold">
                  <input v-model="form.module_ids" type="checkbox" :value="module.id" class="accent-[#790000]">
                  {{ module.name }}
                </label>
                <label v-for="action in module.actions" :key="action.id" class="ml-6 mt-2 flex items-center gap-2 text-sm text-slate-700">
                  <input v-model="form.action_ids" type="checkbox" :value="action.id" class="accent-[#790000]">
                  Acción: {{ action.name }}
                </label>
              </fieldset>
            </div>
            <p v-if="form.errors.module_ids" class="mt-1 text-sm text-rose-700">{{ form.errors.module_ids }}</p>
            <p v-if="form.errors.action_ids" class="mt-1 text-sm text-rose-700">{{ form.errors.action_ids }}</p>
          </div>

          <label class="flex flex-col gap-1 text-sm font-semibold">
            Referencia del ticket
            <input v-model="form.ticket_reference" required maxlength="100" class="rounded border border-slate-300 px-3 py-2">
            <span v-if="form.errors.ticket_reference" class="text-rose-700">{{ form.errors.ticket_reference }}</span>
          </label>
          <label class="flex flex-col gap-1 text-sm font-semibold md:row-span-2">
            Motivo obligatorio
            <textarea v-model="form.reason" required maxlength="5000" rows="4" class="rounded border border-slate-300 px-3 py-2" />
            <span v-if="form.errors.reason" class="text-rose-700">{{ form.errors.reason }}</span>
          </label>
          <div>
            <button
              type="submit"
              :disabled="form.processing || scopeLoading || !modules.length"
              class="rounded bg-[#790000] px-4 py-2 text-sm font-semibold text-white disabled:opacity-50"
            >
              {{ form.processing ? 'Autorizando…' : 'Autorizar por una hora' }}
            </button>
          </div>
        </form>
      </section>

      <section class="rounded-lg border border-[#dbe4ea] bg-white p-5 shadow-sm">
        <h2 class="text-lg font-bold text-[#18364b]">Sesiones e historial vigente</h2>
        <div class="mt-4 flex flex-col gap-4">
          <article v-for="session in sessions" :key="session.id" class="rounded border border-slate-200 p-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
              <div>
                <p class="font-semibold">{{ session.supportUser?.name }} → {{ session.targetUser?.name }}</p>
                <p class="mt-1 text-sm text-slate-600">
                  Ticket {{ session.ticketReference }} · vence {{ new Date(session.expiresAt).toLocaleString() }}
                </p>
                <p class="mt-1 text-sm text-slate-600">{{ session.reason }}</p>
                <p class="mt-2 text-xs font-semibold uppercase">{{ stateLabel(session.status) }}</p>
                <ul class="mt-2 flex flex-wrap gap-2 text-xs text-slate-700">
                  <li v-for="module in session.modules" :key="module.id" class="rounded bg-slate-100 px-2 py-1">
                    {{ module.name }}<span v-if="module.actions.length"> · {{ module.actions.map((action) => action.name).join(', ') }}</span>
                  </li>
                </ul>
              </div>
              <form v-if="session.canRevoke" class="flex flex-col gap-2" @submit.prevent="revokeSession(session)">
                <input
                  v-model="revokeForms[session.id].reason"
                  required
                  maxlength="1000"
                  aria-label="Motivo de revocación"
                  placeholder="Motivo para revocar"
                  class="rounded border border-slate-300 px-3 py-2 text-sm"
                >
                <button type="submit" class="rounded border border-rose-700 px-3 py-2 text-sm font-semibold text-rose-700">
                  Revocar acceso
                </button>
                <span v-if="revokeForms[session.id]?.errors.reason" class="text-sm text-rose-700">
                  {{ revokeForms[session.id].errors.reason }}
                </span>
              </form>
            </div>
          </article>
          <p v-if="!sessions.length" class="text-sm text-slate-600">Aún no hay sesiones de soporte para esta empresa.</p>
        </div>
      </section>

      <section class="rounded-lg border border-[#dbe4ea] bg-white p-5 shadow-sm">
        <h2 class="text-lg font-bold text-[#18364b]">Auditoría</h2>
        <ol class="mt-3 flex flex-col gap-2">
          <li v-for="event in history" :key="event.id" class="border-b border-slate-100 pb-2 text-sm">
            <span class="font-semibold">{{ eventLabel(event.action) }}</span>
            · {{ event.actor }} · {{ event.targetUser }} · {{ new Date(event.occurredAt).toLocaleString() }}
            <p class="text-slate-600">{{ event.reason }}</p>
          </li>
          <li v-if="!history.length" class="text-sm text-slate-600">No hay eventos registrados.</li>
        </ol>
      </section>
    </div>
  </main>
</template>
