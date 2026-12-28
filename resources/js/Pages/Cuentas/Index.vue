<script setup>
// Pacientes que deben uno o más tickets.
import { computed, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { formatoFechaCorta } from '@/utils/captura';
import { coincide, moneda } from '@/utils/formato';

const props = defineProps({ pacientes: { type: Array, default: () => [] } });

const busqueda = ref('');
const visibles = computed(() => props.pacientes.filter((p) => coincide(`${p.nombre} ${p.telefono ?? ''}`, busqueda.value)));
const total = computed(() => props.pacientes.reduce((n, p) => n + p.saldo, 0));
</script>

<template>
    <Head title="Cuentas por cobrar" />
    <AuthenticatedLayout>
        <template #header><h2 class="mb-0 text-xl font-semibold text-gray-800">Cuentas por cobrar</h2></template>

        <div class="mx-auto max-w-5xl space-y-4 px-4 py-8 sm:px-6 lg:px-8">
            <p v-if="!pacientes.length" class="rounded-xl border border-dashed border-gray-300 bg-white px-6 py-16 text-center text-gray-600">
                Ningún paciente debe. Al capturar una orden que no se pagó completa, marca «Queda a deber» y aparecerá aquí.
            </p>
            <template v-else>
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <p class="mb-0 text-gray-700">{{ pacientes.length }} {{ pacientes.length === 1 ? 'paciente debe' : 'pacientes deben' }} <strong class="text-gray-900">{{ moneda(total) }}</strong></p>
                    <input v-model="busqueda" type="search" placeholder="Buscar paciente" aria-label="Buscar paciente" class="w-full rounded-lg border-gray-300 text-sm sm:w-72" />
                </div>
                <div class="relative overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-left text-gray-700">
                            <tr>
                                <th scope="col" class="px-4 py-3 font-semibold">Paciente</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Debe desde</th>
                                <th scope="col" class="px-4 py-3 text-right font-semibold">Tickets</th>
                                <th scope="col" class="px-4 py-3 text-right font-semibold">Saldo</th>
                                <th scope="col" class="px-4 py-3"><span class="sr-only">Acciones</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="p in visibles" :key="p.paciente_id">
                                <td class="px-4 py-3">
                                    <span class="block font-medium text-gray-900">{{ p.nombre }}</span>
                                    <a v-if="p.telefono" :href="`tel:${p.telefono}`" class="text-gray-600">{{ p.telefono }}</a>
                                    <span v-else class="text-gray-500">Sin teléfono</span>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-gray-700">{{ formatoFechaCorta(p.desde) }}</td>
                                <td class="px-4 py-3 text-right tabular-nums text-gray-700">{{ p.tickets }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums text-amber-800">{{ moneda(p.saldo) }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    <Link :href="route('cuentas.show', p.paciente_id)" class="font-medium text-emerald-800">Ver cuenta</Link>
                                </td>
                            </tr>
                            <tr v-if="!visibles.length"><td colspan="5" class="px-4 py-8 text-center text-gray-600">Ningún paciente coincide.</td></tr>
                        </tbody>
                    </table>
                </div>
            </template>
        </div>
    </AuthenticatedLayout>
</template>
