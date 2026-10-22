<script setup>
import { Head } from '@inertiajs/vue3';
import DataellaShell from '../Components/DataellaShell.vue';

const props = defineProps({
  activeModule: {
    type: String,
    default: 'dashboard',
  },
});
</script>

<template>
  <Head title="Portal Empresarial - DATAella" />
  <DataellaShell :initial-module="activeModule" />
</template>
