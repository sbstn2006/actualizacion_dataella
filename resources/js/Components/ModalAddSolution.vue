<script setup>
import { ref } from 'vue';
import Icon from './Icon.vue';

const props = defineProps({
  isOpen: {
    type: Boolean,
    default: false,
  },
  availableModules: {
    type: Array,
    default: () => [
      { key: 'proyectos-dataella', label: 'Proyectos Dataella', icon: 'BriefcaseBusiness', badge: 'Activo' },
      { key: 'orden-de-compra', label: 'Orden De Compra', icon: 'ShoppingCart', badge: '3 vigentes' },
      { key: 'presupuesto', label: 'Presupuesto', icon: 'FileText', badge: 'Nuevo' },
      { key: 'kanban', label: 'Kanban Proyectos', icon: 'BriefcaseBusiness', badge: 'En curso' },
      { key: 'cliente', label: 'Clientes y Empresas', icon: 'Building2', badge: '4 clientes' },
      { key: 'usuario', label: 'Usuarios y Permisos', icon: 'UsersRound', badge: 'Admin' },
      { key: 'reportes', label: 'Reportes y Métricas', icon: 'FileBarChart', badge: 'BI' },
      { key: 'acciones', label: 'Acciones de Sistema', icon: 'ClipboardCheck', badge: 'Core' },
    ],
  },
  currentlyPinned: {
    type: Array,
    default: () => [],
  },
});

const emit = defineEmits(['close', 'update-pinned']);

const selectedKeys = ref([...props.currentlyPinned.map((p) => p.key)]);

function toggle(key) {
  if (selectedKeys.value.includes(key)) {
    selectedKeys.value = selectedKeys.value.filter((k) => k !== key);
  } else {
    selectedKeys.value.push(key);
  }
}

function handleSave() {
  const newPinned = props.availableModules.filter((m) => selectedKeys.value.includes(m.key));
  emit('update-pinned', newPinned);
  emit('close');
}
</script>

<template>
  <div
    v-if="isOpen"
    class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4 backdrop-blur-sm"
  >
    <div class="w-full max-w-lg overflow-hidden rounded-sm border border-[#dedede] bg-white shadow-2xl">
      <!-- Modal Header -->
      <div class="flex items-center justify-between border-b border-[#e2e8f0] bg-[#fafafa] px-5 py-4">
        <div class="flex items-center gap-2">
          <div class="flex size-7 items-center justify-center rounded bg-[#790000] text-white">
            <Icon name="Pin" class="size-4" />
          </div>
          <div>
            <h3 class="text-sm font-bold text-[#17314d]">Anclar Soluciones al Dashboard</h3>
            <p class="text-[11px] text-[#718096]">Selecciona los accesos rápidos visibles en tu pantalla de inicio.</p>
          </div>
        </div>
        <button
          type="button"
          @click="emit('close')"
          class="rounded p-1 text-[#94a3b8] hover:bg-[#f1f5f9] hover:text-[#1e293b]"
        >
          <Icon name="X" class="size-4" />
        </button>
      </div>

      <!-- Modal Body -->
      <div class="max-h-[380px] overflow-y-auto p-5">
        <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
          <div
            v-for="item in availableModules"
            :key="item.key"
            @click="toggle(item.key)"
            :class="[
              'flex cursor-pointer items-center justify-between rounded border p-3 transition',
              selectedKeys.includes(item.key)
                ? 'border-[#790000] bg-[#fff5f5]'
                : 'border-[#e2e8f0] hover:border-[#cbd5e1] hover:bg-[#fafafa]'
            ]"
          >
            <div class="flex items-center gap-2.5">
              <div
                :class="[
                  'flex size-8 items-center justify-center rounded',
                  selectedKeys.includes(item.key) ? 'bg-[#790000] text-white' : 'bg-[#f1f5f9] text-[#64748b]'
                ]"
              >
                <Icon :name="item.icon" class="size-4" />
              </div>
              <div>
                <p class="text-xs font-semibold text-[#1e293b] leading-tight">{{ item.label }}</p>
                <span class="text-[10px] text-[#64748b]">{{ item.badge }}</span>
              </div>
            </div>

            <div
              :class="[
                'flex size-5 items-center justify-center rounded border text-xs',
                selectedKeys.includes(item.key)
                  ? 'border-[#790000] bg-[#790000] text-white'
                  : 'border-[#cbd5e1] bg-white'
              ]"
            >
              <Icon v-if="selectedKeys.includes(item.key)" name="Check" class="size-3 stroke-[3]" />
            </div>
          </div>
        </div>
      </div>

      <!-- Modal Footer -->
      <div class="flex items-center justify-between border-t border-[#e2e8f0] bg-[#fafafa] px-5 py-3">
        <span class="text-xs text-[#64748b]">
          {{ selectedKeys.length }} soluciones seleccionadas
        </span>
        <div class="flex items-center gap-2">
          <button
            type="button"
            @click="emit('close')"
            class="rounded-sm bg-[#e2e8f0] px-4 py-1.5 text-xs font-semibold text-[#475569] hover:bg-[#cbd5e1]"
          >
            Cancelar
          </button>
          <button
            type="button"
            @click="handleSave"
            class="rounded-sm bg-[#790000] px-5 py-1.5 text-xs font-semibold text-white shadow-sm hover:bg-[#5e0000]"
          >
            Guardar Anclajes
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
