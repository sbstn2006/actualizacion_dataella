<script setup>
import { computed } from 'vue';
import Icon from './Icon.vue';

const props = defineProps({
  modules: {
    type: Array,
    default: () => [],
  },
});

const emit = defineEmits(['navigate']);
const availableCount = computed(() => props.modules.filter((module) => module.isAvailable).length);
const lockedCount = computed(() => props.modules.length - availableCount.value);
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
      <div class="mx-auto grid max-w-6xl grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4 lg:grid-cols-4 xl:grid-cols-5">
        <button
          v-for="module in modules"
          :key="module.code"
          type="button"
          :disabled="!module.isAvailable"
          :aria-label="`${module.label}: ${module.isAvailable ? 'acceso disponible' : !module.isConfigured ? 'pendiente de configuración' : module.isActive ? 'acceso bloqueado' : 'módulo inactivo'}`"
          @click="emit('navigate', module.code)"
          :class="[
            'group relative flex min-h-[145px] flex-col items-center justify-between border bg-white p-3 text-center text-xs shadow-sm transition-all duration-200',
            module.isAvailable
              ? 'border-[#dedede] text-black hover:-translate-y-1 hover:border-[#790000]/40 hover:shadow-md'
              : 'cursor-not-allowed border-slate-200 text-slate-500'
          ]"
        >
          <span
            :class="[
              'self-end rounded-full px-1.5 py-0.5 text-[9px] font-semibold',
              module.isAvailable
                ? 'bg-emerald-50 text-emerald-700'
                : module.isConfigured && module.isActive
                  ? 'bg-amber-50 text-amber-800'
                  : 'bg-slate-100 text-slate-600'
            ]"
          >
            {{ module.isAvailable ? 'Disponible' : !module.isConfigured ? 'Pendiente' : module.isActive ? 'Bloqueado' : 'Inactivo' }}
          </span>

          <div class="flex flex-col items-center gap-2">
            <div
              :class="[
                'flex size-10 items-center justify-center rounded-lg transition-colors',
                module.isAvailable
                  ? 'bg-[#f5f8fa] text-[#1c4d6f] group-hover:bg-[#790000] group-hover:text-white'
                  : 'bg-slate-100 text-slate-500'
              ]"
            >
              <Icon :name="module.isAvailable ? module.icon : 'LockKeyhole'" class="size-5" />
            </div>
            <span
              :class="[
                'line-clamp-2 text-[11px] font-medium leading-tight',
                module.isAvailable ? 'text-[#33475b] group-hover:text-[#790000]' : 'text-slate-600'
              ]"
            >
              {{ module.label }}
            </span>
          </div>

          <span class="text-[9px] leading-3 text-slate-500">
            {{ module.isAvailable ? 'Asignación vigente' : !module.isConfigured ? 'No configurado en RBAC' : module.isActive ? 'Requiere cobertura y asignación' : 'Desactivado en el catálogo' }}
          </span>
        </button>
      </div>

      <div v-if="modules.length === 0" class="mx-auto max-w-4xl rounded-sm border border-[#dedede] bg-white p-5 text-sm text-[#738196] shadow-sm">
        No hay módulos activos registrados en el catálogo RBAC.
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
            {{ availableCount }} disponibles · {{ lockedCount }} bloqueados
          </span>
        </div>

        <p class="mt-4 text-xs text-[#738196]">
          Los módulos pendientes de configuración todavía no tienen una entrada activa en el catálogo RBAC.
          La cobertura empresarial y la asignación individual son requisitos separados.
        </p>
      </div>
    </section>
  </div>
</template>
