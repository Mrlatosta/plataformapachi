<script setup>
// Maquila: laboratorio que envió al paciente. Sus resultados se cargan en su portal.
import { computed } from 'vue';

const props = defineProps({
    modelValue: { type: [Number, null], default: null },
    laboratorios: { type: Array, default: () => [] },
    id: { type: String, default: 'laboratorio' },
    disabled: { type: Boolean, default: false },
});
const emit = defineEmits(['update:modelValue']);

const valor = computed({
    get: () => props.modelValue ?? null,
    set: (id) => emit('update:modelValue', id),
});
const visibles = computed(() => props.laboratorios.filter((l) => l.activo || l.id === props.modelValue));
</script>

<template>
    <div>
        <select :id="id" v-model="valor" :disabled="disabled"
            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-transparent focus:ring-2 focus:ring-blue-500 disabled:bg-gray-100">
            <option :value="null">Paciente directo de BIOLAB</option>
            <option v-for="l in visibles" :key="l.id" :value="l.id">{{ l.nombre }}</option>
        </select>
        <p v-if="modelValue" class="mt-1 text-xs text-gray-600">Se cobra con su lista de precios y verá los resultados en su portal.</p>
    </div>
</template>
