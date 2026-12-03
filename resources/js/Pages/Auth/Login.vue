<script setup>
import { ref } from 'vue';
import { useForm, Head } from '@inertiajs/vue3';
import Icon from '../../Components/Icon.vue';

// useForm de Inertia gestiona el estado, los errores y el loading automáticamente
const form = useForm({
  login_type: 'company',
  nit: '',
  dv: '',
  email: '',
  password: '',
  remember: false,
});

const showPassword = ref(false);

function handleSubmit() {
  form.post('/login', {
    onError: () => {
      // Si hay error de contraseña, la limpiamos por seguridad
      form.reset('password');
    },
  });
}
</script>

<template>
  <Head title="Inicio de Sesión - DATAella" />

  <main class="relative flex min-h-screen items-center justify-center overflow-hidden bg-black px-5 py-12 text-white">
    <!-- Background Glows -->
    <div
      class="absolute inset-0 bg-[radial-gradient(circle_at_85%_15%,rgba(121,0,0,.35),transparent_38%),linear-gradient(135deg,#000_0%,#070707_55%,#240000_100%)]"
    />
    <div
      class="absolute right-[-10%] top-[-10%] hidden h-[620px] w-[620px] rounded-full border border-[#790000]/40 lg:block"
    />

    <section class="relative z-10 w-full max-w-[420px]">
      <!-- Brand Logo Header -->
      <div class="mb-8 flex items-center justify-center gap-2 text-3xl font-black tracking-[-0.08em] text-white">
        <span class="text-[#ff4b3e]">&lt;</span>DATA<span class="text-[#ff4b3e]">:</span>ELLA<span class="text-[#ff4b3e]">&gt;</span>
      </div>

      <!-- Main Login Card -->
      <div class="border border-white/10 bg-white p-7 text-[#45566a] shadow-2xl sm:p-9 rounded-sm">
        <div class="mb-7 border-l-4 border-[#790000] pl-4">
          <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">
            Portal empresarial
          </p>
          <h1 class="mt-2 text-2xl font-bold text-[#222]">
            Inicio de sesión
          </h1>
          <p class="mt-1 text-sm text-[#8d8d8d]">
            Ingresa tus credenciales y elige dónde recibir tu código de verificación.
          </p>
        </div>

        <form class="flex flex-col gap-5" @submit.prevent="handleSubmit">
          <fieldset class="grid grid-cols-2 gap-2 text-sm">
            <legend class="sr-only">Tipo de cuenta</legend>
            <button
              type="button"
              :aria-pressed="form.login_type === 'company'"
              class="border px-3 py-2 font-semibold transition-colors"
              :class="form.login_type === 'company'
                ? 'border-[#790000] bg-[#790000] text-white'
                : 'border-[#cfcfcf] text-[#45566a] hover:border-[#790000]'"
              @click="form.login_type = 'company'"
            >
              Cuenta de empresa
            </button>
            <button
              type="button"
              :aria-pressed="form.login_type === 'internal'"
              class="border px-3 py-2 font-semibold transition-colors"
              :class="form.login_type === 'internal'
                ? 'border-[#790000] bg-[#790000] text-white'
                : 'border-[#cfcfcf] text-[#45566a] hover:border-[#790000]'"
              @click="form.login_type = 'internal'"
            >
              Personal DATAella
            </button>
          </fieldset>

          <div v-if="form.login_type === 'company'" class="grid grid-cols-[1fr_5rem] gap-3">
            <label
              class="flex flex-col gap-1 border-b pb-2 text-sm transition-colors"
              :class="form.errors.nit ? 'border-rose-400' : 'border-[#cfcfcf] focus-within:border-[#790000]'"
            >
              <span class="text-xs font-semibold text-[#790000]">NIT de la empresa</span>
              <input
                v-model="form.nit"
                class="w-full bg-transparent text-[#333] outline-none placeholder:text-[#a0a0a0] text-sm"
                type="text"
                inputmode="numeric"
                autocomplete="off"
                maxlength="15"
                pattern="[0-9]{1,15}"
                placeholder="Sin puntos ni guiones"
                required
              />
              <span v-if="form.errors.nit" role="alert" class="text-xs font-normal text-[#790000]">
                {{ form.errors.nit }}
              </span>
            </label>
            <label
              class="flex flex-col gap-1 border-b pb-2 text-sm transition-colors"
              :class="form.errors.dv ? 'border-rose-400' : 'border-[#cfcfcf] focus-within:border-[#790000]'"
            >
              <span class="text-xs font-semibold text-[#790000]">DV</span>
              <input
                v-model="form.dv"
                class="w-full bg-transparent text-[#333] outline-none placeholder:text-[#a0a0a0] text-sm"
                type="text"
                inputmode="numeric"
                autocomplete="off"
                maxlength="1"
                pattern="[0-9]"
                placeholder="0"
                required
              />
              <span v-if="form.errors.dv" role="alert" class="text-xs font-normal text-[#790000]">
                {{ form.errors.dv }}
              </span>
            </label>
          </div>

          <!-- Email Field -->
          <label
            class="flex items-center gap-3 border-b pb-2 text-sm transition-colors"
            :class="form.errors.email ? 'border-rose-400' : 'border-[#cfcfcf] focus-within:border-[#790000]'"
          >
            <Icon name="Mail" class="size-4 shrink-0 text-[#790000]" />
            <span class="sr-only">Correo electrónico</span>
            <input
              v-model="form.email"
              class="w-full bg-transparent text-[#333] outline-none placeholder:text-[#a0a0a0] text-sm"
              type="email"
              placeholder="Correo electrónico"
              autocomplete="email"
              required
            />
          </label>

          <!-- Password Field -->
          <label
            class="flex items-center gap-3 border-b pb-2 text-sm transition-colors"
            :class="form.errors.email || form.errors.password ? 'border-rose-400' : 'border-[#cfcfcf] focus-within:border-[#790000]'"
          >
            <Icon name="LockKeyhole" class="size-4 shrink-0 text-[#790000]" />
            <span class="sr-only">Contraseña</span>
            <input
              v-model="form.password"
              class="w-full bg-transparent text-[#333] outline-none placeholder:text-[#a0a0a0] text-sm"
              :type="showPassword ? 'text' : 'password'"
              placeholder="Contraseña"
              autocomplete="current-password"
              required
            />
            <button
              type="button"
              :aria-label="showPassword ? 'Ocultar contraseña' : 'Mostrar contraseña'"
              class="text-[#999] hover:text-[#790000] transition"
              @click="showPassword = !showPassword"
            >
              <Icon :name="showPassword ? 'EyeOff' : 'Eye'" class="size-4" />
            </button>
          </label>

          <!-- Error Alert (errores enviados por Laravel vía Inertia) -->
          <p
            v-if="form.errors.email"
            role="alert"
            class="rounded bg-rose-50 p-2 text-xs font-medium text-[#790000] border border-rose-200"
          >
            {{ form.errors.email }}
          </p>

          <!-- Submit Button -->
          <button
            class="mt-2 flex items-center justify-center gap-2 bg-[#790000] px-5 py-3 text-xs font-bold uppercase tracking-wide text-white transition-colors hover:bg-[#5f0000] shadow-sm active:scale-[0.99] disabled:opacity-60 disabled:cursor-not-allowed"
            type="submit"
            :disabled="form.processing"
          >
            <span
              v-if="form.processing"
              class="size-3.5 border-2 border-white border-t-transparent rounded-full animate-spin"
            />
            <span>{{ form.processing ? 'Verificando...' : 'Ingresar al Portal' }}</span>
          </button>
        </form>
      </div>

      <p class="mt-6 text-center text-xs text-white/60">
        DATAella &copy; Portal Empresarial
      </p>
    </section>
  </main>
</template>
