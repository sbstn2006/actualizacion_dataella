<script setup>
import { computed } from 'vue';
import Icon from './Icon.vue';

const props = defineProps({
  pinnedSolutions: {
    type: Array,
    default: () => [
      { key: 'proyectos-dataella', label: 'Proyectos Dataella', icon: 'BriefcaseBusiness', badge: 'Activo' },
      { key: 'orden-de-compra', label: 'Orden De Compra', icon: 'ShoppingCart', badge: '3 vigentes' },
      { key: 'presupuesto', label: 'Presupuesto', icon: 'FileText', badge: 'Nuevo' },
      { key: 'kanban', label: 'Kanban Proyectos', icon: 'BriefcaseBusiness', badge: 'En curso' },
    ],
  },
});

const emit = defineEmits(['navigate', 'add-solution']);
</script>

<template>
  <div class="-mx-4 min-h-[calc(100vh-82px)] bg-[#ededed] sm:-mx-7">
    <!-- Hero Banner -->
    <section class="relative h-[150px] overflow-hidden sm:h-[205px]">
      <img
        :src="'/dataella-hero.png'"
        alt="Soluciones digitales DATAella"
        class="absolute inset-0 size-full object-cover object-[68%_28%]"
      />
      <div class="absolute inset-0 bg-black/25 backdrop-blur-[0.5px]" />
      <div class="relative flex h-full flex-col justify-center px-6 sm:px-14">
        <p class="text-3xl font-black tracking-tight text-white drop-shadow-sm sm:text-5xl">
          ¡Bienvenido!
        </p>
        <p class="text-xl font-black tracking-tight text-[#ffdf58] drop-shadow-sm sm:text-4xl lg:text-5xl">
          A tus soluciones DIGITALES <span class="text-white">#DATAella</span>
        </p>
      </div>
    </section>

    <!-- Red Ribbon -->
    <div class="flex h-10 items-center justify-center bg-[#790000] text-sm sm:text-base font-bold text-white shadow-inner">
      Soluciones Ancladas
    </div>

    <!-- Pinned Cards Section -->
    <section class="px-4 py-5 sm:px-8">
      <div class="mx-auto flex flex-wrap items-center justify-center gap-4">
        <!-- Render pinned solution cards -->
        <button
          v-for="item in pinnedSolutions"
          :key="item.key"
          type="button"
          @click="emit('navigate', item.key, item.label)"
          class="group relative flex h-[135px] w-[130px] flex-col items-center justify-between border border-[#dedede] bg-white p-3 text-center text-xs text-black shadow-sm transition-all duration-200 hover:-translate-y-1 hover:border-[#790000]/40 hover:shadow-md"
        >
          <span
            v-if="item.badge"
            class="self-end rounded-full bg-[#790000]/10 px-1.5 py-0.5 text-[9px] font-semibold text-[#790000]"
          >
            {{ item.badge }}
          </span>
          <div v-else class="h-4" />

          <div class="flex flex-col items-center gap-2">
            <div class="flex size-10 items-center justify-center rounded-lg bg-[#f5f8fa] text-[#1c4d6f] transition-colors group-hover:bg-[#790000] group-hover:text-white">
              <Icon :name="item.icon" class="size-5" />
            </div>
            <span class="line-clamp-2 text-[11px] font-medium leading-tight text-[#33475b] group-hover:text-[#790000]">
              {{ item.label }}
            </span>
          </div>

          <div class="h-1 w-6 rounded-full bg-[#e2e8f0] transition-colors group-hover:bg-[#790000]" />
        </button>

        <!-- "+ Adicionar tus soluciones" Button -->
        <button
          type="button"
          @click="emit('add-solution')"
          class="flex h-[135px] w-[130px] flex-col items-center justify-center gap-2 border border-dashed border-[#bbb] bg-white/80 text-center text-xs text-black shadow-sm transition hover:border-[#790000] hover:bg-white hover:shadow-md"
        >
          <div class="flex size-11 items-center justify-center rounded-full bg-[#fafafa] text-[#777] transition hover:text-[#790000]">
            <Icon name="Plus" class="size-6 stroke-[1.5]" />
          </div>
          <span class="text-[11px] font-medium leading-4 text-[#555]">
            Adicionar tus<br />soluciones
          </span>
        </button>
      </div>

      <!-- Quick Platform Status Card -->
      <div class="mx-auto mt-8 max-w-4xl rounded-sm border border-[#dedede] bg-white p-5 shadow-sm">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-[#f0f0f0] pb-4">
          <div>
            <h3 class="text-sm font-bold text-[#17314d]">Estado del Entorno DATAella</h3>
            <p class="text-xs text-[#738196]">Modernización tecnológica PHP 8.4 · Laravel 13 · Vue 3 · Inertia.js · Tailwind CSS 4</p>
          </div>
          <span class="inline-flex items-center gap-1.5 self-start rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-600/20">
            <span class="size-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
            Portal Operativo Local
          </span>
        </div>

        <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4 text-xs">
          <div class="rounded bg-[#f9fbfd] p-3 border border-[#e8edf2]">
            <span class="text-[10px] uppercase font-bold text-[#7f97aa]">Backend</span>
            <p class="mt-0.5 font-bold text-[#1c4d6f]">Laravel 13.36 / PHP 8.4</p>
          </div>
          <div class="rounded bg-[#f9fbfd] p-3 border border-[#e8edf2]">
            <span class="text-[10px] uppercase font-bold text-[#7f97aa]">Frontend</span>
            <p class="mt-0.5 font-bold text-[#1c4d6f]">Vue 3.5 + Inertia.js</p>
          </div>
          <div class="rounded bg-[#f9fbfd] p-3 border border-[#e8edf2]">
            <span class="text-[10px] uppercase font-bold text-[#7f97aa]">Estilos</span>
            <p class="mt-0.5 font-bold text-[#1c4d6f]">Tailwind CSS 4.0</p>
          </div>
          <div class="rounded bg-[#f9fbfd] p-3 border border-[#e8edf2]">
            <span class="text-[10px] uppercase font-bold text-[#7f97aa]">Base de Datos</span>
            <p class="mt-0.5 font-bold text-[#1c4d6f]">dataella_dev (Local)</p>
          </div>
        </div>
      </div>
    </section>
  </div>
</template>
