<script setup>
import { ref } from 'vue';
import Icon from './Icon.vue';

const emit = defineEmits(['select-project']);

const columns = ref([
  {
    id: 'todo',
    title: 'Por Iniciar',
    color: 'border-slate-300 bg-slate-50 text-slate-700',
    badge: 'bg-slate-200 text-slate-700',
    tasks: [
      { id: 'PRJ-101', title: 'Configuración de Tenant Redeban', client: 'Redeban Multicolor', priority: 'Alta', tag: 'Infraestructura', progress: 0 },
      { id: 'PRJ-104', title: 'Plantillas de Actas Digitales', client: 'Banco Corp', priority: 'Media', tag: 'Documentos', progress: 0 },
    ],
  },
  {
    id: 'in_progress',
    title: 'En Desarrollo',
    color: 'border-sky-300 bg-sky-50/50 text-sky-800',
    badge: 'bg-sky-100 text-sky-800',
    tasks: [
      { id: 'PRJ-102', title: 'Actualización DATAella Core PHP 8.4', client: 'Gerente de Negocios', priority: 'Urgente', tag: 'Modernización', progress: 75 },
      { id: 'PRJ-105', title: 'Módulo de Órdenes y Vigencias', client: 'Euroetika S.A.S.', priority: 'Alta', tag: 'Comercial', progress: 45 },
    ],
  },
  {
    id: 'review',
    title: 'En Revisión / QA',
    color: 'border-amber-300 bg-amber-50/50 text-amber-800',
    badge: 'bg-amber-100 text-amber-800',
    tasks: [
      { id: 'PRJ-103', title: 'Tableros Tracking 4x4', client: 'Euroetika S.A.S.', priority: 'Media', tag: 'Analítica', progress: 90 },
    ],
  },
  {
    id: 'done',
    title: 'Completado',
    color: 'border-emerald-300 bg-emerald-50/50 text-emerald-800',
    badge: 'bg-emerald-100 text-emerald-800',
    tasks: [
      { id: 'PRJ-098', title: 'Estabilización del Entorno Local', client: 'Equipo Técnico', priority: 'Alta', tag: 'DevOps', progress: 100 },
      { id: 'PRJ-099', title: 'Auditoría de Esquema SQL Legacy', client: 'Gerente de Negocios', priority: 'Baja', tag: 'Auditoría', progress: 100 },
    ],
  },
]);

function moveTask(task, fromColId, direction) {
  const colOrder = ['todo', 'in_progress', 'review', 'done'];
  const currentIndex = colOrder.indexOf(fromColId);
  const targetIndex = currentIndex + direction;
  if (targetIndex < 0 || targetIndex >= colOrder.length) return;

  const targetColId = colOrder[targetIndex];
  const fromCol = columns.value.find((c) => c.id === fromColId);
  const toCol = columns.value.find((c) => c.id === targetColId);

  fromCol.tasks = fromCol.tasks.filter((t) => t.id !== task.id);
  toCol.tasks.push(task);
}
</script>

<template>
  <div class="flex flex-col gap-5">
    <!-- Top Bar -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 rounded-sm border border-[#dedede] bg-white p-4 shadow-sm">
      <div>
        <h2 class="text-base font-bold text-[#17314d]">Kanban de Proyectos DATAella</h2>
        <p class="text-xs text-[#718096]">Flujo visual de requerimientos, tareas e iniciativas activas.</p>
      </div>

      <div class="flex items-center gap-2">
        <span class="rounded bg-[#790000]/10 px-2.5 py-1 text-xs font-bold text-[#790000]">
          7 Proyectos en curso
        </span>
      </div>
    </div>

    <!-- Kanban Grid -->
    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4">
      <div
        v-for="column in columns"
        :key="column.id"
        class="flex flex-col rounded-sm border border-[#e2e8f0] bg-[#f8fafc] p-3 shadow-sm min-h-[420px]"
      >
        <!-- Column Header -->
        <div class="mb-3 flex items-center justify-between border-b border-[#e2e8f0] pb-2.5">
          <div class="flex items-center gap-2">
            <span class="text-xs font-bold text-[#1e293b] uppercase tracking-wider">{{ column.title }}</span>
            <span :class="['rounded-full px-2 py-0.5 text-[10px] font-bold', column.badge]">
              {{ column.tasks.length }}
            </span>
          </div>
        </div>

        <!-- Task Cards -->
        <div class="flex flex-1 flex-col gap-3">
          <div
            v-for="task in column.tasks"
            :key="task.id"
            class="group relative rounded-sm border border-[#e2e8f0] bg-white p-3.5 shadow-sm transition hover:border-[#790000]/40 hover:shadow-md"
          >
            <div class="flex items-center justify-between text-[10px] text-[#64748b] mb-1.5">
              <span class="font-mono font-bold text-[#790000]">{{ task.id }}</span>
              <span
                :class="[
                  'rounded px-1.5 py-0.5 text-[9px] font-semibold',
                  task.priority === 'Urgente' ? 'bg-rose-100 text-rose-800' :
                  task.priority === 'Alta' ? 'bg-orange-100 text-orange-800' :
                  task.priority === 'Media' ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-700'
                ]"
              >
                {{ task.priority }}
              </span>
            </div>

            <h4 class="text-xs font-bold text-[#1c3553] group-hover:text-[#790000] leading-snug">
              {{ task.title }}
            </h4>

            <p class="mt-1 text-[11px] text-[#64748b]">
              {{ task.client }}
            </p>

            <!-- Progress bar -->
            <div class="mt-3">
              <div class="flex items-center justify-between text-[10px] text-[#94a3b8] mb-1">
                <span>Avance</span>
                <span>{{ task.progress }}%</span>
              </div>
              <div class="h-1.5 w-full rounded-full bg-[#f1f5f9]">
                <div
                  class="h-1.5 rounded-full bg-[#790000]"
                  :style="{ width: `${task.progress}%` }"
                ></div>
              </div>
            </div>

            <!-- Card Actions -->
            <div class="mt-3 flex items-center justify-between border-t border-[#f1f5f9] pt-2 text-[10px]">
              <span class="rounded bg-[#f1f5f9] px-2 py-0.5 text-[9px] font-medium text-[#475569]">
                {{ task.tag }}
              </span>
              <div class="flex items-center gap-1">
                <button
                  type="button"
                  title="Mover atrás"
                  @click="moveTask(task, column.id, -1)"
                  class="rounded p-1 text-[#94a3b8] hover:bg-[#f1f5f9] hover:text-[#1e293b]"
                >
                  ←
                </button>
                <button
                  type="button"
                  title="Mover adelante"
                  @click="moveTask(task, column.id, 1)"
                  class="rounded p-1 text-[#94a3b8] hover:bg-[#f1f5f9] hover:text-[#1e293b]"
                >
                  →
                </button>
              </div>
            </div>
          </div>

          <div
            v-if="column.tasks.length === 0"
            class="flex flex-1 items-center justify-center rounded border border-dashed border-[#cbd5e1] p-4 text-center text-[11px] text-[#94a3b8]"
          >
            Sin proyectos en esta etapa
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
