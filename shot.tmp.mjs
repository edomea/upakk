import { chromium } from 'playwright';
const b = await chromium.launch({ executablePath: '/usr/bin/google-chrome' });
for (const [name, url, w] of [['home','/',1280],['home-m','/',390],['ricetta','/ricette/lagane-e-ceci/',1280],['ricette','/ricette/',1280],['dispensa','/dispensa/fagioli/',1280],['progetto','/il-progetto/',1280]]) {
  const p = await b.newPage({ viewport: { width: w, height: 900 } });
  await p.goto('http://localhost:4330' + url);
  await p.screenshot({ path: `/tmp/${name}.png`, fullPage: true });
}
await b.close();
