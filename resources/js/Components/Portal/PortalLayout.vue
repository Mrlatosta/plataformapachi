<script setup>
// Marco de los portales externos (médicos y laboratorios) con los colores de BIOLAB.
import { Link, router } from '@inertiajs/vue3';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';

const props = defineProps({
    portal: { type: String, required: true },
    nombre: { type: String, default: '' },
    rutaInicio: { type: String, required: true },
    rutaSalir: { type: String, required: true },
});

const salir = () => router.post(route(props.rutaSalir));
</script>

<template>
    <div class="min-h-screen bg-biolab-fondo">
        <header class="border-b-4 border-biolab-lima bg-biolab-azul text-white">
            <div class="mx-auto flex min-h-[4.5rem] max-w-6xl items-center justify-between gap-3 px-4 py-2 sm:px-6 lg:px-8">
                <Link :href="route(rutaInicio)" class="flex min-w-0 items-center gap-3 rounded-lg text-white no-underline focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-white p-1">
                        <ApplicationLogo />
                    </span>
                    <span class="min-w-0">
                        <span class="block text-lg font-bold leading-tight">BIOLAB</span>
                        <span class="block truncate text-sm text-sky-100">{{ portal }}</span>
                    </span>
                </Link>
                <div class="flex min-w-0 items-center gap-3">
                    <span class="hidden truncate text-sm font-medium sm:block">{{ nombre }}</span>
                    <button type="button" @click="salir"
                        class="shrink-0 rounded-lg border border-white/40 px-3 py-2 text-sm font-medium hover:bg-white/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
                        Salir
                    </button>
                </div>
            </div>
        </header>
        <main class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8">
            <slot />
        </main>
    </div>
</template>
