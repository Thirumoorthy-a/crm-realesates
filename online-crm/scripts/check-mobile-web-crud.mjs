import {chromium, expect} from '@playwright/test';
import fs from 'node:fs';
// Only synthetic records on the isolated SQLite QA server.
const base=process.env.CRM_BASE_URL||'http://127.0.0.1:8000';
if(!/^http:\/\/(127\.0\.0\.1|localhost):\d+$/.test(base))throw Error('Local QA only');
const browser=await chromium.launch({channel:'chrome',headless:true});
const page=await browser.newPage({viewport:{width:390,height:844}});
const results=[];
fs.mkdirSync('storage/app/ui-checks/responsive',{recursive:true});
async function submit(form){await Promise.all([page.waitForNavigation(),form.locator('button').last().click()]);await expect(page.locator('.notice.error')).toHaveCount(0);}
async function login(email,password){await page.goto(base+'/login');await page.locator('[name=email]').fill(email);await page.locator('[name=password]').fill(password);await submit(page.locator('form').filter({has:page.locator('[name=email]')}));}
try{
 await login('qa-admin@example.test','Local-QA-2026!');
 await page.goto(base+'/employees');
 const email=`mobile-browser-${Date.now()}@example.test`;
 let form=page.locator('form[action$="/employees"]').first();
 await form.locator('[name=name]').fill('Browser CRUD Employee');await form.locator('[name=email]').fill(email);
 await form.locator('[name=password]').fill('Browser-QA-2026!');await form.locator('[name=password_confirmation]').fill('Browser-QA-2026!');await submit(form);
 let row=page.locator('tbody tr').filter({hasText:email});await expect(row).toHaveCount(1);results.push('Employee create and mobile directory read');
 await row.getByText('Edit',{exact:true}).click();
 let details=page.locator('details').filter({has:page.locator(`input[value="${email}"]`)});
 form=details.locator('form');await form.locator('[name=name]').fill('Browser CRUD Updated');await form.locator('[name=password]').fill('Updated-QA-2026!');await form.locator('[name=password_confirmation]').fill('Updated-QA-2026!');await submit(form);
 row=page.locator('tbody tr').filter({hasText:email});await expect(row).toContainText('Browser CRUD Updated');results.push('Employee edit and password update');
 // A second session confirms the updated employee credentials without logging out admin.
 const member=await browser.newPage({viewport:{width:360,height:800}});await member.goto(base+'/login');await member.locator('[name=email]').fill(email);await member.locator('[name=password]').fill('Updated-QA-2026!');await Promise.all([member.waitForURL('**/leads'),member.locator('button[type=submit]').click()]);results.push('Employee website login');await member.close();
 await row.getByText('Delete',{exact:true}).click();await expect(page.getByRole('heading',{name:'Delete employee?'})).toBeVisible();await expect(page.locator('[name=confirmed]')).not.toBeChecked();await page.getByText('Cancel',{exact:true}).click();await expect(page.locator('tbody tr').filter({hasText:email})).toHaveCount(1);results.push('Employee delete cancellation preserves record');
 await page.locator('tbody tr').filter({hasText:email}).getByText('Delete',{exact:true}).click();await page.locator('[name=confirmed]').check();await submit(page.locator('form').filter({has:page.locator('[name=confirmed]')}));await expect(page.locator('tbody tr').filter({hasText:email})).toHaveCount(0);results.push('Employee confirmed deletion');
 await page.goto(base+'/leads');await page.locator('[data-lead-dialog-open]').click();form=page.locator('form[action$="/leads"]').first();const name=`Browser Lead ${Date.now()}`;
 await form.locator('[name=name]').fill(name);await form.locator('[name=phone]').fill('98'+Date.now().toString().slice(-8));await form.locator('[name=source]').selectOption({label:'Website'});await form.locator('[name=assignee_id]').selectOption({label:'Browser QA team - QA Executive'});await form.locator('[name=inquiry]').fill('Synthetic mobile browser CRUD check');await submit(form);
 row=page.locator('tbody tr').filter({hasText:name});await expect(row).toHaveCount(1);results.push('Lead create and responsive card read');
 const statusResponse=page.waitForResponse(r=>r.url().endsWith('/status')&&r.request().method()==='POST');await row.locator('select[name=status]').selectOption({label:'Contacted'});expect([200,302,303]).toContain((await statusResponse).status());await page.reload();row=page.locator('tbody tr').filter({hasText:name});await expect(row.locator('select[name=status]')).toHaveValue('Contacted');results.push('Lead status update from mobile card');await row.getByText('View lead',{exact:false}).first().click();await expect(page.getByRole('heading',{name:'Enquiry history',exact:true})).toBeVisible();results.push('Lead detail and enquiry history');
 const noteText=`Browser saved note ${Date.now()}`;form=page.locator('form[action$="/activities"]');await form.locator('[name=remarks]').fill(noteText);await form.locator('[name=outcome]').selectOption('Interested');await submit(form);await expect(page.locator('.timeline-entry').filter({hasText:noteText})).toHaveCount(1);results.push('Website note save and activity history readback');
 fs.writeFileSync('storage/app/ui-checks/responsive/crud.json',JSON.stringify({results},null,2));console.log(JSON.stringify({passed:results.length,results},null,2));
}finally{await browser.close();}
