<script setup>
import { computed, ref } from 'vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import MenuLateral from '@/Components/MenuLateral.vue';
import { guardarMenuAncho, leerMenuAncho } from '@/utils/menu';
import { Link, usePage } from '@inertiajs/vue3';

const sidebarOpen = ref(leerMenuAncho());
const mobileSidebarOpen = ref(false);
const showUserMenu = ref(false);

const toggleSidebar = () => {
    sidebarOpen.value = !sidebarOpen.value;
    guardarMenuAncho(sidebarOpen.value);
};

const toggleMobileSidebar = () => {
    mobileSidebarOpen.value = !mobileSidebarOpen.value;
};

const toggleUserMenu = () => {
    showUserMenu.value = !showUserMenu.value;
};


const page = usePage();
// Pacientes a los que ya les toca repetir un estudio y falta contactar
const repeticiones = computed(() => page.props.repeticionesPendientes ?? 0);
const avisoRepeticiones = computed(() => (repeticiones.value
    ? `${repeticiones.value} ${repeticiones.value === 1 ? 'estudio por repetir' : 'estudios por repetir'} sin contactar al paciente`
    : 'Estudios por repetir'));
const inicio = computed(() => (page.props.auth?.permisos?.ver_ventas ? 'dashboard' : 'captura.resultados'));

</script>

<template>
    <div class="flex h-screen bg-gray-50 overflow-hidden">
        
        <!-- Sidebar Desktop -->
        <aside 
            :class="[
                'fixed inset-y-0 left-0 z-50 flex flex-col transition-all duration-300 ease-in-out transform bg-gradient-to-b from-gray-900 via-gray-800 to-gray-900 shadow-2xl',
                sidebarOpen ? 'w-64' : 'w-20',
                'hidden lg:flex'
            ]"
        >
            <!-- Logo Section -->
            <div class="flex items-center h-16 px-3 border-b border-gray-700" :class="sidebarOpen ? 'justify-between' : 'justify-center'">
                <Link v-if="sidebarOpen" :href="route(inicio)" class="flex items-center space-x-3 no-underline">
                    <div class="flex items-center justify-center w-10 h-10 rounded-lg bg-gradient-to-br from-green-400 to-blue-500 shadow-lg">
                        <ApplicationLogo class="block h-9 w-auto fill-current text-gray-800" />
                    </div>
                    <transition
                        enter-active-class="transition ease-out duration-200"
                        enter-from-class="opacity-0 transform scale-95"
                        enter-to-class="opacity-100 transform scale-100"
                        leave-active-class="transition ease-in duration-150"
                        leave-from-class="opacity-100 transform scale-100"
                        leave-to-class="opacity-0 transform scale-95"
                    >
                        <span v-if="sidebarOpen" class="text-xl font-bold text-white">
                            BIOLAB
                        </span>
                    </transition>
                </Link>
                
                <!-- Toggle Button -->
                <button
                    @click="toggleSidebar"
                    :aria-label="sidebarOpen ? 'Contraer menú' : 'Expandir menú'"
                    :aria-expanded="sidebarOpen"
                    class="p-2 rounded-lg hover:bg-gray-700 transition-colors duration-200 text-gray-400 hover:text-white"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="sidebarOpen ? 'M11 19l-7-7 7-7m8 14l-7-7 7-7' : 'M13 5l7 7-7 7M5 5l7 7-7 7'"/>
                    </svg>
                </button>
            </div>

            <!-- Navigation -->
            <MenuLateral class="flex-1 px-3 py-3 overflow-y-auto" :ancho="sidebarOpen" />

            <!-- User Section -->
            <div class="border-t border-gray-700 p-2 relative">
                <button
                    @click="toggleUserMenu"
                    :class="[
                        'flex items-center w-full p-2 rounded-xl transition-all duration-200 hover:bg-gray-700/50 group',
                        sidebarOpen ? 'justify-start' : 'justify-center'
                    ]"
                >
                    <div class="flex items-center justify-center w-10 h-10 rounded-full bg-gradient-to-br from-green-400 to-blue-500 text-white font-semibold shadow-lg flex-shrink-0">
                        {{ $page.props.auth.user.name.charAt(0).toUpperCase() }}
                    </div>
                    <transition
                        enter-active-class="transition ease-out duration-200"
                        enter-from-class="opacity-0 transform -translate-x-2"
                        enter-to-class="opacity-100 transform translate-x-0"
                        leave-active-class="transition ease-in duration-150"
                        leave-from-class="opacity-100"
                        leave-to-class="opacity-0"
                    >
                        <div v-if="sidebarOpen" class="ml-3 text-left flex-1 min-w-0">
                            <p class="mb-0 text-sm font-medium text-white truncate">
                                {{ $page.props.auth.user.name }}
                            </p>
                            <p class="mb-0 text-xs text-gray-400 truncate">
                                {{ $page.props.auth.user.email }}
                            </p>
                        </div>
                    </transition>
                    <svg v-if="sidebarOpen" class="w-5 h-5 text-gray-400 group-hover:text-white transition-colors ml-2 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                    </svg>
                </button>

                <!-- Dropdown Menu con Teleport -->
                <Teleport to="body">
                    <!-- Overlay para cerrar al hacer click fuera -->
                    <transition
                        enter-active-class="transition-opacity ease-out duration-100"
                        enter-from-class="opacity-0"
                        enter-to-class="opacity-100"
                        leave-active-class="transition-opacity ease-in duration-75"
                        leave-from-class="opacity-100"
                        leave-to-class="opacity-0"
                    >
                        <div 
                            v-if="showUserMenu"
                            @click="showUserMenu = false"
                            class="fixed inset-0 z-[60]"
                        ></div>
                    </transition>

                    <!-- Dropdown Content -->
                    <transition
                        enter-active-class="transition ease-out duration-100"
                        enter-from-class="transform opacity-0 scale-95"
                        enter-to-class="transform opacity-100 scale-100"
                        leave-active-class="transition ease-in duration-75"
                        leave-from-class="transform opacity-100 scale-100"
                        leave-to-class="transform opacity-0 scale-95"
                    >
                        <div 
                            v-if="showUserMenu"
                            :class="[
                                'fixed bottom-4 bg-white rounded-lg shadow-xl border border-gray-200 py-1 min-w-[200px] z-[70]',
                                sidebarOpen ? 'left-4' : 'left-24'
                            ]"
                            :style="{
                                transition: 'left 300ms ease-in-out'
                            }"
                        >
                            <Link 
                                :href="route('profile.edit')"
                                @click="showUserMenu = false"
                                class="flex items-center px-4 py-2.5 text-sm no-underline text-gray-700 hover:bg-gray-100 transition-colors"
                            >
                                <svg class="w-5 h-5 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                                </svg>
                                Perfil
                            </Link>
                            <Link 
                                :href="route('logout')" 
                                method="post" 
                                as="button"
                                @click="showUserMenu = false"
                                class="flex items-center w-full px-4 py-2.5 text-sm text-red-600 hover:bg-red-50 transition-colors"
                            >
                                <svg class="w-5 h-5 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                                </svg>
                                Cerrar Sesión
                            </Link>
                        </div>
                    </transition>
                </Teleport>
            </div>
        </aside>

        <!-- Mobile Sidebar -->
        <transition
            enter-active-class="transition-opacity ease-linear duration-300"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition-opacity ease-linear duration-300"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="mobileSidebarOpen"
                class="fixed inset-0 z-40 bg-gray-900 bg-opacity-75 lg:hidden"
                @click="toggleMobileSidebar"
            ></div>
        </transition>

        <transition
            enter-active-class="transition ease-in-out duration-300 transform"
            enter-from-class="-translate-x-full"
            enter-to-class="translate-x-0"
            leave-active-class="transition ease-in-out duration-300 transform"
            leave-from-class="translate-x-0"
            leave-to-class="-translate-x-full"
        >
            <aside
                v-if="mobileSidebarOpen"
                class="fixed inset-y-0 left-0 z-50 w-64 flex flex-col bg-gradient-to-b from-gray-900 via-gray-800 to-gray-900 shadow-2xl lg:hidden"
            >
                <!-- Mobile Logo -->
                <div class="flex items-center justify-between h-16 px-4 border-b border-gray-700">
                    <Link :href="route(inicio)" class="flex items-center space-x-3 no-underline">
                        <div class="flex items-center justify-center w-10 h-10 rounded-lg bg-gradient-to-br from-green-400 to-blue-500 shadow-lg">
                            <ApplicationLogo class="block h-9 w-auto fill-current text-gray-800" />
                        </div>
                        <span class="text-xl font-bold text-white">BIOLAB</span>
                    </Link>
                    <button
                        @click="toggleMobileSidebar"
                        class="p-2 rounded-lg hover:bg-gray-700 transition-colors duration-200 text-gray-400 hover:text-white"
                    >
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>

                <!-- Mobile Navigation -->
                <MenuLateral class="flex-1 px-3 py-3 overflow-y-auto" movil @navegar="toggleMobileSidebar" />

                <!-- Mobile User Section -->
                <div class="border-t border-gray-700 p-2">
                    <div class="flex items-center p-2">
                        <div class="flex items-center justify-center w-10 h-10 rounded-full bg-gradient-to-br from-green-400 to-blue-500 text-white font-semibold shadow-lg">
                            {{ $page.props.auth.user.name.charAt(0).toUpperCase() }}
                        </div>
                        <div class="ml-3">
                            <p class="mb-0 text-sm font-medium text-white">
                                {{ $page.props.auth.user.name }}
                            </p>
                            <p class="mb-0 text-xs text-gray-400 truncate">
                                {{ $page.props.auth.user.email }}
                            </p>
                        </div>
                    </div>
                    <Link
                        :href="route('profile.edit')"
                        @click="toggleMobileSidebar"
                        class="flex items-center p-2 text-sm no-underline text-gray-300 hover:bg-gray-700/50 hover:text-white rounded-lg transition-colors"
                    >
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                        </svg>
                        Perfil
                    </Link>
                    <Link
                        :href="route('logout')"
                        method="post"
                        as="button"
                        @click="toggleMobileSidebar"
                        class="flex items-center w-full p-2 text-sm text-red-400 hover:bg-red-900/20 hover:text-red-300 rounded-lg transition-colors"
                    >
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                        </svg>
                        Cerrar Sesión
                    </Link>
                </div>
            </aside>
        </transition>

        <!-- Main Content -->
        <div 
            :class="[
                'flex-1 min-w-0 flex flex-col transition-all duration-300 ease-in-out',
                sidebarOpen ? 'lg:ml-64' : 'lg:ml-20'
            ]"
        >
            <!-- Top Bar -->
            <header class="bg-white shadow-sm border-b border-gray-200 sticky top-0 z-30">
                <!-- min-h: los encabezados con botones (p. ej. Reporte) ocupan dos renglones sin recortarse -->
                <div class="flex items-center justify-between gap-3 min-h-[4rem] py-2 px-4 sm:px-6 lg:px-8">
                    <!-- Mobile Menu Button -->
                    <button
                        @click="toggleMobileSidebar"
                        class="p-2 rounded-lg hover:bg-gray-100 transition-colors lg:hidden"
                    >
                        <svg class="w-6 h-6 text-gray-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                        </svg>
                    </button>

                    <!-- Page Title -->
                    <div v-if="$slots.header" class="flex-1">
                        <slot name="header" />
                    </div>

                    <!-- Right Side Actions -->
                    <div class="flex items-center space-x-4">
                        <!-- Notifications -->
                        <Link :href="route('repeticiones.index')" class="p-2 rounded-lg hover:bg-gray-100 transition-colors relative"
                            :title="avisoRepeticiones" :aria-label="avisoRepeticiones">
                            <svg class="w-6 h-6 text-gray-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                            </svg>
                            <span v-if="repeticiones" class="absolute -right-0.5 -top-0.5 min-w-[1.25rem] rounded-full bg-red-600 px-1 text-center text-xs font-semibold leading-5 text-white">{{ repeticiones > 99 ? '99+' : repeticiones }}</span>
                        </Link>
                    </div>
                </div>
            </header>

            <!-- Page Content -->
            <main class="flex-1 overflow-y-auto bg-gray-50">
                <slot />
            </main>
        </div>
    </div>
</template>

<style scoped>
/* Scrollbar personalizado */
::-webkit-scrollbar {
    width: 6px;
}

::-webkit-scrollbar-track {
    background: rgba(0, 0, 0, 0.1);
    border-radius: 10px;
}

::-webkit-scrollbar-thumb {
    background: rgba(139, 92, 246, 0.5);
    border-radius: 10px;
}

::-webkit-scrollbar-thumb:hover {
    background: rgba(139, 92, 246, 0.7);
}
</style>
