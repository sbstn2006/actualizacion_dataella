<script setup>
import { computed, ref } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';

const props = defineProps({
  company: {
    type: Object,
    required: true,
  },
  grants: {
    type: Array,
    default: () => [],
  },
  canManageCompany: {
    type: Boolean,
    default: false,
  },
  canAssignCommercial: {
    type: Boolean,
    default: false,
  },
  canAssignClientAdministration: {
    type: Boolean,
    default: false,
  },
  canViewUserAccess: {
    type: Boolean,
    default: false,
  },
  canViewContracts: {
    type: Boolean,
    default: false,
  },
  canViewUserAssignments: {
    type: Boolean,
    default: false,
  },
  canManageUserAssignments: {
    type: Boolean,
    default: false,
  },
  eligibleEmployees: {
    type: Object,
    default: () => ({}),
  },
});

const page = usePage();
const flash = computed(() => page.props.flash ?? {});
const companyForm = useForm({ name: props.company.name, reason: '' });
const statusForm = useForm({ status: '', reason: '' });
const commercialForm = useForm({
  user_id: '',
  scope_type: 'commercial',
  starts_at: localDateTime(),
  expires_at: '',
  reason: '',
});
const administrationForm = useForm({
  user_id: '',
  scope_type: 'client_administration',
  starts_at: localDateTime(),
  expires_at: '',
  reason: '',
});
const revokeForm = useForm({ reason: '' });
const revokingGrantId = ref(null);

function localDateTime() {
  const date = new Date();
  date.setMinutes(date.getMinutes() - date.getTimezoneOffset());

  return date.toISOString().slice(0, 16);
}

function updateCompany() {
  companyForm.put(`/admin/companies/${props.company.id}`, { preserveScroll: true });
}

function changeStatus() {
  statusForm.status = props.company.status === 'active' ? 'inactive' : 'active';
  statusForm.patch(`/admin/companies/${props.company.id}/status`, {
    preserveScroll: true,
    onSuccess: () => statusForm.reset('reason'),
  });
}

function assignScope(form) {
  form.post(`/admin/companies/${props.company.id}/access-grants`, {
    preserveScroll: true,
    onSuccess: () => form.reset('user_id', 'expires_at', 'reason'),
  });
}

function revokeScope(grantId) {
  revokeForm.patch(`/admin/companies/${props.company.id}/access-grants/${grantId}/revoke`, {
    preserveScroll: true,
    onSuccess: () => {
      revokingGrantId.value = null;
      revokeForm.reset();
    },
  });
}

function stateLabel(state) {
  return {
    active: 'Vigente',
    inactive: 'No efectivo',
    scheduled: 'Programado',
    expired: 'Vencido',
    revoked: 'Revocado',
  }[state] ?? 'No efectivo';
}

function formatDate(value) {
  return value ? new Date(value).toLocaleString() : 'Sin vencimiento';
}
</script>

<template>
  <Head :title="`${company.name} - Empresas - DATAella`" />

  <main class="min-h-screen bg-[#f3f6f8] px-4 py-8 text-[#264762] sm:px-8">
    <div class="mx-auto flex max-w-6xl flex-col gap-6">
      <header class="flex flex-col gap-3 border-b border-[#dbe4ea] pb-5 sm:flex-row sm:items-end sm:justify-between">
        <div class="flex flex-col gap-2">
          <Link href="/admin/companies" class="text-sm font-semibold text-[#790000] hover:underline">
            Volver a empresas
          </Link>
          <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">Administración DATAella</p>
          <h1 class="text-2xl font-bold text-[#18364b]">{{ company.name }}</h1>
          <p class="text-sm text-[#627d91]">
            Los grupos son informativos y no otorgan acceso a sus empresas integrantes.
          </p>
          <Link
            v-if="canViewContracts"
            :href="`/admin/companies/${company.id}/contracts`"
            class="mt-2 w-fit rounded border border-[#790000] px-4 py-2 text-sm font-semibold text-[#790000] hover:bg-[#790000]/5"
          >
            Ver contratos y cobertura
          </Link>
          <Link
            v-if="canViewUserAssignments"
            :href="`/admin/companies/${company.id}/user-access`"
            class="mt-2 w-fit rounded border border-[#790000] px-4 py-2 text-sm font-semibold text-[#790000] hover:bg-[#790000]/5"
          >
            {{ canManageUserAssignments ? 'Administrar usuarios y asignaciones' : 'Consultar usuarios y asignaciones' }}
          </Link>
          <Link
            v-if="canManageCompany"
            :href="`/admin/companies/${company.id}/support-sessions`"
            class="mt-2 w-fit rounded border border-[#790000] px-4 py-2 text-sm font-semibold text-[#790000] hover:bg-[#790000]/5"
          >
            Accesos temporales de soporte
          </Link>
        </div>
        <span
          :class="company.status === 'active'
            ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
            : 'border-slate-200 bg-slate-100 text-slate-600'"
          class="inline-flex w-fit rounded-full border px-2.5 py-1 text-xs font-semibold"
        >
          {{ company.status === 'active' ? 'Activa' : 'Inactiva' }}
        </span>
      </header>

      <p v-if="flash.success" role="status" class="rounded border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
        {{ flash.success }}
      </p>

      <section class="rounded-sm border border-[#dbe4ea] bg-white p-5 shadow-sm sm:p-7">
        <h2 class="text-lg font-bold text-[#18364b]">Datos de empresa</h2>
        <p class="mt-1 text-sm text-[#627d91]">
          Grupos asociados: {{ company.groups.length ? company.groups.join(', ') : 'Ninguno' }}
        </p>

        <form v-if="canManageCompany" class="mt-5 flex flex-col gap-4" @submit.prevent="updateCompany">
          <label for="company-name" class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
            Nombre
            <input
              id="company-name"
              v-model="companyForm.name"
              required
              maxlength="255"
              class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm outline-none focus:border-[#790000] focus:ring-2 focus:ring-[#790000]/15"
            />
            <span v-if="companyForm.errors.name" role="alert" class="font-normal text-[#790000]">
              {{ companyForm.errors.name }}
            </span>
          </label>
          <label for="company-reason" class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
            Motivo (opcional)
            <input
              id="company-reason"
              v-model="companyForm.reason"
              maxlength="5000"
              class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm outline-none focus:border-[#790000] focus:ring-2 focus:ring-[#790000]/15"
            />
            <span v-if="companyForm.errors.reason" role="alert" class="font-normal text-[#790000]">
              {{ companyForm.errors.reason }}
            </span>
          </label>
          <div>
            <button
              type="submit"
              :disabled="companyForm.processing"
              class="rounded bg-[#790000] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#5f0000] disabled:opacity-60"
            >
              Guardar cambios
            </button>
          </div>
        </form>

        <form v-if="canManageCompany" class="mt-5 flex flex-col gap-3 border-t border-[#e6edf1] pt-5 sm:flex-row sm:items-end" @submit.prevent="changeStatus">
          <label class="flex flex-1 flex-col gap-2 text-sm font-semibold text-[#455f73]">
            Motivo del cambio de estado
            <input
              v-model="statusForm.reason"
              required
              maxlength="5000"
              class="rounded border border-[#cbd8e0] px-3 py-2.5 text-sm outline-none focus:border-[#790000] focus:ring-2 focus:ring-[#790000]/15"
            />
            <span v-if="statusForm.errors.reason" role="alert" class="font-normal text-[#790000]">
              {{ statusForm.errors.reason }}
            </span>
            <span v-if="statusForm.errors.status" role="alert" class="font-normal text-[#790000]">
              {{ statusForm.errors.status }}
            </span>
          </label>
          <div>
            <button
              type="submit"
              :disabled="statusForm.processing || !statusForm.reason.trim()"
              class="rounded border border-[#790000] px-4 py-2.5 text-sm font-semibold text-[#790000] hover:bg-[#790000]/5 disabled:opacity-60"
            >
              {{ company.status === 'active' ? 'Desactivar empresa' : 'Activar empresa' }}
            </button>
          </div>
        </form>

        <p v-else class="mt-4 rounded border border-slate-200 bg-slate-50 p-4 text-sm text-[#627d91]">
          Vista de cartera comercial. Los cambios administrativos y de alcances no están disponibles para este actor.
        </p>
      </section>

      <section v-if="canManageCompany" class="rounded-sm border border-[#dbe4ea] bg-white p-5 shadow-sm sm:p-7">
        <div class="flex flex-col gap-2">
          <h2 class="text-lg font-bold text-[#18364b]">Alcances explícitos</h2>
          <p class="text-sm text-[#627d91]">
            Cartera comercial y administración de clientes se asignan por separado. Revocar conserva el registro y deja una auditoría.
          </p>
        </div>

        <div class="mt-5 grid gap-5 xl:grid-cols-2">
          <form
            v-if="canAssignCommercial"
            class="flex flex-col gap-3 rounded border border-[#dbe4ea] p-4"
            @submit.prevent="assignScope(commercialForm)"
          >
            <h3 class="font-bold text-[#18364b]">Asignar cartera comercial</h3>
            <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
              Empleado comercial
              <select
                v-model.number="commercialForm.user_id"
                required
                class="rounded border border-[#cbd8e0] bg-white px-3 py-2.5 outline-none focus:border-[#790000]"
              >
                <option disabled value="">Selecciona un empleado</option>
                <option v-for="employee in eligibleEmployees.commercial ?? []" :key="employee.id" :value="employee.id">
                  {{ employee.name }} — {{ employee.roleName }}
                </option>
              </select>
              <span v-if="commercialForm.errors.user_id" role="alert" class="font-normal text-[#790000]">
                {{ commercialForm.errors.user_id }}
              </span>
            </label>
            <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
              Inicio
              <input v-model="commercialForm.starts_at" type="datetime-local" required class="rounded border border-[#cbd8e0] px-3 py-2" />
              <span v-if="commercialForm.errors.starts_at" role="alert" class="font-normal text-[#790000]">
                {{ commercialForm.errors.starts_at }}
              </span>
            </label>
            <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
              Expiración (opcional)
              <input v-model="commercialForm.expires_at" type="datetime-local" class="rounded border border-[#cbd8e0] px-3 py-2" />
              <span v-if="commercialForm.errors.expires_at" role="alert" class="font-normal text-[#790000]">
                {{ commercialForm.errors.expires_at }}
              </span>
            </label>
            <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
              Motivo
              <textarea v-model="commercialForm.reason" required rows="2" maxlength="5000" class="rounded border border-[#cbd8e0] px-3 py-2" />
              <span v-if="commercialForm.errors.reason" role="alert" class="font-normal text-[#790000]">
                {{ commercialForm.errors.reason }}
              </span>
            </label>
            <button
              type="submit"
              :disabled="commercialForm.processing || !(eligibleEmployees.commercial?.length)"
              class="w-fit rounded bg-[#790000] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#5f0000] disabled:opacity-60"
            >
              Asignar cartera
            </button>
          </form>

          <form
            v-if="canAssignClientAdministration"
            class="flex flex-col gap-3 rounded border border-[#dbe4ea] p-4"
            @submit.prevent="assignScope(administrationForm)"
          >
            <h3 class="font-bold text-[#18364b]">Asignar administración de cliente</h3>
            <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
              Empleado administrador
              <select
                v-model.number="administrationForm.user_id"
                required
                class="rounded border border-[#cbd8e0] bg-white px-3 py-2.5 outline-none focus:border-[#790000]"
              >
                <option disabled value="">Selecciona un empleado</option>
                <option v-for="employee in eligibleEmployees.client_administration ?? []" :key="employee.id" :value="employee.id">
                  {{ employee.name }} — {{ employee.roleName }}
                </option>
              </select>
              <span v-if="administrationForm.errors.user_id" role="alert" class="font-normal text-[#790000]">
                {{ administrationForm.errors.user_id }}
              </span>
            </label>
            <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
              Inicio
              <input v-model="administrationForm.starts_at" type="datetime-local" required class="rounded border border-[#cbd8e0] px-3 py-2" />
              <span v-if="administrationForm.errors.starts_at" role="alert" class="font-normal text-[#790000]">
                {{ administrationForm.errors.starts_at }}
              </span>
            </label>
            <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
              Expiración (opcional)
              <input v-model="administrationForm.expires_at" type="datetime-local" class="rounded border border-[#cbd8e0] px-3 py-2" />
              <span v-if="administrationForm.errors.expires_at" role="alert" class="font-normal text-[#790000]">
                {{ administrationForm.errors.expires_at }}
              </span>
            </label>
            <label class="flex flex-col gap-2 text-sm font-semibold text-[#455f73]">
              Motivo
              <textarea v-model="administrationForm.reason" required rows="2" maxlength="5000" class="rounded border border-[#cbd8e0] px-3 py-2" />
              <span v-if="administrationForm.errors.reason" role="alert" class="font-normal text-[#790000]">
                {{ administrationForm.errors.reason }}
              </span>
            </label>
            <button
              type="submit"
              :disabled="administrationForm.processing || !(eligibleEmployees.client_administration?.length)"
              class="w-fit rounded bg-[#790000] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#5f0000] disabled:opacity-60"
            >
              Asignar administración
            </button>
          </form>
        </div>

        <p v-if="canViewUserAccess && grants.length === 0" class="mt-6 text-sm text-[#71899a]">
          No hay alcances registrados para esta empresa.
        </p>
        <div v-if="grants.length" class="mt-6 overflow-x-auto">
          <table class="w-full min-w-[760px] border-collapse text-left text-sm">
            <thead class="bg-[#f7fafb] text-xs uppercase tracking-wide text-[#71899a]">
              <tr>
                <th scope="col" class="px-4 py-3">Empleado</th>
                <th scope="col" class="px-4 py-3">Alcance</th>
                <th scope="col" class="px-4 py-3">Vigencia</th>
                <th scope="col" class="px-4 py-3">Estado</th>
                <th scope="col" class="px-4 py-3 text-right">Acción</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[#edf1f3]">
              <tr v-for="grant in grants" :key="grant.id">
                <td class="px-4 py-4">
                  <Link
                    v-if="canViewUserAccess"
                    :href="`/admin/users/${grant.userId}/access`"
                    class="font-semibold text-[#790000] hover:underline"
                  >
                    {{ grant.userName }}
                  </Link>
                  <span v-else class="font-semibold">{{ grant.userName }}</span>
                  <p class="text-xs text-[#7b91a1]">{{ grant.roleName }} · {{ grant.userEmail }}</p>
                </td>
                <td class="px-4 py-4">{{ grant.scope === 'commercial' ? 'Cartera comercial' : 'Administración de clientes' }}</td>
                <td class="px-4 py-4 text-xs text-[#627d91]">
                  {{ formatDate(grant.startsAt) }}<br />
                  Hasta: {{ grant.expiresAt ? formatDate(grant.expiresAt) : 'Sin vencimiento' }}
                </td>
                <td class="px-4 py-4">{{ stateLabel(grant.state) }}</td>
                <td class="px-4 py-4 text-right">
                  <button
                    v-if="grant.state !== 'revoked' && grant.canRevoke"
                    type="button"
                    class="font-semibold text-[#790000] hover:underline"
                    @click="revokingGrantId = revokingGrantId === grant.id ? null : grant.id"
                  >
                    Revocar
                  </button>
                  <form
                    v-if="revokingGrantId === grant.id"
                    class="mt-2 flex min-w-56 flex-col gap-2 text-left"
                    @submit.prevent="revokeScope(grant.id)"
                  >
                    <label class="text-xs font-semibold text-[#455f73]">
                      Motivo de revocación
                      <textarea v-model="revokeForm.reason" required rows="2" maxlength="5000" class="mt-1 w-full rounded border border-[#cbd8e0] px-2 py-1.5" />
                    </label>
                    <span v-if="revokeForm.errors.reason" role="alert" class="text-xs text-[#790000]">{{ revokeForm.errors.reason }}</span>
                    <button
                      type="submit"
                      :disabled="revokeForm.processing"
                      class="rounded bg-[#790000] px-3 py-2 text-xs font-semibold text-white disabled:opacity-60"
                    >
                      Confirmar revocación
                    </button>
                  </form>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </div>
  </main>
</template>
