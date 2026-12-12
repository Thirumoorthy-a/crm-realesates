import {chromium} from '@playwright/test';
import fs from 'node:fs';
const base=process.env.CRM_BASE_URL||'http://127.0.0.1:8000';
if(!/^http:\/\/(127\.0\.0\.1|localhost):\d+$/.test(base))throw Error('This audit is restricted to the isolated local QA server.');
const dir='storage/app/ui-checks/responsive';fs.mkdirSync(dir,{recursive:true});
const browser=await chromium.launch({channel:'chrome',headless:true});
const page=await browser.newPage({viewport:{width:1440,height:960}});
const errors=[];page.on('pageerror',e=>errors.push(e.message));
await page.goto(base+'/login');await page.locator('[name=email]').fill('qa-admin@example.test');await page.locator('[name=password]').fill('Local-QA-2026!');
await Promise.all([page.waitForURL('**/leads'),page.locator('button[type=submit]').click()]);
const results=[];
for(const width of [320,360,390,768,1440]){
 await page.setViewportSize({width,height:900});
 for(const route of ['dashboard','leads','leads/1','employees','teams','projects','customers','followups','visits','inventory','bookings','integrations','reports','profile','company','calendar','analytics','marketing','visitors','bulk-assignment']){
  const response=await page.goto(base+'/'+route);await page.waitForLoadState('networkidle');
  const layout=await page.evaluate(()=>({viewport:innerWidth,document:document.documentElement.scrollWidth,overflow:[...document.querySelectorAll('body *')].filter(e=>{const s=getComputedStyle(e),r=e.getBoundingClientRect();return s.visibility!=='hidden'&&s.position!=='fixed'&&r.width>0&&r.right>innerWidth+2&&!e.closest('.table-wrap,.app-sidebar,.global-search-results');}).slice(0,5).map(e=>({tag:e.tagName,cls:e.className,width:Math.round(e.getBoundingClientRect().width)}))}));
  results.push({width,route,status:response.status(),...layout});
  if(width===390&&['dashboard','leads','employees','integrations'].includes(route))await page.screenshot({path:`${dir}/${route}-390.png`,fullPage:true});
 }
 if(width===390){await page.goto(base+'/dashboard');await page.locator('[data-lte-toggle=sidebar]').click();await page.waitForTimeout(350);const box=await page.locator('.app-sidebar').boundingBox();results.push({width,route:'sidebar-open',visible:box.x>=-1&&box.x<width});await page.screenshot({path:`${dir}/menu-390.png`});}
}
fs.writeFileSync(`${dir}/audit.json`,JSON.stringify({results,errors},null,2));
const failures=results.filter(r=>(r.status&&r.status!==200)||(r.document&&r.document>r.viewport+2)||r.visible===false);
console.log(JSON.stringify({pages:results.length,failures,errors},null,2));await browser.close();
if(failures.length||errors.length)process.exitCode=1;
