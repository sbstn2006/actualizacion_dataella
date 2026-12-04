<script setup>
import { Head } from '@inertiajs/vue3';
import DataellaShell from '../Components/DataellaShell.vue';

const props = defineProps({
  activeModule: {
    type: String,
    default: 'dashboard',
  },
  moduleName: {
    type: String,
    default: '',
  },
  moduleCatalog: {
    type: Array,
    default: () => [],
  },
});
</script>

<template>
  <Head :title="props.activeModule === 'dashboard' ? 'Inicio - DATAella' : `${props.moduleName} - DATAella`" />
  <DataellaShell
    :module-catalog="props.moduleCatalog"
    :active-module="props.activeModule"
    :module-name="props.moduleName"
  />
</template>
