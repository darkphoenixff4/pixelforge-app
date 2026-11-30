import {createInertiaApp} from '@inertiajs/vue3';
import ElementPlus from "element-plus";
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';

void createInertiaApp({
    title: (title) => (title ? `${title} - Pixelforge App` : "Pixelforge App"),
    layout: (name) => {
        switch (true) {
            case name.startsWith('auth/'):
                return AuthLayout;
            default:
                return AppLayout;
        }
    },
    withApp: (app) => {
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
        app.use(ElementPlus);
    },
    progress: {
        color: '#4B5563',
    },
});
