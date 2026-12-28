<script setup>
// Todos los resultados del paciente en orden cronológico y su tendencia.
import { computed, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import PortalLayout from '@/Components/Portal/PortalLayout.vue';
import Tendencia from '@/Components/Portal/Tendencia.vue';
import { formatoFechaCorta } from '@/utils/captura';
import { flechaRango } from '@/utils/rangoReferencia';

const props = defineProps({ paciente: Object, evolucion: Object, medicoNombre: String });

const FILTROS = [
    ['empeoro', 'Empeoraron', 'border-red-300 bg-red-50 text-red-800'],
    ['mejoro', 'Mejoraron', 'border-emerald-300 bg-emerald-50 text-emerald-800'],
    ['mantuvo', 'Se mantuvieron', 'border-slate-300 bg-white text-slate-700'],
    ['cambio', 'Cambiaron, sin rango para comparar', 'border-sky-300 bg-sky-50 text-sky-800'],
    ['fuera_rango', 'Fuera de rango', 'border-amber-300 bg-amber-50 text-amber-900'],
];
const filtros = computed(() => FILTROS.filter(([clave]) => clave !== 'cambio' || props.evolucion.resumen.cambio));
const filtro = ref(null);
const alternar = (clave) => { filtro.value = filtro.value === clave ? null : clave; };

const estudios = computed(() => props.evolucion.estudios
    .map((e) => ({
        ...e,
        parametros: e.parametros.filter((p) => !filtro.value || (filtro.value === 'fuera_rango' ? p.fuera_rango : p.tendencia === filtro.value)),
    }))
    .filter((e) => e.parametros.length)
    // Solo las fechas en que se hizo ese estudio
    .map((e) => ({
        ...e,
        visitas: props.evolucion.visitas.filter((v) => e.parametros.some((p) => p.valores.some((x) => x.reporte_id === v.id))),
    })));

const valorDe = (parametro, visita) => parametro.valores.find((v) => v.reporte_id === visita.id);
const ultimo = (parametro) => parametro.valores[parametro.valores.length - 1];
const marca = (v) => (v.fuera_rango ? flechaRango(v.direccion_rango) || '*' : '');
</script>

<template>
    <Head :title="`Evolución de ${paciente.nombre_cliente}`" />
    <PortalLayout portal="Portal de Médicos" :nombre="medicoNombre" ruta-inicio="medico.reportes" ruta-salir="medico.logout">
        <Link :href="route('medico.reportes')" class="text-sm font-medium text-biolab-cielo hover:underline">← Mis pacientes</Link>
        <h1 class="mt-2 text-2xl font-bold text-biolab-noche">{{ paciente.nombre_cliente }}</h1>
        <p class="mt-1 text-gray-600">
            <template v-if="paciente.edad !== null">{{ paciente.edad }} años · </template>{{ paciente.sexo }}
            · {{ evolucion.visitas.length }} {{ evolucion.visitas.length === 1 ? 'orden con resultados' : 'órdenes con resultados' }}
        </p>

        <p v-if="!evolucion.visitas.length" class="mt-6 rounded-xl border border-dashed border-gray-300 bg-white px-6 py-16 text-center text-gray-600">
            Los resultados de este paciente todavía están en proceso.
        </p>

        <template v-else>
            <div class="mt-6 flex flex-wrap gap-3" role="group" aria-label="Filtrar parámetros">
                <button v-for="[clave, etiqueta, clases] in filtros" :key="clave" type="button" :aria-pressed="filtro === clave" @click="alternar(clave)"
                    class="flex min-w-[8.5rem] items-baseline gap-2 rounded-xl border px-4 py-3 text-left focus:outline-none focus-visible:ring-2 focus-visible:ring-biolab-cielo"
                    :class="[clases, filtro === clave ? 'ring-2 ring-biolab-azul' : '']">
                    <span class="text-2xl font-bold tabular-nums">{{ evolucion.resumen[clave] }}</span>
                    <span class="text-sm">{{ etiqueta }}</span>
                </button>
            </div>
            <p class="mt-3 text-sm text-gray-600">
                «Mejoró» es que el valor entró o se acercó a su rango de referencia; «empeoró», que salió o se alejó. La flecha y el % comparan con el resultado anterior.
            </p>

            <p v-if="!estudios.length" class="mt-6 rounded-xl border border-gray-200 bg-white px-6 py-10 text-center text-gray-600">Ningún parámetro en este grupo.</p>

            <section v-for="estudio in estudios" :key="estudio.nombre" class="mt-6 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <h2 class="bg-biolab-azul px-5 py-3 text-base font-semibold text-white">{{ estudio.nombre }}</h2>
                <div class="relative overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="border-b border-gray-200 bg-slate-50 text-left text-gray-700">
                            <tr>
                                <th scope="col" class="px-5 py-2.5 font-semibold">Parámetro</th>
                                <th v-for="v in estudio.visitas" :key="v.id" scope="col" class="whitespace-nowrap px-3 py-2.5 font-semibold">{{ formatoFechaCorta(v.fecha) }}</th>
                                <th scope="col" class="px-3 py-2.5 font-semibold">Tendencia</th>
                                <th scope="col" class="px-5 py-2.5 font-semibold">Referencia</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="(p, i) in estudio.parametros" :key="i" class="align-top">
                                <th scope="row" class="px-5 py-3 text-left font-medium text-gray-900">
                                    {{ p.nombre }}<span v-if="p.unidad" class="block text-xs font-normal text-gray-600">{{ p.unidad }}</span>
                                </th>
                                <td v-for="v in estudio.visitas" :key="v.id" class="px-3 py-3 tabular-nums">
                                    <span v-if="valorDe(p, v)" :class="valorDe(p, v).fuera_rango ? 'rounded bg-red-50 px-1.5 py-0.5 font-semibold text-red-700' : 'text-gray-900'">
                                        {{ valorDe(p, v).resultado }} {{ marca(valorDe(p, v)) }}<span v-if="valorDe(p, v).fuera_rango" class="sr-only"> fuera de rango</span>
                                    </span>
                                    <span v-else class="text-gray-400" aria-label="Sin resultado">—</span>
                                </td>
                                <td class="px-3 py-3"><Tendencia :valor="ultimo(p)" /></td>
                                <td class="max-w-[16rem] px-5 py-3 text-gray-600">{{ p.referencia || '—' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="mt-8">
                <h2 class="text-lg font-semibold text-biolab-noche">Órdenes</h2>
                <ul class="mt-3 pl-0 divide-y divide-gray-100 rounded-xl border border-gray-200 bg-white">
                    <li v-for="v in evolucion.visitas" :key="v.id" class="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
                        <div class="min-w-0 text-sm">
                            <p class="mb-0 font-medium text-gray-900">{{ formatoFechaCorta(v.fecha) }} · {{ v.folio }}</p>
                            <p class="mb-0 text-gray-600">{{ v.estudios.join(', ') }}</p>
                        </div>
                        <a :href="route('medico.reportes.pdf', v.id)" target="_blank" rel="noopener" class="rounded-lg bg-biolab-verde px-4 py-2 text-sm font-semibold text-white no-underline hover:brightness-95">Abrir PDF</a>
                    </li>
                </ul>
            </section>
        </template>
    </PortalLayout>
</template>
