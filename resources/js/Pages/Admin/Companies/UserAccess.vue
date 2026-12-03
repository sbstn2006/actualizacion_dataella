<script setup>
import { computed, reactive } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';

const props = defineProps({
  company: {
    type: Object,
    required: true,
  },
  backUrl: {
    type: String,
    required: true,
  },
  users: {
    type: Object,
    required: true,
  },
  eligibleUsers: {
    type: Array,
    default: () => [],
  },
  coverage: {
    type: Array,
    default: () => [],
  },
  history: {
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
const associationForm = useForm({ user_id: '', reason: '' });
const userForms = reactive({});

function userForm(userId) {
  userForms[userId] ??= useForm({ reason: '' });

  return userForms[userId];
}

function associateUser() {
  associationForm.post(`/admin/companies/${props.company.id}/users/associate`, {
    preserveScroll: true,
    onSuccess: () => associationForm.reset(),
  });
}

function changeModule(user, module) {
  const form = userForm(user.id);
  const url = `/admin/companies/${props.company.id}/users/${user.id}/modules/${module.id}`;

  if (module.canRevoke) {
    form.patch(`${url}/revoke`, { preserveScroll: true });

    return;
  }

  form.post(url, { preserveScroll: true });
}

function changeAction(user, module, action) {
  const form = userForm(user.id);
  const url = `/admin/companies/${props.company.id}/users/${user.id}/modules/${module.id}/actions/${action.id}`;

  if (action.canRevoke) {
    form.patch(`${url}/revoke`, { preserveScroll: true });

    return;
  }

  form.post(url, { preserveScroll: true });
}

function moduleStateLabel(state) {
  return {
    active: 'Asignado y vigente',
    unassigned: 'Contratado, aún no asignado',
    requires_confirmation: 'Requiere confirmación',
    without_coverage: 'Sin cobertura vigente',
    revoked: 'Revocado',
  }[state] ?? state;
}

function actionStateLabel(state) {
  return {
    active: 'Permitida',
    unassigned: 'No asignada',
    requires_confirmation: 'Requiere confirmación',
    module_not_active: 'Módulo no vigente',
    revoked: 'Revocada',
  }[state] ?? state;
}

function eventLabel(action) {
  return {
    company_user_associated: 'Identidad asociada',
    module_assigned: 'Módulo asignado',
    module_confirmed: 'Asignación de módulo confirmada',
    module_revoked: 'Módulo revocado',
    action_assigned: 'Acción asignada',
    action_confirmed: 'Asignación de acción confirmada',
    action_revoked: 'Acción revocada',
  }[action] ?? action;
}

function dateLabel(value) {
  return new Date(value).toLocaleString();
}
</script>

<template>
  <Head :title="`Usuarios y accesos - ${company.name} - DATAella`" />

  <main class="min-h-screen bg-[#f3f6f8] px-4 py-8 text-[#264762] sm:px-8">
    <div class="mx-auto flex max-w-6xl flex-col gap-6">
      <header class="flex flex-col gap-3 border-b border-[#dbe4ea] pb-5">
        <Link :href="backUrl" class="w-fit text-sm font-semibold text-[#790000] hover:underline">
          Volver
        </Link>
        <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">Administración de accesos</p>
        <h1 class="text-2xl font-bold text-[#18364b]">Usuarios, módulos y acciones</h1>
        <p class="text-sm text-[#627d91]">
          La contratación no asigna permisos. Cada módulo y acción requiere una confirmación explícita.
        </p>
      </header>

      <p v-if="flash.success" role="status" class="rounded border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
        {{ flash.success }}
      </p>
      <p v-if="flash.error" role="alert" class="rounded border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-[#790000]">
        {{ flash.error }}
      </p>

      <section v-if="canManage" class="rounded-sm border border-[#dbe4ea] bg-white p-5 shadow-sm sm:p-7">
        <h2 class="text-lg font-bold text-[#18364b]">Asociar identidad existente</h2>
        <p class="mt-1 text-sm text-[#627d91]">
          No se importan identidades automáticamente. La asociación queda registrada con su motivo.
        </p>
        <form class="mt-4 grid gap-4 md:grid-cols-3" @submit.prevent="associateUser">
          <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
            Identidad de empresa sin asociar
            <select v-model="associationForm.user_id" required class="rounded border border-[#cbd8e0] px-3 py-2.5">
              <option value="" disabled>Selecciona una identidad</option>
              <option v-for="user in eligibleUsers" :key="user.id" :value="user.id">
                {{ user.name }} · {{ user.email }} · ID {{ user.id }}
              </option>
            </select>
            <span v-if="associationForm.errors.user_id" role="alert" class="font-normal text-[#790000]">{{ associationForm.errors.user_id }}</span>
          </label>
          <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73] md:col-span-2">
            Motivo de asociación
            <input v-model="associationForm.reason" required maxlength="5000" class="rounded border border-[#cbd8e0] px-3 py-2.5" />
            <span v-if="associationForm.errors.reason" role="alert" class="font-normal text-[#790000]">{{ associationForm.errors.reason }}</span>
          </label>
          <div class="md:col-span-3">
            <button type="submit" :disabled="associationForm.processing" class="rounded bg-[#790000] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#5f0000] disabled:opacity-60">
              Asociar identidad
            </button>
          </div>
        </form>
      </section>

      <p v-else class="rounded border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">
        Vista de consulta. No puedes modificar usuarios ni asignaciones.
      </p>

      <section class="rounded-sm border border-[#dbe4ea] bg-white p-5 shadow-sm sm:p-7">
        <h2 class="text-lg font-bold text-[#18364b]">Cobertura contratada</h2>
        <p class="mt-1 text-sm text-[#627d91]">
          Las fuentes independientes se muestran por separado; la cobertura se deduplica por módulo.
        </p>
        <ul v-if="coverage.length" class="mt-4 grid gap-3 md:grid-cols-2">
          <li v-for="module in coverage" :key="module.id" class="rounded border border-[#e6edf1] bg-[#f9fbfc] p-4">
            <p class="font-semibold text-[#18364b]">{{ module.name }}</p>
            <ul class="mt-2 flex flex-col gap-1 text-xs text-[#627d91]">
              <li v-for="(source, index) in module.sources" :key="`${module.id}-${source.type}-${source.sourceId}-${index}`">
                {{ source.label }} · {{ source.contract }}
              </li>
            </ul>
          </li>
        </ul>
        <p v-else class="mt-4 text-sm text-[#71899a]">La empresa no tiene módulos cubiertos actualmente.</p>
      </section>

      <section class="flex flex-col gap-4">
        <h2 class="text-lg font-bold text-[#18364b]">Usuarios de {{ company.name }}</h2>
        <article v-for="user in users.data" :key="user.id" class="rounded-sm border border-[#dbe4ea] bg-white p-5 shadow-sm sm:p-7">
          <header class="flex flex-wrap items-start justify-between gap-3 border-b border-[#edf1f3] pb-4">
            <div>
              <h3 class="font-bold text-[#18364b]">{{ user.name }}</h3>
              <p class="mt-1 text-sm text-[#627d91]">{{ user.email }} · {{ user.role?.name ?? 'Sin rol vigente' }}</p>
            </div>
            <span class="rounded-full px-3 py-1 text-xs font-semibold" :class="user.isActive ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-100 text-slate-600'">
              {{ user.isActive ? 'Activo' : 'Inactivo' }}
            </span>
          </header>

          <label v-if="canManage" class="mt-4 flex max-w-2xl flex-col gap-2 text-sm font-semibold text-[#455f73]">
            Motivo del cambio
            <input v-model="userForm(user.id).reason" required maxlength="5000" class="rounded border border-[#cbd8e0] px-3 py-2" />
            <span v-if="userForm(user.id).errors.reason" role="alert" class="font-normal text-[#790000]">{{ userForm(user.id).errors.reason }}</span>
          </label>

          <div class="mt-4 flex flex-col gap-3">
            <section v-for="module in user.modules" :key="module.id" class="rounded border border-[#e6edf1] p-4">
              <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                  <h4 class="font-semibold text-[#18364b]">{{ module.name }}</h4>
                  <p class="mt-1 text-xs text-[#627d91]">{{ moduleStateLabel(module.state) }}</p>
                  <p v-if="module.covered" class="mt-1 text-xs text-[#71899a]">
                    Cubierto por: {{ module.sources.map((source) => source.label).join(' · ') }}
                  </p>
                </div>
                <button
                  v-if="canManage && (module.canAssign || module.canRevoke)"
                  type="button"
                  :disabled="userForm(user.id).processing"
                  class="rounded border border-[#790000] px-3 py-2 text-xs font-semibold text-[#790000] hover:bg-[#790000]/5 disabled:opacity-60"
                  @click="changeModule(user, module)"
                >
                  {{ module.canRevoke ? 'Revocar módulo' : module.state === 'requires_confirmation' ? 'Confirmar asignación' : 'Asignar módulo' }}
                </button>
              </div>

              <ul v-if="module.actions.length" class="mt-4 flex flex-col gap-2 border-t border-[#edf1f3] pt-3">
                <li v-for="action in module.actions" :key="action.id" class="flex flex-wrap items-center justify-between gap-3 text-sm">
                  <span>{{ action.name }} <span class="text-xs text-[#71899a]">· {{ actionStateLabel(action.state) }}</span></span>
                  <button
                    v-if="canManage && (action.canAssign || action.canRevoke)"
                    type="button"
                    :disabled="userForm(user.id).processing"
                    class="rounded border border-[#8da2b1] px-3 py-1.5 text-xs font-semibold text-[#455f73] hover:bg-slate-50 disabled:opacity-60"
                    @click="changeAction(user, module, action)"
                  >
                    {{ action.canRevoke ? 'Revocar acción' : action.state === 'requires_confirmation' ? 'Confirmar acción' : 'Asignar acción' }}
                  </button>
                </li>
              </ul>
            </section>
          </div>
        </article>
        <p v-if="users.data.length === 0" class="rounded border border-[#dbe4ea] bg-white px-4 py-8 text-center text-sm text-[#71899a]">
          No hay identidades asociadas a esta empresa.
        </p>
        <nav v-if="users.links?.length > 3" class="flex flex-wrap gap-2" aria-label="Paginación de usuarios">
          <Link
            v-for="link in users.links"
            :key="link.label"
            :href="link.url || '#'"
            :preserve-scroll="true"
            class="rounded border px-3 py-2 text-sm"
            :class="link.active ? 'border-[#790000] bg-[#790000] text-white' : 'border-[#dbe4ea] text-[#455f73]'"
            v-html="link.label"
          />
        </nav>
      </section>

      <section class="rounded-sm border border-[#dbe4ea] bg-white p-5 shadow-sm sm:p-7">
        <h2 class="text-lg font-bold text-[#18364b]">Historial de cambios</h2>
        <ol v-if="history.length" class="mt-4 flex flex-col divide-y divide-[#edf1f3]">
          <li v-for="event in history" :key="event.id" class="flex flex-col gap-1 py-3 text-sm sm:flex-row sm:justify-between">
            <div>
              <p class="font-semibold">{{ eventLabel(event.action) }} · {{ event.target ?? 'identidad' }}</p>
              <p class="text-xs text-[#627d91]">
                {{ event.module ?? 'Empresa' }}<template v-if="event.moduleAction"> / {{ event.moduleAction }}</template>
                · {{ event.reason }}
              </p>
              <p class="text-xs text-[#71899a]">Por {{ event.actor ?? 'usuario' }} · {{ event.result }}</p>
            </div>
            <time class="text-xs text-[#71899a]">{{ dateLabel(event.occurredAt) }}</time>
          </li>
        </ol>
        <p v-else class="mt-4 text-sm text-[#71899a]">Aún no hay cambios registrados.</p>
      </section>
    </div>
  </main>
</template>
