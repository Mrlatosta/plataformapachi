<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import VentanaModal from '@/Components/VentanaModal.vue';
import Interruptor from '@/Components/Captura/Interruptor.vue';

const props = defineProps({ laboratorio: { type: Object, default: null } });
const emit = defineEmits(['cerrar', 'guardado']);

const l = props.laboratorio;
const form = useForm({
    nombre: l?.nombre ?? '',
    contacto: l?.contacto ?? '',
    telefono: l?.telefono ?? '',
    email: l?.email ?? '',
    usuario: l?.usuario ?? '',
    password: '',
    activo: l?.activo ?? true,
    logo: null,
    quitar_logo: false,
});

const vistaPrevia = ref('');
const liberar = () => { if (vistaPrevia.value) URL.revokeObjectURL(vistaPrevia.value); vistaPrevia.value = ''; };
onBeforeUnmount(liberar);
const elegirLogo = (e) => {
    const archivo = e.target.files?.[0];
    if (!archivo) return;
    liberar();
    form.logo = archivo;
    form.quitar_logo = false;
    vistaPrevia.value = URL.createObjectURL(archivo);
};
const quitarLogo = () => { liberar(); form.logo = null; form.quitar_logo = true; };
const logo = computed(() => vistaPrevia.value || (form.quitar_logo ? '' : l?.logo_url));

const guardar = () => form
    .transform((d) => ({ ...d, activo: d.activo ? 1 : 0, quitar_logo: d.quitar_logo ? 1 : 0 }))
    .post(l ? route('laboratorios.update', l.id) : route('laboratorios.store'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => { emit('guardado'); emit('cerrar'); },
    });

const CAMPO = 'w-full rounded-lg border-gray-300 px-3 py-2 text-sm focus:border-blue-500 focus:ring-blue-500';
</script>

<template>
    <VentanaModal :titulo="l ? 'Editar laboratorio' : 'Nuevo laboratorio'" @cerrar="emit('cerrar')">
        <form @submit.prevent="guardar">
            <div class="space-y-4 p-6">
                <div v-if="form.hasErrors" role="alert" class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
                    <p v-for="(e, campo) in form.errors" :key="campo" class="mb-0">{{ e }}</p>
                </div>
                <div>
                    <label for="lab-nombre" class="mb-1 block text-sm font-medium text-gray-700">Nombre del laboratorio</label>
                    <input id="lab-nombre" v-model="form.nombre" type="text" required :class="CAMPO" />
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="lab-contacto" class="mb-1 block text-sm font-medium text-gray-700">Contacto</label>
                        <input id="lab-contacto" v-model="form.contacto" type="text" :class="CAMPO" />
                    </div>
                    <div>
                        <label for="lab-telefono" class="mb-1 block text-sm font-medium text-gray-700">Teléfono</label>
                        <input id="lab-telefono" v-model="form.telefono" type="tel" :class="CAMPO" />
                    </div>
                </div>
                <div>
                    <label for="lab-email" class="mb-1 block text-sm font-medium text-gray-700">Correo</label>
                    <input id="lab-email" v-model="form.email" type="email" :class="CAMPO" />
                </div>

                <div>
                    <label for="lab-logo" class="mb-1 block text-sm font-medium text-gray-700">Logo</label>
                    <div class="flex items-center gap-4">
                        <img v-if="logo" :src="logo" alt="Logo del laboratorio" class="h-16 w-28 rounded-lg border border-gray-200 object-contain p-1" />
                        <div class="min-w-0">
                            <input id="lab-logo" type="file" accept="image/png,image/jpeg,image/webp" class="w-full text-sm" @change="elegirLogo" />
                            <button v-if="logo" type="button" class="mt-1 text-sm text-red-700 hover:underline" @click="quitarLogo">Quitar logo</button>
                        </div>
                    </div>
                    <p class="mb-0 mt-1 text-xs text-gray-600">Sale en su estado de cuenta, junto al de BIOLAB.</p>
                </div>

                <fieldset class="grid gap-4 border-t border-gray-200 pt-4 sm:grid-cols-2">
                    <legend class="sr-only">Acceso al portal</legend>
                    <p class="mb-0 text-sm text-gray-600 sm:col-span-2">Acceso al portal de resultados (opcional). Solo verá los pacientes que envió.</p>
                    <div>
                        <label for="lab-usuario" class="mb-1 block text-sm font-medium text-gray-700">Usuario</label>
                        <input id="lab-usuario" v-model="form.usuario" type="text" autocomplete="off" :class="CAMPO" />
                    </div>
                    <div>
                        <label for="lab-password" class="mb-1 block text-sm font-medium text-gray-700">Contraseña</label>
                        <input id="lab-password" v-model="form.password" type="password" autocomplete="new-password"
                            :placeholder="l?.usuario ? 'Vacía = no cambia' : 'Mínimo 6 caracteres'" :class="CAMPO" />
                    </div>
                </fieldset>
                <Interruptor v-model="form.activo" etiqueta="Laboratorio activo" descripcion="Inactivo no aparece en la captura ni entra a su portal" />
            </div>
            <div class="flex justify-end gap-3 border-t border-gray-200 px-6 py-4">
                <button type="button" class="rounded-lg bg-gray-100 px-4 py-2 text-sm text-gray-700 hover:bg-gray-200" @click="emit('cerrar')">Cancelar</button>
                <button type="submit" :disabled="form.processing" class="rounded-lg bg-emerald-700 px-5 py-2 text-sm font-semibold text-white hover:bg-emerald-800 disabled:opacity-50">
                    {{ form.processing ? 'Guardando…' : 'Guardar' }}
                </button>
            </div>
        </form>
    </VentanaModal>
</template>
