
<script setup>
import { ref } from 'vue';

const mensaje = ref('La conexión entre Laravel, Vue e Inertia funciona.');

</script>

<template>
    <main class="min-h-screen bg-slate-100 p-8 text-slate-900">
        <section class="mx-auto max-w-3xl rounded-xl bg-white p-8 shadow">
            <h1 class="text-3xl font-bold">
                Dataella
            </h1>

            <p class="mt-4 text-lg">
                {{ mensaje }}
            </p>

            <p class="mt-2 text-sm text-slate-500">
                Entorno local de desarrollo
            </p>
        </section>
    </main>
</template>
