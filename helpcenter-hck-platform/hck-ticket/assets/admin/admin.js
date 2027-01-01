/**
 * HCK Ticket System - Admin JS
 */
(function() {
    'use strict';
    
    var data = window.hckData || {};
    var hckAdminMaxAttachmentMb = Math.max(1, Number(data.maxAttachmentSizeMb) || 10);
    var hckAdminMaxAttachmentBytes = hckAdminMaxAttachmentMb * 1024 * 1024;
    var hckAdminAllowedAttachmentTypes = Array.isArray(data.allowedAttachmentTypes)
        ? data.allowedAttachmentTypes.map(function(ext) { return String(ext || '').trim().toLowerCase(); }).filter(function(ext) { return /^[a-z0-9]+$/.test(ext); })
        : ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'zip', 'doc', 'docx'];
    function hckAdminCanStageFile(file) {
        if (!file || Number(file.size) <= 0) {
            toast('The selected file is empty.', 'error');
            return false;
        }
        if (Number(file.size) > hckAdminMaxAttachmentBytes) {
            toast('File "' + String(file.name || 'attachment') + '" exceeds ' + hckAdminMaxAttachmentMb + 'MB.', 'error');
            return false;
        }
        var parts = String(file.name || '').toLowerCase().split('.');
        var extension = parts.length > 1 ? parts.pop() : '';
        if (!extension || hckAdminAllowedAttachmentTypes.indexOf(extension) < 0) {
            var allowedLabel = hckAdminAllowedAttachmentTypes.length ? hckAdminAllowedAttachmentTypes.join(', ') : 'none';
            toast('File type .' + (extension || 'unknown') + ' is not allowed. Allowed types: ' + allowedLabel + '.', 'error');
            return false;
        }
        return true;
    }
    var hckAdminRealtimeConnection = null, hckAdminRealtimeConnectPromise = null, hckAdminRealtimeConnected = false;
    var hckAdminThread = document.getElementById('hckAdminTicketThread');
    var hckAdminAfterId = hckAdminThread ? Number(hckAdminThread.getAttribute('data-after-id') || 0) : 0;
    var hckAdminPollBusy = false, hckAdminPollTimer = null;
    function hckAdminEscape(value) { return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) { return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]); }); }
    var hckAgentAlertMuted = false, hckAgentAlertVolume = Math.max(0, Math.min(1, Number(data.alertVolume) || 0.9));
    var hckAgentAlertUnlocked = false, hckAgentAudio = null;
    var hckAgentMutedKey = 'hc_agent_alert_muted_' + String(data.userId || 'agent');
    var hckAgentVolumeKey = 'hc_agent_alert_volume_' + String(data.userId || 'agent');
    try { hckAgentAlertMuted = localStorage.getItem(hckAgentMutedKey) === '1'; var savedVolume = localStorage.getItem(hckAgentVolumeKey); if (savedVolume !== null) hckAgentAlertVolume = Math.max(0, Math.min(1, Number(savedVolume) || 0)); } catch (e) {}
    function hckAgentUnlockAudio() { hckAgentAlertUnlocked = true; try { var C=window.AudioContext||window.webkitAudioContext; if(C&&!hckAgentAudio)hckAgentAudio=new C(); if(hckAgentAudio&&hckAgentAudio.state==='suspended')hckAgentAudio.resume(); } catch(e) {} }
    function hckAgentRefreshBrowserPermission() {
        var label=document.getElementById('hckHeaderAlertPermission'),enableButton=document.getElementById('hckHeaderAlertDesktop'),testButton=document.getElementById('hckHeaderAlertPushTest');
        if(!label)return;
        var pushState=(window.HCWebPush&&typeof window.HCWebPush.state==='function')?window.HCWebPush.state():null;
        var permission=('Notification' in window)?Notification.permission:'unsupported';
        var supported=permission!=='unsupported'&&('serviceWorker' in navigator)&&('PushManager' in window);
        var enrolled=data.browserNotificationsEnabled!==false&&data.pushConfigured===true&&pushState&&pushState.subscribed;
        if(data.browserNotificationsEnabled===false)label.textContent='Disabled by the site administrator';
        else if(data.pushConfigured!==true)label.textContent='Web Push is not configured · ask an administrator to finish setup';
        else if(!supported)label.textContent='Push notifications are not supported by this browser';
        else if(enrolled)label.textContent='Push subscription saved on this device';
        else if(permission==='denied')label.textContent='Blocked · allow this site in browser settings';
        else if(permission==='granted')label.textContent='Permission granted · finish device setup';
        else label.textContent='Not enabled on this device';
        if(enableButton)enableButton.disabled=data.browserNotificationsEnabled===false||data.pushConfigured!==true||!supported;
        if(testButton){testButton.hidden=!enrolled;testButton.disabled=!enrolled;}
    }
    function hckAgentDesktopNotify(sender,content) {
        if(!document.hidden||!('Notification' in window)||Notification.permission!=='granted')return;if(window.HCWebPush&&typeof window.HCWebPush.isEnabled==='function'&&window.HCWebPush.isEnabled())return;
        try{
            var snippet=String(content||'New customer message').replace(/[\s]+/g,' ').trim().slice(0,150);
            var notice=new Notification('New customer reply · Ticket #'+Number(data.ticketId||0),{body:(sender?String(sender)+': ':'')+snippet,tag:'hck-ticket-'+Number(data.ticketId||0),renotify:false});
            notice.onclick=function(){try{window.focus();notice.close();}catch(e){}};
        }catch(e){/* Native notifications are optional; the ticket transcript remains authoritative. */}
    }
    function hckAgentPlayAlert() {
        if (data.alertsEnabled === false || hckAgentAlertMuted || !hckAgentAlertUnlocked || hckAgentAlertVolume <= 0) return;
        try { var C=window.AudioContext||window.webkitAudioContext; if(!C)return; if(!hckAgentAudio)hckAgentAudio=new C(); var c=hckAgentAudio; if(c.state==='suspended')c.resume();
            var sounds={urgent:[1046,1318,1568,1318,1046],bell:[660,990,1320,990],classic:[988,784,988,784,1318],digital:[784,784,1174,784],chime:[880,1174,1568],soft:[523,659,784]}; var name=String(data.alertSound||'urgent'),notes=sounds[name]||sounds.urgent,base=c.currentTime;
            notes.forEach(function(hz,i){var o=c.createOscillator(),g=c.createGain(),at=base+i*.16;o.type=name==='digital'?'square':'sine';o.frequency.setValueAtTime(hz,at);g.gain.setValueAtTime(.0001,at);g.gain.exponentialRampToValueAtTime(Math.max(.01,hckAgentAlertVolume)*.85,at+.018);g.gain.exponentialRampToValueAtTime(.0001,at+.24);o.connect(g);g.connect(c.destination);o.start(at);o.stop(at+.26);});
        } catch(e) { /* Browser audio is optional; transcript remains authoritative. */ }
    }
    function hckInitHeaderAlerts() {
        var host=document.getElementById('hckHeaderAlertControl'),toggle=document.getElementById('hckHeaderAlertToggle'),panel=document.getElementById('hckHeaderAlertPanel'); if(!host||!toggle||!panel)return;
        var enabled=document.getElementById('hckHeaderAlertEnabled'),volume=document.getElementById('hckHeaderAlertVolume'),output=document.getElementById('hckHeaderAlertVolumeValue'),status=document.getElementById('hckHeaderAlertStatus');
        enabled.checked=!hckAgentAlertMuted; enabled.disabled=data.alertsEnabled===false; volume.value=String(hckAgentAlertVolume); output.value=Math.round(hckAgentAlertVolume*100)+'%';
        status.textContent=data.alertsEnabled===false?'Sound alerts are disabled by the site administrator.':'Administrator sound: '+String(data.alertSound||'urgent')+'. Your mute and volume preference applies to this agent in this browser.';
        toggle.addEventListener('click',function(){hckAgentUnlockAudio();panel.hidden=!panel.hidden;toggle.setAttribute('aria-expanded',panel.hidden?'false':'true');});
        enabled.addEventListener('change',function(){hckAgentAlertMuted=!enabled.checked;try{localStorage.setItem(hckAgentMutedKey,hckAgentAlertMuted?'1':'0')}catch(e){}});
        volume.addEventListener('input',function(){hckAgentAlertVolume=Math.max(0,Math.min(1,Number(volume.value)||0));output.value=Math.round(hckAgentAlertVolume*100)+'%';try{localStorage.setItem(hckAgentVolumeKey,String(hckAgentAlertVolume))}catch(e){}});
        document.getElementById('hckHeaderAlertTest').addEventListener('click',function(){hckAgentUnlockAudio();if(data.alertsEnabled!==false&&!hckAgentAlertMuted)hckAgentPlayAlert();});
        document.getElementById('hckHeaderAlertClose').addEventListener('click',function(){panel.hidden=true;toggle.setAttribute('aria-expanded','false');});
        var pushTestButton=document.getElementById('hckHeaderAlertPushTest');
        if(pushTestButton)pushTestButton.addEventListener('click',function(){
            if(!window.HCWebPush||typeof window.HCWebPush.test!=='function'){status.textContent='The shared Web Push client is not available on this page.';return;}
            pushTestButton.disabled=true;pushTestButton.textContent='Sending server push test…';
            window.HCWebPush.test().then(function(result){status.textContent=result.message||'The push service accepted the test.';})
                .catch(function(error){status.textContent=error&&error.message?error.message:'Push test failed. Check the Web Push setup.';})
                .finally(function(){hckAgentRefreshBrowserPermission();});
        });
        window.addEventListener('hc-web-push-state',hckAgentRefreshBrowserPermission);
        window.addEventListener('hc-web-push-enable-result',function(event){
            var result=event.detail||{};
            if(result.status==='error'&&result.error)status.textContent=result.error.message||'Browser push setup failed.';
            hckAgentRefreshBrowserPermission();
        });
        hckAgentRefreshBrowserPermission();
        document.addEventListener('click',hckAgentUnlockAudio,{once:true});
        function moveFloatingAlerts(){var moved=false;document.querySelectorAll('button,a,[role="button"],[onclick]').forEach(function(el){if(el===toggle||host.contains(el)||el.classList.contains('hck-alerts-moved-to-header'))return;var label=String(el.innerText||el.textContent||'').replace(/\s+/g,' ').trim();if(!/^(?:🔔\s*)?Alerts$/i.test(label))return;if(window.getComputedStyle(el).position!=='fixed')return;el.classList.add('hck-alerts-moved-to-header');['position','right','left','top','bottom','inset','z-index','transform','margin','box-shadow'].forEach(function(k){el.style.removeProperty(k)});el.style.setProperty('position','static','important');el.style.setProperty('inset','auto','important');el.style.setProperty('margin','0 8px 0 0','important');el.style.setProperty('z-index','auto','important');host.parentNode.insertBefore(el,host);moved=true;});return moved;}
        if(!moveFloatingAlerts()&&!window.__hckAlertsObserver){var observer=new MutationObserver(function(){if(moveFloatingAlerts()){observer.disconnect();window.__hckAlertsObserver=null;}});window.__hckAlertsObserver=observer;observer.observe(document.body,{childList:true,subtree:true});window.setTimeout(function(){if(window.__hckAlertsObserver===observer){observer.disconnect();window.__hckAlertsObserver=null;}},10000);}
    }
    hckInitHeaderAlerts();
    function hckAdminEnhanceHandoff(card) {
        if (!card || card.dataset.rendered === '1') return;
        var rawNode = card.querySelector('.hck-handoff-brief-raw');
        var target = card.querySelector('.hck-handoff-brief-rendered');
        if (!rawNode || !target) return;
        var raw = String(rawNode.textContent || '').replace(/\r/g, '').trim();
        var lines = raw.split('\n'), meta = {}, sections = {}, current = '';
        var headings = {
            'CUSTOMER’S ORIGINAL CONCERN':'concern', "CUSTOMER'S ORIGINAL CONCERN":'concern',
            'CONVERSATION BACKGROUND':'background','LATEST CUSTOMER UPDATE':'customer',
            'LATEST HUMAN-AGENT UPDATE':'agent','EXISTING AI CONVERSATION SUMMARY':'ai'
        };
        lines.forEach(function(line,index){
            var t=String(line||'').trim(), upper=t.toUpperCase();
            if (index===0 && /HELPCENTER HANDOFF BRIEF/i.test(t)) return;
            if (!current) {
                var m=t.match(/^(Source conversation|Customer|Transferred by|Transferred at|Handoff reason):\s*(.*)$/i);
                if(m){meta[m[1].toLowerCase()]=m[2];return;}
            }
            if (headings[upper]) { current=headings[upper]; sections[current]=[]; return; }
            if(current) sections[current].push(t);
        });
        Object.keys(sections).forEach(function(k){sections[k]=sections[k].join('\n').trim();});
        var bg=sections.background||'', statLine=(bg.match(/Customer messages:\s*\d+[^\n]*/i)||[])[0]||'';
        var statsMatch=statLine.match(/Customer messages:\s*(\d+)\s*·\s*AI replies:\s*(\d+)\s*·\s*Human-agent replies:\s*(\d+)\s*·\s*Private notes:\s*(\d+)\s*·\s*System events:\s*(\d+)/i);
        var stats=statsMatch?[['Customer',statsMatch[1]],['AI replies',statsMatch[2]],['Agent replies',statsMatch[3]],['Private notes',statsMatch[4]],['System events',statsMatch[5]]]:[];
        bg=bg.replace(/^Customer messages:.*\n?/i,'').replace(/The complete imported AI and human-support transcript[\s\S]*$/i,'').trim();
        function section(title,icon,body,extra){if(!body)return '';return '<section class="hck-handoff-section '+(extra||'')+'"><h4><i class="fas '+icon+'"></i>'+hckAdminEscape(title)+'</h4><p>'+hckAdminEscape(body)+'</p></section>';}
        function formatHandoffSummary(value){
            var lines=String(value||'').replace(/\r/g,'').split('\n'),out=[],listOpen=false;
            function inline(text){return hckAdminEscape(text).replace(/\*\*(.+?)\*\*/g,'<strong>$1</strong>').replace(/(^|[^*])\*([^*]+)\*($|[^*])/g,'$1<em>$2</em>').replace(/`([^`]+)`/g,'<code>$1</code>');}
            function closeList(){if(listOpen){out.push('</ul>');listOpen=false;}}
            lines.forEach(function(line){var t=String(line||'').trim();if(!t){closeList();return;}var h=t.match(/^(#{1,4})\s+(.+)$/);if(h){closeList();out.push('<h'+Math.min(4,h[1].length+1)+'>'+inline(h[2])+'</h'+Math.min(4,h[1].length+1)+'>');return;}var li=t.match(/^(?:[-*•])\s+(.+)$/);if(li){if(!listOpen){out.push('<ul>');listOpen=true;}out.push('<li>'+inline(li[1])+'</li>');return;}closeList();out.push('<p>'+inline(t)+'</p>');});closeList();return out.join('');
        }
        function metaItem(label,value,icon){if(!value)return '';return '<div class="hck-handoff-meta"><small><i class="fas '+icon+'"></i>'+hckAdminEscape(label)+'</small><strong>'+hckAdminEscape(value)+'</strong></div>';}
        var metaHtml=[metaItem('Source conversation',meta['source conversation'],'fa-comments'),metaItem('Customer',meta.customer,'fa-user'),metaItem('Transferred by',meta['transferred by'],'fa-user-check'),metaItem('Transferred at',meta['transferred at'],'fa-clock'),metaItem('Handoff reason',meta['handoff reason'],'fa-arrow-right-arrow-left')].join('');
        var statsHtml=stats.map(function(x){return '<div class="hck-handoff-stat"><strong>'+hckAdminEscape(x[1])+'</strong><small>'+hckAdminEscape(x[0])+'</small></div>';}).join('');
        var ai=sections.ai||'';var privacy='Private internal context for authorized support agents. This summary is not sent to the customer. The original message timeline remains preserved below.';
        target.innerHTML='<div class="hck-handoff-card"><header><div><strong><i class="fas fa-clipboard-check"></i> HelpCenter follow-up summary</strong><small>Context transferred from the original conversation</small></div><span>PRIVATE · AGENTS ONLY</span></header><div class="hck-handoff-meta-grid">'+metaHtml+'</div>'+section('Customer’s original concern','fa-circle-exclamation',sections.concern||'No separate detailed concern was recorded.','is-concern')+'<section class="hck-handoff-section"><h4><i class="fas fa-chart-simple"></i>Conversation background</h4>'+(statsHtml?'<div class="hck-handoff-stats">'+statsHtml+'</div>':'')+'<p>'+hckAdminEscape(bg||'The complete original conversation is preserved in the ticket history.')+'</p></section><div class="hck-handoff-grid">'+section('Latest customer update','fa-user',sections.customer||'No separate customer message was found.')+section('Latest human-agent update','fa-headset',sections.agent||'No human-agent reply was recorded before handoff.')+'</div>'+(ai?'<section class="hck-handoff-section is-ai-summary"><h4><i class="fas fa-wand-magic-sparkles"></i>Existing AI conversation summary</h4><div class="hck-handoff-richtext">'+formatHandoffSummary(ai)+'</div></section>':'')+'<div class="hck-handoff-private"><i class="fas fa-lock"></i>'+hckAdminEscape(privacy)+'</div></div>';
        card.dataset.rendered = '1';
    }
    function hckAdminReflowGroups() {
        if (!hckAdminThread) return;
        hckAdminThread.querySelectorAll('[data-hc-time-gap="1"]').forEach(function(node){node.remove();});
        var previous = null;
        Array.prototype.forEach.call(hckAdminThread.querySelectorAll('.hck-admin-msg'), function (row) {
            var key = row.getAttribute('data-sender-key') || '', at = Date.parse(String(row.getAttribute('data-created-at') || '').replace(' ','T'));
            var adjacent = !!(previous && previous.node && previous.node.nextElementSibling === row);
            var delta = adjacent && Number.isFinite(at) && Number.isFinite(previous.at) ? at - previous.at : 0;
            var grouped = !!(adjacent && key && previous.key === key && delta >= 0 && delta <= 300000);
            row.classList.toggle('is-grouped', grouped);
            previous = {node:row,key:key,at:at};
        });
    }
    function hckAdminEnhanceThread() {
        if (!hckAdminThread) return;
        hckAdminThread.querySelectorAll('[data-hck-handoff-brief]').forEach(hckAdminEnhanceHandoff);
        hckAdminReflowGroups();
    }
    function hckAdminFormatMessageTime(value) {
        var raw=String(value||'').trim();
        if(!raw)return 'Time unavailable';
        var parsed=new Date(raw.indexOf('T')>=0?raw:raw.replace(' ','T'));
        if(!Number.isFinite(parsed.getTime()))return raw.replace('T',' ');
        var months=['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
        var hour=parsed.getHours(),ampm=hour>=12?'pm':'am';hour=hour%12||12;
        return parsed.getDate()+' '+months[parsed.getMonth()]+' · '+hour+':'+String(parsed.getMinutes()).padStart(2,'0')+':'+String(parsed.getSeconds()).padStart(2,'0')+' '+ampm;
    }
    function hckAdminAppendMessage(message) {
        if (!hckAdminThread || !message || message.is_internal) return;
        var clientId=String(message.client_message_id||''),id=Number(message.id)||0;
        var existing=clientId?hckAdminThread.querySelector('[data-client-message-id="'+CSS.escape(clientId)+'"]'):null;
        if(existing){if(id){existing.id='msg-'+id;existing.setAttribute('data-message-id',String(id));}if(message.created_at){existing.setAttribute('data-created-at',String(message.created_at).replace(' ','T'));var existingTime=existing.querySelector('.hck-msg-time');if(existingTime){existingTime.setAttribute('data-time',String(message.created_at));existingTime.setAttribute('title',String(message.created_at));existingTime.textContent=hckAdminFormatMessageTime(message.created_at);}}if(message.user_id){var existingSender=String(message.sender_type||'customer').toLowerCase(),existingAgent=['agent','staff','ai'].indexOf(existingSender)!==-1;existing.setAttribute('data-user-id',String(message.user_id));existing.setAttribute('data-sender-type',existingAgent?'agent':'customer');existing.setAttribute('data-sender-key',(existingAgent?'agent':'customer')+':'+String(message.user_id));}hckAdminAfterId=Math.max(hckAdminAfterId,id);hckAdminReflowGroups();return;}
        if(id&&document.getElementById('msg-'+id))return;
        var row=document.createElement('div'), sender=String(message.sender_type||'customer').toLowerCase(), isAgentSender=['agent','staff','ai'].indexOf(sender)!==-1||(!message.sender_type&&!!message.is_admin), name=message.sender_name||(isAgentSender?'Support':'Customer'), internal=!!message.is_internal;
        if(!internal && !(Number(message.user_id||0) && Number(message.user_id)===Number(data.userId||0))) hckAgentPlayAlert();
        if(!internal && ['customer','visitor','user'].indexOf(sender)!==-1) hckAgentDesktopNotify(name,message.content);
        row.className='hck-admin-msg '+(internal?'hck-admin-msg-internal':(isAgentSender?'hck-admin-msg-admin':'hck-admin-msg-customer'));
        var userKey=String(message.user_id||name).toLowerCase();row.setAttribute('data-sender-key',(internal?'internal':isAgentSender?'agent':'customer')+':'+userKey);row.setAttribute('data-sender-type',internal?'internal':isAgentSender?'agent':'customer');row.setAttribute('data-is-internal',internal?'1':'0');row.setAttribute('data-user-id',String(message.user_id||''));row.setAttribute('data-created-at',message.created_at||new Date().toISOString());row.setAttribute('data-sender-name',name);
        if(id){row.id='msg-'+id;row.setAttribute('data-message-id',String(id));} if(clientId)row.setAttribute('data-client-message-id',clientId);
        var avatar=document.createElement('div');avatar.className='hck-admin-msg-avatar';if(isAgentSender){var agentIcon=document.createElement('i');agentIcon.className='fas fa-headset';avatar.appendChild(agentIcon);}else{avatar.textContent=String(name).trim().charAt(0).toUpperCase()||'?';}
        var content=document.createElement('div');content.className='hck-admin-msg-content';
        var head=document.createElement('div');head.className='hck-admin-msg-head';var strong=document.createElement('strong');strong.textContent=name;var role=document.createElement('span');role.className='hck-role '+(isAgentSender?'hck-role-admin':'hck-role-customer');role.textContent=isAgentSender?'Agent':'Customer';head.appendChild(strong);head.appendChild(role);
        var body=document.createElement('div');body.className='hck-admin-msg-body';var textNode=document.createElement('div');textNode.className='hck-msg-text';textNode.textContent=message.content||'';body.appendChild(textNode);
        var files=document.createElement('div');files.className='hck-admin-msg-files';(message.attachments||[]).forEach(function(att){if(!att.url)return;var link=document.createElement('a');link.className='hck-file-link';link.href=att.url;link.target='_blank';link.rel='noopener';link.textContent=att.name||'Attachment';files.appendChild(link);});if(files.childNodes.length)body.appendChild(files);
        var stamp=document.createElement('span');stamp.className='hck-msg-time';stamp.setAttribute('data-time',String(message.created_at||new Date().toISOString()));stamp.setAttribute('title',String(message.created_at||''));stamp.textContent=hckAdminFormatMessageTime(message.created_at||new Date().toISOString());body.appendChild(stamp);
        content.appendChild(head);content.appendChild(body);row.appendChild(avatar);row.appendChild(content);hckAdminThread.appendChild(row);hckAdminAfterId=Math.max(hckAdminAfterId,id);hckAdminEnhanceThread();hckAdminThread.scrollTop=hckAdminThread.scrollHeight;
    }
    function hckAdminReceive(event,eventName,channelName){if(eventName!=='hck.message'||channelName!=='hck-customer-'+Number(data.ticketId||0))return;hckAdminAppendMessage(event&&event.message);}
    if(data.ticketId&&data.realtimeEnabled&&window.HCRealtimeClient&&window.Ably){
        hckAdminRealtimeConnectPromise=window.HCRealtimeClient.connect({ajaxUrl:data.ajaxUrl,nonce:data.nonce,channelType:'hck_ticket',ticketId:Number(data.ticketId)},hckAdminReceive,function(state){hckAdminRealtimeConnected=state==='connected';hckAdminConfigurePolling();if(window.console&&console.debug)console.debug('[HCK Ably] Admin ticket realtime:',state);}).then(function(c){hckAdminRealtimeConnection=c;hckAdminRealtimeConnected=true;hckAdminConfigurePolling();return c;}).catch(function(e){hckAdminRealtimeConnected=false;console.warn('[HCK Ably] Admin ticket realtime unavailable; fallback active.',e);return null;});
    }
    function hckAdminPublish(message){if(!hckAdminRealtimeConnectPromise)return Promise.resolve(false);return hckAdminRealtimeConnectPromise.then(function(c){if(!c||message._hcPublishCancelled)return false;var publicMessage=Object.assign({},message);delete publicMessage._hcPublishCancelled;return c.publishTo('hck-agent-'+Number(data.ticketId),'hck.message',{ticket_id:Number(data.ticketId),message:publicMessage}).then(function(){return true;}).catch(function(e){console.warn('[HCK Ably] Agent direct publish failed.',e);return false;});}).catch(function(){return false;});}
    function hckAdminServerRelay(message){var fd=new FormData();fd.append('action','hck_publish_realtime_message');fd.append('nonce',data.nonce||'');fd.append('ticket_id',String(data.ticketId));fd.append('client_message_id',String(message.client_message_id));fd.append('message',String(message.content||''));return fetch(data.ajaxUrl,{method:'POST',body:fd,credentials:'same-origin',cache:'no-store'}).then(function(r){return r.json();}).then(function(r){if(!r||!r.success)throw new Error(r&&r.data&&r.data.message||'Realtime server relay failed.');console.info('[HCK Realtime] Admin pre-save relay acknowledged.',{ticket_id:data.ticketId,client_message_id:message.client_message_id});return true;}).catch(function(e){console.warn('[HCK Realtime] Admin relay failed; database recovery remains available.',e);return false;});}
    function hckAdminDeliver(message){var timer,direct=hckAdminPublish(message);return Promise.race([direct,new Promise(function(resolve){timer=window.setTimeout(function(){resolve(false);},650);})]).then(function(ok){window.clearTimeout(timer);if(ok)return true;message._hcPublishCancelled=true;return hckAdminServerRelay(message);});}
    function hckAdminPoll(){if(!hckAdminThread||hckAdminPollBusy||document.hidden||!data.ticketId)return;hckAdminPollBusy=true;var fd=new FormData();fd.append('action','hck_poll_new_messages');fd.append('nonce',data.nonce||'');fd.append('ticket_id',String(data.ticketId));fd.append('after_id',String(hckAdminAfterId));fetch(data.ajaxUrl,{method:'POST',body:fd,credentials:'same-origin',cache:'no-store'}).then(function(r){return r.json();}).then(function(r){if(!r||!r.success||!r.data)return;(r.data.messages||[]).forEach(hckAdminAppendMessage);hckAdminAfterId=Math.max(hckAdminAfterId,Number(r.data.last_id)||0);}).catch(function(){}).finally(function(){hckAdminPollBusy=false;});}
    function hckAdminConfigurePolling(){if(hckAdminPollTimer)window.clearInterval(hckAdminPollTimer);hckAdminPollTimer=null;if(hckAdminThread&&data.ticketId)hckAdminPollTimer=window.setInterval(hckAdminPoll,hckAdminRealtimeConnected?30000:1800);}
    if(hckAdminThread&&data.ticketId){hckAdminEnhanceThread();hckAdminConfigurePolling();}
    document.addEventListener('visibilitychange',function(){if(!document.hidden)hckAdminPoll();});
    
    // =============================================
    // TICKET LIST BULK ASSIGNMENT + CREATE ON BEHALF
    // =============================================
    function hckAdminPostForm(action,form,extra){var fd=new FormData(form);fd.set('action',action);fd.set('nonce',data.nonce||fd.get('nonce')||'');Object.keys(extra||{}).forEach(function(k){fd.set(k,extra[k]);});return fetch(data.ajaxUrl,{method:'POST',credentials:'same-origin',body:fd}).then(function(r){return r.json();});}
    var bulkSelectAll=document.getElementById('hckBulkSelectAll'),bulkChecks=Array.prototype.slice.call(document.querySelectorAll('.hck-bulk-ticket-check')),bulkCount=document.getElementById('hckBulkSelectedCount');
    function hckBulkRefresh(){var n=bulkChecks.filter(function(c){return c.checked;}).length;if(bulkCount)bulkCount.textContent=n+' selected';if(bulkSelectAll){bulkSelectAll.checked=!!bulkChecks.length&&n===bulkChecks.length;bulkSelectAll.indeterminate=n>0&&n<bulkChecks.length;}}
    if(bulkSelectAll){bulkSelectAll.addEventListener('change',function(){bulkChecks.forEach(function(c){c.checked=bulkSelectAll.checked;});hckBulkRefresh();});bulkChecks.forEach(function(c){c.addEventListener('change',hckBulkRefresh);});hckBulkRefresh();}
    var bulkAssignBusy=false;
    function hckBulkAssign(agentId){
        if(bulkAssignBusy)return;
        var ids=bulkChecks.filter(function(c){return c.checked;}).map(function(c){return c.value;});
        if(!ids.length){toast('Select at least one ticket.','error');return;}
        var overrideControl=document.getElementById('hckBulkQueueOverride');
        var overrideQueueExclusion=!!(agentId&&overrideControl&&overrideControl.checked);
        if(!confirm(agentId?'Assign '+ids.length+' selected ticket(s) to this agent?':'Remove the current agent from '+ids.length+' selected ticket(s)?'))return;
        if(overrideQueueExclusion&&!confirm('This explicitly overrides the selected agent’s HCK queue exclusion. The override will be recorded in each ticket assignment history. Continue?'))return;
        var controls=[bulkAssignBtn,bulkRemoveBtn].filter(Boolean);
        var originals=controls.map(function(button){return {button:button,html:button.innerHTML,disabled:!!button.disabled};});
        bulkAssignBusy=true;
        controls.forEach(function(button){
            button.disabled=true;
            button.setAttribute('aria-busy','true');
        });
        var fd=new FormData();
        fd.append('action','hck_bulk_assign_tickets');
        fd.append('nonce',data.nonce||'');
        fd.append('agent_id',String(agentId));
        fd.append('override_queue_exclusion',overrideQueueExclusion?'1':'0');
        ids.forEach(function(id){fd.append('ticket_ids[]',id);});
        var reloadQueued=false;
        fetch(data.ajaxUrl,{method:'POST',credentials:'same-origin',body:fd})
            .then(function(response){
                return response.text().then(function(raw){
                    var payload;
                    try{payload=JSON.parse(raw);}catch(error){throw new Error('The server returned an invalid bulk-assignment response (HTTP '+response.status+').');}
                    if(!response.ok||!payload||!payload.success)throw new Error((payload&&payload.data&&payload.data.message)||'Bulk assignment failed (HTTP '+response.status+').');
                    return payload;
                });
            })
            .then(function(payload){
                var resultData=payload.data||{},hasPartialFailure=Number(resultData.capacity_skipped||0)>0||Number(resultData.failed||0)>0;
                toast(resultData.message||'Bulk assignment completed.',hasPartialFailure?'warning':'success');
                reloadQueued=true;
                window.setTimeout(function(){window.location.reload();},700);
            })
            .catch(function(error){
                toast(error&&error.message||'Bulk assignment failed.','error');
            })
            .finally(function(){
                bulkAssignBusy=false;
                if(!reloadQueued)originals.forEach(function(item){
                    if(!item.button.isConnected)return;
                    item.button.disabled=item.disabled;
                    item.button.innerHTML=item.html;
                    item.button.removeAttribute('aria-busy');
                });
            });
    }
    var bulkAssignBtn=document.getElementById('hckBulkAssignBtn'),bulkRemoveBtn=document.getElementById('hckBulkRemoveBtn'),bulkAgent=document.getElementById('hckBulkAgentSelect');
    if(bulkAssignBtn)bulkAssignBtn.addEventListener('click',function(){if(!bulkAgent||!bulkAgent.value){toast('Choose an agent first.','error');return;}hckBulkAssign(bulkAgent.value);});
    if(bulkRemoveBtn)bulkRemoveBtn.addEventListener('click',function(){hckBulkAssign(0);});
    var createOnBehalf=document.getElementById('hckCreateOnBehalfForm');
    if(createOnBehalf)createOnBehalf.addEventListener('submit',function(e){e.preventDefault();var btn=createOnBehalf.querySelector('button[type="submit"]'),status=document.getElementById('hckCreateOnBehalfStatus');if(btn){btn.disabled=true;btn.textContent='Creating…';}if(status)status.textContent='Saving ticket and sending customer confirmation…';hckAdminPostForm('hck_create_ticket_on_behalf',createOnBehalf,{}).then(function(r){if(!r||!r.success)throw new Error(r&&r.data&&r.data.message||'Ticket could not be created.');if(status)status.textContent=r.data.message||'Ticket created.';toast(r.data.message||'Ticket created.');window.location.href=r.data.redirect;}).catch(function(err){if(status)status.textContent=err.message||'Could not create ticket.';toast(err.message||'Could not create ticket.','error');if(btn){btn.disabled=false;btn.innerHTML='<i class="fas fa-ticket-alt"></i> Create ticket';}});});

    // =============================================
    // TOAST
    // =============================================
    function toast(msg, type) {
        type = type || 'success';
        var el = document.getElementById('hckAdminToast');
        if (!el) return;
        el.className = 'hck-admin-toast hck-admin-toast-' + type + ' show';
        var icon = document.createElement('i');
        icon.className = 'fas fa-' + (type === 'success' ? 'check-circle' : 'exclamation-circle');
        el.replaceChildren(icon, document.createTextNode(' ' + String(msg == null ? '' : msg)));
        setTimeout(function() {
            el.classList.remove('show');
        }, 2500);
    }
    
    // =============================================
    // AJAX
    // =============================================
    function ajax(action, payload, onSuccess, onError) {
        var fd = payload instanceof FormData ? payload : new FormData();
        if (!(payload instanceof FormData)) {
            Object.keys(payload || {}).forEach(function(k) {
                fd.append(k, payload[k]);
            });
        }
        fd.append('action', action);
        fd.append('nonce', data.nonce);
        
        var xhr = new XMLHttpRequest();
        xhr.open('POST', data.ajaxUrl, true);
        xhr.onload = function() {
            try {
                var res = JSON.parse(xhr.responseText);
                if (res.success) {
                    if (onSuccess) onSuccess(res.data);
                    if (res.data && res.data.message) toast(res.data.message, 'success');
                } else {
                    var err = res.data || { message: 'Error' };
                    toast(err.message, 'error');
                    if (onError) onError(err);
                }
            } catch (e) {
                toast('Invalid response', 'error');
                if (onError) onError(e);
            }
        };
        xhr.onerror = function() { toast('Network error', 'error'); if (onError) onError(new Error('Network error')); };
        xhr.send(fd);
    }
    
    // Resend the single-use secure claim link for an unclaimed guest ticket.
    document.addEventListener('click', function(event) {
        var button = event.target.closest('#hckResendGuestAccess');
        if (!button || button.disabled) return;
        if (!window.confirm('Send a new secure ticket access link to the customer email saved on this ticket? The previous link will stop working.')) return;
        button.disabled = true;
        ajax('hck_resend_guest_access', { ticket_id: button.getAttribute('data-ticket-id') }, function() {
            button.innerHTML = '<i class="fas fa-check"></i> Access email queued';
        }, function() { button.disabled = false; });
    });

    // =============================================
    // CHANGE STATUS
    // =============================================
    window.hckAdminChangeStatus = function(status) {
        var ticketId = getTicketId();
        var select = document.getElementById('hckStatusSelect');
        if (!ticketId || !select || select.disabled) return;

        var previousStatus = select.getAttribute('data-saved-status') || select.value;
        if (status === previousStatus) return;

        select.disabled = true;
        ajax('hck_admin_change_status', { ticket_id: ticketId, status: status }, function() {
            select.setAttribute('data-saved-status', status);
            setTimeout(function() { location.reload(); }, 800);
        }, function() {
            select.value = previousStatus;
            select.disabled = false;
            setTimeout(function() { location.reload(); }, 1200);
        });
    };
    
    // =============================================
    // CHANGE PRIORITY
    // =============================================
    window.hckAdminChangePriority = function(priority) {
        var ticketId = getTicketId();
        if (!ticketId) return;
        ajax('hck_admin_change_priority', { ticket_id: ticketId, priority: priority });
    };
    
    // =============================================
    // CHANGE AGENT
    // =============================================
    window.hckAdminChangeAgent = function(agentId) {
        var ticketId = getTicketId();
        if (!ticketId) return;
        var overrideControl=document.getElementById('hckQueueOverrideSingle');
        var overrideQueueExclusion=!!(agentId&&overrideControl&&overrideControl.checked);
        if(overrideQueueExclusion&&!confirm('This explicitly overrides the selected agent’s HCK queue exclusion. The override will be recorded in ticket assignment history. Continue?'))return;
        ajax('hck_admin_change_agent', { ticket_id: ticketId, agent_id: agentId, override_queue_exclusion: overrideQueueExclusion?1:0 });
    };
    
    function getTicketId() {
        var url = window.location.pathname;
        var match = url.match(/view\/(\d+)/);
        return match ? match[1] : null;
    }
    
    // =============================================
    // FILE PREVIEW
    // =============================================
    window.hckAdminPreviewFiles = function(input) {
        var container = document.getElementById('hckAdminReplyFiles');
        if (!container || !input || !input.files) return;
        container.replaceChildren();
        for (var i = 0; i < input.files.length; i++) {
            var f = input.files[i];
            var row = document.createElement('div');
            row.className = 'hck-admin-file-item';
            var icon = document.createElement('i');
            icon.className = 'fas fa-paperclip';
            row.appendChild(icon);
            row.appendChild(document.createTextNode(' ' + String(f.name || 'Attachment') + ' (' + (f.size / 1048576).toFixed(2) + ' MB)'));
            container.appendChild(row);
        }
    };
    
    // =============================================
    // ADMIN FILE HANDLING
    // =============================================
    var adminFileData = new DataTransfer();

    window.hckAdminAddFiles = function(input) {
        for (var i = 0; i < input.files.length; i++) {
            var f = input.files[i];
            if (!hckAdminCanStageFile(f)) continue;
            var dup = false;
            for (var j = 0; j < adminFileData.files.length; j++) {
                if (adminFileData.files[j].name === f.name && adminFileData.files[j].size === f.size) {
                    dup = true; break;
                }
            }
            if (!dup) adminFileData.items.add(f);
        }
        input.files = adminFileData.files;
        renderAdminFiles();
    };

    function renderAdminFiles() {
        var container = document.getElementById('hckAdminReplyFiles');
        if (!container) return;
        container.replaceChildren();
        for (var i = 0; i < adminFileData.files.length; i++) {
            (function(idx) {
                var f = adminFileData.files[idx];
                var row = document.createElement('div');
                row.className = 'hck-admin-file-chip';

                var iconWrap = document.createElement('div');
                iconWrap.className = 'hck-admin-file-chip-icon';
                var icon = document.createElement('i');
                icon.className = 'fas fa-paperclip';
                iconWrap.appendChild(icon);

                var info = document.createElement('div');
                info.className = 'hck-admin-file-chip-info';
                var name = document.createElement('div');
                name.className = 'hck-admin-file-chip-name';
                name.textContent = String(f.name || 'Attachment');
                var size = document.createElement('div');
                size.className = 'hck-admin-file-chip-size';
                size.textContent = (f.size / 1048576).toFixed(2) + ' MB';
                info.appendChild(name);
                info.appendChild(size);

                var remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'hck-admin-file-chip-remove';
                remove.title = 'Remove';
                remove.textContent = '×';
                remove.addEventListener('click', function(e) {
                    e.preventDefault();
                    var dt = new DataTransfer();
                    for (var k = 0; k < adminFileData.files.length; k++) {
                        if (k !== idx) dt.items.add(adminFileData.files[k]);
                    }
                    adminFileData = dt;
                    var inp = document.getElementById('hckAdminReplyInput');
                    if (inp) inp.files = adminFileData.files;
                    renderAdminFiles();
                });

                row.appendChild(iconWrap);
                row.appendChild(info);
                row.appendChild(remove);
                container.appendChild(row);
            })(i);
        }
    }

    // =============================================
    // PAGINATED TICKET TRANSCRIPT — load older messages without reloading
    // =============================================
    var olderMessagesBtn = document.getElementById('hckLoadOlderMessages');
    if (olderMessagesBtn) {
        olderMessagesBtn.addEventListener('click', function() {
            var thread = document.getElementById('hckAdminTicketThread');
            if (!thread || olderMessagesBtn.disabled) return;
            var beforeId = parseInt(thread.getAttribute('data-before-id') || '0', 10);
            var ticketId = parseInt(thread.getAttribute('data-ticket-id') || '0', 10);
            if (!beforeId || !ticketId) return;
            var oldHeight = thread.scrollHeight;
            var oldTop = thread.scrollTop;
            olderMessagesBtn.disabled = true;
            olderMessagesBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Loading...';
            ajax('hck_load_older_messages', {ticket_id: ticketId, before_id: beforeId}, function(result) {
                if (result.html) {
                    var marker = thread.querySelector('.hck-thread-older-wrap');
                    if (marker) marker.insertAdjacentHTML('afterend', result.html);
                    hckAdminEnhanceThread();
                    thread.scrollTop = thread.scrollHeight - oldHeight + oldTop;
                }
                thread.setAttribute('data-before-id', String(result.next_before_id || ''));
                if (!result.has_more || !result.next_before_id) {
                    var wrap = thread.querySelector('.hck-thread-older-wrap');
                    if (wrap) wrap.remove();
                } else {
                    olderMessagesBtn.disabled = false;
                    olderMessagesBtn.innerHTML = '<i class="fas fa-chevron-up"></i> Load older messages';
                }
                var status = document.getElementById('hckOlderMessagesStatus');
                if (status) status.textContent = result.has_more ? 'Loaded ' + (result.loaded || 0) + ' older messages' : 'All messages loaded';
            }, function(error) {
                olderMessagesBtn.disabled = false;
                olderMessagesBtn.innerHTML = '<i class="fas fa-chevron-up"></i> Try again';
                // ajax() already displays the server error toast.
            });
        });
    }

    if (hckAdminThread) {
        hckAdminThread.addEventListener('click', function (event) {
            var edit = event.target.closest('[data-hck-edit-note]'), del = event.target.closest('[data-hck-delete-note]');
            if (!edit && !del) return;
            var button = edit || del, messageId = Number(button.getAttribute(edit ? 'data-hck-edit-note' : 'data-hck-delete-note'));
            var row = button.closest('.hck-admin-msg'); if (!messageId || !row) return;
            if (edit) {
                var body = row.querySelector('.hck-admin-msg-body');
                var next = window.prompt('Edit this private note:', body ? body.textContent : '');
                if (next === null) return;
                ajax('hck_edit_internal_note', {ticket_id:Number(data.ticketId), message_id:messageId, message:next}, function (result) {
                    if (body) body.textContent = result.message_text || next;
                    var audit = row.querySelector('.hck-note-edited');
                    if (!audit) { audit=document.createElement('div'); audit.className='hck-note-edited'; row.insertBefore(audit,row.querySelector('.hck-admin-msg-footer')); }
                    audit.innerHTML='<i class="fas fa-pen"></i> Edited by '+hckAdminEscape(result.edited_by_name||'you')+' · '+hckAdminEscape(result.edited_at||'');
                });
            } else if (window.confirm('Delete this private note? The text will be removed, and a deletion record will remain.')) {
                ajax('hck_delete_internal_note', {ticket_id:Number(data.ticketId), message_id:messageId}, function (result) {
                    row.classList.add('is-deleted');
                    row.innerHTML='<div class="hck-note-action-marker"><i class="fas fa-trash"></i><span>Private note deleted by '+hckAdminEscape(result.deleted_by_name||'you')+' · '+hckAdminEscape(result.deleted_at||'')+'</span></div>';
                });
            }
        });
    }

    // =============================================
    // ADMIN REPLY FORM — with progress
    // =============================================
    var replyForm = document.getElementById('hckAdminReplyForm');
    var hckAdminPersistenceQueue = Promise.resolve();
    if (replyForm) {
        replyForm.addEventListener('submit', function(e) {
            e.preventDefault();
            var btn = document.getElementById('hckAdminReplyBtn');
            if (!btn) return;
            var orig = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending...';
            btn.disabled = true;

            var formData = new FormData(replyForm);
            formData.append('action', 'hck_send_reply');
            formData.append('nonce', data.nonce);
            var clientId = (window.crypto && crypto.randomUUID) ? crypto.randomUUID() : ('hck-admin-' + Date.now() + '-' + Math.random().toString(16).slice(2));
            formData.append('client_message_id', clientId);
            var msgText = String(formData.get('message') || '').trim();
            var internalNote = !!formData.get('internal');
            var fileField = replyForm.querySelector('input[type=file]');
            var hasFiles = !!(fileField && fileField.files && fileField.files.length);
            var isIndependentText = !!(msgText && !internalNote && !hasFiles);
            var pendingRow = null;
            if (msgText && !internalNote && !hasFiles && hckAdminThread) {
                pendingRow = document.createElement('div');
                var pendingTime = new Date().toISOString();
                var pendingName = data.userName || data.agentName || 'You';
                pendingRow.className = 'hck-admin-msg hck-admin-msg-admin is-pending';
                pendingRow.setAttribute('data-client-message-id',clientId);
                pendingRow.setAttribute('data-sender-key','agent:'+String(data.userId||pendingName).toLowerCase());
                pendingRow.setAttribute('data-sender-type','agent');
                pendingRow.setAttribute('data-is-internal','0');
                pendingRow.setAttribute('data-user-id',String(data.userId||''));
                pendingRow.setAttribute('data-sender-name',pendingName);
                pendingRow.setAttribute('data-created-at',pendingTime);
                var pendingAvatar=document.createElement('div');pendingAvatar.className='hck-admin-msg-avatar';
                var pendingIcon=document.createElement('i');pendingIcon.className='fas fa-headset';pendingAvatar.appendChild(pendingIcon);
                var pendingContent=document.createElement('div');pendingContent.className='hck-admin-msg-content';
                var pendingHead=document.createElement('div');pendingHead.className='hck-admin-msg-head';
                var pendingStrong=document.createElement('strong');pendingStrong.textContent=pendingName;
                var pendingRole=document.createElement('span');pendingRole.className='hck-role hck-role-admin';pendingRole.textContent='Agent';
                pendingHead.appendChild(pendingStrong);pendingHead.appendChild(pendingRole);
                var pendingBody=document.createElement('div');pendingBody.className='hck-admin-msg-body';
                var pendingText=document.createElement('div');pendingText.className='hck-msg-text';pendingText.textContent=msgText;
                var pendingStamp=document.createElement('span');pendingStamp.className='hck-msg-time';pendingStamp.setAttribute('data-time',pendingTime);pendingStamp.setAttribute('title',pendingTime);pendingStamp.textContent='Sending…';
                pendingBody.appendChild(pendingText);pendingBody.appendChild(pendingStamp);
                pendingContent.appendChild(pendingHead);pendingContent.appendChild(pendingBody);
                pendingRow.appendChild(pendingAvatar);pendingRow.appendChild(pendingContent);
                hckAdminThread.appendChild(pendingRow);hckAdminEnhanceThread();hckAdminThread.scrollTop=hckAdminThread.scrollHeight;
            }
            var directPromise = (!internalNote && !hasFiles && msgText) ? hckAdminDeliver({client_message_id:clientId,sender_type:'agent',sender_name:'Support',content:msgText,created_at:new Date().toISOString(),attachments:[]}) : Promise.resolve(false);
            // Make sure it's tagged as admin (from admin view URL)

            var progress = document.getElementById('hckAdminUploadProgress');
            var fill = document.getElementById('hckAdminUploadFill');
            var text = document.getElementById('hckAdminUploadText');
            if (progress && adminFileData.files.length > 0) {
                progress.style.display = 'block';
            }

            var xhr = new XMLHttpRequest();
            xhr.open('POST', data.ajaxUrl, true);
            xhr.upload.addEventListener('progress', function(ev) {
                if (ev.lengthComputable && fill) {
                    var pct = Math.round((ev.loaded / ev.total) * 100);
                    fill.style.width = pct + '%';
                    if (text) text.textContent = 'Uploading... ' + pct + '%';
                }
            });
            xhr.onload = function() {
                if (progress) progress.style.display = 'none';
                try {
                    var res = JSON.parse(xhr.responseText);
                    if (res.success) {
                        toast('Reply sent!');
                        var savedId = Number(res.data && res.data.message_id) || 0;
                        if (pendingRow) { if (savedId) { pendingRow.id='msg-'+savedId; pendingRow.setAttribute('data-message-id',String(savedId)); } var stamp=pendingRow.querySelector('.hck-msg-time'); if(stamp&&res.data&&res.data.created_at){stamp.setAttribute('data-time',String(res.data.created_at));stamp.setAttribute('title',String(res.data.created_at));stamp.textContent=hckAdminFormatMessageTime(res.data.created_at);}if(res.data&&res.data.created_at)pendingRow.setAttribute('data-created-at',String(res.data.created_at).replace(' ','T'));hckAdminReflowGroups(); }
                        if (!isIndependentText) { var messageField=replyForm.querySelector('[name=message]');if(messageField)messageField.value=''; if (fileField) fileField.value=''; btn.innerHTML=orig;btn.disabled=false; }
                    } else {
                        toast((res.data && res.data.message) || 'Error', 'error');
                        if (pendingRow) { var failedStamp=pendingRow.querySelector('.hck-msg-time'); if(failedStamp)failedStamp.textContent='Save failed · retry'; pendingRow.classList.add('hck-reply-save-failed'); }
                        if (!isIndependentText) { btn.innerHTML = orig; btn.disabled = false; }
                    }
                } catch (err) {
                    toast('Server error', 'error');
                    if (pendingRow) { var errorStamp=pendingRow.querySelector('.hck-msg-time'); if(errorStamp)errorStamp.textContent='Save failed'; pendingRow.classList.add('hck-reply-save-failed'); }
                    if (!isIndependentText) { btn.innerHTML = orig; btn.disabled = false; }
                }
            };
            xhr.onerror = function() {
                if (progress) progress.style.display = 'none';
                toast('Network error', 'error');
                if (pendingRow) { var networkStamp=pendingRow.querySelector('.hck-msg-time'); if(networkStamp)networkStamp.textContent='Network error · save pending'; pendingRow.classList.add('hck-reply-save-failed'); }
                if (!isIndependentText) { btn.innerHTML = orig; btn.disabled = false; }
            };
            if (isIndependentText) {
                var messageFieldNow = replyForm.querySelector('[name=message]');
                if (messageFieldNow) messageFieldNow.value = '';
                btn.innerHTML = orig; btn.disabled = false;
            }
            var persistAdminReply = function() {
                return Promise.resolve(directPromise).then(function(delivered){
                    formData.append('realtime_delivered', delivered ? '1' : '0');
                    return new Promise(function(resolve){
                        var done = false;
                        var finish = function(){ if(done)return; done=true; resolve(); };
                        var oldLoad=xhr.onload, oldError=xhr.onerror, oldTimeout=xhr.ontimeout;
                        xhr.onload=function(ev){try{if(typeof oldLoad==='function')oldLoad.call(xhr,ev);}finally{finish();}};
                        xhr.onerror=function(ev){try{if(typeof oldError==='function')oldError.call(xhr,ev);}finally{finish();}};
                        xhr.ontimeout=function(ev){try{if(typeof oldTimeout==='function')oldTimeout.call(xhr,ev);}finally{finish();}};
                        try{xhr.send(formData);}catch(error){finish();if(!isIndependentText){btn.innerHTML=orig;btn.disabled=false;}toast('Could not send reply.','error');}
                    });
                });
            };
            if (isIndependentText) {
                var queuedAdminSave = hckAdminPersistenceQueue.catch(function(){}).then(persistAdminReply);
                hckAdminPersistenceQueue = queuedAdminSave.catch(function(){});
            } else {
                persistAdminReply();
            }
        });
    }
    
    // =============================================
    // SETTINGS FORM
    // =============================================
    var settingsForm = document.getElementById('hckSettingsForm');
    if (settingsForm) {
        settingsForm.addEventListener('submit', function(e) {
            e.preventDefault();
            var btn = document.querySelector('button[type="submit"][form="hckSettingsForm"]') || this.querySelector('button[type="submit"]');
            var orig = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
            btn.disabled = true;
            
            var payload = {};
            new FormData(settingsForm).forEach(function(v, k) { payload[k] = v; });
            // Ensure checkboxes that are unchecked are sent as '0'
            document.querySelectorAll('#hckSettingsForm input[type="checkbox"],input[type="checkbox"][form="hckSettingsForm"]').forEach(function(cb) {
                if (!cb.checked) payload[cb.name] = '0';
            });
            
            ajax('hck_save_settings', payload, function(result) {
                btn.innerHTML = orig;
                btn.disabled = false;
                settingsForm.dispatchEvent(new CustomEvent('hcops:settings-save-result', {
                    detail: { system: 'hck', success: true, message: result && result.message ? result.message : 'HCK Ticket settings saved.' }
                }));
            }, function(error) {
                btn.innerHTML = orig;
                btn.disabled = false;
                settingsForm.dispatchEvent(new CustomEvent('hcops:settings-save-result', {
                    detail: { system: 'hck', success: false, message: error && error.message ? error.message : 'HCK Ticket settings could not be saved.' }
                }));
            });
        });
    }

    var r2TestButton=document.getElementById('hckR2Test');
    if(r2TestButton){r2TestButton.addEventListener('click',function(){var out=document.getElementById('hckR2TestResult');r2TestButton.disabled=true;out.textContent='Testing upload, read-back and delete…';ajax('hck_r2_test',{},function(res){out.textContent=res&&res.message?res.message:'R2 test passed.';r2TestButton.disabled=false;},function(err){out.textContent=err&&err.message?err.message:'R2 connection test failed.';r2TestButton.disabled=false;});});}
    var r2MigrateButton=document.getElementById('hckR2Migrate');
    if(r2MigrateButton){r2MigrateButton.addEventListener('click',function(){var out=document.getElementById('hckR2MigrationResult');r2MigrateButton.disabled=true;out.textContent='Migrating and verifying up to 25 attachments…';ajax('hck_r2_migrate',{},function(res){out.textContent=(res&&res.message?res.message:'Batch finished.')+' Migrated this batch: '+(res.migrated||0)+'. Remaining: '+(res.remaining===undefined?'unknown':res.remaining)+'.';r2MigrateButton.disabled=false;},function(err){out.textContent=err&&err.message?err.message:'Migration batch failed.';r2MigrateButton.disabled=false;});});}

})();
