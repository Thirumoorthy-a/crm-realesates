import {chromium,expect} from '@playwright/test';
import {execFileSync} from 'node:child_process';
import fs from 'node:fs';
const base=process.env.CRM_BASE_URL||'http://127.0.0.1:8012';
if(!/^http:\/\/(127\.0\.0\.1|localhost):\d+$/.test(base))throw Error('Local QA only');
const fixture=JSON.parse(execFileSync('php',['scripts/prepare-inline-assignment.php'],{encoding:'utf8'}));
const browser=await chromium.launch({channel:'chrome',headless:true});
const page=await browser.newPage({viewport:{width:390,height:844}});const errors=[];page.on('pageerror',e=>errors.push(e.message));
const checks=[];
try{
 await page.goto(base+'/login');await page.locator('[name=email]').fill('qa-admin@example.test');await page.locator('[name=password]').fill('Local-QA-2026!');await Promise.all([page.waitForURL('**/leads'),page.locator('button[type=submit]').click()]);
 await page.goto(base+'/leads?q='+encodeURIComponent(fixture.name));
 await expect(page.getByLabel("Today's lead assignments")).toBeVisible();checks.push('Today assignment summary visible');
 await expect(page.locator(`[data-quick-assign="${fixture.automatic}"]`)).toHaveCount(0);checks.push('Automatic lead has no manual assignment control');
 let form=page.locator(`[data-quick-assign="${fixture.waiting}"]`);await expect(form).toHaveCount(1);
 const row=page.locator('tr').filter({has:form});await expect(row).toContainText('120255654933740547');await expect(row).toContainText('QA Green City');checks.push('Ad ID and campaign visible before assignment');
 await form.locator('[name=assigned_user_id]').selectOption(String(fixture.employee));await Promise.all([page.waitForNavigation(),form.getByRole('button',{name:'Assign',exact:true}).click()]);
 await expect(page.locator(`[data-quick-assign="${fixture.waiting}"]`)).toHaveCount(0);await expect(page.locator('tr').filter({hasText:fixture.name}).first()).toContainText('QA Executive');checks.push('Direct table assignment persists without opening lead');
 for(const width of [390,1440]){await page.setViewportSize({width,height:900});await page.goto(base+'/leads');const overflow=await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+2);expect(overflow).toBeFalsy();checks.push(`Lead page fits ${width}px`);}
 expect(errors).toEqual([]);fs.mkdirSync('storage/app/ui-checks/assignment',{recursive:true});await page.screenshot({path:'storage/app/ui-checks/assignment/lead-table.png',fullPage:true});fs.writeFileSync('storage/app/ui-checks/assignment/results.json',JSON.stringify({checks,errors},null,2));console.log(JSON.stringify({passed:checks.length,checks,errors},null,2));
}finally{await browser.close();}
