<script setup>
import { ref, computed } from 'vue';
import Icon from './Icon.vue';

const props = defineProps({
  title: {
    type: String,
    required: true,
  },
  fields: {
    type: Array,
    default: () => [],
  },
  items: {
    type: Array,
    default: () => [],
  },
  isTable: {
    type: Boolean,
    default: false,
  },
  wide: {
    type: Boolean,
    default: false,
  },
});

const emit = defineEmits(['save', 'edit', 'cancel']);

// Interactive state
const searchQuery = ref('');
const formData = ref({});
const savedMessage = ref('');

function handleInput(field, val) {
  formData.value[field] = val;
}

function handleSave() {
  savedMessage.value = 'Registro simulado guardado correctamente (Modo demostración).';
  setTimeout(() => {
    savedMessage.value = '';
  }, 3500);
  emit('save', formData.value);
}

function handleCancel() {
  formData.value = {};
  emit('cancel');
}

const filteredItems = computed(() => {
  if (!searchQuery.value.trim()) return props.items;
  const q = searchQuery.value.toLowerCase();
  return props.items.filter((item) => {
    const name = typeof item === 'string' ? item : (item.name || '');
    const obs = typeof item === 'object' ? (item.observation || '') : '';
    return name.toLowerCase().includes(q) || obs.toLowerCase().includes(q);
  });
});
</script>

<template>
  <section class="relative overflow-hidden rounded-sm border border-[#dedede] bg-white px-4 pb-6 pt-16 shadow-[0_2px_7px_rgba(0,0,0,0.08)] sm:px-6">
    <!-- Red Badge in upper left -->
    <div
      class="absolute left-0 top-0 flex h-[52px] w-[58px] items-center justify-center bg-[#790000] text-xl font-bold text-white shadow-[0_4px_10px_rgba(121,0,0,.25)]"
    >
      {{ isTable ? '▤' : '✎' }}
    </div>

    <!-- Header title -->
    <div class="absolute left-[76px] top-4 flex items-center justify-between right-4">
      <h2 class="text-[15px] font-bold text-[#45566a]">
        {{ title }}
      </h2>
      <span class="rounded bg-[#f0f4f8] px-2 py-0.5 text-[10px] font-semibold text-[#547089]">
        {{ isTable ? `${filteredItems.length} registros` : 'Formulario interactivo' }}
      </span>
    </div>

    <!-- Feedback toast -->
    <transition
      enter-active-class="transition duration-200 ease-out"
      enter-from-class="opacity-0 -translate-y-1"
      enter-to-class="opacity-100 translate-y-0"
      leave-active-class="transition duration-150 ease-in"
      leave-from-class="opacity-100 translate-y-0"
      leave-to-class="opacity-0 -translate-y-1"
    >
      <div
        v-if="savedMessage"
        class="mb-4 flex items-center gap-2 rounded border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-800"
      >
        <Icon name="Check" class="size-4 shrink-0 text-emerald-600" />
        <span>{{ savedMessage }}</span>
      </div>
    </transition>

    <!-- TABLE VIEW -->
    <div v-if="isTable">
      <div class="mb-4 flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3 border-b border-[#e2e8f0] pb-3">
        <div class="relative max-w-[420px] flex-1">
          <Icon name="Search" class="absolute left-2.5 top-2.5 size-3.5 text-[#94a3b8]" />
          <input
            v-model="searchQuery"
            type="text"
            placeholder="Buscar por nombre, descripción o cliente..."
            class="w-full rounded border border-[#d2d2d2] bg-[#fbfcfd] py-1.5 pl-8 pr-3 text-xs text-[#334155] placeholder:text-[#a0a0a0] focus:border-[#790000] focus:outline-none"
          />
        </div>
        <div class="flex items-center gap-2 self-end text-xs text-[#718096]">
          <span class="text-[11px]">Mostrando {{ filteredItems.length }} registros de prueba</span>
        </div>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full min-w-[620px] border-collapse text-xs">
          <thead>
            <tr class="border-b border-[#e4d4d4] bg-[#faf7f7] text-left text-[11px] font-semibold uppercase tracking-[0.08em] text-[#790000]">
              <th class="px-3 py-3 w-16">#ID</th>
              <th class="px-3 py-3">Nombre / Identificador</th>
              <th class="px-3 py-3">Observación / Detalle</th>
              <th class="px-3 py-3 w-24">Estado</th>
              <th class="px-3 py-3 text-center w-20">Acción</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-[#eeeeee]">
            <tr
              v-for="(item, index) in filteredItems"
              :key="index"
              class="text-[#233f66] transition-colors hover:bg-[#fffaf7]"
            >
              <td class="px-3 py-3.5 font-mono text-[#8c8c8c]">
                {{ typeof item === 'object' && item.id ? item.id : index + 1 }}
              </td>
              <td class="px-3 py-3.5 font-semibold text-[#1c3553]">
                {{ typeof item === 'object' ? item.name : item }}
              </td>
              <td class="px-3 py-3.5 text-[#738196]">
                {{ typeof item === 'object' && item.observation ? item.observation : (index === 0 ? 'Sin observación registrada' : 'Módulo activo y parametrizado') }}
              </td>
              <td class="px-3 py-3.5">
                <span class="inline-flex items-center rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-medium text-emerald-700 ring-1 ring-inset ring-emerald-600/20">
                  Activo
                </span>
              </td>
              <td class="px-3 py-3.5 text-center">
                <button
                  type="button"
                  title="Editar registro"
                  @click="emit('edit', item)"
                  class="inline-flex size-7 items-center justify-center rounded-full bg-[#ff9800] text-xs text-white shadow-sm transition-transform hover:scale-110 hover:bg-[#f57c00]"
                >
                  ✎
                </button>
              </td>
            </tr>

            <tr v-if="filteredItems.length === 0">
              <td colspan="5" class="py-8 text-center text-xs text-[#94a3b8]">
                No se encontraron registros que coincidan con "{{ searchQuery }}"
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- FORM VIEW -->
    <div v-else>
      <form @submit.prevent="handleSave">
        <div :class="['grid gap-x-8 gap-y-5', wide ? 'md:grid-cols-3 lg:grid-cols-4' : 'md:grid-cols-3']">
          <div
            v-for="field in fields"
            :key="field"
            :class="field === 'Observación' ? (wide ? 'md:col-span-3 lg:col-span-4' : 'md:col-span-3') : ''"
          >
            <label class="block text-[11px] font-semibold uppercase tracking-wider text-[#790000]/80 mb-1">
              {{ field }}
            </label>

            <!-- Textarea for Observación -->
            <textarea
              v-if="field === 'Observación'"
              rows="3"
              placeholder="Ingresa observaciones técnicas o comerciales..."
              class="w-full rounded-sm border border-[#d0d0d0] p-2.5 text-xs text-[#2d3748] placeholder:text-[#a0a0a0] focus:border-[#790000] focus:outline-none"
              :value="formData[field] || ''"
              @input="handleInput(field, $event.target.value)"
            ></textarea>

            <!-- Text input for others -->
            <input
              v-else
              type="text"
              :placeholder="`Ej. ${field}...`"
              class="w-full border-b border-[#d0d0d0] bg-transparent pb-1.5 pt-0.5 text-xs text-[#2d3748] placeholder:text-[#b4b4b4] focus:border-[#790000] focus:outline-none"
              :value="formData[field] || ''"
              @input="handleInput(field, $event.target.value)"
            />
          </div>
        </div>

        <!-- Buttons -->
        <div class="mt-6 flex items-center justify-end gap-3 border-t border-[#eeeeee] pt-4">
          <button
            type="button"
            @click="handleCancel"
            class="rounded-sm bg-[#9e9e9e] px-6 py-2 text-[11px] font-bold uppercase tracking-wider text-white transition-colors hover:bg-[#858585]"
          >
            Cancelar
          </button>
          <button
            type="submit"
            class="rounded-sm bg-[#790000] px-7 py-2 text-[11px] font-bold uppercase tracking-wider text-white shadow-sm transition-colors hover:bg-[#5e0000]"
          >
            Guardar
          </button>
        </div>
      </form>
    </div>
  </section>
</template>
