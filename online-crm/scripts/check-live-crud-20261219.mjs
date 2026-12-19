import {chromium,expect} from '@playwright/test';
import {randomBytes} from 'node:crypto';
import fs from 'node:fs';
if(process.env.CRM_LIVE_CRUD_APPROVED !== '1') throw Error('Set CRM_LIVE_CRUD_APPROVED=1 only after authorizing live synthetic employee CRUD.');
const base='https://crm.muruganlanddevelopers.com';
const browser=await chromium.connectOverCDP('http://127.0.0.1:9222');
const context=browser.contexts()[0];const page=await context.newPage();
const results=[];const failures=[];let employeeId;let token;
const stamp=Date.now();const email=`qa-crud-${stamp}@example.test`;const name=`QA CRUD ${stamp}`;const password=`Qa!${randomBytes(18).toString('hex')}Aa9`;
const check=(name,ok,detail='')=>{(ok?results:failures).push({name,detail});console.log(`${ok?'PASS':'FAIL'} ${name}${detail?' '+detail:''}`);};
try {
 await page.goto(base+'/employees');if(new URL(page.url()).pathname==='/login')throw Error('Dedicated browser is not signed in');
 const form=page.locator('form[action$="/employees"]').first();
 await form.locator('[name=name]').fill(name);await form.locator('[name=email]').fill(email);await form.locator('[name=role]').selectOption('sales_executive');
 const options=await form.locator('[name=team_id] option').evaluateAll(a=>a.filter(o=>o.value).map(o=>o.value));if(!options.length)throw Error('No active team; no production mutation performed');
 await form.locator('[name=team_id]').selectOption(options[0]);await form.locator('[name=password]').fill(password);await form.locator('[name=password_confirmation]').fill(password);
 await Promise.all([page.waitForNavigation(),form.locator('button').last().click()]);
 let row=page.locator('tbody tr').filter({hasText:email});await expect(row).toHaveCount(1);
 const deleteLink=await row.getByText('Delete',{exact:true}).getAttribute('href');employeeId=Number(deleteLink.match(/employees\/(\d+)/)[1]);
 const editForm=page.locator(`#employee-${employeeId} form`);
 check('Live website employee create/read',true);
 const detail=page.locator(`#employee-${employeeId}`);if(await detail.count())await detail.locator('summary').click();
 await editForm.locator('[name=name]').fill(name+' Updated');await editForm.locator('[name=password]').fill('');await editForm.locator('[name=password_confirmation]').fill('');
 await Promise.all([page.waitForNavigation(),editForm.locator('button').last().click()]);await expect(page.locator('tbody tr').filter({hasText:email})).toContainText(name+' Updated');check('Live website employee update/readback',true);
 const login=await context.request.post(base+'/api/mobile/v1/login',{data:{email,password,device_name:'QA synthetic CRUD test'},headers:{Accept:'application/json'}});
 check('Live mobile login',login.ok(),String(login.status()));const data=await login.json();token=data.token;if(!token)throw Error('Mobile login failed');
 const headers={Authorization:`Bearer ${token}`,Accept:'application/json'};
 for(const path of ['/me','/dashboard','/leads','/followups','/visits','/projects','/customers','/reports','/call-reports','/notifications','/team']){
  const response=await context.request.get(base+'/api/mobile/v1'+path,{headers});check(path==='/team'?'Sales employee team directory access blocked':'Live mobile read '+path,path==='/team'?response.status()===403:response.ok(),String(response.status()));
 }
 const denied=await context.request.get(base+'/api/mobile/v1/admin/directory',{headers});check('Employee blocked from admin directory',denied.status()===403,String(denied.status()));
 const profile=await context.request.patch(base+'/api/mobile/v1/profile',{headers,data:{name:name+' Mobile'}});check('Live mobile test profile update',profile.ok(),String(profile.status()));
 const me=await context.request.get(base+'/api/mobile/v1/me',{headers});check('Live mobile profile readback',(await me.json()).user?.name===name+' Mobile');
 const logout=await context.request.post(base+'/api/mobile/v1/logout',{headers,data:{}});check('Live mobile logout',logout.ok(),String(logout.status()));token=null;
 for(const path of ['/dashboard','/leads','/customers','/projects','/followups','/visits','/calendar','/bookings','/inventory','/reports','/reports/calls','/teams','/employees','/whatsapp']){
  const response=await page.goto(base+path);check('Live website read '+path,response?.ok(),String(response?.status()));
 }
} catch(e){check('Live CRUD workflow',false,e.message.split('\n')[0]);}
finally {
 if(employeeId){
  try {
   await page.goto(base+`/employees/${employeeId}/delete`);
   const form=page.locator('form').filter({has:page.locator('[name=confirmed]')});await form.locator('[name=confirmed]').check();
   await Promise.all([page.waitForNavigation(),form.locator('button').last().click()]);
   await page.goto(base+'/employees');check('Live website employee deletion and cleanup',await page.locator('tbody tr').filter({hasText:email}).count()===0);
  }catch(e){check('Test employee cleanup',false,`id=${employeeId} ${e.message.split('\n')[0]}`);}
 }
 fs.mkdirSync('storage/app/testing',{recursive:true});fs.writeFileSync('storage/app/testing/live-crud-20261219.json',JSON.stringify({at:new Date().toISOString(),results,failures,testEmployeeId:employeeId,scope:'Only synthetic employee changed; no customer, lead, booking, integration or broadcast mutated.'},null,2));
 console.log(JSON.stringify({passed:results.length,failed:failures.length}));await page.close();await browser.close();
}
if(failures.length)process.exitCode=1;
