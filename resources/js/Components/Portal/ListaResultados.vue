<script setup>
// Órdenes de un médico o de un laboratorio, con buscador. En celular son tarjetas.
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { formatoFechaCorta } from '@/utils/captura';

const props = defineProps({
    reportes: { type: Array, default: () => [] },
    rutaPdf: { type: String, required: true },
    // Solo el portal de médicos tiene historial del paciente
    rutaHistorial: { type: String, default: '' },
});

const sinAcentos = (t) => String(t ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
const busqueda = ref('');
const filtrados = computed(() => {
    const palabras = sinAcentos(busqueda.value).split(/\s+/).filter(Boolean);
    if (!palabras.length) return props.reportes;
    return props.reportes.filter((r) => {
        const texto = sinAcentos(`${r.folio} ${r.nombre_cliente} ${r.estudios.join(' ')}`);
        return palabras.every((p) => texto.includes(p));
    });
});
</script>

<template>
    <div>
        <label for="buscar-orden" class="sr-only">Buscar por paciente, folio o estudio</label>
        <input id="buscar-orden" v-model="busqueda" type="search" placeholder="Buscar por paciente, folio o estudio"
            class="mb-4 w-full rounded-xl border-gray-300 bg-white px-4 py-3 shadow-sm focus:border-biolab-cielo focus:ring-biolab-cielo" />

        <p v-if="!filtrados.length" class="rounded-xl border border-dashed border-gray-300 bg-white px-6 py-16 text-center text-gray-600">
            {{ busqueda ? 'Ninguna orden coincide con tu búsqueda.' : 'Todavía no hay órdenes a tu nombre.' }}
        </p>

        <ul v-else class="space-y-3 pl-0">
            <li v-for="r in filtrados" :key="r.id" class="flex flex-col gap-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:p-5">
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <h2 class="text-base font-semibold text-biolab-noche">{{ r.nombre_cliente }}</h2>
                        <span v-if="r.listo && !r.parcial" class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-semibold text-emerald-800">Listo</span>
                        <span v-else-if="r.listo" class="rounded-full bg-sky-100 px-2.5 py-0.5 text-xs font-semibold text-sky-800">Resultados parciales</span>
                        <span v-else class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-800">En proceso</span>
                    </div>
                    <p class="mb-0 mt-1 text-sm text-gray-600">{{ formatoFechaCorta(r.toma_muestra) }} · {{ r.folio }}</p>
                    <p class="mb-0 mt-1 text-sm text-gray-700">{{ r.estudios.join(', ') }}</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Link v-if="rutaHistorial" :href="route(rutaHistorial, r.id)"
                        class="rounded-lg border border-biolab-cielo px-4 py-2 text-sm font-semibold text-biolab-azul no-underline hover:bg-sky-50">
                        {{ r.visitas > 1 ? `Ver evolución (${r.visitas} órdenes)` : 'Ver resultados' }}
                    </Link>
                    <a v-if="r.listo" :href="route(rutaPdf, r.id)" target="_blank" rel="noopener"
                        class="rounded-lg bg-biolab-verde px-4 py-2 text-sm font-semibold text-white no-underline hover:brightness-95">
                        Abrir PDF
                    </a>
                </div>
            </li>
        </ul>
    </div>
</template>
