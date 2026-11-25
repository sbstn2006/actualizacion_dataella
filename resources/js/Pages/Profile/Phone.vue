<script setup>
import { computed } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';

const props = defineProps({
  activePhone: {
    type: Object,
    default: null,
  },
  pendingPhones: {
    type: Array,
    default: () => [],
  },
  historicalPhones: {
    type: Array,
    default: () => [],
  },
  simulatedCode: {
    type: String,
    default: null,
  },
});

const page = usePage();
const flash = computed(() => page.props.flash ?? {});

const phoneForm = useForm({
  phone: '',
  sms_auth_consent: false,
  replace_contact_id: '',
});
const codeForm = useForm({
  contact_id: null,
  code: '',
});
const resendForm = useForm({
  contact_id: null,
});
const consentForm = useForm({
  contact_id: null,
  sms_auth_consent: false,
});
const deactivateForm = useForm({
  contact_id: null,
});

function registerPhone() {
  phoneForm.post('/perfil/telefono', {
    preserveScroll: true,
    onSuccess: () => phoneForm.reset(),
  });
}

function verifyPhone(contact) {
  codeForm.contact_id = contact.id;
  codeForm.post('/perfil/telefono/verificar', {
    preserveScroll: true,
    onSuccess: () => codeForm.reset(),
    onError: () => codeForm.reset('code'),
  });
}

function resendCode(contact) {
  resendForm.contact_id = contact.id;
  resendForm.post('/perfil/telefono/reenviar', {
    preserveScroll: true,
  });
}

function updateConsent(contact, consent) {
  consentForm.contact_id = contact.id;
  consentForm.sms_auth_consent = consent;
  consentForm.patch('/perfil/telefono/consentimiento', {
    preserveScroll: true,
  });
}

function deactivatePhone(contact) {
  deactivateForm.contact_id = contact.id;
  deactivateForm.post('/perfil/telefono/desactivar', {
    preserveScroll: true,
  });
}
</script>

<template>
  <Head title="Teléfono y autorización SMS - DATAella" />

  <main class="min-h-screen bg-[#f3f6f8] px-4 py-8 text-[#264762] sm:px-8">
    <div class="mx-auto flex max-w-4xl flex-col gap-6">
      <header class="flex flex-col gap-3 border-b border-[#dbe4ea] pb-5 sm:flex-row sm:items-end sm:justify-between">
        <div class="flex flex-col gap-1">
          <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">Perfil de usuario</p>
          <h1 class="text-2xl font-bold text-[#18364b]">Teléfono y autorización SMS</h1>
          <p class="max-w-2xl text-sm text-[#627d91]">
            Registra y verifica tu celular para autorizar su uso futuro en códigos de autenticación.
            Si verificas este número y autorizas su uso, podrá utilizarse para el segundo factor de autenticación al iniciar sesión.
          </p>
        </div>
        <Link href="/" class="text-sm font-semibold text-[#790000] hover:underline">
          Volver al portal
        </Link>
      </header>

      <p
        v-if="flash.success"
        role="status"
        class="rounded border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800"
      >
        {{ flash.success }}
      </p>
      <p
        v-if="flash.error"
        role="alert"
        class="rounded border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-[#790000]"
      >
        {{ flash.error }}
      </p>

      <section class="rounded-sm border border-[#dbe4ea] bg-white p-5 shadow-sm sm:p-7">
        <div class="flex flex-col gap-2">
          <h2 class="text-lg font-bold text-[#18364b]">Estado actual</h2>
          <div v-if="activePhone" class="rounded border border-emerald-200 bg-emerald-50 p-4">
            <p class="text-xs font-bold uppercase tracking-wide text-emerald-800">Activo y verificado</p>
            <p class="mt-1 text-base font-semibold text-[#18364b]">{{ activePhone.maskedNumber }}</p>
            <p class="mt-1 text-sm text-emerald-800">
              Autorizado para códigos de autenticación SMS.
            </p>
          </div>
          <p v-else class="rounded border border-slate-200 bg-slate-50 p-4 text-sm text-[#627d91]">
            No tienes un teléfono activo y autorizado para autenticación SMS.
          </p>
        </div>

        <div v-if="activePhone" class="mt-5 border-t border-[#e6edf1] pt-5">
          <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
            <button
              type="button"
              class="rounded bg-[#790000] px-4 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-[#5f0000] disabled:cursor-not-allowed disabled:opacity-60"
              :disabled="consentForm.processing"
              @click="updateConsent(activePhone, false)"
            >
              {{ consentForm.processing ? 'Guardando...' : 'Revocar autorización SMS' }}
            </button>
            <button
              type="button"
              class="rounded border border-[#790000] px-4 py-2.5 text-sm font-semibold text-[#790000] transition-colors hover:bg-[#790000]/10 disabled:cursor-not-allowed disabled:opacity-60"
              :disabled="deactivateForm.processing"
              @click="deactivatePhone(activePhone)"
            >
              {{ deactivateForm.processing ? 'Desactivando...' : 'Desactivar teléfono' }}
            </button>
          </div>
          <p v-if="consentForm.errors.sms_auth_consent" role="alert" class="mt-2 text-sm text-[#790000]">
            {{ consentForm.errors.sms_auth_consent }}
          </p>
          <p class="mt-2 text-xs text-[#71899a]">
            Ambas acciones afectan únicamente al teléfono activo mostrado.
          </p>
        </div>

        <div v-if="historicalPhones.length" class="mt-5 border-t border-[#e6edf1] pt-5">
          <h3 class="text-sm font-bold text-[#18364b]">Historial de teléfonos</h3>
          <ul class="mt-3 flex flex-col gap-2">
            <li
              v-for="contact in historicalPhones"
              :key="contact.id"
              class="flex flex-col gap-1 rounded border border-slate-200 bg-slate-50 p-3 sm:flex-row sm:items-center sm:justify-between"
            >
              <span class="font-semibold">{{ contact.maskedNumber }}</span>
              <span class="text-xs text-[#627d91]">
                {{ contact.revoked ? 'Revocado' : 'Histórico; no se usa actualmente' }}
                <span v-if="contact.verified"> · Verificado</span>
                <span v-else> · No verificado</span>
              </span>
            </li>
          </ul>
          <p class="mt-2 text-xs text-[#71899a]">
            Los teléfonos del historial no se seleccionan ni reactivan automáticamente.
          </p>
        </div>
      </section>

      <section class="rounded-sm border border-[#dbe4ea] bg-white p-5 shadow-sm sm:p-7">
        <div class="flex flex-col gap-1">
          <h2 class="text-lg font-bold text-[#18364b]">
            {{ pendingPhones.length ? 'Registrar o reemplazar un número pendiente' : 'Registrar o cambiar número' }}
          </h2>
          <p class="text-sm text-[#627d91]">
            Solo se admiten celulares colombianos. El teléfono actual permanece activo hasta verificar el nuevo.
            Cada acción sobre un pendiente afecta únicamente al contacto seleccionado.
          </p>
        </div>

        <form class="mt-5 flex flex-col gap-4" @submit.prevent="registerPhone">
          <label v-if="pendingPhones.length" class="flex flex-col gap-1.5 text-sm font-semibold text-[#264762]">
            Pendiente que se reemplazará
            <select
              v-model.number="phoneForm.replace_contact_id"
              class="rounded border border-[#cbd7df] px-3 py-2.5 font-normal outline-none transition focus:border-[#790000] focus:ring-2 focus:ring-[#790000]/15"
              :aria-invalid="Boolean(phoneForm.errors.replace_contact_id)"
            >
              <option value="">Selecciona un número pendiente</option>
              <option v-for="contact in pendingPhones" :key="contact.id" :value="contact.id">
                {{ contact.maskedNumber }}
              </option>
            </select>
            <span v-if="phoneForm.errors.replace_contact_id" role="alert" class="font-normal text-[#790000]">
              {{ phoneForm.errors.replace_contact_id }}
            </span>
          </label>

          <label class="flex flex-col gap-1.5 text-sm font-semibold text-[#264762]">
            Número celular
            <input
              v-model="phoneForm.phone"
              type="tel"
              inputmode="tel"
              autocomplete="tel-national"
              placeholder="300 123 4567"
              class="rounded border border-[#cbd7df] px-3 py-2.5 font-normal outline-none transition focus:border-[#790000] focus:ring-2 focus:ring-[#790000]/15"
              :aria-invalid="Boolean(phoneForm.errors.phone)"
            />
            <span v-if="phoneForm.errors.phone" role="alert" class="font-normal text-[#790000]">
              {{ phoneForm.errors.phone }}
            </span>
          </label>

          <label class="flex items-start gap-3 text-sm text-[#486579]">
            <input
              v-model="phoneForm.sms_auth_consent"
              type="checkbox"
              class="mt-0.5 size-4 accent-[#790000]"
            />
            <span>
              Autorizo a DATAella a enviarme códigos de autenticación por SMS al número indicado. Entiendo que puedo
              revocar esta autorización desde esta página.
              <span class="mt-1 block text-xs text-[#71899a]">Texto de autorización: auth-sms-v1.</span>
            </span>
          </label>
          <p v-if="phoneForm.errors.sms_auth_consent" role="alert" class="text-sm text-[#790000]">
            {{ phoneForm.errors.sms_auth_consent }}
          </p>

          <button
            type="submit"
            class="self-start rounded bg-[#790000] px-5 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-[#5f0000] disabled:cursor-not-allowed disabled:opacity-60"
            :disabled="phoneForm.processing"
          >
            {{ phoneForm.processing ? 'Solicitando...' : 'Enviar código de verificación' }}
          </button>
        </form>

        <div v-for="contact in pendingPhones" :key="contact.id" class="mt-6 flex flex-col gap-4 border-t border-[#e6edf1] pt-5">
          <div class="rounded border border-sky-200 bg-sky-50 p-4">
            <p class="text-xs font-bold uppercase tracking-wide text-sky-900">Pendiente de verificación</p>
            <p class="mt-1 text-base font-semibold text-[#18364b]">{{ contact.maskedNumber }}</p>
            <button
              type="button"
              class="mt-2 text-sm font-semibold text-[#790000] hover:underline disabled:cursor-not-allowed disabled:opacity-60"
              :disabled="consentForm.processing"
              @click="updateConsent(contact, false)"
            >
              Retirar consentimiento y cancelar este pendiente
            </button>
          </div>

          <form class="flex flex-col gap-3 sm:flex-row sm:items-end" @submit.prevent="verifyPhone(contact)">
            <label class="flex flex-1 flex-col gap-1.5 text-sm font-semibold">
              Código de seis dígitos
              <input
                v-model="codeForm.code"
                type="text"
                inputmode="numeric"
                autocomplete="one-time-code"
                pattern="[0-9]{6}"
                maxlength="6"
                class="rounded border border-[#cbd7df] px-3 py-2.5 font-normal outline-none transition focus:border-[#790000] focus:ring-2 focus:ring-[#790000]/15"
                :aria-invalid="Boolean(codeForm.errors.code)"
              />
              <span v-if="codeForm.errors.code" role="alert" class="font-normal text-[#790000]">
                {{ codeForm.errors.code }}
              </span>
            </label>
            <button
              type="submit"
              class="rounded bg-[#18364b] px-5 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-[#102a3b] disabled:cursor-not-allowed disabled:opacity-60"
              :disabled="codeForm.processing"
            >
              {{ codeForm.processing ? 'Verificando...' : 'Verificar número' }}
            </button>
          </form>

          <button
            type="button"
            class="self-start text-sm font-semibold text-[#790000] hover:underline disabled:cursor-not-allowed disabled:opacity-60"
            :disabled="resendForm.processing"
            @click="resendCode(contact)"
          >
            {{ resendForm.processing ? 'Solicitando...' : 'Solicitar otro código' }}
          </button>
          <p v-if="resendForm.errors.code" role="alert" class="text-sm text-[#790000]">
            {{ resendForm.errors.code }}
          </p>
          <p v-if="consentForm.errors.sms_auth_consent" role="alert" class="text-sm text-[#790000]">
            {{ consentForm.errors.sms_auth_consent }}
          </p>

          <div
            v-if="simulatedCode"
            role="status"
            class="rounded border border-violet-200 bg-violet-50 p-4 text-sm text-violet-950"
          >
            <p class="font-bold">Bandeja SMS simulada (solo entorno local)</p>
            <p class="mt-1">Código de prueba: <span class="font-mono font-bold">{{ simulatedCode }}</span></p>
            <p class="mt-1 text-xs">No se envió ningún SMS real.</p>
          </div>
        </div>
      </section>
    </div>
  </main>
</template>
