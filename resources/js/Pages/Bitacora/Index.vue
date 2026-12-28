<script setup>
// Bitácora de auditoría: quién, qué y cuándo. Solo se consulta.
import { computed, reactive, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

const props = defineProps({ movimientos: Object, filtros: Object, usuarios: Array, acciones: Object, tablas: Object });

const CAMPO = 'w-full rounded-lg border-gray-300 text-sm focus:border-emerald-600 focus:ring-emerald-600';
const f = reactive({ ...props.filtros, usuario: props.filtros.usuario ?? '', accion: props.filtros.accion ?? '', tabla: props.filtros.tabla ?? '' });
const activos = (filtros) => Object.fromEntries(Object.entries(filtros).filter(([, v]) => v));
const cargando = ref(false);
const consultar = () => router.get(route('bitacora.index'), Object.keys(activos(f)).length ? activos(f) : { buscar: '' }, {
    preserveState: true,
    onStart: () => { cargando.value = true; },
    onFinish: () => { cargando.value = false; },
});
const limpiar = () => { Object.keys(f).forEach((k) => { f[k] = ''; }); consultar(); };
// Se exporta lo que se está viendo, no lo que se escribió sin consultar
const urlExportar = computed(() => route('bitacora.exportar', Object.keys(activos(props.filtros)).length ? activos(props.filtros) : { buscar: '' }));

const abiertos = ref(new Set());
const alternar = (id) => {
    const s = new Set(abiertos.value);
    s.has(id) ? s.delete(id) : s.add(id);
    abiertos.value = s;
};
const dia = (fecha) => new Date(fecha.replace(' ', 'T')).toLocaleDateString('es-MX', { day: '2-digit', month: 'short', year: 'numeric' });
const hora = (fecha) => new Date(fecha.replace(' ', 'T')).toLocaleTimeString('es-MX', { hour: 'numeric', minute: '2-digit', second: '2-digit' });
</script>

<template>
    <Head title="Bitácora" />
    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="mb-0 text-xl font-semibold text-gray-800">Bitácora</h2>
                <a :href="urlExportar" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 no-underline hover:bg-gray-50">Descargar para Excel</a>
            </div>
        </template>

        <div class="mx-auto max-w-6xl space-y-5 px-4 py-6 sm:px-6 lg:px-8">
            <form class="grid gap-3 rounded-xl border border-gray-200 bg-white p-3 shadow-sm sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="consultar">
                <div class="lg:col-span-2">
                    <label for="b-buscar" class="mb-1 block text-sm font-medium text-gray-700">Buscar</label>
                    <input id="b-buscar" v-model="f.buscar" type="search" placeholder="Folio, paciente, estudio o usuario" :class="CAMPO" />
                </div>
                <div>
                    <label for="b-usuario" class="mb-1 block text-sm font-medium text-gray-700">Usuario</label>
                    <select id="b-usuario" v-model="f.usuario" :class="CAMPO"><option value="">Todos</option><option v-for="u in usuarios" :key="u.id" :value="u.id">{{ u.name }}</option></select>
                </div>
                <div>
                    <label for="b-accion" class="mb-1 block text-sm font-medium text-gray-700">Acción</label>
                    <select id="b-accion" v-model="f.accion" :class="CAMPO"><option value="">Todas</option><option v-for="(texto, clave) in acciones" :key="clave" :value="clave">{{ texto }}</option></select>
                </div>
                <div>
                    <label for="b-tabla" class="mb-1 block text-sm font-medium text-gray-700">Qué cambió</label>
                    <select id="b-tabla" v-model="f.tabla" :class="CAMPO"><option value="">Todo</option><option v-for="(texto, clave) in tablas" :key="clave" :value="clave">{{ texto }}</option></select>
                </div>
                <div><label for="b-desde" class="mb-1 block text-sm font-medium text-gray-700">Desde</label><input id="b-desde" v-model="f.desde" type="date" :class="CAMPO" /></div>
                <div><label for="b-hasta" class="mb-1 block text-sm font-medium text-gray-700">Hasta</label><input id="b-hasta" v-model="f.hasta" type="date" :class="CAMPO" /></div>
                <div class="flex items-end gap-2">
                    <button type="submit" :disabled="cargando" class="flex-1 rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800 disabled:opacity-60">{{ cargando ? 'Buscando…' : 'Consultar' }}</button>
                    <button type="button" class="rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50" @click="limpiar">Limpiar</button>
                </div>
            </form>

            <p v-if="!movimientos.data.length" class="mb-0 rounded-xl border border-dashed border-gray-300 bg-white px-6 py-12 text-center text-gray-600">No hay movimientos con estos filtros.</p>

            <ul v-else class="mb-0 divide-y divide-gray-200 rounded-xl border border-gray-200 bg-white pl-0 shadow-sm">
                <li v-for="m in movimientos.data" :key="m.id">
                    <div class="grid gap-x-5 gap-y-1 px-4 py-3 text-sm md:grid-cols-[8rem_12rem_1fr_auto]">
                        <div class="tabular-nums"><span class="font-medium text-gray-900">{{ dia(m.fecha) }}</span> <span class="text-gray-600 md:block">{{ hora(m.fecha) }}</span></div>
                        <div class="min-w-0">
                            <span class="block break-words font-medium text-gray-900">{{ m.actor }}</span>
                            <span v-if="m.actor_tipo !== 'Usuario' && m.actor_tipo !== m.actor" class="block text-gray-600">{{ m.actor_tipo }}</span>
                            <span v-if="m.ip" class="block break-all text-xs text-gray-500">IP {{ m.ip }}</span>
                        </div>
                        <div class="min-w-0">
                            <span class="block text-gray-800">{{ m.resumen }}</span>
                            <Link v-if="m.orden" :href="route('reportes.show', m.reporte_id)" class="text-blue-700">{{ m.orden }}</Link>
                            <span v-else-if="m.cambios.length" class="block truncate text-gray-600">{{ [...new Set(m.cambios.map((c) => c.nombre))].slice(0, 3).join(', ') }}</span>
                        </div>
                        <div class="md:text-right">
                            <button v-if="m.cambios.length" type="button" class="whitespace-nowrap font-medium text-emerald-800 hover:underline" :aria-expanded="abiertos.has(m.id)" @click="alternar(m.id)">{{ abiertos.has(m.id) ? 'Ocultar' : 'Ver detalle' }}</button>
                        </div>
                    </div>

                    <div v-if="abiertos.has(m.id)" class="space-y-4 bg-gray-50 px-4 py-4">
                        <section v-for="c in m.cambios" :key="c.id">
                            <h3 class="mb-1 text-sm font-semibold text-gray-900">{{ c.titulo }}: {{ c.nombre }}</h3>
                            <div v-if="c.campos.length" class="relative overflow-x-auto rounded-lg border border-gray-200 bg-white">
                                <table class="w-full text-sm">
                                    <thead class="text-left text-gray-600"><tr>
                                        <th scope="col" class="w-1/4 px-3 py-1.5 font-medium">Campo</th>
                                        <th v-if="c.accion !== 'crear'" scope="col" class="px-3 py-1.5 font-medium">{{ c.accion === 'eliminar' ? 'Tenía' : 'Antes' }}</th>
                                        <th v-if="c.accion !== 'eliminar'" scope="col" class="px-3 py-1.5 font-medium">{{ c.accion === 'crear' ? 'Valor' : 'Ahora' }}</th>
                                    </tr></thead>
                                    <tbody class="divide-y divide-gray-100"><tr v-for="k in c.campos" :key="k.campo" class="align-top">
                                        <td class="px-3 py-1.5 text-gray-600">{{ k.campo }}</td>
                                        <td v-if="c.accion !== 'crear'" class="whitespace-pre-line break-words px-3 py-1.5 text-red-800">{{ k.antes }}</td>
                                        <td v-if="c.accion !== 'eliminar'" class="whitespace-pre-line break-words px-3 py-1.5 text-gray-900">{{ k.ahora }}</td>
                                    </tr></tbody>
                                </table>
                            </div>
                        </section>
                        <p v-if="m.faltan > 0" class="mb-0 text-sm text-gray-600">Hay {{ m.faltan }} cambios más de este movimiento. Descarga la bitácora para verlos todos.</p>
                    </div>
                </li>
            </ul>

            <nav v-if="movimientos.prev_page_url || movimientos.next_page_url" class="flex justify-between text-sm" aria-label="Páginas">
                <Link v-if="movimientos.prev_page_url" :href="movimientos.prev_page_url" class="font-medium text-emerald-800">← Más recientes</Link><span v-else></span>
                <Link v-if="movimientos.next_page_url" :href="movimientos.next_page_url" class="font-medium text-emerald-800">Más antiguos →</Link>
            </nav>
            <p class="mb-0 text-sm text-gray-600">La bitácora se llena sola y no se puede editar ni borrar desde el sistema. Lo que aparece como «Sistema» se hizo desde un comando o directo en la base de datos.</p>
        </div>
    </AuthenticatedLayout>
</template>
