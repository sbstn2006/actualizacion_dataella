<script setup>
import { computed } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';

const props = defineProps({
  project: { type: Object, required: true },
  canManage: { type: Boolean, default: false },
  canCreateRequirement: { type: Boolean, default: false },
  canCreateComment: { type: Boolean, default: false },
  canUploadAttachment: { type: Boolean, default: false },
  statusOptions: { type: Array, default: () => [] },
  requirementStatusOptions: { type: Array, default: () => [] },
  priorityOptions: { type: Array, default: () => [] },
});

const page = usePage();
const flash = computed(() => page.props.flash ?? {});
const requirementForm = useForm({
  title: '',
  description: '',
  priority: 'normal',
  due_at: '',
});
const commentForm = useForm({ body: '' });
const attachmentForm = useForm({
  file: null,
  file_kind: 'project',
  project_requirement_id: '',
});

function submitRequirement() {
  requirementForm.post(`/projects/${props.project.id}/requirements`, {
    preserveScroll: true,
    onSuccess: () => requirementForm.reset(),
  });
}

function submitComment() {
  commentForm.post(`/projects/${props.project.id}/comments`, {
    preserveScroll: true,
    onSuccess: () => commentForm.reset(),
  });
}

function submitAttachment() {
  attachmentForm.post(`/projects/${props.project.id}/attachments`, {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => attachmentForm.reset(),
  });
}

function updateProjectStatus(status) {
  router.patch(`/projects/${props.project.id}/status`, { status }, { preserveScroll: true });
}

function updateRequirementStatus(requirement, status) {
  router.patch(
    `/projects/${props.project.id}/requirements/${requirement.id}/status`,
    { status },
    { preserveScroll: true },
  );
}

function statusLabel(status) {
  return props.statusOptions.find((option) => option.value === status)?.label ?? status;
}

function priorityLabel(priority) {
  return props.priorityOptions.find((option) => option.value === priority)?.label ?? priority;
}

function attachmentKindLabel(kind) {
  return {
    project: 'Archivo del proyecto',
    work: 'Entregable de trabajo',
    process_diagram: 'Diagrama de proceso',
    requirement: 'Evidencia de requerimiento',
  }[kind] ?? kind;
}

function formatBytes(bytes) {
  if (!bytes) {
    return '0 B';
  }
  const units = ['B', 'KB', 'MB', 'GB'];
  const unitIndex = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1);
  return `${(bytes / (1024 ** unitIndex)).toFixed(unitIndex ? 1 : 0)} ${units[unitIndex]}`;
}
</script>

<template>
  <Head :title="`${project.name} - DATAella`" />

  <main class="min-h-screen bg-[#f3f6f8] px-4 py-8 text-[#264762] sm:px-8">
    <div class="mx-auto flex max-w-6xl flex-col gap-6">
      <header class="flex flex-col gap-4 border-b border-[#dbe4ea] pb-5 sm:flex-row sm:items-end sm:justify-between">
        <div class="flex flex-col gap-2">
          <Link href="/projects" class="back-link">Volver a proyectos</Link>
          <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">{{ project.companyName }}</p>
          <h1 class="text-2xl font-bold text-[#18364b]">{{ project.name }}</h1>
          <p class="text-sm text-[#627d91]">
            Prioridad {{ priorityLabel(project.priority) }}
            <span v-if="project.managerName"> · Responsable: {{ project.managerName }}</span>
            <span v-if="project.dueAt"> · Vence: {{ project.dueAt }}</span>
          </p>
        </div>
        <label v-if="canManage" class="flex flex-col gap-1 text-xs font-semibold text-[#627d91]">
          Estado del proyecto
          <select
            :value="project.status"
            class="rounded border border-[#cbd8e0] bg-white px-3 py-2.5 text-sm text-[#264762]"
            @change="updateProjectStatus($event.target.value)"
          >
            <option v-for="status in statusOptions" :key="status.value" :value="status.value">{{ status.label }}</option>
          </select>
        </label>
        <span v-else class="w-fit rounded-full border border-[#dbe4ea] bg-white px-3 py-1.5 text-sm font-semibold">
          {{ statusLabel(project.status) }}
        </span>
      </header>

      <p v-if="flash.success" role="status" class="rounded border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
        {{ flash.success }}
      </p>

      <section class="grid grid-cols-1 gap-4 lg:grid-cols-3">
        <article class="rounded border border-[#dbe4ea] bg-white p-5 shadow-sm lg:col-span-2">
          <h2 class="font-bold text-[#18364b]">Resumen</h2>
          <p class="mt-3 whitespace-pre-line text-sm leading-relaxed text-[#627d91]">{{ project.description || 'Sin descripción.' }}</p>
          <div class="mt-5">
            <h3 class="text-xs font-bold uppercase tracking-wide text-[#71899a]">Productos y servicios</h3>
            <div v-if="project.products.length" class="mt-2 flex flex-wrap gap-2">
              <span v-for="product in project.products" :key="product.id" class="rounded-full bg-[#f3f6f8] px-3 py-1 text-xs font-semibold">
                {{ product.name }}
              </span>
            </div>
            <p v-else class="mt-2 text-sm text-[#71899a]">No hay productos o servicios asociados.</p>
          </div>
        </article>

        <article v-if="canCreateRequirement" class="rounded border border-[#dbe4ea] bg-white p-5 shadow-sm">
          <h2 class="font-bold text-[#18364b]">Agregar requerimiento</h2>
          <form class="mt-4 flex flex-col gap-3" @submit.prevent="submitRequirement">
            <label class="flex flex-col gap-1 text-xs font-semibold text-[#627d91]">
              Título
              <input v-model="requirementForm.title" maxlength="180" required class="rounded border border-[#cbd8e0] px-3 py-2 text-sm font-normal text-[#264762]" />
              <span v-if="requirementForm.errors.title" class="text-rose-700">{{ requirementForm.errors.title }}</span>
            </label>
            <label class="flex flex-col gap-1 text-xs font-semibold text-[#627d91]">
              Descripción
              <textarea v-model="requirementForm.description" rows="3" maxlength="5000" class="rounded border border-[#cbd8e0] px-3 py-2 text-sm font-normal text-[#264762]" />
              <span v-if="requirementForm.errors.description" class="text-rose-700">{{ requirementForm.errors.description }}</span>
            </label>
            <div class="grid grid-cols-2 gap-3">
              <label class="flex flex-col gap-1 text-xs font-semibold text-[#627d91]">
                Prioridad
                <select v-model="requirementForm.priority" class="rounded border border-[#cbd8e0] px-2 py-2 text-sm font-normal text-[#264762]">
                  <option v-for="priority in priorityOptions" :key="priority.value" :value="priority.value">{{ priority.label }}</option>
                </select>
              </label>
              <label class="flex flex-col gap-1 text-xs font-semibold text-[#627d91]">
                Fecha límite
                <input v-model="requirementForm.due_at" type="date" class="rounded border border-[#cbd8e0] px-2 py-2 text-sm font-normal text-[#264762]" />
                <span v-if="requirementForm.errors.due_at" class="text-rose-700">{{ requirementForm.errors.due_at }}</span>
              </label>
            </div>
            <button type="submit" :disabled="requirementForm.processing" class="rounded bg-[#790000] px-4 py-2.5 text-sm font-semibold text-white disabled:opacity-60">
              {{ requirementForm.processing ? 'Enviando…' : 'Enviar requerimiento' }}
            </button>
          </form>
        </article>
      </section>

      <section class="rounded border border-[#dbe4ea] bg-white shadow-sm">
        <div class="border-b border-[#e6edf1] px-5 py-4">
          <h2 class="font-bold text-[#18364b]">Requerimientos ({{ project.requirements.length }})</h2>
        </div>
        <div class="divide-y divide-[#edf1f3]">
          <article v-for="requirement in project.requirements" :key="requirement.id" class="flex flex-col gap-3 px-5 py-4 lg:flex-row lg:items-start lg:justify-between">
            <div class="min-w-0">
              <div class="flex flex-wrap items-center gap-2">
                <h3 class="font-semibold text-[#264762]">{{ requirement.title }}</h3>
                <span class="rounded-full bg-[#790000]/10 px-2 py-0.5 text-[10px] font-bold text-[#790000]">
                  {{ priorityLabel(requirement.priority) }}
                </span>
              </div>
              <p v-if="requirement.description" class="mt-1 whitespace-pre-line text-sm text-[#627d91]">{{ requirement.description }}</p>
              <p class="mt-2 text-xs text-[#71899a]">
                {{ requirement.requestedBy || 'Usuario' }}
                <span v-if="requirement.dueAt"> · Vence {{ requirement.dueAt }}</span>
              </p>
            </div>
            <label v-if="canManage" class="flex shrink-0 flex-col gap-1 text-xs font-semibold text-[#627d91]">
              Estado
              <select
                :value="requirement.status"
                class="rounded border border-[#cbd8e0] px-3 py-2 text-sm font-normal text-[#264762]"
                @change="updateRequirementStatus(requirement, $event.target.value)"
              >
                <option v-for="status in requirementStatusOptions" :key="status.value" :value="status.value">{{ status.label }}</option>
              </select>
            </label>
            <span v-else class="w-fit rounded-full border border-[#dbe4ea] px-3 py-1 text-xs font-semibold">
              {{ requirementStatusOptions.find((status) => status.value === requirement.status)?.label ?? requirement.status }}
            </span>
          </article>
          <p v-if="project.requirements.length === 0" class="px-5 py-8 text-center text-sm text-[#71899a]">
            Aún no se han agregado requerimientos.
          </p>
        </div>
      </section>

      <section class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <article class="rounded border border-[#dbe4ea] bg-white p-5 shadow-sm">
          <h2 class="font-bold text-[#18364b]">Archivos del proyecto</h2>
          <ul v-if="project.attachments.length" class="mt-3 flex flex-col divide-y divide-[#edf1f3]">
            <li v-for="attachment in project.attachments" :key="attachment.id" class="flex items-center justify-between gap-3 py-3">
              <div class="min-w-0">
                <a :href="attachment.downloadUrl" class="break-all text-sm font-semibold text-[#790000] hover:underline">
                  {{ attachment.originalName }}
                </a>
                <p class="mt-1 text-xs text-[#71899a]">
                  {{ attachmentKindLabel(attachment.fileKind) }} · {{ formatBytes(attachment.sizeBytes) }}
                  <span v-if="attachment.uploadedBy"> · {{ attachment.uploadedBy }}</span>
                </p>
              </div>
            </li>
          </ul>
          <p v-else class="mt-3 text-sm text-[#71899a]">No hay archivos cargados.</p>

          <form v-if="canUploadAttachment" class="mt-5 flex flex-col gap-3 border-t border-[#edf1f3] pt-4" @submit.prevent="submitAttachment">
            <label class="flex flex-col gap-1 text-xs font-semibold text-[#627d91]">
              Archivo (máximo 20 MB)
              <input
                type="file"
                accept=".pdf,.doc,.docx,.xls,.xlsx,.csv,.txt,.png,.jpg,.jpeg,.webp"
                required
                class="rounded border border-[#cbd8e0] px-3 py-2 text-sm font-normal"
                @change="attachmentForm.file = $event.target.files?.[0] ?? null"
              />
              <span v-if="attachmentForm.errors.file" class="text-rose-700">{{ attachmentForm.errors.file }}</span>
            </label>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
              <label class="flex flex-col gap-1 text-xs font-semibold text-[#627d91]">
                Tipo de archivo
                <select v-model="attachmentForm.file_kind" class="rounded border border-[#cbd8e0] px-3 py-2 text-sm font-normal text-[#264762]">
                  <option value="project">Archivo del proyecto</option>
                  <option value="work">Entregable de trabajo</option>
                  <option value="process_diagram">Diagrama de proceso</option>
                  <option value="requirement">Evidencia de requerimiento</option>
                </select>
              </label>
              <label class="flex flex-col gap-1 text-xs font-semibold text-[#627d91]">
                Requerimiento relacionado (opcional)
                <select v-model="attachmentForm.project_requirement_id" class="rounded border border-[#cbd8e0] px-3 py-2 text-sm font-normal text-[#264762]">
                  <option value="">Sin requerimiento específico</option>
                  <option v-for="requirement in project.requirements" :key="requirement.id" :value="requirement.id">
                    {{ requirement.title }}
                  </option>
                </select>
                <span v-if="attachmentForm.errors.project_requirement_id" class="text-rose-700">{{ attachmentForm.errors.project_requirement_id }}</span>
              </label>
            </div>
            <button type="submit" :disabled="attachmentForm.processing" class="w-fit rounded border border-[#790000] px-4 py-2 text-sm font-semibold text-[#790000] disabled:opacity-60">
              {{ attachmentForm.processing ? 'Subiendo…' : 'Subir archivo privado' }}
            </button>
          </form>
        </article>

        <article class="rounded border border-[#dbe4ea] bg-white p-5 shadow-sm">
          <h2 class="font-bold text-[#18364b]">Conversación</h2>
          <ol v-if="project.comments.length" class="mt-3 flex max-h-96 flex-col gap-3 overflow-y-auto">
            <li v-for="comment in project.comments" :key="comment.id" class="rounded border border-[#edf1f3] bg-[#fbfcfd] p-3">
              <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                <span class="font-semibold text-[#264762]">{{ comment.author }}</span>
                <time class="text-[#71899a]">{{ comment.createdAt }}</time>
              </div>
              <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-[#455f73]">{{ comment.body }}</p>
            </li>
          </ol>
          <p v-else class="mt-3 text-sm text-[#71899a]">Aún no hay comentarios.</p>
          <form v-if="canCreateComment" class="mt-5 flex flex-col gap-3 border-t border-[#edf1f3] pt-4" @submit.prevent="submitComment">
            <label for="project-comment" class="text-xs font-semibold text-[#627d91]">Agregar comentario</label>
            <textarea id="project-comment" v-model="commentForm.body" rows="4" maxlength="5000" required class="rounded border border-[#cbd8e0] px-3 py-2 text-sm" />
            <span v-if="commentForm.errors.body" class="text-xs text-rose-700">{{ commentForm.errors.body }}</span>
            <button type="submit" :disabled="commentForm.processing" class="w-fit rounded bg-[#18364b] px-4 py-2 text-sm font-semibold text-white disabled:opacity-60">
              {{ commentForm.processing ? 'Enviando…' : 'Publicar comentario' }}
            </button>
          </form>
        </article>
      </section>
    </div>
  </main>
</template>
