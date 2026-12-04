<script setup>
import { computed } from 'vue';
import Icon from './Icon.vue';

const props = defineProps({
  modules: {
    type: Array,
    default: () => [],
  },
  pinnedModules: {
    type: Array,
    default: () => [],
  },
});

const emit = defineEmits(['navigate']);
const availableModules = computed(() => props.modules.filter((module) => module.isAvailable));
const availableCount = computed(() => availableModules.value.length);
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

    <div class="flex h-10 items-center justify-center bg-[#790000] text-sm sm:text-base font-bold text-white shadow-inner">
      Soluciones y módulos
    </div>

    <section class="px-4 py-5 sm:px-8">
      <div v-if="pinnedModules.length" class="mx-auto mb-7 max-w-6xl">
        <h2 class="mb-3 text-sm font-bold text-[#17314d]">Soluciones favoritas</h2>
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
          <button
            v-for="module in pinnedModules"
            :key="module.key"
            type="button"
            class="flex min-h-16 items-center gap-3 border border-[#dedede] bg-white px-4 py-3 text-left shadow-sm transition hover:border-[#790000]/40 hover:shadow-md"
            @click="emit('navigate', module.key)"
          >
            <Icon :name="module.icon" class="size-5 shrink-0 text-[#790000]" />
            <span class="min-w-0 flex-1 truncate text-xs font-semibold text-[#33475b]">{{ module.label }}</span>
            <Icon name="Pin" class="size-4 shrink-0 text-[#790000]" />
          </button>
        </div>
      </div>

      <div class="mx-auto grid max-w-6xl grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4 lg:grid-cols-4 xl:grid-cols-5">
        <button
          v-for="module in availableModules"
          :key="module.code"
          type="button"
          :aria-label="`${module.label}: acceso disponible`"
          @click="emit('navigate', module.code)"
          :class="[
            'group relative flex min-h-[145px] flex-col items-center justify-between border bg-white p-3 text-center text-xs shadow-sm transition-all duration-200',
            'border-[#dedede] text-black hover:-translate-y-1 hover:border-[#790000]/40 hover:shadow-md',
          ]"
        >
          <span class="self-end rounded-full bg-emerald-50 px-1.5 py-0.5 text-[9px] font-semibold text-emerald-700">
            Disponible
          </span>

          <div class="flex flex-col items-center gap-2">
            <div class="flex size-10 items-center justify-center rounded-lg bg-[#f5f8fa] text-[#1c4d6f] transition-colors group-hover:bg-[#790000] group-hover:text-white">
              <Icon :name="module.icon" class="size-5" />
            </div>
            <span class="line-clamp-2 text-[11px] font-medium leading-tight text-[#33475b] group-hover:text-[#790000]">
              {{ module.label }}
            </span>
          </div>

          <span class="text-[9px] leading-3 text-slate-500">Asignación vigente</span>
        </button>
      </div>

      <div v-if="availableModules.length === 0" class="mx-auto max-w-4xl rounded-sm border border-[#dedede] bg-white p-5 text-sm text-[#738196] shadow-sm">
        No hay soluciones disponibles para tu usuario en este momento.
      </div>

      <div class="mx-auto mt-8 max-w-4xl rounded-sm border border-[#dedede] bg-white p-5 shadow-sm">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-[#f0f0f0] pb-4">
          <div>
            <h3 class="text-sm font-bold text-[#17314d]">Estado de tus accesos</h3>
            <p class="text-xs text-[#738196]">
              El servidor vuelve a validar los permisos al abrir cada módulo.
            </p>
          </div>
          <span class="inline-flex items-center gap-1.5 self-start rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">
            {{ availableCount }} disponibles
          </span>
        </div>

        <p class="mt-4 text-xs text-[#738196]">
          Solo se muestran soluciones con acceso vigente. La cobertura empresarial y la asignación individual se validan por separado.
        </p>
      </div>
    </section>
  </div>
</template>
