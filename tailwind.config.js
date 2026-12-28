import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.vue',
        // Utilidades JS que devuelven clases (p. ej. colores de estado de la agenda)
        './resources/js/**/*.js',
    ],

    theme: {
        extend: {
            // Colores del logo (portales de médicos y laboratorios)
            colors: {
                biolab: { azul: '#283a77', noche: '#1c2a5c', verde: '#058743', lima: '#5fb832', cielo: '#1287b5', fondo: '#f0f7f8' },
            },
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
        },
    },

    plugins: [forms],
};
