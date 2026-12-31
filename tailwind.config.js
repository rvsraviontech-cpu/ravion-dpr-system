import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.js',
        './public/js/**/*.js',
        './app/**/*.php',
        './config/ravion.php',
    ],

    theme: {
        extend: {
            colors: {
                brand: {
                    DEFAULT: '#0F2A52',
                    hover: '#1B3F73',
                    soft: '#E8F1FF',
                },
                accent: '#2563EB',
                gold: {
                    DEFAULT: '#E1A00E',
                    soft: '#FFF7E0',
                },
            },
            fontFamily: {
                sans: ['"Inter Variable"', 'Inter', ...defaultTheme.fontFamily.sans],
            },
        },
    },

    plugins: [forms],
};
