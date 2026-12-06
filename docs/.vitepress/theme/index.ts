import type { Theme } from 'vitepress'
// Without Inter (loaded from Google Fonts); Figtree and Maple Mono are self-hosted below.
import DefaultTheme from 'vitepress/theme-without-fonts'
import { h } from 'vue'

import ArchifyDiagram from './ArchifyDiagram.vue'
import HeroLogo from './HeroLogo.vue'
import MagicMove from './MagicMove.vue'

import '@fontsource-variable/figtree/wght.css'
import '@fontsource-variable/figtree/wght-italic.css'
import '@fontsource/maple-mono/400.css'
import '@fontsource/maple-mono/400-italic.css'
import '@fontsource/maple-mono/700.css'
import './custom.css'

export default {
  extends: DefaultTheme,
  Layout: () => h(DefaultTheme.Layout, null, { 'home-hero-image': () => h(HeroLogo) }),
  enhanceApp({ app }) {
    app.component('ArchifyDiagram', ArchifyDiagram)
    app.component('MagicMove', MagicMove)
  },
} satisfies Theme
