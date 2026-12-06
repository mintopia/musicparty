import '~tabler/dist/css/tabler.css';
import '../sass/app.scss';
import '../sass/tabler-icons-subset.scss';
import {createInertiaApp} from '@inertiajs/vue3';
import type {DefineComponent} from 'vue';
import {rememberFramingOrigin} from '@/lib/embedSignIn';

rememberFramingOrigin();

const pages = import.meta.glob<DefineComponent>('./pages/**/*.vue');

createInertiaApp({
    progress: {color: 'var(--tblr-primary)', delay: 100, showSpinner: false},
    resolve: (name) => {
        const page = pages[`./pages/${name}.vue`];
        if (!page) {
            throw new Error(`Inertia page not found: ${name}`);
        }
        return page();
    },
});
