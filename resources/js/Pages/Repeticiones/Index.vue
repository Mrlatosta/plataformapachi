<script setup>
// Pacientes que ya deben, o están por, repetir un estudio.
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { formatoFechaCorta } from '@/utils/captura';
import { telefonoWhatsApp } from '@/utils/envio';
import { coincide } from '@/utils/formato';

const props = defineProps({ filas: { type: Array, default: () => [] } });

const SITUACIONES = [['vencido', 'Ya les toca'], ['proximo', 'Próximos 30 días'], ['despues', 'Más adelante']];
const situacion = ref('vencido');
const busqueda = ref('');
const cuantos = (clave) => props.filas.filter((f) => f.situacion === clave).length;
const visibles = computed(() => props.filas
    .filter((f) => f.situacion === situacion.value && coincide(`${f.paciente} ${f.estudio} ${f.laboratorio ?? ''}`, busqueda.value))
    // Primero los que faltan por contactar
    .sort((a, b) => Number(!!a.contactado_at) - Number(!!b.contactado_at)));

const cuando = (dias) => {
    if (dias === 0) return 'Hoy';
    const n = Math.abs(dias);
    return `${dias < 0 ? 'Hace' : 'En'} ${n} ${n === 1 ? 'día' : 'días'}`;
};

const whatsapp = (f) => {
    const nombre = f.paciente.trim().split(/\s+/)[0].toLowerCase().replace(/^./, (c) => c.toUpperCase());
    const cuerpo = f.laboratorio
        ? `Hola, les escribimos de Laboratorio BIOLAB. A su paciente ${f.paciente} ya le toca repetir: ${f.estudio}.`
        : `Hola ${nombre}, te escribimos de Laboratorio BIOLAB. Ya te toca repetir tu estudio de ${f.estudio}. ¿Te ayudamos a agendar tu cita?`;
    return `https://wa.me/${telefonoWhatsApp(f.telefono)}?text=${encodeURIComponent(cuerpo)}`;
};
const marcar = (f, contactado) => router.patch(route('repeticiones.contactado', f.id), { contactado }, { preserveScroll: true, preserveState: true });
</script>

<template>
    <Head title="Repeticiones" />
    <AuthenticatedLayout>
        <template #header><h2 class="mb-0 text-xl font-semibold text-gray-800">Estudios por repetir</h2></template>

        <div class="mx-auto max-w-6xl space-y-4 px-4 py-8 sm:px-6 lg:px-8">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div class="inline-flex flex-wrap rounded-lg border border-gray-300 bg-white p-1" role="group" aria-label="Cuándo les toca">
                    <button v-for="[clave, texto] in SITUACIONES" :key="clave" type="button" :aria-pressed="situacion === clave"
                        class="rounded-md px-4 py-1.5 text-sm font-medium" :class="situacion === clave ? 'bg-emerald-700 text-white' : 'text-gray-700 hover:bg-gray-100'"
                        @click="situacion = clave">{{ texto }} ({{ cuantos(clave) }})</button>
                </div>
                <input v-model="busqueda" type="search" placeholder="Buscar paciente o estudio" aria-label="Buscar paciente o estudio" class="w-full rounded-lg border-gray-300 text-sm sm:w-72" />
            </div>

            <p v-if="!filas.length" class="rounded-xl border border-dashed border-gray-300 bg-white px-6 py-16 text-center text-gray-600">
                No hay recordatorios. Al capturar un estudio, elige «Repetir estudio» y el paciente aparecerá aquí cuando le toque.
            </p>
            <p v-else-if="!visibles.length" class="rounded-xl border border-dashed border-gray-300 bg-white px-6 py-12 text-center text-gray-600">Ningún paciente en este grupo.</p>

            <ul v-else class="divide-y divide-gray-100 rounded-xl border border-gray-200 bg-white pl-0 shadow-sm">
                <li v-for="f in visibles" :key="f.id" class="flex flex-col gap-3 px-5 py-4 lg:flex-row lg:items-center">
                    <div class="min-w-0 flex-1">
                        <Link v-if="f.paciente_id" :href="route('pacientes.historial', f.paciente_id)" class="font-semibold text-blue-700 hover:underline">{{ f.paciente }}</Link>
                        <span v-else class="font-semibold text-gray-900">{{ f.paciente }}</span>
                        <p class="mb-0 text-sm text-gray-800">{{ f.estudio }}</p>
                        <p class="mb-0 text-sm text-gray-600">Último: {{ formatoFechaCorta(f.ultima_toma) }} ({{ f.folio }})</p>
                    </div>
                    <div class="text-sm lg:w-36">
                        <p class="mb-0 font-semibold" :class="f.situacion === 'vencido' ? 'text-red-700' : 'text-gray-900'">{{ cuando(f.dias) }}</p>
                        <p class="mb-0 text-gray-600">{{ formatoFechaCorta(`${f.repetir_el}T00:00:00`) }}</p>
                    </div>
                    <div class="min-w-0 break-words text-sm lg:w-60">
                        <p v-if="f.laboratorio" class="mb-0 text-gray-600">Contacto de {{ f.laboratorio }}</p>
                        <a v-if="f.telefono" :href="`tel:${f.telefono}`" class="block text-blue-700 hover:underline">{{ f.telefono }}</a>
                        <a v-if="f.email" :href="`mailto:${f.email}`" class="block text-blue-700 hover:underline">{{ f.email }}</a>
                        <span v-if="!f.telefono && !f.email" class="text-gray-600">Sin datos de contacto</span>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 lg:w-64 lg:justify-end">
                        <a v-if="f.telefono" :href="whatsapp(f)" target="_blank" rel="noopener" class="rounded-lg bg-emerald-700 px-3 py-2 text-sm font-semibold text-white no-underline hover:bg-emerald-800">WhatsApp</a>
                        <button v-if="!f.contactado_at" type="button" class="rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-800 hover:bg-gray-50" @click="marcar(f, true)">Marcar contactado</button>
                        <button v-else type="button" class="rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-900 hover:bg-emerald-100" title="Quitar la marca" @click="marcar(f, false)">✓ Contactado {{ formatoFechaCorta(f.contactado_at) }}</button>
                    </div>
                </li>
            </ul>
            <p class="text-sm text-gray-600">Cuando el paciente vuelve a hacerse el estudio, sale solo de esta lista.</p>
        </div>
    </AuthenticatedLayout>
</template>
