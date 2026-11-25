<script setup>
import { computed } from 'vue';
import { useForm, Head, Link } from '@inertiajs/vue3';
import Icon from '../../Components/Icon.vue';

const props = defineProps({
  status: {
    type: String,
    required: true,
  },
});

const form = useForm({ code: '' });

const isExpired = computed(() => props.status === 'expired');
const isLocked = computed(() => props.status === 'locked');
const canVerify = computed(() => props.status === 'ready');

function handleSubmit() {
  form.post('/login/verify', {
    onError: () => form.reset('code'),
  });
}
</script>

<template>
  <Head title="Verificar código - DATAella" />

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
            Verificación de seguridad
          </p>
          <h1 class="mt-2 text-2xl font-bold text-[#222]">
            Código de acceso
          </h1>
          <p class="mt-1 text-sm text-[#8d8d8d]">
            Revisa el correo asociado a tu cuenta e ingresa el código si lo recibiste.
          </p>
        </div>

        <div
          v-if="isExpired || isLocked"
          role="alert"
          class="mb-5 rounded border border-rose-200 bg-rose-50 p-3 text-sm text-[#790000]"
        >
          <template v-if="isExpired">
            El código venció. Vuelve al inicio de sesión para comenzar nuevamente.
          </template>
          <template v-else>
            Se alcanzó el límite de intentos. El acceso está bloqueado durante una hora.
          </template>
        </div>

        <form v-if="canVerify" class="flex flex-col gap-5" @submit.prevent="handleSubmit">
          <label
            class="flex items-center gap-3 border-b pb-2 text-sm transition-colors"
            :class="form.errors.code ? 'border-rose-400' : 'border-[#cfcfcf] focus-within:border-[#790000]'"
          >
            <Icon name="LockKeyhole" class="size-4 shrink-0 text-[#790000]" />
            <span class="sr-only">Código de verificación</span>
            <input
              v-model="form.code"
              class="w-full bg-transparent text-[#333] outline-none placeholder:text-[#a0a0a0] text-sm"
              type="text"
              inputmode="numeric"
              autocomplete="one-time-code"
              pattern="[0-9]{6}"
              maxlength="6"
              placeholder="Código de 6 dígitos"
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
            <span>{{ form.processing ? 'Verificando...' : 'Verificar código' }}</span>
          </button>
        </form>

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
