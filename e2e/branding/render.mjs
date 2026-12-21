// Renders every derived picture from assets/images/logo.svg (run by e2e/branding.sh).
import { chromium } from '@playwright/test';
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';

const logo = readFileSync('assets/images/logo.svg', 'utf8');
mkdirSync('.github/branding', { recursive: true });

const page = async (browser, w, h, body, css, file, transparent) => {
  const p = await browser.newPage({ viewport: { width: w, height: h }, deviceScaleFactor: 1 });
  await p.setContent(`<!doctype html><html><head><meta charset="utf-8"><style>
    html, body { margin: 0; background: ${transparent ? 'transparent' : '#ffffff'}; }
    body { width: ${w}px; height: ${h}px; display: flex; align-items: center; justify-content: center;
      font-family: "Liberation Sans", sans-serif; }
    svg { display: block; }
    ${css}
  </style></head><body>${body}</body></html>`);
  await p.evaluate(() => document.fonts.ready);
  await p.screenshot({ path: file, omitBackground: transparent, type: 'png' });
  await p.close();
};

const banner = (color) => `<div class="b">${logo}<div><div class="t">Vereinshafen</div><div class="s">Klar Schiff im Verein</div></div></div>`;
const bannerCss = (color) => `
  .b { display: flex; align-items: center; gap: 48px; color: ${color}; }
  .b svg { width: 220px; height: 220px; }
  .t { font-size: 96px; font-weight: 700; line-height: 1.1; }
  .s { font-size: 44px; line-height: 1.3; }`;

const browser = await chromium.launch();
const out = '.github/branding/';
await page(browser, 1200, 300, banner(), bannerCss('#1d273b'), out + 'banner-light.png', true);
await page(browser, 1200, 300, banner(), bannerCss('#ffffff'), out + 'banner-dark.png', true);
await page(browser, 512, 512, logo, 'svg { width: 400px; height: 400px; }', out + 'avatar.png', false);
await page(browser, 1280, 640, banner(), bannerCss('#1d273b').replace('220px', '260px').replace('220px', '260px'), out + 'social-preview.png', false);
await page(browser, 180, 180, logo, 'svg { width: 150px; height: 150px; }', 'public/apple-touch-icon.png', false);
await page(browser, 32, 32, logo, 'svg { width: 32px; height: 32px; }', '/tmp/favicon-32.png', true);

// ICO with one PNG entry
const png = readFileSync('/tmp/favicon-32.png');
const head = Buffer.alloc(22);
head.writeUInt16LE(0, 0); head.writeUInt16LE(1, 2); head.writeUInt16LE(1, 4);
head[6] = 32; head[7] = 32; head[8] = 0; head[9] = 0;
head.writeUInt16LE(1, 10); head.writeUInt16LE(32, 12);
head.writeUInt32LE(png.length, 14); head.writeUInt32LE(22, 18);
writeFileSync('public/favicon.ico', Buffer.concat([head, png]));
await browser.close();
