<script setup>
import { Head, Link } from '@inertiajs/vue3';

defineProps({
  roles: {
    type: Array,
    required: true,
  },
  permissions: {
    type: Array,
    required: true,
  },
});
</script>

<template>
  <Head title="Configuración RBAC - DATAella" />

  <main class="min-h-screen bg-[#f3f6f8] px-4 py-8 text-[#264762] sm:px-8">
    <div class="mx-auto flex max-w-6xl flex-col gap-6">
      <header class="flex flex-col gap-3 border-b border-[#dbe4ea] pb-5 sm:flex-row sm:items-end sm:justify-between">
        <div class="flex flex-col gap-1">
          <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#790000]">Administración DATAella</p>
          <h1 class="text-2xl font-bold text-[#18364b]">Configuración RBAC</h1>
          <p class="max-w-3xl text-sm text-[#627d91]">
            Consulta los roles y permisos configurados. Este catálogo es de solo lectura.
          </p>
        </div>
        <Link href="/" class="text-sm font-semibold text-[#790000] hover:underline">
          Volver al portal
        </Link>
      </header>

      <section class="overflow-hidden rounded-sm border border-[#dbe4ea] bg-white shadow-sm">
        <div class="border-b border-[#e6edf1] px-5 py-4">
          <h2 class="text-lg font-bold text-[#18364b]">Roles</h2>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full min-w-[720px] border-collapse text-left text-sm">
            <thead class="bg-[#f7fafb] text-xs uppercase tracking-wide text-[#71899a]">
              <tr>
                <th scope="col" class="px-5 py-3 font-semibold">Rol</th>
                <th scope="col" class="px-5 py-3 font-semibold">Código</th>
                <th scope="col" class="px-5 py-3 font-semibold">Estado</th>
                <th scope="col" class="px-5 py-3 font-semibold">Permisos</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[#edf1f3]">
              <tr v-for="role in roles" :key="role.code" class="align-top hover:bg-[#fbfcfd]">
                <td class="px-5 py-4 font-semibold text-[#264762]">{{ role.name }}</td>
                <td class="px-5 py-4 font-mono text-xs text-[#627d91]">{{ role.code }}</td>
                <td class="px-5 py-4">
                  <span
                    :class="role.status === 'active'
                      ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
                      : 'border-slate-200 bg-slate-100 text-slate-600'"
                    class="inline-flex rounded-full border px-2.5 py-1 text-xs font-semibold"
                  >
                    {{ role.status === 'active' ? 'Activo' : 'Inactivo' }}
                  </span>
                </td>
                <td class="px-5 py-4">
                  <ul v-if="role.permissions.length" class="flex flex-wrap gap-1.5">
                    <li
                      v-for="permission in role.permissions"
                      :key="permission"
                      class="rounded bg-[#f3f6f8] px-2 py-1 font-mono text-xs text-[#455f73]"
                    >
                      {{ permission }}
                    </li>
                  </ul>
                  <span v-else class="text-[#7b91a1]">Sin permisos</span>
                </td>
              </tr>
              <tr v-if="roles.length === 0">
                <td colspan="4" class="px-5 py-10 text-center text-sm text-[#71899a]">
                  No hay roles configurados.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <section class="overflow-hidden rounded-sm border border-[#dbe4ea] bg-white shadow-sm">
        <div class="border-b border-[#e6edf1] px-5 py-4">
          <h2 class="text-lg font-bold text-[#18364b]">Permisos</h2>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full min-w-[560px] border-collapse text-left text-sm">
            <thead class="bg-[#f7fafb] text-xs uppercase tracking-wide text-[#71899a]">
              <tr>
                <th scope="col" class="px-5 py-3 font-semibold">Permiso</th>
                <th scope="col" class="px-5 py-3 font-semibold">Código</th>
                <th scope="col" class="px-5 py-3 font-semibold">Estado</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[#edf1f3]">
              <tr v-for="permission in permissions" :key="permission.code" class="hover:bg-[#fbfcfd]">
                <td class="px-5 py-4 font-semibold text-[#264762]">{{ permission.name }}</td>
                <td class="px-5 py-4 font-mono text-xs text-[#627d91]">{{ permission.code }}</td>
                <td class="px-5 py-4">
                  <span
                    :class="permission.status === 'active'
                      ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
                      : 'border-slate-200 bg-slate-100 text-slate-600'"
                    class="inline-flex rounded-full border px-2.5 py-1 text-xs font-semibold"
                  >
                    {{ permission.status === 'active' ? 'Activo' : 'Inactivo' }}
                  </span>
                </td>
              </tr>
              <tr v-if="permissions.length === 0">
                <td colspan="3" class="px-5 py-10 text-center text-sm text-[#71899a]">
                  No hay permisos configurados.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </div>
  </main>
</template>
