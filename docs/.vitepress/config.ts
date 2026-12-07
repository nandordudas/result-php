import { defineConfig } from 'vitepress'

const repo = 'https://github.com/nandordudas/result-php'
const packagist = 'https://packagist.org/packages/nandordudas/result-php'

export default defineConfig({
  title: 'result-php',
  description: 'Typed Result<T, E> for PHP 8.5: generator do-notation, #[\\NoDiscard], enum and class errors, generics for PHPStan and Mago.',
  base: '/result-php/', // GitHub Pages project site: https://nandordudas.github.io/result-php/
  lang: 'en-US',
  cleanUrls: true,
  lastUpdated: true,
  srcExclude: ['README.md'],
  head: [
    ['link', { rel: 'icon', type: 'image/svg+xml', href: '/result-php/logo.svg' }],
    ['meta', { name: 'theme-color', content: '#7c3aed' }],
    ['meta', { property: 'og:title', content: 'result-php' }],
    ['meta', { property: 'og:description', content: 'Typed Result<T, E> for PHP 8.5' }],
  ],
  markdown: {
    theme: { light: 'github-light', dark: 'github-dark' },
    lineNumbers: true,
  },
  themeConfig: {
    nav: [
      { text: 'Guide', link: '/guide/getting-started', activeMatch: '/guide/' },
      { text: 'Recipes', link: '/recipes/forms', activeMatch: '/recipes/' },
      { text: 'API', link: '/reference/api', activeMatch: '/reference/' },
      { text: 'Slides', link: 'https://nandordudas.github.io/result-php/slides/' },
      { text: 'Packagist', link: packagist },
      { text: 'result-ts', link: 'https://nandordudas.github.io/result-ts/' },
    ],
    sidebar: {
      '/guide/': [
        {
          text: 'Guide',
          items: [
            { text: 'Getting started', link: '/guide/getting-started' },
            { text: 'Why Result', link: '/guide/why' },
            { text: 'Errors: enums and classes', link: '/guide/errors' },
            { text: 'Generators', link: '/guide/generators' },
            { text: 'Interop', link: '/guide/interop' },
            { text: 'Static analysis', link: '/guide/static-analysis' },
            { text: 'Coming from result-ts', link: '/guide/from-result-ts' },
            { text: 'AI agent skill', link: '/guide/agent-skill' },
          ],
        },
      ],
      '/recipes/': [
        {
          text: 'Recipes',
          items: [
            { text: 'Form validation & controllers', link: '/recipes/forms' },
            { text: 'HTTP client', link: '/recipes/http' },
            { text: 'File management', link: '/recipes/files' },
            { text: 'Database transaction', link: '/recipes/transaction' },
            { text: 'Database layer', link: '/recipes/database' },
            { text: 'State machine', link: '/recipes/state-machine' },
            { text: 'Queues and worker processes', link: '/recipes/queue' },
          ],
        },
      ],
      '/reference/': [
        {
          text: 'Reference',
          items: [
            { text: 'API', link: '/reference/api' },
            { text: 'Performance', link: '/reference/performance' },
          ],
        },
      ],
    },
    logo: '/logo.svg',
    socialLinks: [{ icon: 'github', link: repo }],
    editLink: { pattern: `${repo}/edit/main/docs/:path`, text: 'Edit this page on GitHub' },
    search: { provider: 'local' },
    outline: { level: [2, 3] },
    footer: { message: 'Released under the MIT License.', copyright: 'Copyright © 2026 Nandor Dudas' },
  },
})
