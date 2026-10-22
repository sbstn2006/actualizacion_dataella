<script setup>
import { computed } from 'vue';

const props = defineProps({
  name: {
    type: String,
    required: true,
  },
  class: {
    type: String,
    default: 'size-4',
  },
  strokeWidth: {
    type: [Number, String],
    default: 2,
  },
});

const normalized = computed(() => {
  return (props.name || '')
    .toLowerCase()
    .replace(/[^a-z0-9]/g, '');
});
</script>

<template>
  <svg
    xmlns="http://www.w3.org/2000/svg"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    :stroke-width="strokeWidth"
    stroke-linecap="round"
    stroke-linejoin="round"
    :class="props.class"
  >
    <!-- Briefcase / Kanban Proyectos / Proyectos Dataella -->
    <g v-if="normalized === 'briefcasebusiness' || normalized === 'briefcase' || normalized === 'proyectos'">
      <path d="M12 12h.01" />
      <path d="M16 6V4a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2" />
      <path d="M22 13a18.15 18.15 0 0 1-20 0" />
      <rect width="20" height="14" x="2" y="6" rx="2" />
    </g>

    <!-- ClipboardCheck / Acciones -->
    <g v-else-if="normalized === 'clipboardcheck' || normalized === 'acciones'">
      <rect width="8" height="4" x="8" y="2" rx="1" ry="1" />
      <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />
      <path d="m9 14 2 2 4-4" />
    </g>

    <!-- Tags / Categoria -->
    <g v-else-if="normalized === 'tags' || normalized === 'categoria'">
      <path d="m15 5 6.3 6.3a2.4 2.4 0 0 1 0 3.4L17 19" />
      <path d="M9.586 5.586A2 2 0 0 0 8.172 5H3a1 1 0 0 0-1 1v5.172a2 2 0 0 0 .586 1.414L8.2 18.2a2.4 2.4 0 0 0 3.4 0l3.6-3.6a2.4 2.4 0 0 0 0-3.4Z" />
      <circle cx="6.5" cy="8.5" r=".5" fill="currentColor" />
    </g>

    <!-- Building2 / Cliente -->
    <g v-else-if="normalized === 'building2' || normalized === 'cliente' || normalized === 'empresa'">
      <path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z" />
      <path d="M6 12H4a2 2 0 0 0-2 2v8h4" />
      <path d="M18 9h2a2 2 0 0 1 2 2v11h-4" />
      <path d="M10 6h4" />
      <path d="M10 10h4" />
      <path d="M10 14h4" />
      <path d="M10 18h4" />
    </g>

    <!-- Blocks / Catalogo -->
    <g v-else-if="normalized === 'blocks' || normalized === 'catalogo'">
      <rect width="7" height="7" x="14" y="3" rx="1" />
      <path d="M10 21V8a1 1 0 0 0-1-1H4a1 1 0 0 0-1 1v12a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-5a1 1 0 0 0-1-1H3" />
    </g>

    <!-- ContactRound / Cliente personalizado -->
    <g v-else-if="normalized === 'contactround' || normalized === 'clientepersonalizado'">
      <path d="M16 2v2" />
      <path d="M17.915 22a6 6 0 0 0-11.83 0" />
      <path d="M8 2v2" />
      <circle cx="12" cy="12" r="4" />
      <rect x="3" y="4" width="18" height="18" rx="2" />
    </g>

    <!-- UsersRound / Usuario -->
    <g v-else-if="normalized === 'usersround' || normalized === 'users' || normalized === 'usuario'">
      <path d="M18 21a8 8 0 0 0-16 0" />
      <circle cx="10" cy="8" r="5" />
      <path d="M22 20c0-3.37-2-6.5-5-8a5 5 0 0 0-.45-8.3" />
    </g>

    <!-- ShoppingCart / Orden de compra -->
    <g v-else-if="normalized === 'shoppingcart' || normalized === 'ordendecompra'">
      <circle cx="8" cy="21" r="1" />
      <circle cx="19" cy="21" r="1" />
      <path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12" />
    </g>

    <!-- LayoutDashboard / Dashboard -->
    <g v-else-if="normalized === 'layoutdashboard' || normalized === 'dashboard'">
      <rect width="7" height="9" x="3" y="3" rx="1" />
      <rect width="7" height="5" x="14" y="3" rx="1" />
      <rect width="7" height="9" x="14" y="12" rx="1" />
      <rect width="7" height="5" x="3" y="16" rx="1" />
    </g>

    <!-- FileText / Presupuesto -->
    <g v-else-if="normalized === 'filetext' || normalized === 'presupuesto'">
      <path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z" />
      <path d="M14 2v4a2 2 0 0 0 2 2h4" />
      <path d="M10 9H8" />
      <path d="M16 13H8" />
      <path d="M16 17H8" />
    </g>

    <!-- FileBarChart / Reportes -->
    <g v-else-if="normalized === 'filebarchart' || normalized === 'reportes'">
      <path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z" />
      <path d="M14 2v4a2 2 0 0 0 2 2h4" />
      <path d="M8 18v-2" />
      <path d="M12 18v-4" />
      <path d="M16 18v-6" />
    </g>

    <!-- Settings2 / Proyectos configuracion -->
    <g v-else-if="normalized === 'settings2' || normalized === 'settings' || normalized === 'configuracion'">
      <path d="M20 7h-9" />
      <path d="M14 17H5" />
      <circle cx="17" cy="17" r="3" />
      <circle cx="7" cy="7" r="3" />
    </g>

    <!-- Search -->
    <g v-else-if="normalized === 'search'">
      <circle cx="11" cy="11" r="8" />
      <path d="m21 21-4.3-4.3" />
    </g>

    <!-- Bell -->
    <g v-else-if="normalized === 'bell'">
      <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9" />
      <path d="M10.3 21a1.94 1.94 0 0 0 3.4 0" />
    </g>

    <!-- CircleHelp -->
    <g v-else-if="normalized === 'circlehelp' || normalized === 'help'">
      <circle cx="12" cy="12" r="10" />
      <path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3" />
      <path d="M12 17h.01" />
    </g>

    <!-- Menu -->
    <g v-else-if="normalized === 'menu'">
      <line x1="4" x2="20" y1="12" y2="12" />
      <line x1="4" x2="20" y1="6" y2="6" />
      <line x1="4" x2="20" y1="18" y2="18" />
    </g>

    <!-- X -->
    <g v-else-if="normalized === 'x' || normalized === 'close'">
      <path d="M18 6 6 18" />
      <path d="m6 6 12 12" />
    </g>

    <!-- PanelLeftClose -->
    <g v-else-if="normalized === 'panelleftclose'">
      <rect width="18" height="18" x="3" y="3" rx="2" />
      <path d="M9 3v18" />
      <path d="m16 15-3-3 3-3" />
    </g>

    <!-- PanelLeftOpen -->
    <g v-else-if="normalized === 'panelleftopen'">
      <rect width="18" height="18" x="3" y="3" rx="2" />
      <path d="M9 3v18" />
      <path d="m13 15 3-3-3-3" />
    </g>

    <!-- LogOut -->
    <g v-else-if="normalized === 'logout'">
      <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" />
      <polyline points="16 17 21 12 16 7" />
      <line x1="21" x2="9" y1="12" y2="12" />
    </g>

    <!-- ChevronRight -->
    <g v-else-if="normalized === 'chevronright'">
      <path d="m9 18 6-6-6-6" />
    </g>

    <!-- ChevronDown -->
    <g v-else-if="normalized === 'chevrondown'">
      <path d="m6 9 6 6 6-6" />
    </g>

    <!-- Plus -->
    <g v-else-if="normalized === 'plus'">
      <path d="M5 12h14" />
      <path d="M12 5v14" />
    </g>

    <!-- Eye -->
    <g v-else-if="normalized === 'eye'">
      <path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0" />
      <circle cx="12" cy="12" r="3" />
    </g>

    <!-- EyeOff -->
    <g v-else-if="normalized === 'eyeoff'">
      <path d="m2 2 20 20" />
      <path d="M9.88 9.88a3 3 0 1 0 4.24 4.24" />
      <path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68" />
      <path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61" />
    </g>

    <!-- LockKeyhole -->
    <g v-else-if="normalized === 'lockkeyhole' || normalized === 'lock'">
      <circle cx="12" cy="16" r="1" />
      <rect x="3" y="10" width="18" height="12" rx="2" />
      <path d="M7 10V7a5 5 0 0 1 10 0v3" />
    </g>

    <!-- Mail -->
    <g v-else-if="normalized === 'mail'">
      <rect width="20" height="16" x="2" y="4" rx="2" />
      <path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7" />
    </g>

    <!-- Pin -->
    <g v-else-if="normalized === 'pin'">
      <line x1="12" x2="12" y1="17" y2="22" />
      <path d="M5 17h14v-1.76a2 2 0 0 0-1.11-1.79l-1.78-.9A2 2 0 0 1 15 10.76V6h1a2 2 0 0 0 0-4H8a2 2 0 0 0 0 4h1v4.76a2 2 0 0 1-1.11 1.79l-1.78.9A2 2 0 0 0 5 15.24Z" />
    </g>

    <!-- Kanban -->
    <g v-else-if="normalized === 'kanban'">
      <path d="M6 5v11" />
      <path d="M12 5v6" />
      <path d="M18 5v14" />
    </g>

    <!-- Check -->
    <g v-else-if="normalized === 'check'">
      <path d="M20 6 9 17l-5-5" />
    </g>

    <!-- Filter -->
    <g v-else-if="normalized === 'filter'">
      <polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3" />
    </g>

    <!-- Download -->
    <g v-else-if="normalized === 'download'">
      <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
      <polyline points="7 10 12 15 17 10" />
      <line x1="12" x2="12" y1="15" y2="3" />
    </g>

    <!-- Fallback Sparkles -->
    <g v-else>
      <path d="m12 3-1.912 5.813a2 2 0 0 1-1.275 1.275L3 12l5.813 1.912a2 2 0 0 1 1.275 1.275L12 21l1.912-5.813a2 2 0 0 1 1.275-1.275L21 12l-5.813-1.912a2 2 0 0 1-1.275-1.275Z" />
    </g>
  </svg>
</template>
