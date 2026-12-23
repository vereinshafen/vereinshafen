import { defineConfig } from 'vitepress'

export default defineConfig({
  lang: 'de-DE',
  title: 'Vereinshafen',
  description: 'Vereinsverwaltung, erweiterbar durch Module',
  transformHead({ siteConfig }) {
    return [['link', { rel: 'icon', type: 'image/svg+xml', href: `${siteConfig.site.base}logo.svg` }]]
  },
  themeConfig: {
    logo: '/logo.svg',
    nav: [
      { text: "Betriebshandbuch", link: "/operation/" },
      { text: "Benutzerhandbuch", link: "/user/" },
      { text: "Entwicklerhandbuch", link: "/dev/" },
    ],
    sidebar: {
      "/operation/": [{ text: "Betriebshandbuch", items: [
        { text: "Installation", link: "/operation/" },
        { text: "Einstellungen", link: "/operation/settings" },
        { text: "Befehle", link: "/operation/commands" },
        { text: "Module", link: "/operation/modules" },
        { text: "Sicherung", link: "/operation/backup" },
        { text: "Notfälle", link: "/operation/emergency" },
        { text: "Sicher betreiben", link: "/operation/safe-operation" },
      ] }],
      "/user/": [{ text: "Benutzerhandbuch", items: [{ text: "Einrichtung und Anmeldung", link: "/user/" }] }],
      "/dev/": [{ text: "Entwicklerhandbuch", items: [
        { text: "Handbuch", link: "/dev/" },
        { text: "Module bauen", link: "/dev/modules" },
        { text: "Ein Modul im eigenen Repository", link: "/dev/module-repository" },
        { text: "Sicherheitsprüfung", link: "/dev/security-review" },
      ] }],
    },
    socialLinks: [
      { icon: 'github', link: 'https://github.com/vereinshafen/vereinshafen' },
    ],
    outline: { label: 'Auf dieser Seite' },
    docFooter: { prev: 'Vorherige Seite', next: 'Nächste Seite' },
    darkModeSwitchLabel: 'Erscheinungsbild',
    lightModeSwitchTitle: 'Zum hellen Design wechseln',
    darkModeSwitchTitle: 'Zum dunklen Design wechseln',
    sidebarMenuLabel: 'Menü',
    returnToTopLabel: 'Nach oben',
    skipToContentLabel: 'Zum Inhalt springen',
    notFound: {
      title: 'Seite nicht gefunden',
      quote: 'Diese Seite gibt es nicht (mehr).',
      linkLabel: 'zur Startseite',
      linkText: 'Zur Startseite',
    },
  },
})
