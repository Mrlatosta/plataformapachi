<script setup>
// Cuándo le toca al paciente repetir el estudio (aparece en "Repeticiones").
import { computed, ref } from 'vue';

const props = defineProps({
    modelValue: { type: [String, null], default: null }, // AAAA-MM-DD
    desde: { type: String, default: '' }, // toma de muestra
    id: { type: String, required: true },
});
const emit = defineEmits(['update:modelValue']);

const MESES = [1, 3, 6, 12];
const enMeses = (meses) => {
    const base = /^\d{4}-\d{2}-\d{2}/.test(props.desde) ? new Date(`${props.desde.slice(0, 10)}T00:00:00`) : new Date();
    const dia = base.getDate();
    const fecha = new Date(base.getFullYear(), base.getMonth() + meses, 1);
    // 30 de noviembre + 3 meses = 28 de febrero
    fecha.setDate(Math.min(dia, new Date(fecha.getFullYear(), fecha.getMonth() + 1, 0).getDate()));
    const dos = (n) => String(n).padStart(2, '0');
    return `${fecha.getFullYear()}-${dos(fecha.getMonth() + 1)}-${dos(fecha.getDate())}`;
};

const otra = ref(false);
const opcion = computed({
    get: () => {
        if (otra.value) return 'fecha';
        if (!props.modelValue) return '';
        return MESES.find((m) => enMeses(m) === props.modelValue) ?? 'fecha';
    },
    set: (valor) => {
        otra.value = valor === 'fecha';
        if (valor === '') emit('update:modelValue', null);
        else if (valor !== 'fecha') emit('update:modelValue', enMeses(valor));
    },
});
</script>

<template>
    <div class="flex flex-wrap items-center gap-2">
        <label :for="id" class="text-sm font-medium text-gray-700">Repetir estudio</label>
        <select :id="id" v-model="opcion" class="rounded-lg border border-gray-300 bg-white py-1.5 pl-3 pr-8 text-sm focus:border-transparent focus:ring-2 focus:ring-emerald-500">
            <option value="">Sin recordatorio</option>
            <option v-for="m in MESES" :key="m" :value="m">En {{ m }} {{ m === 1 ? 'mes' : 'meses' }}</option>
            <option value="fecha">Otra fecha</option>
        </select>
        <input v-if="opcion !== ''" type="date" :value="modelValue" aria-label="Fecha en que toca repetir" :readonly="opcion !== 'fecha'"
            class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm focus:border-transparent focus:ring-2 focus:ring-emerald-500" :class="{ 'bg-gray-50': opcion !== 'fecha' }"
            @input="emit('update:modelValue', $event.target.value || null)" />
    </div>
</template>
