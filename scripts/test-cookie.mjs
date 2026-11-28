import { chromium } from 'playwright';
import assert from 'node:assert/strict';
const browser=await chromium.launch({headless:true});
try{
 for(const viewport of [{width:1280,height:800},{width:390,height:844}]){
 const page=await browser.newPage({viewport});
 await page.goto('http://127.0.0.1:4321/',{waitUntil:'load'});
 const banner=page.locator('#cookie-banner');
 await banner.waitFor({state:'visible'});
 await page.locator('#cookie-ack').click();
 await banner.waitFor({state:'hidden'});
 await page.reload();
 await banner.waitFor({state:'hidden'});
 await page.locator('[data-cookie-reopen]').click();
 await banner.waitFor({state:'visible'});
 await page.locator('#cookie-close').click();
 await banner.waitFor({state:'hidden'});
 await page.locator('[data-cookie-reopen]').click();
 await banner.waitFor({state:'visible'});
 await page.keyboard.press('Escape');
 await banner.waitFor({state:'hidden'});
 assert.equal(await page.locator('[data-cookie-reopen]').evaluate(e=>e===document.activeElement),true);
 await page.close();
 }
}finally{await browser.close();}
console.log('Cookie notice desktop/mobile interaction passed');