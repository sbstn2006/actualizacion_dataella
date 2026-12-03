<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';

const props = defineProps({
  channels: {
    type: Object,
    required: true,
  },
});

const form = useForm({ channel: '' });

function chooseChannel() {
  form.post('/login/otp-channel');
}
</script>

<template>
  <Head title="Elegir verificación - DATAella" />

  <main class="relative flex min-h-screen items-center justify-center overflow-hidden bg-black px-5 py-12 text-white">
    <div class="absolute inset-0 bg-[radial-gradient(circle_at_85%_15%,rgba(121,0,0,.35),transparent_38%),linear-gradient(135deg,#000_0%,#070707_55%,#240000_100%)]" />

    <section class="relative z-10 w-full max-w-[460px]">
      <div class="mb-8 flex items-center justify-center gap-2 text-3xl font-black tracking-[-0.08em]">
        <span class="text-[#ff4b3e]">&lt;</span>DATA<span class="text-[#ff4b3e]">:</span>ELLA<span class="text-[#ff4b3e]">&gt;</span>
      </div>

      <div class="rounded-sm border border-white/10 bg-white p-7 text-[#45566a] shadow-2xl sm:p-9">
        <div class="mb-7 border-l-4 border-[#790000] pl-4">
          <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">Verificación de acceso</p>
          <h1 class="mt-2 text-2xl font-bold text-[#222]">¿Dónde enviamos tu código?</h1>
          <p class="mt-1 text-sm text-[#8d8d8d]">
            Selecciona dónde quieres recibir tu código. Solo enviaremos un código por el medio que elijas.
          </p>
        </div>

        <form class="flex flex-col gap-4" @submit.prevent="chooseChannel">
          <p
            v-if="!props.channels.sms"
            role="status"
            class="rounded border border-sky-200 bg-sky-50 p-3 text-sm text-sky-900"
          >
            Esta cuenta no tiene un teléfono verificado para SMS. Puedes continuar con el correo. Después de iniciar sesión, registra y verifica un teléfono en tu perfil para habilitar SMS.
          </p>

          <label
            v-for="(destination, channel) in props.channels"
            :key="channel"
            class="flex cursor-pointer items-start gap-3 rounded border p-4 transition-colors"
            :class="form.channel === channel
              ? 'border-[#790000] bg-[#790000]/5'
              : 'border-[#d7dce0] hover:border-[#790000]'"
          >
            <input
              v-model="form.channel"
              type="radio"
              name="channel"
              :value="channel"
              class="mt-1 accent-[#790000]"
            />
            <span>
              <span class="block font-semibold text-[#222]">
                {{ channel === 'email' ? 'Correo electrónico' : 'Mensaje de texto (SMS)' }}
              </span>
              <span class="mt-1 block text-sm text-[#718096]">{{ destination }}</span>
            </span>
          </label>

          <p v-if="form.errors.channel" role="alert" class="rounded border border-rose-200 bg-rose-50 p-3 text-sm text-[#790000]">
            {{ form.errors.channel }}
          </p>

          <button
            type="submit"
            :disabled="form.processing || !form.channel"
            class="mt-2 flex items-center justify-center gap-2 bg-[#790000] px-5 py-3 text-xs font-bold uppercase tracking-wide text-white transition-colors hover:bg-[#5f0000] disabled:cursor-not-allowed disabled:opacity-60"
          >
            {{ form.processing ? 'Enviando…' : 'Enviar código' }}
          </button>
          <Link href="/login" class="text-center text-sm font-semibold text-[#790000] hover:underline">
            Cancelar e iniciar de nuevo
          </Link>
        </form>
      </div>
    </section>
  </main>
</template>
