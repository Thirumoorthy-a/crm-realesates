<?php

$root=dirname(__DIR__);
$config=require $root.'/config/crm.php';
$schemas=[
 'Login'=>['type'=>'object','required'=>['email','password','device_name'],'properties'=>['email'=>['type'=>'string','format'=>'email'],'password'=>['type'=>'string'],'device_name'=>['type'=>'string','maxLength'=>100]]],
 'LeadCreate'=>['type'=>'object','required'=>['name','phone','source'],'properties'=>['name'=>['type'=>'string'],'phone'=>['type'=>'string'],'email'=>['type'=>'string','format'=>'email'],'source'=>['type'=>'string','enum'=>$config['sources']],'assignee_id'=>['type'=>'integer'],'inquiry'=>['type'=>'string'],'referrer_name'=>['type'=>'string']]],
 'LeadUpdate'=>['type'=>'object','required'=>['name','temperature','expected_updated_at'],'properties'=>['name'=>['type'=>'string'],'temperature'=>['type'=>'string','enum'=>['HOT','WARM','COLD']],'email'=>['type'=>['string','null']],'project_id'=>['type'=>['integer','null']],'budget_min'=>['type'=>['number','null']],'budget_max'=>['type'=>['number','null']],'plot_size'=>['type'=>['string','null']],'preferred_location'=>['type'=>['string','null']],'inquiry'=>['type'=>['string','null']],'expected_updated_at'=>['type'=>'string','format'=>'date-time'],'expected_version'=>['type'=>'integer','minimum'=>1]]],
 'Status'=>['type'=>'object','required'=>['status'],'properties'=>['status'=>['type'=>'string','enum'=>$config['statuses']],'lost_reason'=>['type'=>'string','description'=>'Required when status is Lost.']]],
 'CallNote'=>['type'=>'object','required'=>['outcome','remarks'],'properties'=>['outcome'=>['type'=>'string','enum'=>['Not reachable','Call back requested','Interested','Not interested','Wrong number','Already purchased','Budget mismatch','Other']],'remarks'=>['type'=>'string','maxLength'=>5000]]],
 'Schedule'=>['type'=>'object','required'=>['lead_id','due_at','type'],'properties'=>['lead_id'=>['type'=>'integer'],'due_at'=>['type'=>'string','format'=>'date-time'],'type'=>['type'=>'string','enum'=>['Call','WhatsApp','SMS','Email','Meeting','Site Visit','Other']],'remarks'=>['type'=>'string']]],
 'Task'=>['type'=>'object','required'=>['action'],'properties'=>['action'=>['type'=>'string','enum'=>['complete','cancel','reschedule']],'due_at'=>['type'=>'string','format'=>'date-time'],'remarks'=>['type'=>'string'],'outcome'=>['type'=>'string'],'expected_updated_at'=>['type'=>'string','format'=>'date-time'],'expected_version'=>['type'=>'integer','minimum'=>1]]],
 'VisitCreate'=>['type'=>'object','required'=>['lead_id','project_id','scheduled_at'],'properties'=>['lead_id'=>['type'=>'integer'],'project_id'=>['type'=>'integer'],'scheduled_at'=>['type'=>'string','format'=>'date-time'],'notes'=>['type'=>'string']]],
 'VisitUpdate'=>['type'=>'object','required'=>['status'],'properties'=>['status'=>['type'=>'string','enum'=>['SCHEDULED','COMPLETED','CANCELLED']],'feedback'=>['type'=>'string','description'=>'Required for completed visits.'],'scheduled_at'=>['type'=>'string','format'=>'date-time']]],
 'Assignment'=>['type'=>'object','required'=>['assigned_user_id','reason','idempotency_key'],'properties'=>['assigned_user_id'=>['type'=>'integer'],'reason'=>['type'=>'string'],'idempotency_key'=>['type'=>'string','minLength'=>16,'maxLength'=>100]]],
 'Device'=>['type'=>'object','required'=>['notifications_enabled'],'properties'=>['notifications_enabled'=>['type'=>'boolean'],'push_token'=>['type'=>['string','null'],'maxLength'=>4096]]],
 'Target'=>['type'=>'object','required'=>['user_id','month','bookings_target'],'properties'=>['user_id'=>['type'=>'integer'],'month'=>['type'=>'string','pattern'=>'^\d{4}-\d{2}$'],'bookings_target'=>['type'=>'integer','minimum'=>0]]],
 'Announcement'=>['type'=>'object','required'=>['message'],'properties'=>['message'=>['type'=>'string','maxLength'=>1000]]],
 'Profile'=>['type'=>'object','required'=>['name'],'properties'=>['name'=>['type'=>'string','maxLength'=>150]]],
 'Forgot'=>['type'=>'object','required'=>['email'],'properties'=>['email'=>['type'=>'string','format'=>'email']]],
 'ReminderAck'=>['type'=>'object','required'=>['kind','id','due_at','response'],'properties'=>['kind'=>['type'=>'string','enum'=>['followup','visit']],'id'=>['type'=>'integer'],'due_at'=>['type'=>'string','format'=>'date-time'],'response'=>['type'=>'string','enum'=>['ok','cancel']]]],
 'Error'=>['type'=>'object','properties'=>['message'=>['type'=>'string'],'errors'=>['type'=>'object','additionalProperties'=>['type'=>'array','items'=>['type'=>'string']]]]],
 'Lead'=>['type'=>'object','properties'=>['id'=>['type'=>'integer'],'name'=>['type'=>'string'],'phone'=>['type'=>'string'],'source'=>['type'=>'string'],'status'=>['type'=>'string'],'temperature'=>['type'=>'string'],'sync_version'=>['type'=>'integer'],'updated_at'=>['type'=>'string','format'=>'date-time'],'meta'=>['type'=>'object','description'=>'Per-enquiry Page/form attribution. Full history is returned by lead detail.']]],
];
$bodyMap=['login'=>'Login','forgot'=>'Forgot','createLead'=>'LeadCreate','edit'=>'LeadUpdate','status'=>'Status','note'=>'CallNote','schedule'=>'Schedule','task'=>'Task','scheduleVisit'=>'VisitCreate','visit'=>'VisitUpdate','assign'=>'Assignment','device'=>'Device','setTarget'=>'Target','announce'=>'Announcement','profile'=>'Profile','ack'=>'ReminderAck'];
$spec=['openapi'=>'3.1.0','info'=>['title'=>'Murugan CRM Mobile API','version'=>'1.1.0','description'=>'Existing role scopes and policies apply. Date/time inputs must include an offset. New mobile tokens use Sanctum; existing legacy tokens remain valid until expiry. Mutations may use Idempotency-Key. 409 means review current server data; never automatically overwrite.'],'servers'=>[['url'=>'https://crm.muruganlanddevelopers.com/public/api/mobile/v1']],'security'=>[['bearerAuth'=>[]]],'paths'=>[],'components'=>['securitySchemes'=>['bearerAuth'=>['type'=>'http','scheme'=>'bearer','bearerFormat'=>'Sanctum opaque token']],'schemas'=>$schemas]];
preg_match_all('/Route::(get|post|patch|put)\(\s*\x27([^\x27]+)\x27,\s*\[[^,]+,\s*\x27([^\x27]+)\x27\]/',file_get_contents($root.'/routes/api.php'),$matches,PREG_SET_ORDER);
foreach($matches as [, $method,$path,$action]) {
 $op=['operationId'=>$action,'summary'=>ucwords(preg_replace('/(?<!^)[A-Z]/',' $0',$action)),'responses'=>['200'=>['description'=>'Success. List responses contain data, current_page, last_page, total and next_page_url; object responses use the requested resource fields.']]];
 if(in_array($action,['login','forgot']))$op['security']=[];
 foreach([401=>'Sign in again',403=>'Not permitted',404=>'Record unavailable in authorized scope',409=>'Conflict or request key reused for different data',422=>'Validation failed',429=>'Rate limited'] as $code=>$text)$op['responses'][(string)$code]=['description'=>$text,'content'=>['application/json'=>['schema'=>['$ref'=>'#/components/schemas/Error']]]];
 if(str_contains($path,'{id}'))$op['parameters'][]=['in'=>'path','name'=>'id','required'=>true,'schema'=>$action==='read'?['type'=>'string','format'=>'uuid']:['type'=>'integer','minimum'=>1]];
 if($method==='get') {
  $queries=match($action){'leads'=>['q','status','source','temperature','stage','project_id','customer_id','today','pending','unassigned','from','to','page'],'reports'=>['from','to'],'followups','visits'=>['filter','date','page'],'lead'=>['history_page'],'customers'=>['q','page'],default=>['page']};
  foreach($queries as $query)$op['parameters'][]=['in'=>'query','name'=>$query,'schema'=>['type'=>'string']];
 } else $op['parameters'][]=['in'=>'header','name'=>'Idempotency-Key','required'=>false,'schema'=>['type'=>'string','minLength'=>16,'maxLength'=>100],'description'=>'Stable key per logical operation. Reuse only for an exact retry; applies to business mutations.'];
 if($action==='announce') $op['responses']['202']=['description'=>'Announcement queued'];
 if(isset($bodyMap[$action]))$op['requestBody']=['required'=>true,'content'=>['application/json'=>['schema'=>['$ref'=>'#/components/schemas/'.$bodyMap[$action]]]]];
 if(in_array($action,['createLead','schedule','scheduleVisit']))$op['responses']['201']=['description'=>'Created'];
 $spec['paths']['/'.$path][$method]=$op;
}
file_put_contents($root.'/docs/mobile-openapi.json',json_encode($spec,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
echo count($spec['paths'])." paths documented\n";
