<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';

const props = defineProps({
    titulo: { type: String, required: true },
    descripcion: { type: String, required: true },
    rutaEntrar: { type: String, required: true },
});

const form = useForm({ usuario: '', password: '' });
const entrar = () => form.post(route(props.rutaEntrar), { onError: () => form.reset('password') });
</script>

<template>
    <Head :title="`${titulo} - Iniciar sesión`" />

    <div class="flex min-h-screen flex-col items-center justify-center bg-biolab-fondo p-4">
        <div class="w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-xl">
            <div class="flex items-center gap-4 border-b-4 border-biolab-lima bg-biolab-azul px-6 py-5 text-white">
                <span class="flex h-20 w-20 shrink-0 items-center justify-center rounded-full bg-white p-1.5"><ApplicationLogo /></span>
                <div>
                    <h1 class="text-2xl font-bold leading-tight">{{ titulo }}</h1>
                    <p class="mt-1 text-sm text-sky-100">{{ descripcion }}</p>
                </div>
            </div>

            <form class="space-y-5 p-6" @submit.prevent="entrar">
                <p v-if="form.errors.usuario || form.errors.password" role="alert" class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
                    {{ form.errors.usuario || form.errors.password }}
                </p>
                <div>
                    <label for="usuario" class="mb-1.5 block text-sm font-medium text-gray-700">Usuario</label>
                    <input id="usuario" v-model="form.usuario" type="text" autocomplete="username" required
                        class="w-full rounded-lg border-gray-300 px-4 py-2.5 focus:border-biolab-cielo focus:ring-biolab-cielo" />
                </div>
                <div>
                    <label for="password" class="mb-1.5 block text-sm font-medium text-gray-700">Contraseña</label>
                    <input id="password" v-model="form.password" type="password" autocomplete="current-password" required
                        class="w-full rounded-lg border-gray-300 px-4 py-2.5 focus:border-biolab-cielo focus:ring-biolab-cielo" />
                </div>
                <button type="submit" :disabled="form.processing"
                    class="w-full rounded-lg bg-biolab-verde py-3 font-semibold text-white hover:brightness-95 focus:outline-none focus-visible:ring-2 focus-visible:ring-biolab-verde focus-visible:ring-offset-2 disabled:opacity-60">
                    {{ form.processing ? 'Entrando…' : 'Entrar' }}
                </button>
            </form>
        </div>
    </div>
</template>
