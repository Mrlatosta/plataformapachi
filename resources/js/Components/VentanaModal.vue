<script setup>
import { onBeforeUnmount, onMounted } from 'vue';

defineProps({ titulo: { type: String, required: true } });
const emit = defineEmits(['cerrar']);

const conEscape = (e) => { if (e.key === 'Escape') emit('cerrar'); };
onMounted(() => window.addEventListener('keydown', conEscape));
onBeforeUnmount(() => window.removeEventListener('keydown', conEscape));
</script>

<template>
    <Teleport to="body">
        <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/50 p-4 sm:items-center" role="dialog" aria-modal="true" :aria-label="titulo">
            <div class="w-full max-w-lg rounded-2xl bg-white shadow-xl">
                <div class="flex items-center justify-between border-b border-gray-200 px-6 py-4">
                    <h3 class="text-lg font-bold text-gray-800">{{ titulo }}</h3>
                    <button type="button" class="rounded-lg px-2 py-1 text-xl leading-none text-gray-500 hover:bg-gray-100" aria-label="Cerrar" @click="emit('cerrar')">×</button>
                </div>
                <slot />
            </div>
        </div>
    </Teleport>
</template>
