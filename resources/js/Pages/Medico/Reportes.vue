<script setup>
import { Head } from '@inertiajs/vue3';
import PortalLayout from '@/Components/Portal/PortalLayout.vue';
import ListaResultados from '@/Components/Portal/ListaResultados.vue';

defineProps({ reportes: Array, medicoNombre: String });
</script>

<template>
    <Head title="Mis pacientes" />
    <PortalLayout portal="Portal de Médicos" :nombre="medicoNombre" ruta-inicio="medico.reportes" ruta-salir="medico.logout">
        <h1 class="text-2xl font-bold text-biolab-noche">Mis pacientes</h1>
        <p class="mb-5 mt-1 text-gray-600">{{ reportes.length }} {{ reportes.length === 1 ? 'orden' : 'órdenes' }}. Abre la evolución para comparar cada resultado con el anterior.</p>
        <ListaResultados :reportes="reportes" ruta-pdf="medico.reportes.pdf" ruta-historial="medico.historial" />
    </PortalLayout>
</template>
