(function(){
'use strict';
var c=window.HCWebPushConfig;
if(!c||!c.enabled||!('serviceWorker'in navigator)||!('PushManager'in window))return;
function b64(s){var p='='.repeat((4-s.length%4)%4);var raw=atob((s+p).replace(/-/g,'+').replace(/_/g,'/'));var out=new Uint8Array(raw.length);for(var i=0;i<raw.length;i++)out[i]=raw.charCodeAt(i);return out;}
function visitor(){try{return localStorage.getItem(c.visitorKey||'hc_ai_visitor_v49')||''}catch(e){return ''}}
/* The customer widget keeps its active support ticket in sessionStorage. Prefer
 * its live in-memory ticket ID, then fall back to both browser stores. */
function currentTicket(){if(!c.agent){try{if(typeof window.HCCustomerPushGetActiveTicket==='function'){var live=Number(window.HCCustomerPushGetActiveTicket())||0;if(live>0)return live;}}catch(e){}}var key=c.ticketKey||'hc_ai_sessions_v49_active_support_ticket';try{var a=parseInt(sessionStorage.getItem(key)||'0',10)||0;if(a>0)return a}catch(e){}try{var b=parseInt(localStorage.getItem(key)||'0',10)||0;if(b>0)return b}catch(e){}return 0}
function request(data,keepalive){var body=new URLSearchParams();Object.keys(data).forEach(function(k){body.set(k,typeof data[k]==='string'?data[k]:JSON.stringify(data[k]))});body.set('nonce',c.nonce);return fetch(c.ajax,{method:'POST',credentials:'same-origin',keepalive:!!keepalive,headers:{'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8'},body:body.toString()}).then(function(r){return r.json()}).then(function(r){if(!r||!r.success)throw new Error(r&&r.data&&r.data.message||'Push request failed');return r.data})}
function save(sub){var a=c.agent?'agent':'customer',ticket=c.agent?'0':String(currentTicket());if(a==='customer'&&Number(ticket)<1)return Promise.reject(new Error('Open your human-support conversation before linking push notifications.'));return request({action:'hc_web_push_subscribe',audience:a,visitor_id:visitor(),ticket_id:ticket,subscription:sub.toJSON()}).then(function(r){verifiedSubscription=true;try{if(a==='agent')localStorage.setItem('hc_web_push_agent_'+String(c.userId),'1');else localStorage.setItem('hc_web_push_ticket_'+String(ticket),'1')}catch(e){}window.dispatchEvent(new CustomEvent('hc-web-push-enabled',{detail:{ticketId:Number(ticket)||0}}));return r;});}
function enable(){return navigator.serviceWorker.register(c.serviceWorker,{scope:'/'}).then(function(reg){return reg.pushManager.getSubscription().then(function(sub){if(sub)return save(sub);return reg.pushManager.subscribe({userVisibleOnly:true,applicationServerKey:b64(c.publicKey)}).then(save);});}).then(function(result){heartbeat();return result;});}
function permission(){return ('Notification'in window)?Notification.permission:'unsupported';}
var verifiedSubscription=false;
function state(){var p=permission();return {permission:p,subscribed:verifiedSubscription,blocked:p==='denied',supported:p!=='unsupported'&&('serviceWorker'in navigator)&&('PushManager'in window)};}
function emitState(){window.dispatchEvent(new CustomEvent('hc-web-push-state',{detail:state()}));}
function renewalDb(){return new Promise(function(resolve,reject){if(!('indexedDB'in window))return reject(new Error('IndexedDB unavailable'));var req=indexedDB.open('hc-web-push-renewals',1);req.onupgradeneeded=function(){var db=req.result;if(!db.objectStoreNames.contains('subscriptions'))db.createObjectStore('subscriptions')};req.onsuccess=function(){resolve(req.result)};req.onerror=function(){reject(req.error||new Error('Could not open push renewal store'))}})}
function consumeRenewedSubscription(){if(!c.agent&&Number(currentTicket())<1)return Promise.resolve(false);return renewalDb().then(function(db){return new Promise(function(resolve,reject){var tx=db.transaction('subscriptions','readonly'),get=tx.objectStore('subscriptions').get('latest'),record=null;get.onsuccess=function(){record=get.result||null};get.onerror=function(){reject(get.error||new Error('Could not read renewed push subscription'))};tx.oncomplete=function(){db.close();resolve(record)};tx.onerror=function(){db.close();reject(tx.error||new Error('Could not read renewed push subscription'))}})}).then(function(record){if(!record||!record.subscription||!record.subscription.endpoint)return false;var payload=record.subscription,sub={endpoint:payload.endpoint,toJSON:function(){return payload}};return save(sub).then(function(){verifiedSubscription=true;emitState();return renewalDb().then(function(db){return new Promise(function(resolve){var tx=db.transaction('subscriptions','readwrite');tx.objectStore('subscriptions').delete('latest');tx.oncomplete=function(){db.close();resolve(true)};tx.onerror=function(){db.close();resolve(true)}})});})}).catch(function(){return false})}
function verifyBrowserSubscription(){return navigator.serviceWorker.getRegistration('/').then(function(reg){return reg?reg.pushManager.getSubscription():null}).then(function(sub){if(!sub){verifiedSubscription=false;emitState();return null}if(c.agent||Number(currentTicket())>0){return save(sub).then(function(){verifiedSubscription=true;emitState();return sub}).catch(function(){verifiedSubscription=false;emitState();return sub})}verifiedSubscription=false;emitState();return sub}).catch(function(){verifiedSubscription=false;emitState();return null})}
function enableFromGesture(){
 if(c.browserEnabled===false)return Promise.resolve({status:'disabled'});
 var p=permission();
 if(p==='unsupported')return Promise.resolve({status:'unsupported'});
 if(p==='denied')return Promise.resolve({status:'blocked'});
 var ask=p==='default'?Notification.requestPermission():Promise.resolve(p);
 return ask.then(function(granted){if(granted!=='granted'){emitState();return {status:granted==='denied'?'blocked':'not-granted'};}return enable().then(function(){emitState();return {status:'active'};});}).catch(function(error){emitState();return {status:'error',error:error};});
}
function isEnabled(){return verifiedSubscription===true}
window.HCWebPush={enable:enable,enableFromGesture:enableFromGesture,isEnabled:isEnabled,permission:permission,state:state,test:function(){if(!verifiedSubscription)return Promise.reject(new Error('Enable and save push notifications on this browser before sending a test.'));return navigator.serviceWorker.getRegistration('/').then(function(reg){return reg?reg.pushManager.getSubscription():null}).then(function(sub){if(!sub||!sub.endpoint)throw new Error('This browser has no active push subscription. Enable notifications again.');return request({action:'hc_web_push_agent_test',endpoint:sub.endpoint});})},disable:function(){return navigator.serviceWorker.getRegistration('/').then(function(reg){if(!reg)return;return reg.pushManager.getSubscription().then(function(sub){if(!sub)return;return request({action:'hc_web_push_unsubscribe',endpoint:sub.endpoint,visitor_id:visitor()}).then(function(){return sub.unsubscribe()})})})},isSupported:true,hasPermission:function(){return permission()==='granted'}};
function tabId(){try{var id=sessionStorage.getItem('hc_web_push_tab_id');if(!id){id=(window.crypto&&crypto.randomUUID)?crypto.randomUUID():('tab-'+Date.now()+'-'+Math.random().toString(16).slice(2));sessionStorage.setItem('hc_web_push_tab_id',id)}return id}catch(e){return 'tab-'+Date.now()}}
function activeTicket(){try{if(c.agent&&typeof window.HCAgentPushGetActiveTicket==='function')return Number(window.HCAgentPushGetActiveTicket())||0;if(!c.agent&&typeof window.HCCustomerPushGetActiveTicket==='function'){var id=Number(window.HCCustomerPushGetActiveTicket())||0;if(id&&typeof window.HCCustomerPushIsChatVisible==='function'&&!window.HCCustomerPushIsChatVisible())return 0;return id}}catch(e){}return 0}
function sendPresence(sub,forceHidden,keepalive){if(!sub||!sub.endpoint)return Promise.resolve();var visible=!forceHidden&&!document.hidden&&document.hasFocus(),ticket=visible?activeTicket():0;return request({action:'hc_web_push_presence',endpoint:sub.endpoint,client_id:tabId(),active_ticket_id:String(ticket),is_visible:visible?'1':'0',visitor_id:visitor()},!!keepalive).catch(function(error){if(error&&error.message&&!/no saved HelpCenter push subscription/i.test(error.message))console.debug('[HC Web Push] Presence update unavailable:',error.message)});}
function updatePresence(forceHidden,keepalive){return navigator.serviceWorker.getRegistration('/').then(function(reg){if(!reg)return null;return reg.pushManager.getSubscription()}).then(function(sub){if(sub)return sendPresence(sub,!!forceHidden,!!keepalive);}).catch(function(){})}
function heartbeat(){updatePresence(false)}
window.HCWebPush.updatePresence=heartbeat;
// A browser permission/subscription can predate the human-support escalation.
// Re-associate that same endpoint with the active HelpCenter ticket as soon as
// the ticket becomes available (including after same-tab navigation/refresh).
var lastBoundTicket=0,binding=false;
function bindExistingCustomerSubscription(){if(c.agent||permission()!=='granted'||binding)return;var ticket=currentTicket();if(!ticket||ticket===lastBoundTicket)return;binding=true;navigator.serviceWorker.getRegistration('/').then(function(reg){if(!reg)return null;return reg.pushManager.getSubscription()}).then(function(sub){if(!sub)return null;return save(sub)}).then(function(result){if(result){lastBoundTicket=ticket;emitState();heartbeat();}}).catch(function(error){verifiedSubscription=false;emitState();console.debug('[HC Web Push] Customer subscription binding deferred:',error&&error.message||error)}).finally(function(){binding=false;});}
window.addEventListener('hc-customer-support-ticket-active',function(){consumeRenewedSubscription().then(bindExistingCustomerSubscription)});navigator.serviceWorker.addEventListener('message',function(event){if(event.data&&event.data.type==='HC_PUSH_SUBSCRIPTION_RENEWED')consumeRenewedSubscription();});
// The service worker can renew a browser subscription while the page is closed.
// When this page is available, persist the renewed endpoint against the current
// human-support ticket using the normal ownership-checked AJAX endpoint.



function setButtonLabel(btn,label){if(!btn)return;var node=Array.prototype.find.call(btn.childNodes,function(n){return n.nodeType===3;});if(node)node.textContent=' '+label;else btn.appendChild(document.createTextNode(label));}
function buttonMessage(btn,result){
 if(!btn)return;
 if(result.status==='blocked'){setButtonLabel(btn,'Retry after allowing');btn.title='Open the site settings from the browser address bar, set Notifications to Allow, then click here again.';}
 else if(result.status==='active'){setButtonLabel(btn,'Push notifications enabled');btn.title='This browser is subscribed to HelpCenter push notifications.';}
 else if(result.status==='unsupported'){setButtonLabel(btn,'Notifications not supported');}
 else if(result.status==='disabled'){setButtonLabel(btn,'Notifications disabled by admin');}
 else if(result.status==='error'){setButtonLabel(btn,'Retry notification setup');btn.title=(result.error&&result.error.message)||'Push setup failed';console.warn('[HC Web Push]',result.error);}
 else {setButtonLabel(btn,'Enable notifications');}
}
// A denied permission cannot be prompted again by page JavaScript. The user must
// change this site's permission in browser settings, then retry from a user click.
document.addEventListener('click',function(e){var btn=e.target.closest('[data-hc-enable-push]');if(!btn)return;e.preventDefault();var original=btn.textContent;btn.disabled=true;enableFromGesture().then(function(result){buttonMessage(btn,result);window.dispatchEvent(new CustomEvent('hc-web-push-enable-result',{detail:result}));}).finally(function(){btn.disabled=false;if(!btn.isConnected)return;if(permission()==='granted'&&isEnabled())buttonMessage(btn,{status:'active'});else if(permission()==='denied')buttonMessage(btn,{status:'blocked'});else if(btn.textContent===original)btn.textContent='Enable notifications';});});
// Permission can be changed in browser settings while this tab is open. Refresh
// the UI on return/focus; the user then clicks Retry to create the subscription.
['focus','pageshow'].forEach(function(name){window.addEventListener(name,function(){emitState();heartbeat();});});window.addEventListener('blur',function(){updatePresence(true,true)});window.addEventListener('pagehide',function(){updatePresence(true,true)});document.addEventListener('visibilitychange',function(){if(!document.hidden){emitState();heartbeat();}else updatePresence(true,true);});window.setInterval(function(){bindExistingCustomerSubscription();heartbeat();},15000);
window.addEventListener('hc-web-push-state',function(e){var d=e.detail||{};document.querySelectorAll('[data-hc-enable-push]').forEach(function(btn){if(d.permission==='denied')buttonMessage(btn,{status:'blocked'});else if(d.permission==='granted'&&d.subscribed)buttonMessage(btn,{status:'active'});else if(d.permission==='granted')setButtonLabel(btn,'Finish enabling notifications');else if(d.permission==='default')setButtonLabel(btn,'Enable notifications');});});
if(navigator.permissions&&navigator.permissions.query){navigator.permissions.query({name:'notifications'}).then(function(status){status.addEventListener('change',emitState);}).catch(function(){});}
verifyBrowserSubscription().then(function(){return consumeRenewedSubscription()}).then(function(){heartbeat();bindExistingCustomerSubscription();});
})();
