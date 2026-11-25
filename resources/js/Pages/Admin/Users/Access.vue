<script setup>
import { Head, Link } from '@inertiajs/vue3';

defineProps({
  user: {
    type: Object,
    required: true,
  },
  grants: {
    type: Array,
    default: () => [],
  },
});

function scopeLabel(scope) {
  return scope === 'commercial' ? 'Cartera comercial' : 'Administración de clientes';
}

function stateLabel(state) {
  return {
    active: 'Vigente',
    inactive: 'No efectivo',
    scheduled: 'Programado',
    expired: 'Vencido',
    revoked: 'Revocado',
  }[state] ?? 'No efectivo';
}

function formatDate(value) {
  return value ? new Date(value).toLocaleString() : 'Sin vencimiento';
}
</script>

<template>
  <Head :title="`Alcances de ${user.name} - DATAella`" />

  <main class="min-h-screen bg-[#f3f6f8] px-4 py-8 text-[#264762] sm:px-8">
    <div class="mx-auto flex max-w-6xl flex-col gap-6">
      <header class="flex flex-col gap-2 border-b border-[#dbe4ea] pb-5">
        <Link href="/admin/users" class="text-sm font-semibold text-[#790000] hover:underline">
          Volver a usuarios internos
        </Link>
        <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">Administración DATAella</p>
        <h1 class="text-2xl font-bold text-[#18364b]">Alcances de {{ user.name }}</h1>
        <p class="text-sm text-[#627d91]">
          {{ user.email }} · {{ user.roleName ?? 'Sin rol' }} · {{ user.isActive ? 'Activo' : 'Inactivo' }}
        </p>
        <p class="max-w-3xl text-sm text-[#627d91]">
          Cada alcance es independiente. Compartir un grupo empresarial no hereda acceso a sus empresas.
        </p>
      </header>

      <section class="overflow-hidden rounded-sm border border-[#dbe4ea] bg-white shadow-sm">
        <div class="overflow-x-auto">
          <table class="w-full min-w-[680px] border-collapse text-left text-sm">
            <thead class="bg-[#f7fafb] text-xs uppercase tracking-wide text-[#71899a]">
              <tr>
                <th scope="col" class="px-5 py-3 font-semibold">Empresa</th>
                <th scope="col" class="px-5 py-3 font-semibold">Alcance</th>
                <th scope="col" class="px-5 py-3 font-semibold">Vigencia</th>
                <th scope="col" class="px-5 py-3 font-semibold">Estado</th>
                <th scope="col" class="px-5 py-3 text-right font-semibold">Detalle</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[#edf1f3]">
              <tr v-for="grant in grants" :key="grant.id">
                <td class="px-5 py-4">
                  <p class="font-semibold text-[#264762]">{{ grant.companyName }}</p>
                  <p class="text-xs text-[#7b91a1]">{{ grant.companyStatus === 'active' ? 'Empresa activa' : 'Empresa inactiva' }}</p>
                </td>
                <td class="px-5 py-4">{{ scopeLabel(grant.scope) }}</td>
                <td class="px-5 py-4 text-xs text-[#627d91]">
                  Desde: {{ formatDate(grant.startsAt) }}<br />
                  Hasta: {{ grant.expiresAt ? formatDate(grant.expiresAt) : 'Sin vencimiento' }}
                </td>
                <td class="px-5 py-4">{{ stateLabel(grant.state) }}</td>
                <td class="px-5 py-4 text-right">
                  <Link :href="`/admin/companies/${grant.companyId}`" class="font-semibold text-[#790000] hover:underline">
                    Ver empresa
                  </Link>
                </td>
              </tr>
              <tr v-if="grants.length === 0">
                <td colspan="5" class="px-5 py-10 text-center text-sm text-[#71899a]">
                  No hay alcances de empresa dentro de tu ámbito administrativo.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </div>
  </main>
</template>
