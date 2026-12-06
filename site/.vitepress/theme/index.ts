import DefaultTheme from 'vitepress/theme';
import { h } from 'vue';
import HeroComposite from './components/HeroComposite.vue';
import HeroLogo from './components/HeroLogo.vue';
import './custom.css';

export default {
    extends: DefaultTheme,
    Layout: () =>
        h(DefaultTheme.Layout, null, {
            'home-hero-info-before': () => h(HeroLogo),
            'home-hero-image': () => h(HeroComposite),
        }),
};
