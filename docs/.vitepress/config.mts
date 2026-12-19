import { defineConfig } from 'vitepress'

export default defineConfig({
  title: 'Vereinshafen',
  description: 'Club management, extensible by modules',
  themeConfig: {
    nav: [{ text: 'Developer handbook', link: '/dev/' }],
    socialLinks: [
      { icon: 'github', link: 'https://github.com/webcodingcat/vereinshafen' },
    ],
  },
})
