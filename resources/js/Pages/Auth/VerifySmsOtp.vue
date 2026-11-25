<script setup>
import { computed } from 'vue';
import { useForm, Head, Link, usePage } from '@inertiajs/vue3';
import Icon from '../../Components/Icon.vue';

const props = defineProps({
  status: {
    type: String,
    required: true,
  },
  maskedPhone: {
    type: String,
    default: '',
  },
});

const page = usePage();
const flash = computed(() => page.props.flash ?? {});

const form = useForm({ code: '' });
const resendForm = useForm({});

const isExpired = computed(() => props.status === 'expired');
const isLocked = computed(() => props.status === 'locked');
const isDeliveryPending = computed(() => props.status === 'delivery_pending');
const isDeliveryRejected = computed(() => props.status === 'delivery_rejected');
const isDeliveryUncertain = computed(() => props.status === 'delivery_uncertain');
const canVerify = computed(() => ['ready', 'delivery_uncertain'].includes(props.status));

function handleSubmit() {
  form.post('/login/verify-sms', {
    onError: () => form.reset('code'),
  });
}

function handleResend() {
  resendForm.post('/login/verify-sms/reenviar', {
    preserveScroll: true,
  });
}

function refreshStatus() {
  window.location.reload();
}
</script>

<template>
  <Head title="Segundo factor SMS - DATAella" />

  <main class="relative flex min-h-screen items-center justify-center overflow-hidden bg-black px-5 py-12 text-white">
    <div
      class="absolute inset-0 bg-[radial-gradient(circle_at_85%_15%,rgba(121,0,0,.35),transparent_38%),linear-gradient(135deg,#000_0%,#070707_55%,#240000_100%)]"
    />

    <section class="relative z-10 w-full max-w-[420px]">
      <div class="mb-8 flex items-center justify-center gap-2 text-3xl font-black tracking-[-0.08em] text-white">
        <span class="text-[#ff4b3e]">&lt;</span>DATA<span class="text-[#ff4b3e]">:</span>ELLA<span class="text-[#ff4b3e]">&gt;</span>
      </div>

      <div class="rounded-sm border border-white/10 bg-white p-7 text-[#45566a] shadow-2xl sm:p-9">
        <div class="mb-7 border-l-4 border-[#790000] pl-4">
          <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">
            Segundo factor de seguridad (2FA)
          </p>
          <h1 class="mt-2 text-2xl font-bold text-[#222]">
            Código SMS
          </h1>
          <p class="mt-1 text-sm text-[#8d8d8d]">
            Ingresa el código de 6 dígitos recibido por SMS en tu celular
            <span v-if="maskedPhone" class="font-semibold text-[#18364b]">{{ maskedPhone }}</span>.
          </p>
        </div>

        <div
          v-if="flash.success"
          role="status"
          class="mb-5 rounded border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800"
        >
          {{ flash.success }}
        </div>

        <div
          v-if="isExpired || isLocked || isDeliveryRejected"
          role="alert"
          class="mb-5 rounded border border-rose-200 bg-rose-50 p-3 text-sm text-[#790000]"
        >
          <template v-if="isExpired">
            El código SMS venció. Solicita un nuevo código o vuelve al inicio de sesión.
          </template>
          <template v-else-if="isLocked">
            Se alcanzó el límite de intentos SMS. El acceso está bloqueado durante una hora.
          </template>
          <template v-else>
            El proveedor rechazó el envío. Solicita un nuevo código.
          </template>
        </div>

        <div
          v-if="isDeliveryPending"
          role="status"
          class="mb-5 rounded border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900"
        >
          El SMS está pendiente de envío. Espera un momento y vuelve a comprobar el estado.
          <button
            type="button"
            class="ml-1 font-semibold underline"
            @click="refreshStatus"
          >
            Comprobar nuevamente
          </button>
        </div>

        <div
          v-if="isDeliveryUncertain"
          role="status"
          class="mb-5 rounded border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900"
        >
          No se pudo confirmar la entrega. Si recibiste el SMS, ingresa el código; no se realizará un reenvío automático.
        </div>

        <form v-if="canVerify" class="flex flex-col gap-5" @submit.prevent="handleSubmit">
          <label
            class="flex items-center gap-3 border-b pb-2 text-sm transition-colors"
            :class="form.errors.code ? 'border-rose-400' : 'border-[#cfcfcf] focus-within:border-[#790000]'"
          >
            <Icon name="LockKeyhole" class="size-4 shrink-0 text-[#790000]" />
            <span class="sr-only">Código SMS de verificación</span>
            <input
              v-model="form.code"
              class="w-full bg-transparent text-[#333] outline-none placeholder:text-[#a0a0a0] text-sm"
              type="text"
              inputmode="numeric"
              autocomplete="one-time-code"
              pattern="[0-9]{6}"
              maxlength="6"
              placeholder="Código SMS de 6 dígitos"
              required
            />
          </label>

          <p
            v-if="form.errors.code"
            role="alert"
            class="rounded border border-rose-200 bg-rose-50 p-2 text-xs font-medium text-[#790000]"
          >
            {{ form.errors.code }}
          </p>

          <button
            class="mt-2 flex items-center justify-center gap-2 bg-[#790000] px-5 py-3 text-xs font-bold uppercase tracking-wide text-white transition-colors hover:bg-[#5f0000] shadow-sm active:scale-[0.99] disabled:cursor-not-allowed disabled:opacity-60"
            type="submit"
            :disabled="form.processing"
          >
            <span
              v-if="form.processing"
              class="size-3.5 animate-spin rounded-full border-2 border-white border-t-transparent"
            />
            <span>{{ form.processing ? 'Verificando...' : 'Verificar y acceder' }}</span>
          </button>
        </form>

        <div v-if="!isLocked" class="mt-4 flex flex-col gap-2 pt-2 text-xs">
          <button
            type="button"
            class="self-start font-medium text-[#790000] hover:underline disabled:cursor-not-allowed disabled:opacity-60"
            :disabled="resendForm.processing"
            @click="handleResend"
          >
            {{ resendForm.processing ? 'Solicitando...' : '¿No recibiste el SMS? Solicitar otro código' }}
          </button>
          <p v-if="resendForm.errors.code" role="alert" class="text-rose-600">
            {{ resendForm.errors.code }}
          </p>
        </div>

        <Link
          href="/login"
          class="mt-5 inline-flex items-center text-sm font-medium text-[#790000] hover:underline"
        >
          Volver al inicio de sesión
        </Link>
      </div>

      <p class="mt-6 text-center text-xs text-white/60">
        DATAella &copy; Portal Empresarial
      </p>
    </section>
  </main>
</template>
