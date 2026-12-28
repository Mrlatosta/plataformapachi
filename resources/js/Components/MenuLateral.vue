<script setup>
// Menú por secciones plegables. Angosto (solo iconos) muestra todo, separado por líneas.
import { computed, onMounted, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { SECCIONES, guardarMenu, leerMenu } from '@/utils/menu';

const props = defineProps({
    ancho: { type: Boolean, default: true },
    movil: { type: Boolean, default: false },
});
const emit = defineEmits(['navegar']);

// Con pocas opciones (Recepción) todo cabe: se muestra abierto
const POCAS_OPCIONES = 8;

const page = usePage();
const secciones = computed(() => {
    const permisos = page.props.auth?.permisos ?? {};
    return SECCIONES
        .map((s) => ({
            ...s,
            opciones: s.opciones.filter((o) => !o.permiso || permisos[o.permiso]).map((o) => ({
                ...o,
                actual: route().current(o.activa ?? o.ruta),
                pendientes: o.aviso ? page.props[o.aviso] ?? 0 : 0,
            })),
        }))
        .filter((s) => s.opciones.length);
});
const seccionActual = computed(() => secciones.value.find((s) => s.opciones.some((o) => o.actual))?.clave);

const inicial = () => {
    const guardadas = leerMenu();
    if (Array.isArray(guardadas)) return guardadas;
    const total = secciones.value.reduce((n, s) => n + s.opciones.length, 0);
    return total <= POCAS_OPCIONES ? secciones.value.map((s) => s.clave) : ['atencion', 'resultados'];
};
// La sección de la página actual siempre empieza abierta
const abiertas = ref([...new Set([...inicial(), seccionActual.value].filter(Boolean))]);

const estaAbierta = (s) => !s.nombre || !props.ancho || abiertas.value.includes(s.clave);
const alternar = (clave) => {
    abiertas.value = abiertas.value.includes(clave) ? abiertas.value.filter((c) => c !== clave) : [...abiertas.value, clave];
    guardarMenu(abiertas.value);
};
const pendientes = (s) => s.opciones.reduce((n, o) => n + o.pendientes, 0);
const corto = (n) => (n > 99 ? '99+' : n);

const nav = ref(null);
onMounted(() => {
    const actual = nav.value?.querySelector('[aria-current="page"]');
    if (!actual) return;
    // Solo mueve el menú, nunca la página
    const [a, n] = [actual.getBoundingClientRect(), nav.value.getBoundingClientRect()];
    if (a.bottom > n.bottom) nav.value.scrollTop += a.bottom - n.bottom + 12;
});
</script>

<template>
    <nav ref="nav" aria-label="Menú principal">
        <div v-for="(s, i) in secciones" :key="s.clave" :class="{ 'mt-2': i > 0 && ancho, 'mt-2 border-t border-gray-700 pt-2': i > 0 && !ancho }">
            <button v-if="s.nombre && ancho" type="button" :aria-expanded="estaAbierta(s)" :aria-controls="`menu-${movil ? 'm' : 'e'}-${s.clave}`" @click="alternar(s.clave)"
                class="flex w-full items-center gap-2 rounded-lg px-2 py-2 text-left text-sm font-semibold text-gray-300 hover:bg-gray-700/50 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-green-400">
                <span class="flex-1">{{ s.nombre }}</span>
                <span v-if="!estaAbierta(s) && pendientes(s)" class="rounded-full bg-red-600 px-1.5 text-xs font-semibold leading-5 text-white">{{ corto(pendientes(s)) }}</span>
                <svg class="h-4 w-4 shrink-0 text-gray-400 transition-transform duration-200 motion-reduce:transition-none" :class="{ 'rotate-180': estaAbierta(s) }" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                </svg>
            </button>

            <ul v-show="estaAbierta(s)" :id="`menu-${movil ? 'm' : 'e'}-${s.clave}`" class="mb-0 list-none space-y-0.5 pl-0">
                <li v-for="o in s.opciones" :key="o.ruta">
                    <Link :href="route(o.ruta)" :title="ancho ? undefined : o.nombre" :aria-label="ancho ? undefined : o.nombre" :aria-current="o.actual ? 'page' : undefined" @click="emit('navegar')"
                        class="relative flex items-center gap-3 rounded-lg px-2 text-sm no-underline transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-green-400"
                        :class="[
                            ancho ? '' : 'justify-center',
                            movil ? 'py-2.5' : 'py-2',
                            o.actual ? 'bg-gradient-to-r from-green-600 to-blue-600 font-semibold text-white' : 'text-gray-300 hover:bg-gray-700/50 hover:text-white',
                        ]">
                        <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="o.icono" />
                        </svg>
                        <span v-if="ancho" class="min-w-0 flex-1 truncate">{{ o.nombre }}</span>
                        <span v-if="o.pendientes && ancho" class="rounded-full bg-red-600 px-1.5 text-xs font-semibold leading-5 text-white">{{ corto(o.pendientes) }}</span>
                        <span v-else-if="o.pendientes" class="absolute right-1 top-1 h-2 w-2 rounded-full bg-red-500"></span>
                    </Link>
                </li>
            </ul>
        </div>
    </nav>
</template>
