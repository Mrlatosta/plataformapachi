<script setup>
// Estado de cuenta de un paciente: tickets, abonos y saldo.
import { computed, ref } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import VentanaModal from '@/Components/VentanaModal.vue';
import { formatoFechaCorta } from '@/utils/captura';
import { moneda } from '@/utils/formato';

const props = defineProps({ paciente: Object, cuenta: Object });

const puedeAnular = computed(() => !!usePage().props.auth.permisos.anular_abonos);
const error = ref('');
const ocupado = ref(false);
const opciones = {
    preserveScroll: true,
    preserveState: true,
    onStart: () => { ocupado.value = true; error.value = ''; },
    onError: (e) => { error.value = Object.values(e)[0]; },
    onFinish: () => { ocupado.value = false; },
};

// ----- Abonos: a un ticket o, sin ticket, al saldo total -----
const abonando = ref(null); // { orden, saldo }
const form = useForm({ monto: '', reporte_id: null });
const abrirAbono = (orden = null) => {
    form.clearErrors();
    form.monto = '';
    form.reporte_id = orden?.id ?? null;
    abonando.value = { orden, saldo: orden ? orden.saldo : props.cuenta.saldo };
};
const guardarAbono = () => form.post(route('cuentas.abonar', props.paciente.id), {
    preserveScroll: true,
    preserveState: true,
    onSuccess: () => { abonando.value = null; },
});

const anular = (orden, abono) => {
    if (confirm(`¿Anular el abono de ${moneda(abono.monto)} a ${orden.folio}? El saldo vuelve a subir.`)) router.delete(route('cuentas.anular', abono.id), opciones);
};
const quitar = (orden) => {
    if (confirm(`¿Quitar ${orden.folio} de la cuenta? Dejará de deberse ${moneda(orden.saldo)}.`)) router.delete(route('cuentas.desmarcar', orden.id), opciones);
};
const marcar = (orden) => {
    if (confirm(`¿Marcar ${orden.folio} como adeudo de ${moneda(orden.total)}?`)) router.post(route('cuentas.marcar', orden.id), {}, opciones);
};

const grupos = computed(() => [
    { titulo: 'Tickets pendientes', ordenes: props.cuenta.pendientes },
    { titulo: 'Tickets liquidados', ordenes: props.cuenta.liquidados },
].filter((g) => g.ordenes.length));
const nombres = (orden) => orden.estudios.map((e) => e.nombre).join(', ');
</script>

<template>
    <Head :title="`Cuenta de ${paciente.nombre}`" />
    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <Link :href="route('cuentas.index')" class="text-sm text-blue-700">← Cuentas por cobrar</Link>
                    <h2 class="mb-0 text-xl font-semibold text-gray-800">{{ paciente.nombre }}</h2>
                </div>
                <Link :href="route('pacientes.historial', paciente.id)" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm text-gray-700 no-underline hover:bg-gray-50">Ver historial</Link>
            </div>
        </template>

        <div class="mx-auto max-w-5xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
            <p v-if="error" role="alert" class="mb-0 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800">{{ error }}</p>

            <section class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-gray-200 bg-white px-5 py-5 shadow-sm">
                <div>
                    <p class="mb-0 text-sm text-gray-600">Saldo por pagar</p>
                    <p class="mb-0 text-3xl font-semibold tabular-nums" :class="cuenta.saldo > 0 ? 'text-amber-800' : 'text-gray-900'">{{ moneda(cuenta.saldo) }}</p>
                    <p v-if="cuenta.abonado > 0" class="mb-0 text-sm text-gray-600">Ha abonado {{ moneda(cuenta.abonado) }} de {{ moneda(cuenta.total) }}</p>
                </div>
                <div class="flex flex-wrap gap-3">
                    <a :href="route('cuentas.pdf', paciente.id)" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 no-underline hover:bg-gray-50">Descargar estado de cuenta</a>
                    <button v-if="cuenta.saldo > 0" type="button" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800" @click="abrirAbono()">Abonar al saldo total</button>
                </div>
            </section>

            <section v-for="g in grupos" :key="g.titulo">
                <h3 class="mb-2 text-base font-semibold text-gray-900">{{ g.titulo }}</h3>
                <ul class="mb-0 divide-y divide-gray-100 rounded-xl border border-gray-200 bg-white pl-0 shadow-sm">
                    <li v-for="o in g.ordenes" :key="o.id" class="grid gap-4 px-5 py-4 md:grid-cols-[1fr_15rem_9rem]">
                        <div class="min-w-0">
                            <Link :href="route('reportes.show', o.id)" class="font-semibold text-blue-700">{{ o.folio }}</Link>
                            <span class="text-sm text-gray-600"> · {{ formatoFechaCorta(o.fecha) }}</span>
                            <div v-for="(e, i) in o.estudios" :key="i" class="flex justify-between gap-4 text-sm text-gray-700"><span>{{ e.nombre }}</span><span class="tabular-nums">{{ moneda(e.precio) }}</span></div>
                            <div v-if="o.monto_descuento > 0" class="flex justify-between gap-4 text-sm text-gray-600"><span>Descuento</span><span class="tabular-nums">-{{ moneda(o.monto_descuento) }}</span></div>
                            <div v-if="o.iva > 0" class="flex justify-between gap-4 text-sm text-gray-600"><span>IVA</span><span class="tabular-nums">{{ moneda(o.iva) }}</span></div>
                            <div class="flex justify-between gap-4 text-sm font-semibold text-gray-900"><span>Total</span><span class="tabular-nums">{{ moneda(o.total) }}</span></div>
                        </div>
                        <div class="text-sm">
                            <p class="mb-0 font-medium text-gray-700">Abonos</p>
                            <p v-if="!o.abonos.length" class="mb-0 text-gray-500">Ninguno</p>
                            <div v-for="a in o.abonos" :key="a.id" class="flex items-baseline justify-between gap-2 text-gray-700">
                                <span :title="a.registro ? `Registró ${a.registro}` : undefined">{{ formatoFechaCorta(`${a.fecha}T00:00:00`) }}</span>
                                <span class="tabular-nums">{{ moneda(a.monto) }}</span>
                                <button v-if="puedeAnular" type="button" class="text-red-700 hover:underline" :disabled="ocupado" :aria-label="`Anular abono de ${moneda(a.monto)} a ${o.folio}`" @click="anular(o, a)">Anular</button>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-2 md:block md:space-y-2 md:text-right">
                            <p v-if="o.saldo > 0" class="mb-0 whitespace-nowrap font-semibold tabular-nums text-amber-800">Debe {{ moneda(o.saldo) }}</p>
                            <p v-else class="mb-0 font-semibold text-emerald-800">Pagado</p>
                            <button v-if="o.saldo > 0" type="button" class="rounded-lg border border-emerald-700 px-3 py-1.5 text-sm font-medium text-emerald-800 hover:bg-emerald-50" @click="abrirAbono(o)">Abonar</button>
                            <button v-if="puedeAnular && !o.abonos.length" type="button" class="text-sm text-gray-600 hover:underline" :disabled="ocupado" @click="quitar(o)">Quitar adeudo</button>
                        </div>
                    </li>
                </ul>
            </section>

            <p v-if="!grupos.length" class="mb-0 rounded-xl border border-dashed border-gray-300 bg-white px-6 py-10 text-center text-gray-600">Este paciente no tiene tickets a deber.</p>

            <details v-if="cuenta.sin_adeudo.length" class="rounded-xl border border-gray-200 bg-white shadow-sm">
                <summary class="cursor-pointer px-5 py-4 font-medium text-gray-800">Órdenes sin adeudo ({{ cuenta.sin_adeudo.length }})</summary>
                <p class="mb-0 px-5 pb-3 text-sm text-gray-600">Se dan por pagadas. Si alguna se quedó debiendo, márcala para sumarla a la cuenta.</p>
                <ul class="mb-0 divide-y divide-gray-100 border-t border-gray-100 pl-0">
                    <li v-for="o in cuenta.sin_adeudo" :key="o.id" class="flex flex-wrap items-center gap-x-4 gap-y-1 px-5 py-3 text-sm">
                        <span class="min-w-0 flex-1 basis-56"><span class="font-medium text-gray-900">{{ o.folio }}</span><span class="text-gray-600"> · {{ formatoFechaCorta(o.fecha) }} · {{ nombres(o) }}</span></span>
                        <span class="tabular-nums text-gray-900">{{ moneda(o.total) }}</span>
                        <button v-if="o.total > 0" type="button" class="font-medium text-emerald-800 hover:underline" :disabled="ocupado" @click="marcar(o)">Quedó a deber</button>
                    </li>
                </ul>
            </details>
        </div>

        <VentanaModal v-if="abonando" :titulo="abonando.orden ? `Abonar a ${abonando.orden.folio}` : 'Abonar al saldo total'" @cerrar="abonando = null">
            <form @submit.prevent="guardarAbono">
                <div class="space-y-3 px-6 py-5">
                    <p class="mb-0 text-sm text-gray-700">Debe <strong>{{ moneda(abonando.saldo) }}</strong>.<template v-if="!abonando.orden && cuenta.pendientes.length > 1"> El abono cubre primero los tickets más antiguos.</template></p>
                    <div>
                        <label for="monto" class="mb-1 block text-sm font-medium text-gray-700">Cuánto abona</label>
                        <div class="flex gap-2">
                            <input id="monto" v-model="form.monto" type="number" inputmode="decimal" min="0.01" step="0.01" :max="abonando.saldo" required autofocus class="w-full rounded-lg border-gray-300 text-lg tabular-nums focus:border-emerald-600 focus:ring-emerald-600" />
                            <button type="button" class="whitespace-nowrap rounded-lg border border-gray-300 px-3 text-sm text-gray-700 hover:bg-gray-50" @click="form.monto = abonando.saldo">Todo</button>
                        </div>
                    </div>
                    <p v-if="form.hasErrors" role="alert" class="mb-0 text-sm text-red-700">{{ Object.values(form.errors)[0] }}</p>
                </div>
                <div class="flex justify-end gap-3 border-t border-gray-200 px-6 py-4">
                    <button type="button" class="rounded-lg border border-gray-300 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50" @click="abonando = null">Cancelar</button>
                    <button type="submit" :disabled="form.processing" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800 disabled:opacity-60">{{ form.processing ? 'Guardando…' : 'Registrar abono' }}</button>
                </div>
            </form>
        </VentanaModal>
    </AuthenticatedLayout>
</template>
