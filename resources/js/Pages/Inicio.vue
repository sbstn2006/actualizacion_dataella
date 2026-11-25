<script setup>
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import DataellaShell from '../Components/DataellaShell.vue';

defineProps({
  activeModule: {
    type: String,
    default: 'dashboard',
  },
  moduleName: {
    type: String,
    default: '',
  },
  availableModules: {
    type: Array,
    default: () => [],
  },
  moduleCatalog: {
    type: Array,
    default: () => [],
  },
});

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
</script>

<template>
  <Head :title="activeModule === 'dashboard' ? 'Inicio - DATAella' : `${moduleName} - DATAella`" />
  <DataellaShell
    v-if="activeModule === 'dashboard'"
    :module-catalog="moduleCatalog"
  />
  <main v-else class="min-h-screen bg-[#f3f6f8] px-4 py-8 text-[#264762] sm:px-8">
    <div class="mx-auto flex max-w-5xl flex-col gap-6">
      <header class="flex flex-wrap items-center justify-between gap-4 border-b border-[#dbe4ea] pb-5">
        <div>
          <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">DATAella</p>
          <h1 class="mt-1 text-2xl font-bold text-[#18364b]">{{ moduleName }}</h1>
          <p class="mt-1 text-sm text-[#627d91]">Sesión iniciada como {{ user?.name ?? 'usuario' }}</p>
        </div>
        <Link href="/logout" method="post" as="button" class="rounded border border-slate-300 px-3 py-2 text-sm font-semibold">
          Cerrar sesión
        </Link>
      </header>

      <section class="rounded-lg border border-amber-200 bg-amber-50 p-5 text-amber-950">
        <h2 class="font-bold">Módulo autorizado, pero aún no integrado</h2>
        <p class="mt-2 text-sm">
          La autorización y cobertura están vigentes, pero este módulo todavía no está conectado a servicios de datos reales.
          No se muestran registros de demostración ni se habilitan operaciones.
        </p>
        <Link href="/" class="mt-4 inline-flex text-sm font-semibold text-[#790000] hover:underline">
          Volver al dashboard
        </Link>
      </section>
    </div>
  </main>
</template>
