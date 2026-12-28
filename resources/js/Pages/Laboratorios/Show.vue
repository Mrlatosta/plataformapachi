<script setup>
// Cuenta mensual y lista de precios de un laboratorio.
import { computed, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import FormularioLaboratorio from '@/Components/FormularioLaboratorio.vue';
import Interruptor from '@/Components/Captura/Interruptor.vue';
import { formatoFechaCorta } from '@/utils/captura';
import { coincide, moneda } from '@/utils/formato';

const props = defineProps({ laboratorio: Object, cuenta: Object, precios: Array });

const pestana = ref('cuenta');
const editando = ref(false);
const error = ref('');

// ----- Cuenta -----
const cambiarMes = (mes) => mes && router.get(route('laboratorios.show', props.laboratorio.id), { mes }, { only: ['cuenta'], preserveState: true, preserveScroll: true, replace: true });
const grupos = computed(() => [
    { titulo: `Órdenes de ${props.cuenta.mes_texto}`, ordenes: props.cuenta.ordenes, vacio: 'No hay órdenes de este laboratorio en el mes.' },
    ...(props.cuenta.anteriores.length ? [{ titulo: 'Pendientes de meses anteriores', ordenes: props.cuenta.anteriores }] : []),
]);

const cambiandoPago = ref(null);
const cambiarPago = (orden, pagado) => {
    if (!pagado && !confirm(`¿Marcar ${orden.folio} de ${orden.paciente} como no pagada? Se anula su pago de ${moneda(orden.abonado)}.`)) return;
    router.patch(route('laboratorios.pago', orden.id), { pagado }, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => { cambiandoPago.value = orden.id; error.value = ''; },
        onError: (e) => { error.value = Object.values(e)[0]; },
        onFinish: () => { cambiandoPago.value = null; },
    });
};

// ----- Precios: vacío = precio de BIOLAB -----
const propios = ref({});
const cargarPrecios = () => { propios.value = Object.fromEntries(props.precios.map((p) => [p.estudio_id, p.precio ?? ''])); };
watch(() => props.precios, cargarPrecios, { immediate: true });
const busqueda = ref('');
const soloPropios = ref(false);
const esPropio = (p) => propios.value[p.estudio_id] !== '' && propios.value[p.estudio_id] !== null;
const visibles = computed(() => props.precios.filter((p) => coincide(p.nombre, busqueda.value) && (!soloPropios.value || esPropio(p))));
const hayCambios = computed(() => props.precios.some((p) => String(p.precio ?? '') !== String(propios.value[p.estudio_id] ?? '')));
const guardando = ref(false);
const aviso = ref('');
const guardarPrecios = () => router.put(route('laboratorios.precios', props.laboratorio.id), {
    precios: props.precios.filter(esPropio).map((p) => ({ estudio_id: p.estudio_id, precio: propios.value[p.estudio_id] })),
}, {
    preserveScroll: true,
    preserveState: true,
    onStart: () => { guardando.value = true; error.value = ''; aviso.value = ''; },
    onSuccess: () => { aviso.value = 'Precios guardados. Se usan en las próximas capturas; las órdenes ya guardadas no cambian.'; },
    onError: (e) => { error.value = Object.values(e)[0]; },
    onFinish: () => { guardando.value = false; },
});
</script>

<template>
    <Head :title="laboratorio.nombre" />
    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <img v-if="laboratorio.logo_url" :src="laboratorio.logo_url" alt="" class="h-11 w-16 object-contain" />
                    <div>
                        <Link :href="route('laboratorios.index')" class="text-sm text-blue-700 hover:underline">← Laboratorios</Link>
                        <h2 class="mb-0 text-xl font-semibold text-gray-800">{{ laboratorio.nombre }}</h2>
                    </div>
                </div>
                <button type="button" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm text-gray-700 hover:bg-gray-50" @click="editando = true">Editar datos</button>
            </div>
        </template>

        <div class="mx-auto max-w-6xl space-y-5 px-4 py-6 sm:px-6 lg:px-8">
            <div class="flex gap-6 border-b border-gray-300" role="tablist">
                <button v-for="[clave, texto] in [['cuenta', 'Cuenta'], ['precios', 'Precios']]" :key="clave" type="button" role="tab" :aria-selected="pestana === clave"
                    class="-mb-px border-b-2 px-1 py-2.5 text-sm font-semibold" :class="pestana === clave ? 'border-emerald-700 text-emerald-800' : 'border-transparent text-gray-600 hover:text-gray-900'"
                    @click="pestana = clave">{{ texto }}</button>
            </div>
            <p v-if="error" role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ error }}</p>

            <template v-if="pestana === 'cuenta'">
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <label for="mes" class="mb-1 block text-sm font-medium text-gray-700">Mes</label>
                        <input id="mes" type="month" :value="cuenta.mes" class="rounded-lg border-gray-300 text-sm" @change="cambiarMes($event.target.value)" />
                    </div>
                    <a :href="route('laboratorios.estado-cuenta', { id: laboratorio.id, mes: cuenta.mes })" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white no-underline hover:bg-emerald-800">Descargar estado de cuenta</a>
                </div>

                <dl class="mb-0 grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-gray-200 bg-gray-200 lg:grid-cols-4">
                    <div v-for="[t, v, fuerte] in [['Total del mes', cuenta.total], ['Pagado del mes', cuenta.abonado], ['Pendiente de meses anteriores', cuenta.saldo_anterior], ['Saldo por pagar', cuenta.saldo_total, true]]" :key="t" class="bg-white px-5 py-4">
                        <dt class="text-sm font-normal text-gray-600">{{ t }}</dt>
                        <dd class="mb-0 text-xl font-bold tabular-nums" :class="fuerte && v > 0 ? 'text-amber-800' : 'text-gray-900'">{{ moneda(v) }}</dd>
                    </div>
                </dl>

                <section v-for="g in grupos" :key="g.titulo">
                    <h3 class="mb-2 text-base font-semibold text-gray-900">{{ g.titulo }}</h3>
                    <p v-if="!g.ordenes.length" class="rounded-xl border border-dashed border-gray-300 bg-white px-6 py-10 text-center text-gray-600">{{ g.vacio }}</p>
                    <div v-else class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
                        <table class="min-w-full text-sm">
                            <thead class="bg-gray-50 text-left text-gray-700">
                                <tr>
                                    <th scope="col" class="px-5 py-3 font-semibold">Paciente</th>
                                    <th scope="col" class="px-3 py-3 font-semibold">Estudios</th>
                                    <th scope="col" class="px-3 py-3 text-right font-semibold">Total</th>
                                    <th scope="col" class="px-5 py-3 font-semibold">Pago</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="o in g.ordenes" :key="o.id" class="align-top">
                                    <td class="px-5 py-3">
                                        <Link :href="route('reportes.show', o.id)" class="font-medium text-blue-700 hover:underline">{{ o.paciente }}</Link>
                                        <span class="block text-gray-600">{{ formatoFechaCorta(o.fecha) }} · {{ o.folio }}</span>
                                    </td>
                                    <td class="min-w-[16rem] px-3 py-3 text-gray-800">
                                        <div v-for="(e, i) in o.estudios" :key="i" class="flex justify-between gap-4"><span>{{ e.nombre }}</span><span class="tabular-nums">{{ moneda(e.precio) }}</span></div>
                                        <div v-if="o.monto_descuento > 0" class="flex justify-between gap-4 text-gray-600"><span>Descuento</span><span class="tabular-nums">-{{ moneda(o.monto_descuento) }}</span></div>
                                        <div v-if="o.iva > 0" class="flex justify-between gap-4 text-gray-600"><span>IVA</span><span class="tabular-nums">{{ moneda(o.iva) }}</span></div>
                                    </td>
                                    <td class="px-3 py-3 text-right font-semibold tabular-nums">{{ moneda(o.total) }}</td>
                                    <td class="px-5 py-3">
                                        <Interruptor :model-value="o.pagado" :disabled="cambiandoPago === o.id || o.total <= 0" :etiqueta="o.pagado ? 'Pagado' : 'No pagado'"
                                            :descripcion="o.pagado ? (o.pagado_at ? formatoFechaCorta(`${o.pagado_at}T00:00:00`) : '') : (o.abonado > 0 ? `Abonó ${moneda(o.abonado)}, debe ${moneda(o.saldo)}` : '')"
                                            @update:model-value="(v) => cambiarPago(o, v)" />
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </template>

            <template v-else>
                <p class="text-gray-700">Cada estudio se cobra al precio de BIOLAB. Escribe otro solo donde este laboratorio tenga un precio distinto; déjalo vacío para volver al normal.</p>
                <div class="flex flex-wrap items-center gap-4">
                    <input v-model="busqueda" type="search" placeholder="Buscar estudio" aria-label="Buscar estudio" class="w-full rounded-lg border-gray-300 text-sm sm:w-80" />
                    <label class="flex items-center gap-2 text-sm text-gray-700"><input v-model="soloPropios" type="checkbox" class="rounded border-gray-300 text-emerald-700" /> Solo con precio propio</label>
                </div>
                <p v-if="aviso && !hayCambios" role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ aviso }}</p>
                <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
                    <table class="min-w-full text-sm">
                        <thead class="bg-gray-50 text-left text-gray-700">
                            <tr>
                                <th scope="col" class="px-5 py-3 font-semibold">Estudio</th>
                                <th scope="col" class="px-3 py-3 text-right font-semibold">Precio BIOLAB</th>
                                <th scope="col" class="px-5 py-3 text-right font-semibold">Precio para este laboratorio</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="p in visibles" :key="p.estudio_id" :class="{ 'bg-emerald-50': esPropio(p) }">
                                <td class="px-5 py-2 text-gray-900">{{ p.nombre }}</td>
                                <td class="px-3 py-2 text-right tabular-nums text-gray-700">{{ moneda(p.precio_biolab) }}</td>
                                <td class="px-5 py-2 text-right">
                                    <input v-model="propios[p.estudio_id]" type="number" min="0" step="0.01" :placeholder="p.precio_biolab.toFixed(2)" :aria-label="`Precio de ${p.nombre}`"
                                        class="w-32 rounded-lg border-gray-300 py-1.5 text-right text-sm tabular-nums" />
                                </td>
                            </tr>
                            <tr v-if="!visibles.length"><td colspan="3" class="px-5 py-10 text-center text-gray-600">Ningún estudio coincide.</td></tr>
                        </tbody>
                    </table>
                </div>
                <div v-if="hayCambios" class="sticky bottom-4 flex items-center justify-end gap-3 rounded-xl border border-gray-200 bg-white px-5 py-3 shadow-lg">
                    <span class="mr-auto text-sm text-amber-800">Tienes precios sin guardar</span>
                    <button type="button" class="rounded-lg bg-gray-100 px-4 py-2 text-sm text-gray-700 hover:bg-gray-200" @click="cargarPrecios">Descartar</button>
                    <button type="button" :disabled="guardando" class="rounded-lg bg-emerald-700 px-5 py-2 text-sm font-semibold text-white hover:bg-emerald-800 disabled:opacity-50" @click="guardarPrecios">Guardar precios</button>
                </div>
            </template>
        </div>
        <FormularioLaboratorio v-if="editando" :laboratorio="laboratorio" @cerrar="editando = false" />
    </AuthenticatedLayout>
</template>
