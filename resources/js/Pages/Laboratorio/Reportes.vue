<script setup>
import { Head } from '@inertiajs/vue3';
import PortalLayout from '@/Components/Portal/PortalLayout.vue';
import ListaResultados from '@/Components/Portal/ListaResultados.vue';

defineProps({ reportes: Array, laboratorioNombre: String });
</script>

<template>
    <Head title="Resultados" />
    <PortalLayout portal="Portal de Laboratorios" :nombre="laboratorioNombre" ruta-inicio="laboratorio.reportes" ruta-salir="laboratorio.logout">
        <h1 class="text-2xl font-bold text-biolab-noche">Resultados de tus pacientes</h1>
        <p class="mb-5 mt-1 text-gray-600">{{ reportes.length }} {{ reportes.length === 1 ? 'orden enviada' : 'órdenes enviadas' }} a BIOLAB.</p>
        <ListaResultados :reportes="reportes" ruta-pdf="laboratorio.reportes.pdf" />
    </PortalLayout>
</template>
