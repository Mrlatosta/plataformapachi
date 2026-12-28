<script setup>
// Inventario de reactivos: existencias, movimientos y gasto aproximado por estudio.
import { computed, reactive, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import VentanaModal from '@/Components/VentanaModal.vue';
import Interruptor from '@/Components/Captura/Interruptor.vue';
import { formatoFechaCorta, formatoFechaHora } from '@/utils/captura';
import { cantidad, coincide, moneda } from '@/utils/formato';

const props = defineProps({ insumos: Array, movimientos: Array, estudios: Array, estimado: Object });

const PESTANAS = [['existencias', 'Existencias'], ['movimientos', 'Movimientos'], ['gasto', 'Gasto por estudio'], ['estimado', 'Consumo estimado']];
const pestana = ref('existencias');
const CAMPO = 'w-full rounded-lg border-gray-300 px-3 py-2 text-sm focus:border-emerald-600 focus:ring-emerald-600';
const dia = (f) => formatoFechaCorta(`${f}T00:00:00`);

// ----- Existencias -----
const busqueda = ref('');
const soloAlertas = ref(false);
const alertas = computed(() => props.insumos.filter((i) => i.activo && (i.bajo_minimo || i.por_caducar)));
const visibles = computed(() => (soloAlertas.value ? alertas.value : props.insumos).filter((i) => coincide(i.nombre, busqueda.value)));
const textoCaducidad = (i) => {
    if (i.dias_caducidad < 0) return 'Caducado';
    if (i.dias_caducidad === 0) return 'Caduca hoy';
    return `Caduca en ${i.dias_caducidad} ${i.dias_caducidad === 1 ? 'día' : 'días'}`;
};

const formInsumo = useForm({ nombre: '', unidad: '', stock_minimo: 0, costo_unitario: 0, cadena_frio: false, activo: true, notas: '' });
const insumoAbierto = ref(undefined); // undefined = cerrado, null = nuevo
const abrirInsumo = (i) => {
    formInsumo.clearErrors();
    Object.assign(formInsumo, i
        ? { nombre: i.nombre, unidad: i.unidad, stock_minimo: i.stock_minimo, costo_unitario: i.costo_unitario, cadena_frio: i.cadena_frio, activo: i.activo, notas: i.notas ?? '' }
        : { nombre: '', unidad: '', stock_minimo: 0, costo_unitario: 0, cadena_frio: false, activo: true, notas: '' });
    insumoAbierto.value = i;
};
const guardarInsumo = () => {
    const opciones = { preserveScroll: true, onSuccess: () => { insumoAbierto.value = undefined; } };
    if (insumoAbierto.value) formInsumo.put(route('inventario.update', insumoAbierto.value.id), opciones);
    else formInsumo.post(route('inventario.store'), opciones);
};

const formMov = useForm({ tipo: 'entrada', cantidad: '', lote: '', caducidad: '', motivo: '' });
const insumoMov = ref(null);
const abrirMovimiento = (i, tipo) => {
    formMov.clearErrors();
    Object.assign(formMov, { tipo, cantidad: '', lote: '', caducidad: '', motivo: '' });
    insumoMov.value = i;
};
const TITULOS = { entrada: 'Registrar entrada', salida: 'Registrar salida', ajuste: 'Ajustar por conteo' };
const guardarMovimiento = () => formMov.post(route('inventario.movimiento', insumoMov.value.id), { preserveScroll: true, onSuccess: () => { insumoMov.value = null; } });

// ----- Gasto por estudio -----
const busquedaEstudio = ref('');
const soloConGasto = ref(false);
const estudiosVisibles = computed(() => props.estudios.filter((e) => coincide(e.nombre, busquedaEstudio.value) && (!soloConGasto.value || e.insumos.length)));
const porId = computed(() => Object.fromEntries(props.insumos.map((i) => [i.id, i])));
const costo = (filas) => filas.reduce((s, f) => s + (Number(f.cantidad) || 0) * (porId.value[f.insumo_id]?.costo_unitario || 0), 0);
const textoGasto = (e) => e.insumos.map((f) => `${cantidad(f.cantidad)} ${porId.value[f.insumo_id]?.unidad ?? ''} de ${porId.value[f.insumo_id]?.nombre ?? ''}`).join(', ');

const estudioAbierto = ref(null);
const formGasto = useForm({ insumos: [] });
const abrirGasto = (e) => {
    formGasto.clearErrors();
    formGasto.insumos = e.insumos.length ? e.insumos.map((f) => ({ ...f })) : [{ insumo_id: null, cantidad: '' }];
    estudioAbierto.value = e;
};
const elegibles = (fila) => props.insumos.filter((i) => i.activo || i.id === fila.insumo_id);
const guardarGasto = () => formGasto
    .transform((d) => ({ insumos: d.insumos.filter((f) => f.insumo_id || f.cantidad !== '') }))
    .put(route('inventario.gasto', estudioAbierto.value.id), { preserveScroll: true, onSuccess: () => { estudioAbierto.value = null; } });

// ----- Consumo estimado -----
const periodo = reactive({ desde: '', hasta: '' });
watch(() => props.estimado, (e) => { periodo.desde = e.desde; periodo.hasta = e.hasta; }, { immediate: true });
const errorPeriodo = ref('');
const consultar = () => router.get(route('inventario.index'), { ...periodo }, {
    only: ['estimado'], preserveState: true, preserveScroll: true, replace: true,
    onStart: () => { errorPeriodo.value = ''; },
    onError: (e) => { errorPeriodo.value = Object.values(e)[0]; },
});
const costoEstimado = computed(() => props.estimado.filas.reduce((s, f) => s + f.costo_estimado, 0));
</script>

<template>
    <Head title="Inventario" />
    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="mb-0 text-xl font-semibold text-gray-800">Inventario</h2>
                <button type="button" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800" @click="abrirInsumo(null)">Nuevo insumo</button>
            </div>
        </template>

        <div class="mx-auto max-w-6xl space-y-5 px-4 py-6 sm:px-6 lg:px-8">
            <div class="flex gap-6 overflow-x-auto border-b border-gray-300" role="tablist">
                <button v-for="[clave, texto] in PESTANAS" :key="clave" type="button" role="tab" :aria-selected="pestana === clave"
                    class="whitespace-nowrap border-b-2 px-1 py-2.5 text-sm font-semibold" :class="pestana === clave ? 'border-emerald-700 text-emerald-800' : 'border-transparent text-gray-600 hover:text-gray-900'"
                    @click="pestana = clave">{{ texto }}</button>
            </div>

            <!-- Existencias -->
            <template v-if="pestana === 'existencias'">
                <p v-if="!insumos.length" class="rounded-xl border border-dashed border-gray-300 bg-white px-6 py-16 text-center text-gray-600">Todavía no hay insumos. Agrega el primero y registra su entrada.</p>
                <template v-else>
                    <div class="flex flex-wrap items-center gap-4">
                        <input v-model="busqueda" type="search" placeholder="Buscar insumo" aria-label="Buscar insumo" class="w-full rounded-lg border-gray-300 text-sm sm:w-80" />
                        <label class="flex items-center gap-2 text-sm text-gray-700"><input v-model="soloAlertas" type="checkbox" class="rounded border-gray-300 text-emerald-700" /> Solo con alerta ({{ alertas.length }})</label>
                    </div>
                    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
                        <table class="min-w-full text-sm">
                            <thead class="bg-gray-50 text-left text-gray-700">
                                <tr>
                                    <th scope="col" class="px-5 py-3 font-semibold">Insumo</th>
                                    <th scope="col" class="px-3 py-3 text-right font-semibold">Existencia</th>
                                    <th scope="col" class="px-3 py-3 text-right font-semibold">Mínimo</th>
                                    <th scope="col" class="px-3 py-3 font-semibold">Próxima caducidad</th>
                                    <th scope="col" class="px-3 py-3 text-right font-semibold">Costo unitario</th>
                                    <th scope="col" class="px-5 py-3"><span class="sr-only">Acciones</span></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="i in visibles" :key="i.id" class="align-top">
                                    <td class="px-5 py-3">
                                        <span class="font-semibold text-gray-900">{{ i.nombre }}</span>
                                        <span v-if="i.cadena_frio" class="ml-2 whitespace-nowrap rounded-full bg-sky-100 px-2 py-0.5 text-xs text-sky-900">Cadena de frío</span>
                                        <span v-if="!i.activo" class="ml-2 rounded-full bg-gray-200 px-2 py-0.5 text-xs text-gray-700">Inactivo</span>
                                        <span v-if="i.notas" class="block text-gray-600">{{ i.notas }}</span>
                                    </td>
                                    <td class="px-3 py-3 text-right tabular-nums">
                                        <span class="whitespace-nowrap font-semibold" :class="i.bajo_minimo ? 'text-red-700' : 'text-gray-900'">{{ cantidad(i.existencia) }} {{ i.unidad }}</span>
                                        <span v-if="i.bajo_minimo" class="block text-xs font-semibold text-red-700">{{ i.existencia <= 0 ? 'Agotado' : 'Hay que pedir' }}</span>
                                    </td>
                                    <td class="px-3 py-3 text-right tabular-nums text-gray-700">{{ cantidad(i.stock_minimo) }}</td>
                                    <td class="px-3 py-3 text-gray-700">
                                        <template v-if="i.caducidad">{{ dia(i.caducidad) }}<span v-if="i.lote" class="text-gray-600"> · lote {{ i.lote }}</span>
                                            <span v-if="i.por_caducar" class="block text-xs font-semibold" :class="i.dias_caducidad < 0 ? 'text-red-700' : 'text-amber-800'">{{ textoCaducidad(i) }}</span>
                                        </template>
                                        <template v-else>—</template>
                                    </td>
                                    <td class="px-3 py-3 text-right tabular-nums text-gray-700">{{ moneda(i.costo_unitario) }}</td>
                                    <td class="whitespace-nowrap px-5 py-3 text-right font-medium">
                                        <button type="button" class="text-emerald-800 hover:underline" @click="abrirMovimiento(i, 'entrada')">Entrada</button>
                                        <button type="button" class="ml-3 text-emerald-800 hover:underline" @click="abrirMovimiento(i, 'salida')">Salida</button>
                                        <button type="button" class="ml-3 text-gray-700 hover:underline" @click="abrirMovimiento(i, 'ajuste')">Ajustar</button>
                                        <button type="button" class="ml-3 text-gray-700 hover:underline" @click="abrirInsumo(i)">Editar</button>
                                    </td>
                                </tr>
                                <tr v-if="!visibles.length"><td colspan="6" class="px-5 py-10 text-center text-gray-600">Ningún insumo coincide.</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <p class="text-sm text-gray-600">La próxima caducidad supone que se gasta primero lo que caduca primero.</p>
                </template>
            </template>

            <!-- Movimientos -->
            <template v-else-if="pestana === 'movimientos'">
                <p v-if="!movimientos.length" class="rounded-xl border border-dashed border-gray-300 bg-white px-6 py-16 text-center text-gray-600">Aquí aparecerán las entradas, salidas y ajustes.</p>
                <div v-else class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
                    <table class="min-w-full text-sm">
                        <caption class="caption-top px-5 text-sm text-gray-600">Últimos 100 movimientos</caption>
                        <thead class="bg-gray-50 text-left text-gray-700"><tr>
                            <th v-for="t in ['Fecha', 'Insumo', 'Movimiento', 'Cantidad', 'Lote y caducidad', 'Motivo', 'Registró']" :key="t" scope="col" class="px-4 py-3 font-semibold">{{ t }}</th>
                        </tr></thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="m in movimientos" :key="m.id">
                                <td class="whitespace-nowrap px-4 py-2.5 text-gray-700">{{ formatoFechaHora(m.fecha) }}</td>
                                <td class="px-4 py-2.5 font-medium text-gray-900">{{ m.insumo }}</td>
                                <td class="px-4 py-2.5 capitalize">{{ m.tipo }}</td>
                                <td class="whitespace-nowrap px-4 py-2.5 font-semibold tabular-nums" :class="m.cantidad > 0 ? 'text-emerald-800' : 'text-red-700'">{{ m.cantidad > 0 ? '+' : '' }}{{ cantidad(m.cantidad) }} {{ m.unidad }}</td>
                                <td class="px-4 py-2.5 text-gray-700">{{ [m.lote, m.caducidad && dia(m.caducidad)].filter(Boolean).join(' · ') || '—' }}</td>
                                <td class="px-4 py-2.5 text-gray-700">{{ m.motivo || '—' }}</td>
                                <td class="px-4 py-2.5 text-gray-700">{{ m.usuario || '—' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>

            <!-- Gasto por estudio -->
            <template v-else-if="pestana === 'gasto'">
                <p class="text-gray-700">Define qué insumos usa cada estudio y cuánto, aproximadamente. Sirve para calcular su costo y el consumo estimado; capturar un estudio no descuenta existencias.</p>
                <div class="flex flex-wrap items-center gap-4">
                    <input v-model="busquedaEstudio" type="search" placeholder="Buscar estudio" aria-label="Buscar estudio" class="w-full rounded-lg border-gray-300 text-sm sm:w-80" />
                    <label class="flex items-center gap-2 text-sm text-gray-700"><input v-model="soloConGasto" type="checkbox" class="rounded border-gray-300 text-emerald-700" /> Solo los ya definidos</label>
                </div>
                <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
                    <table class="min-w-full text-sm">
                        <thead class="bg-gray-50 text-left text-gray-700"><tr>
                            <th scope="col" class="px-5 py-3 font-semibold">Estudio</th><th scope="col" class="px-3 py-3 font-semibold">Gasta</th>
                            <th scope="col" class="px-3 py-3 text-right font-semibold">Costo aproximado</th><th scope="col" class="px-5 py-3"><span class="sr-only">Acciones</span></th>
                        </tr></thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="e in estudiosVisibles" :key="e.id">
                                <td class="px-5 py-2.5 font-medium text-gray-900">{{ e.nombre }}</td>
                                <td class="px-3 py-2.5 text-gray-700">{{ textoGasto(e) || 'Sin definir' }}</td>
                                <td class="px-3 py-2.5 text-right tabular-nums">{{ e.insumos.length ? moneda(costo(e.insumos)) : '—' }}</td>
                                <td class="px-5 py-2.5 text-right"><button type="button" class="font-medium text-emerald-800 hover:underline disabled:text-gray-400" :disabled="!insumos.length" @click="abrirGasto(e)">{{ e.insumos.length ? 'Editar' : 'Definir' }}</button></td>
                            </tr>
                            <tr v-if="!estudiosVisibles.length"><td colspan="4" class="px-5 py-10 text-center text-gray-600">Ningún estudio coincide.</td></tr>
                        </tbody>
                    </table>
                </div>
            </template>

            <!-- Consumo estimado -->
            <template v-else>
                <p class="text-gray-700">Compara lo que debió gastarse, según los estudios realizados, con las salidas que se registraron.</p>
                <form class="flex flex-wrap items-end gap-3" @submit.prevent="consultar">
                    <div><label for="desde" class="mb-1 block text-sm font-medium text-gray-700">Desde</label><input id="desde" v-model="periodo.desde" type="date" class="rounded-lg border-gray-300 text-sm" /></div>
                    <div><label for="hasta" class="mb-1 block text-sm font-medium text-gray-700">Hasta</label><input id="hasta" v-model="periodo.hasta" type="date" class="rounded-lg border-gray-300 text-sm" /></div>
                    <button type="submit" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-800 hover:bg-gray-50">Consultar</button>
                </form>
                <p v-if="errorPeriodo" role="alert" class="text-sm text-red-700">{{ errorPeriodo }}</p>
                <p v-if="!estimado.filas.length" class="rounded-xl border border-dashed border-gray-300 bg-white px-6 py-12 text-center text-gray-600">No hay consumo en estas fechas, o falta definir el gasto por estudio.</p>
                <div v-else class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
                    <table class="min-w-full text-sm">
                        <thead class="bg-gray-50 text-right text-gray-700"><tr>
                            <th scope="col" class="px-5 py-3 text-left font-semibold">Insumo</th><th scope="col" class="px-3 py-3 font-semibold">Estudios</th><th scope="col" class="px-3 py-3 font-semibold">Consumo estimado</th>
                            <th scope="col" class="px-3 py-3 font-semibold">Salidas registradas</th><th scope="col" class="px-3 py-3 font-semibold">Diferencia</th><th scope="col" class="px-5 py-3 font-semibold">Costo estimado</th>
                        </tr></thead>
                        <tbody class="divide-y divide-gray-100 text-right tabular-nums">
                            <tr v-for="f in estimado.filas" :key="f.id">
                                <td class="px-5 py-2.5 text-left font-medium text-gray-900">{{ f.nombre }}</td><td class="px-3 py-2.5">{{ f.pruebas }}</td>
                                <td class="px-3 py-2.5">{{ cantidad(f.estimado) }} {{ f.unidad }}</td><td class="px-3 py-2.5">{{ cantidad(f.salidas) }} {{ f.unidad }}</td>
                                <td class="px-3 py-2.5 font-semibold" :class="f.diferencia > 0 ? 'text-red-700' : 'text-gray-900'">{{ f.diferencia > 0 ? '+' : '' }}{{ cantidad(f.diferencia) }}</td>
                                <td class="px-5 py-2.5">{{ moneda(f.costo_estimado) }}</td>
                            </tr>
                        </tbody>
                        <tfoot class="border-t border-gray-300 text-right font-semibold"><tr><td colspan="5" class="px-5 py-3">Total estimado</td><td class="px-5 py-3 tabular-nums">{{ moneda(costoEstimado) }}</td></tr></tfoot>
                    </table>
                </div>
                <p class="text-sm text-gray-600">Diferencia positiva: salió más de lo que explican los estudios (posible merma). Negativa: faltan salidas por registrar.</p>
            </template>
        </div>

        <!-- Insumo -->
        <VentanaModal v-if="insumoAbierto !== undefined" :titulo="insumoAbierto ? 'Editar insumo' : 'Nuevo insumo'" @cerrar="insumoAbierto = undefined">
            <form @submit.prevent="guardarInsumo">
                <div class="space-y-4 p-6">
                    <p v-if="formInsumo.hasErrors" role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ Object.values(formInsumo.errors)[0] }}</p>
                    <div><label for="ins-nombre" class="mb-1 block text-sm font-medium text-gray-700">Nombre</label><input id="ins-nombre" v-model="formInsumo.nombre" type="text" required :class="CAMPO" /></div>
                    <div class="grid gap-4 sm:grid-cols-3">
                        <div><label for="ins-unidad" class="mb-1 block text-sm font-medium text-gray-700">Unidad</label><input id="ins-unidad" v-model="formInsumo.unidad" type="text" list="unidades" required placeholder="pieza, ml…" :class="CAMPO" /></div>
                        <div><label for="ins-minimo" class="mb-1 block text-sm font-medium text-gray-700">Stock mínimo</label><input id="ins-minimo" v-model="formInsumo.stock_minimo" type="number" min="0" step="any" required :class="CAMPO" /></div>
                        <div><label for="ins-costo" class="mb-1 block text-sm font-medium text-gray-700">Costo por unidad</label><input id="ins-costo" v-model="formInsumo.costo_unitario" type="number" min="0" step="any" required :class="CAMPO" /></div>
                    </div>
                    <datalist id="unidades"><option v-for="u in ['pieza', 'prueba', 'ml', 'caja', 'frasco', 'tira']" :key="u" :value="u" /></datalist>
                    <div><label for="ins-notas" class="mb-1 block text-sm font-medium text-gray-700">Notas</label><input id="ins-notas" v-model="formInsumo.notas" type="text" placeholder="Proveedor, marca…" :class="CAMPO" /></div>
                    <div class="flex flex-wrap gap-6"><Interruptor v-model="formInsumo.cadena_frio" etiqueta="Cadena de frío" /><Interruptor v-model="formInsumo.activo" etiqueta="Activo" /></div>
                </div>
                <div class="flex justify-end gap-3 border-t border-gray-200 px-6 py-4">
                    <button type="button" class="rounded-lg bg-gray-100 px-4 py-2 text-sm text-gray-700 hover:bg-gray-200" @click="insumoAbierto = undefined">Cancelar</button>
                    <button type="submit" :disabled="formInsumo.processing" class="rounded-lg bg-emerald-700 px-5 py-2 text-sm font-semibold text-white hover:bg-emerald-800 disabled:opacity-50">Guardar</button>
                </div>
            </form>
        </VentanaModal>

        <!-- Movimiento -->
        <VentanaModal v-if="insumoMov" :titulo="`${TITULOS[formMov.tipo]}: ${insumoMov.nombre}`" @cerrar="insumoMov = null">
            <form @submit.prevent="guardarMovimiento">
                <div class="space-y-4 p-6">
                    <p class="mb-0 text-sm text-gray-700">Existencia actual: <strong>{{ cantidad(insumoMov.existencia) }} {{ insumoMov.unidad }}</strong></p>
                    <p v-if="formMov.hasErrors" role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ Object.values(formMov.errors)[0] }}</p>
                    <div>
                        <label for="mov-cantidad" class="mb-1 block text-sm font-medium text-gray-700">{{ formMov.tipo === 'ajuste' ? 'Cuánto hay físicamente' : 'Cantidad' }} ({{ insumoMov.unidad }})</label>
                        <input id="mov-cantidad" v-model="formMov.cantidad" type="number" min="0" step="any" required :class="CAMPO" />
                    </div>
                    <div v-if="formMov.tipo === 'entrada'" class="grid gap-4 sm:grid-cols-2">
                        <div><label for="mov-lote" class="mb-1 block text-sm font-medium text-gray-700">Lote</label><input id="mov-lote" v-model="formMov.lote" type="text" :class="CAMPO" /></div>
                        <div><label for="mov-cad" class="mb-1 block text-sm font-medium text-gray-700">Caducidad</label><input id="mov-cad" v-model="formMov.caducidad" type="date" :class="CAMPO" /></div>
                    </div>
                    <div><label for="mov-motivo" class="mb-1 block text-sm font-medium text-gray-700">Motivo</label><input id="mov-motivo" v-model="formMov.motivo" type="text" placeholder="Opcional: compra, uso, merma…" :class="CAMPO" /></div>
                </div>
                <div class="flex justify-end gap-3 border-t border-gray-200 px-6 py-4">
                    <button type="button" class="rounded-lg bg-gray-100 px-4 py-2 text-sm text-gray-700 hover:bg-gray-200" @click="insumoMov = null">Cancelar</button>
                    <button type="submit" :disabled="formMov.processing" class="rounded-lg bg-emerald-700 px-5 py-2 text-sm font-semibold text-white hover:bg-emerald-800 disabled:opacity-50">Guardar</button>
                </div>
            </form>
        </VentanaModal>

        <!-- Gasto de un estudio -->
        <VentanaModal v-if="estudioAbierto" :titulo="`Gasto de ${estudioAbierto.nombre}`" @cerrar="estudioAbierto = null">
            <form @submit.prevent="guardarGasto">
                <div class="space-y-3 p-6">
                    <p v-if="formGasto.hasErrors" role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ Object.values(formGasto.errors)[0] }}</p>
                    <div v-for="(f, n) in formGasto.insumos" :key="n" class="flex items-center gap-2">
                        <select v-model="f.insumo_id" :aria-label="`Insumo ${n + 1}`" class="min-w-0 flex-1 rounded-lg border-gray-300 text-sm">
                            <option :value="null">Elige un insumo</option>
                            <option v-for="i in elegibles(f)" :key="i.id" :value="i.id">{{ i.nombre }}</option>
                        </select>
                        <input v-model="f.cantidad" type="number" min="0" step="any" placeholder="Cant." :aria-label="`Cantidad ${n + 1}`" class="w-24 rounded-lg border-gray-300 text-right text-sm" />
                        <span class="w-14 truncate text-sm text-gray-600">{{ porId[f.insumo_id]?.unidad }}</span>
                        <button type="button" class="text-sm text-red-700 hover:underline" @click="formGasto.insumos.splice(n, 1)">Quitar</button>
                    </div>
                    <button type="button" class="text-sm font-medium text-emerald-800 hover:underline" @click="formGasto.insumos.push({ insumo_id: null, cantidad: '' })">Agregar insumo</button>
                    <p class="mb-0 text-sm text-gray-700">Costo aproximado por estudio: <strong>{{ moneda(costo(formGasto.insumos)) }}</strong></p>
                </div>
                <div class="flex justify-end gap-3 border-t border-gray-200 px-6 py-4">
                    <button type="button" class="rounded-lg bg-gray-100 px-4 py-2 text-sm text-gray-700 hover:bg-gray-200" @click="estudioAbierto = null">Cancelar</button>
                    <button type="submit" :disabled="formGasto.processing" class="rounded-lg bg-emerald-700 px-5 py-2 text-sm font-semibold text-white hover:bg-emerald-800 disabled:opacity-50">Guardar</button>
                </div>
            </form>
        </VentanaModal>
    </AuthenticatedLayout>
</template>
