import { defineConfig } from 'vitepress'

export default defineConfig({
  title: 'Vereinshafen',
  description: 'Club management, extensible by modules',
  themeConfig: {
    nav: [
      { text: "Operation guide", link: "/operation/" },
      { text: "Benutzerhandbuch", link: "/user/" },
      { text: "Developer handbook", link: "/dev/" },
    ],
    sidebar: {
      "/operation/": [{ text: "Operation guide", items: [
        { text: "Installation", link: "/operation/" },
        { text: "Settings", link: "/operation/settings" },
        { text: "Commands", link: "/operation/commands" },
      ] }],
      "/user/": [{ text: "Benutzerhandbuch", items: [{ text: "Einrichtung und Anmeldung", link: "/user/" }] }],
      "/dev/": [{ text: "Developer handbook", items: [{ text: "Handbook", link: "/dev/" }] }],
    },
    socialLinks: [
      { icon: 'github', link: 'https://github.com/webcodingcat/vereinshafen' },
    ],
  },
})
