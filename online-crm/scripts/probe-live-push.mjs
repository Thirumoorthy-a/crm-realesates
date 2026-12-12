import fs from 'node:fs';
import {randomUUID} from 'node:crypto';
const base='https://crm.muruganlanddevelopers.com/public/api/mobile/v1';
const report={checked_at:new Date().toISOString(),api:base,test_sent:false};
let token;
async function request(path,method='GET',body){
 const response=await fetch(base+path,{method,redirect:'error',signal:AbortSignal.timeout(20000),headers:{Accept:'application/json','Content-Type':'application/json',...(token?{Authorization:`Bearer ${token}`}:{}) ,...(path==='/announcements'?{'Idempotency-Key':report.request_key}:{})},...(body?{body:JSON.stringify(body)}:{})});
 const text=await response.text();let data={};try{data=JSON.parse(text);}catch{}
 return {status:response.status,data};
}
try{
 if(!process.env.CRM_PROBE_EMAIL||!process.env.CRM_PROBE_PASSWORD)throw Error('Credentials missing');
 const login=await request('/login','POST',{email:process.env.CRM_PROBE_EMAIL,password:process.env.CRM_PROBE_PASSWORD,device_name:'One-time push readiness check'});
 report.login_status=login.status;
 if(login.status===200&&typeof login.data.token==='string'){
  token=login.data.token;
  const me=await request('/me');report.profile_status=me.status;
  if(me.status===200){report.push_configured=me.data.push_configured===true;report.can_announce=me.data.can_announce===true;}
  const again=await request('/me');report.repeated_auth_status=again.status;
  if(process.env.CRM_PUSH_TEST_ALL==='1'&&report.push_configured&&report.can_announce&&again.status===200){
   const time=new Intl.DateTimeFormat('en-IN',{timeZone:'Asia/Kolkata',dateStyle:'medium',timeStyle:'short'}).format(new Date());
   report.request_key='push-test-'+randomUUID();
   report.test_message=`Murugan CRM push test (${time}). Please confirm that this alert appears and plays a sound.`;
   report.test_attempted=true;
   const sent=await request('/announcements','POST',{message:report.test_message});
   report.announcement_status=sent.status;report.test_sent=sent.status===202&&sent.data.queued===true;
   if(report.test_sent){
    const inbox=await request('/notifications');report.inbox_status=inbox.status;
    report.admin_inbox_received=Array.isArray(inbox.data.data)&&inbox.data.data.some(n=>String(n.data?.message||'').includes(report.test_message));
   }
  }
 }
}catch(error){report.error=error.cause?.code||error.name;}
finally{
 if(token){try{const logout=await request('/logout','POST');report.logout_status=logout.status;}catch{report.logout_status='network_error';}token=undefined;}
 const output=JSON.stringify(report,null,2);fs.writeFileSync('../crm-mobile/test-artifacts/live-push-readiness.json',output);console.log(output);
}
