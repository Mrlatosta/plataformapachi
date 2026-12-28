<script setup>
// Mejoró / empeoró / se mantuvo frente al resultado anterior. Siempre con texto,
// no solo color. La flecha dice hacia dónde se movió el valor, no si es bueno o malo.
import { computed } from 'vue';

const props = defineProps({
    valor: { type: Object, required: true },
});

const ESTILOS = {
    mejoro: ['Mejoró', 'bg-emerald-100 text-emerald-800'],
    empeoro: ['Empeoró', 'bg-red-100 text-red-800'],
    mantuvo: ['Se mantuvo', 'bg-slate-100 text-slate-700'],
    cambio: ['Cambió', 'bg-sky-100 text-sky-800'],
};
const estilo = computed(() => ESTILOS[props.valor.tendencia]);
const flecha = computed(() => {
    const d = props.valor.diferencia;
    if (d === null || d === undefined) return '';
    return d > 0 ? '↑' : d < 0 ? '↓' : '=';
});
const variacion = computed(() => {
    const v = props.valor.variacion;
    return v === null || v === undefined || v === 0 ? '' : `${v > 0 ? '+' : ''}${v.toLocaleString('es-MX')}%`;
});
</script>

<template>
    <span v-if="estilo" class="inline-flex items-center gap-1.5 whitespace-nowrap">
        <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold" :class="estilo[1]">{{ estilo[0] }}</span>
        <span v-if="flecha || variacion" class="text-xs tabular-nums text-gray-600">{{ flecha }} {{ variacion }}</span>
    </span>
    <span v-else class="text-xs text-gray-500">Primer resultado</span>
</template>
