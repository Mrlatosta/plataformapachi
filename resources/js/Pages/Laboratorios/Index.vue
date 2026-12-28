<script setup>
// Maquila: laboratorios clientes y cuánto debe cada uno.
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import FormularioLaboratorio from '@/Components/FormularioLaboratorio.vue';
import { moneda } from '@/utils/formato';

const props = defineProps({ laboratorios: { type: Array, default: () => [] } });

const editando = ref(undefined); // undefined = cerrado, null = nuevo
const error = ref('');
const saldoTotal = computed(() => props.laboratorios.reduce((s, l) => s + l.saldo, 0));

const eliminar = (l) => {
    if (!confirm(`¿Eliminar «${l.nombre}»?`)) return;
    router.delete(route('laboratorios.destroy', l.id), {
        preserveScroll: true,
        onStart: () => { error.value = ''; },
        onError: (e) => { error.value = Object.values(e)[0]; },
    });
};
</script>

<template>
    <Head title="Laboratorios" />
    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="mb-0 text-xl font-semibold text-gray-800">Laboratorios (maquila)</h2>
                <button type="button" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800" @click="editando = null">Nuevo laboratorio</button>
            </div>
        </template>

        <div class="mx-auto max-w-6xl space-y-4 px-4 py-8 sm:px-6 lg:px-8">
            <p v-if="error" role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ error }}</p>
            <p v-if="laboratorios.length" class="text-gray-700">Saldo pendiente entre todos: <strong class="text-gray-900">{{ moneda(saldoTotal) }}</strong></p>

            <p v-if="!laboratorios.length" class="rounded-xl border border-dashed border-gray-300 bg-white px-6 py-16 text-center text-gray-600">
                Todavía no hay laboratorios. Da de alta el primero para asignarle pacientes al capturar.
            </p>
            <div v-else class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50 text-left text-gray-700">
                        <tr>
                            <th scope="col" class="px-5 py-3 font-semibold">Laboratorio</th>
                            <th scope="col" class="px-5 py-3 font-semibold">Contacto</th>
                            <th scope="col" class="px-5 py-3 font-semibold">Portal</th>
                            <th scope="col" class="px-5 py-3 text-right font-semibold">Pacientes enviados</th>
                            <th scope="col" class="px-5 py-3 text-right font-semibold">Saldo pendiente</th>
                            <th scope="col" class="px-5 py-3"><span class="sr-only">Acciones</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr v-for="l in laboratorios" :key="l.id">
                            <td class="px-5 py-3">
                                <div class="flex items-center gap-3">
                                    <img v-if="l.logo_url" :src="l.logo_url" alt="" class="h-10 w-14 object-contain" />
                                    <div>
                                        <Link :href="route('laboratorios.show', l.id)" class="font-semibold text-blue-700 hover:underline">{{ l.nombre }}</Link>
                                        <span v-if="!l.activo" class="ml-2 rounded-full bg-gray-200 px-2 py-0.5 text-xs text-gray-700">Inactivo</span>
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-3 text-gray-700">{{ l.contacto || '—' }}<span v-if="l.telefono" class="block text-gray-600">{{ l.telefono }}</span></td>
                            <td class="px-5 py-3 text-gray-700">{{ l.usuario || 'Sin acceso' }}</td>
                            <td class="px-5 py-3 text-right tabular-nums">{{ l.ordenes }}</td>
                            <td class="px-5 py-3 text-right font-semibold tabular-nums" :class="l.saldo > 0 ? 'text-amber-800' : 'text-gray-600'">{{ moneda(l.saldo) }}</td>
                            <td class="whitespace-nowrap px-5 py-3 text-right">
                                <Link :href="route('laboratorios.show', l.id)" class="font-medium text-blue-700 hover:underline">Ver cuenta</Link>
                                <button type="button" class="ml-4 font-medium text-gray-700 hover:underline" @click="editando = l">Editar</button>
                                <button v-if="!l.ordenes" type="button" class="ml-4 font-medium text-red-700 hover:underline" @click="eliminar(l)">Eliminar</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <FormularioLaboratorio v-if="editando !== undefined" :laboratorio="editando" @cerrar="editando = undefined" />
    </AuthenticatedLayout>
</template>
