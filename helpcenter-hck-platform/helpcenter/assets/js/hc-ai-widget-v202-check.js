(function(){
 var root=document.getElementById('hc-ai-root');if(!root||root.dataset.hcBooted==='1'||window.__hcAiWidgetInstance)return;root.dataset.hcBooted='1';window.__hcAiWidgetInstance=true;
 // Detach the floating assistant from Help Center/theme layout wrappers. Parent
 // overflow, transforms, stacking contexts, and footer styles must not clip it.
 if(root.parentNode!==document.body){document.body.appendChild(root);}
 // Mobile browser chrome and on-screen keyboards change the visual viewport. Track it so the composer stays visible while typing.
 function hcAiSetViewport(){var vv=window.visualViewport;var h=Math.round(vv?vv.height:window.innerHeight),top=Math.max(0,Math.round(vv?vv.offsetTop:0));if(h>0){root.style.setProperty('--hc-ai-vvh',h+'px');root.style.setProperty('--hc-ai-vvtop',top+'px');root.style.setProperty('--hc-ai-vvbottom',Math.max(0,Math.round(window.innerHeight-h-top))+'px');}var focused=document.activeElement&&document.activeElement.id==='hc-ai-input';root.classList.toggle('hc-ai-keyboard-open',!!(focused&&vv&&window.innerHeight-vv.height>100));}
 hcAiSetViewport();if(window.visualViewport){window.visualViewport.addEventListener('resize',hcAiSetViewport,{passive:true});window.visualViewport.addEventListener('scroll',hcAiSetViewport,{passive:true});}window.addEventListener('orientationchange',function(){setTimeout(hcAiSetViewport,120);});

 var panel=document.getElementById('hc-ai-panel'),launch=document.getElementById('hc-ai-launch'),close=document.getElementById('hc-ai-close'),newBtn=document.getElementById('hc-ai-new'),ticketReturnBtn=document.getElementById('hc-ai-ticket-return'),aiReturnBtn=document.getElementById('hc-ai-ai-return'),muteToggle=document.getElementById('hc-ai-mute-toggle'),alertSettingsToggle=document.getElementById('hc-ai-alert-settings-toggle'),alertSettings=document.getElementById('hc-ai-alert-settings'),alertStatus=document.getElementById('hc-ai-alert-status'),alertEnable=document.getElementById('hc-ai-alert-enable'),alertTest=document.getElementById('hc-ai-alert-test'),alertSound=document.getElementById('hc-ai-alert-sound'),alertVolume=document.getElementById('hc-ai-alert-volume'),form=document.getElementById('hc-ai-form'),input=document.getElementById('hc-ai-input'),send=document.getElementById('hc-ai-send'),msgs=document.getElementById('hc-ai-messages'),historySelect=document.getElementById('hc-ai-history'),attachBtn=document.getElementById('hc-ai-attach'),fileInput=document.getElementById('hc-ai-file'),uploadProgress=document.getElementById('hc-ai-upload-progress'),uploadProgressBar=document.querySelector('#hc-ai-upload-progress span'),uploadProgressText=document.querySelector('#hc-ai-upload-progress small'),uploadProgressPct=document.querySelector('#hc-ai-upload-progress b');
 var sessionKey=root.dataset.sessionKey,historyKey=root.dataset.historyKey,titleKey=historyKey+'_titles',timeKey=historyKey+'_timestamps',visitorKey=root.dataset.visitorKey,supportSessionKey=historyKey+'_active_support_session',supportTicketKey=historyKey+'_active_support_ticket',supportAiSessionKey=historyKey+'_support_ai_session',supportAiIsolatedKey=historyKey+'_support_ai_isolated',ticketAiMapKey=historyKey+'_ticket_ai_map',ticketHumanSessionMapKey=historyKey+'_ticket_human_sessions',ticketHumanActiveKey=historyKey+'_active_human_ticket',isolatedChatKey=historyKey+'_isolated_chat',retentionMs=Math.max(1,parseInt(root.dataset.retentionHours||'24',10))*3600000,sessionId='',busy=false,hasMessages=false,lastQuestion='',currentTicket=null,aiSessionBeforeSupportView='',aiIsolatedBeforeSupportView=false,humanHistoryItems=[],humanHistoryLoading=false,aiPendingWaitBubble=null,aiSlowWaitTimer=null,supportPoll=null,supportCursor=0,supportPollFailures=0,supportMode=false,supportSending=false,queuedExtra=0,maxWaitMessages=3,supportCountdownTimer=null,supportCountdownDeadline=0,supportCountdownNode=null,supportCountdownExpired=false,supportTypingTimer=null,supportTypingSentAt=0,supportTypingNode=null,supportPollBusy=false,supportPollAgain=false,supportUploadBusy=false,supportReadAckIds=[],supportReadAckLookup=Object.create(null),supportPendingCount=0,supportPendingSends=Object.create(null),supportPersistenceQueues=Object.create(null),realtimeSupport=null,realtimeSupportConnected=false,realtimeSupportConnecting=null,realtimeSupportGeneration=0,supportRealtimeRestartTimer=null,supportRealtimeRetryAttempt=0,aiSyncTimer=null,aiSyncBusy=false,aiSyncAgain=false,aiSyncCursor=0,realtimeAI=null,realtimeAIConnected=false,realtimeAIConnecting=false,realtimeAISession='',activeConversationId=0,supportSessionId='',supportTicketId=0,isolatedAiChat=false,supportRestoreFailed=false,hcConversationGeneration=0,hcHistoryGeneration=0,hcPendingHumanTicket=0,hcPendingHumanTimer=null,hcTabStorageHealthy=true,hcLocalStorageHealthy=true,hcEscalationCheck=null;
 // Active conversation state is tab-scoped. The conversation catalogue and ticket-to-AI map
 // remain shared, but a second tab must not overwrite the session/ticket currently open here.
 function hcTabGet(key){try{return window.sessionStorage.getItem(key)}catch(e){hcTabStorageHealthy=false;return null}}
 function hcTabSet(key,value){try{window.sessionStorage.setItem(key,String(value));var ok=window.sessionStorage.getItem(key)===String(value);if(!ok)hcTabStorageHealthy=false;return ok}catch(e){hcTabStorageHealthy=false;return false}}
 function hcTabRemove(key){try{window.sessionStorage.removeItem(key)}catch(e){hcTabStorageHealthy=false;}}
 try{supportSessionId=hcTabGet(supportSessionKey)||'';supportTicketId=parseInt(hcTabGet(supportTicketKey)||'0',10)||0;if(!supportTicketId){try{supportTicketId=parseInt(localStorage.getItem(ticketHumanActiveKey)||'0',10)||0;}catch(storageError){}}isolatedAiChat=hcTabGet(isolatedChatKey)==='1';aiSessionBeforeSupportView=hcTabGet(supportAiSessionKey)||'';aiIsolatedBeforeSupportView=hcTabGet(supportAiIsolatedKey)==='1'}catch(e){}
 window.HCCustomerPushGetActiveTicket=function(){return supportMode&&currentTicket?Number(currentTicket.id)||0:0;};
 window.HCCustomerPushIsChatVisible=function(){return !!(supportMode&&currentTicket&&!panel.hidden&&root.classList.contains('hc-ai-open')&&!document.hidden&&document.hasFocus());};
 input.addEventListener('focus',function(){setTimeout(hcAiSetViewport,90)});input.addEventListener('blur',function(){setTimeout(hcAiSetViewport,120)});
 function getVisitor(){try{var id=localStorage.getItem(visitorKey);if(id&&/^[a-f0-9-]{32,64}$/i.test(id))return id;id=newId();localStorage.setItem(visitorKey,id);return id}catch(e){hcLocalStorageHealthy=false;try{var match=document.cookie.match(new RegExp('(?:^|; )'+visitorKey.replace(/[.*+?^${}()|[\]\\]/g,'\\$&')+'=([^;]*)'));var cookieId=match?decodeURIComponent(match[1]):'';if(/^[a-f0-9-]{32,64}$/i.test(cookieId))return cookieId;var fresh=newId();document.cookie=visitorKey+'='+encodeURIComponent(fresh)+'; Max-Age=2592000; Path=/; SameSite=Lax; Secure';return fresh}catch(e2){return newId()}}}var visitorId=getVisitor();
 var historyWrap=document.getElementById('hc-ai-history-wrap'),historyToggle=document.getElementById('hc-ai-history-toggle'),welcome=document.getElementById('hc-ai-welcome');
 var headingName=panel.querySelector('.hc-ai-heading b'),headingSubtitle=panel.querySelector('.hc-ai-heading small'),avatar=panel.querySelector('.hc-ai-avatar'),footer=panel.querySelector('footer'),originalBotName=headingName?headingName.textContent:'Help Center Assistant',originalBotSubtitle=headingSubtitle?headingSubtitle.textContent:'',originalAvatar=avatar?avatar.innerHTML:'';
 function newId(){return(window.crypto&&crypto.randomUUID)?crypto.randomUUID():'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g,function(c){var r=Math.random()*16|0;return(c==='x'?r:(r&3|8)).toString(16)})}
 // AI-to-ticket associations are stored only when the ticket is created; never infer an older ticket's AI source from the currently selected AI session.
 function readSessions(){try{var a=JSON.parse(localStorage.getItem(historyKey)||'[]'),titles=readTitles(),times=readTimes(),now=Date.now();if(!Array.isArray(a))return[];var valid=a.filter(function(x){if(typeof x!=='string'||!/^[a-f0-9-]{32,64}$/i.test(x)||!titles[x]||titles[x]==='New conversation')return false;if(!times[x]){times[x]=now;return true}return now-Number(times[x])<retentionMs});localStorage.setItem(timeKey,JSON.stringify(times));localStorage.setItem(historyKey,JSON.stringify(valid.slice(0,10)));return valid.slice(0,10)}catch(e){return[]}}
 function readTicketAiMap(){try{var value=JSON.parse(localStorage.getItem(ticketAiMapKey)||'{}');return value&&typeof value==='object'?value:{}}catch(e){hcLocalStorageHealthy=false;return {}}}
 function rememberTicketAiSession(ticketId,aiSession){ticketId=Number(ticketId)||0;aiSession=String(aiSession||'');if(!ticketId||!/^[a-f0-9-]{32,64}$/i.test(aiSession))return;try{var map=readTicketAiMap();map[String(ticketId)]={session:aiSession,updated:Date.now()};localStorage.setItem(ticketAiMapKey,JSON.stringify(map));}catch(e){hcLocalStorageHealthy=false;}}
 function readHumanSessionMap(){try{var value=JSON.parse(localStorage.getItem(ticketHumanSessionMapKey)||'{}');return value&&typeof value==='object'?value:{}}catch(e){hcLocalStorageHealthy=false;return {}}}
 function humanSessionForTicket(ticketId){ticketId=Number(ticketId)||0;if(!ticketId)return '';var key=String(ticketId),map=readHumanSessionMap(),entry=map[key],value=typeof entry==='string'?entry:(entry&&entry.session)||'';if(!value){try{value=sessionStorage.getItem(ticketHumanSessionMapKey+'_'+key)||''}catch(e){}}if(!value&&ticketId===Number(supportTicketId)&&/^[a-f0-9-]{32,64}$/i.test(supportSessionId||''))value=supportSessionId;if(/^[a-f0-9-]{32,64}$/i.test(value))return value;value=newId();try{map[key]={session:value,updated:Date.now()};localStorage.setItem(ticketHumanSessionMapKey,JSON.stringify(map));}catch(e){hcLocalStorageHealthy=false;try{sessionStorage.setItem(ticketHumanSessionMapKey+'_'+key,value)}catch(e2){/* Keep this tab functional; navigation recovery will warn if storage remains blocked. */}}return value;}
 function ticketAiSession(ticketId){var map=readTicketAiMap(),entry=map[String(Number(ticketId)||0)],value=typeof entry==='string'?entry:(entry&&entry.session)||'';if(value&&/^[a-f0-9-]{32,64}$/i.test(value))return value;return '';}function linkedAiSessionSet(){var map=readTicketAiMap(),set=Object.create(null);Object.keys(map).forEach(function(key){var entry=map[key],value=typeof entry==='string'?entry:(entry&&entry.session)||'';if(/^[a-f0-9-]{32,64}$/i.test(value))set[value]=true;});return set;}
 function readTitles(){try{return JSON.parse(localStorage.getItem(titleKey)||'{}')||{}}catch(e){return {}}}function readTimes(){try{return JSON.parse(localStorage.getItem(timeKey)||'{}')||{}}catch(e){return {}}}function setTitle(id,title){try{var t=readTitles(),times=readTimes();t[id]=String(title||'Conversation').slice(0,70);times[id]=Date.now();localStorage.setItem(titleKey,JSON.stringify(t));localStorage.setItem(timeKey,JSON.stringify(times))}catch(e){}}function persistSession(id){sessionId=String(id||'');hcTabSet(sessionKey,sessionId)}function saveAiReturnContext(){if(supportMode)return;aiSessionBeforeSupportView=sessionId;aiIsolatedBeforeSupportView=isolatedAiChat;hcTabSet(supportAiSessionKey,aiSessionBeforeSupportView);hcTabSet(supportAiIsolatedKey,aiIsolatedBeforeSupportView?'1':'0')}function beginHumanSupportView(preferredSession){if(!supportMode){saveAiReturnContext();var preferred=String(preferredSession||'');var humanSession=/^[a-f0-9-]{32,64}$/i.test(preferred)?preferred:((supportSessionId&&supportSessionId!==aiSessionBeforeSupportView)?supportSessionId:newId());persistSession(humanSession);isolatedAiChat=false;hcTabRemove(isolatedChatKey)}}function updateTicketReturnButton(){if(!ticketReturnBtn)return;var show=!!(supportSessionId&&supportTicketId&&!supportMode);ticketReturnBtn.hidden=!show;var label=ticketReturnBtn.querySelector('span');if(label)label.textContent='Human';ticketReturnBtn.title=show?'Return to human-support conversation #'+supportTicketId:'Return to human support';ticketReturnBtn.setAttribute('aria-label',show?'Return to human-support conversation #'+supportTicketId:'Return to human support')}function saveSupportContext(){if(!currentTicket||!currentTicket.id)return;supportSessionId=sessionId;supportTicketId=Number(currentTicket.id)||0;if(supportTicketId){try{var hm=readHumanSessionMap(),he=hm[String(supportTicketId)],hs=typeof he==='string'?he:(he&&he.session)||'';if(hs!==supportSessionId){hm[String(supportTicketId)]={session:supportSessionId,updated:Date.now()};localStorage.setItem(ticketHumanSessionMapKey,JSON.stringify(hm));}if(localStorage.getItem(ticketHumanActiveKey)!==String(supportTicketId))localStorage.setItem(ticketHumanActiveKey,String(supportTicketId));}catch(e){hcLocalStorageHealthy=false;try{sessionStorage.setItem(ticketHumanSessionMapKey+'_'+String(supportTicketId),supportSessionId)}catch(e2){}}}hcTabSet(supportSessionKey,supportSessionId);hcTabSet(supportTicketKey,String(supportTicketId));window.dispatchEvent(new CustomEvent('hc-customer-support-ticket-active',{detail:{ticketId:supportTicketId}}));updateTicketReturnButton();updateHeaderActions()}function clearSupportContext(ticketId){if(ticketId&&supportTicketId&&Number(ticketId)!==Number(supportTicketId))return;var clearingId=Number(ticketId)||Number(supportTicketId)||0;supportSessionId='';supportTicketId=0;hcTabRemove(supportSessionKey);hcTabRemove(supportTicketKey);try{if(!clearingId||localStorage.getItem(ticketHumanActiveKey)===String(clearingId))localStorage.removeItem(ticketHumanActiveKey)}catch(e){}updateTicketReturnButton()}function stopSupportTransport(){realtimeSupportGeneration++;realtimeSupportConnecting=null;if(supportRealtimeRestartTimer){clearTimeout(supportRealtimeRestartTimer);supportRealtimeRestartTimer=null;}if(supportPoll){clearInterval(supportPoll);supportPoll=null}if(realtimeSupport){try{realtimeSupport.close()}catch(e){}realtimeSupport=null}realtimeSupportConnected=false}function startIndependentAiChat(){if(busy||supportSending||supportUploadBusy)return;hcConversationGeneration++;hcHumanOpenGeneration++;hcHistoryGeneration++;hcPendingHumanTicket=0;if(hcPendingHumanTimer){clearTimeout(hcPendingHumanTimer);hcPendingHumanTimer=null;}if(currentTicket&&supportMode)saveSupportContext();stopSupportTransport();if(aiSyncTimer){clearInterval(aiSyncTimer);aiSyncTimer=null}stopAiRealtime();currentTicket=null;supportMode=false;supportCursor=0;supportTypingNode=null;supportTypingTimer=null;restoreBotIdentity();isolatedAiChat=true;hcTabSet(isolatedChatKey,'1');aiSyncCursor=0;activeConversationId=0;var newSessionId=newId();persistSession(newSessionId);aiSessionBeforeSupportView=newSessionId;aiIsolatedBeforeSupportView=true;hcTabSet(supportAiSessionKey,newSessionId);hcTabSet(supportAiIsolatedKey,'1');clearMessages();rememberConversation(newSessionId,'New AI conversation');refreshConversationPicker();input.value='';input.style.height='auto';if(historyWrap&&!historyWrap.hidden)historyWrap.hidden=true;updateTicketReturnButton();showBotToast(supportTicketId?'Your support ticket remains saved. You can return to it using the ticket button.':'New conversation started')}function returnToSupportTicket(){if(!supportSessionId||!supportTicketId){showBotToast('No saved support ticket is available in this browser.');return}openHumanTicket(supportTicketId)}function rememberConversation(id,title){setTitle(id,title||'Conversation');try{var a=readSessions().filter(function(x){return x!==id});a.unshift(id);localStorage.setItem(historyKey,JSON.stringify(a.slice(0,10)))}catch(e){}refreshConversationPicker()}
 function getSession(){try{var id=hcTabGet(sessionKey);if(id&&/^[a-f0-9-]{32,64}$/i.test(id))return id}catch(e){}var fresh=newId();hcTabSet(sessionKey,fresh);return fresh}
 sessionId=getSession();
 function esc(s){return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;')}
 function inlineMd(s){var x=esc(s);x=x.replace(/`([^`]+)`/g,'<code>$1</code>');x=x.replace(/\*\*([^*]+)\*\*/g,'<strong>$1</strong>').replace(/__([^_]+)__/g,'<strong>$1</strong>').replace(/(^|[^*])\*([^*]+)\*/g,'$1<em>$2</em>');x=x.replace(/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/g,function(_,label,url){return '<a href="'+url.replace(/&amp;/g,'&amp;')+'" target="_blank" rel="noopener noreferrer">'+label+'</a>'});x=x.replace(/(^|\s)(https?:\/\/[^\s<]+)/g,function(_,lead,url){if(x.indexOf('href=')!==-1)return _;return lead+'<a href="'+url+'" target="_blank" rel="noopener noreferrer">'+url+'</a>'});return x}
 function isTableRow(line){return /^\s*\|?.+\|.+\|?\s*$/.test(line)&&line.indexOf('|')!==-1}
 function renderMarkdown(el,text){var lines=String(text||'').replace(/\r/g,'').split('\n'),html='',para=[],list='',code=false,codeLines=[],table=[];function flushPara(){if(para.length){html+='<p>'+para.map(inlineMd).join('<br>')+'</p>';para=[]}}function flushList(){if(list){html+='</'+list+'>';list=''}}function flushTable(){if(table.length){var rows=table.filter(function(r){return !/^\s*\|?\s*:?-{3,}:?\s*(\|\s*:?-{3,}:?\s*)+\|?\s*$/.test(r)});if(rows.length){html+='<table>';rows.forEach(function(row,i){var cells=row.trim().replace(/^\|/,'').replace(/\|$/,'').split('|');html+='<tr>'+cells.map(function(c){return i===0?'<th>'+inlineMd(c.trim())+'</th>':'<td>'+inlineMd(c.trim())+'</td>'}).join('')+'</tr>'});html+='</table>'}table=[]}}
 lines.forEach(function(line,i){if(/^\s*```/.test(line)){flushPara();flushList();flushTable();if(!code){code=true;codeLines=[]}else{html+='<pre><code>'+esc(codeLines.join('\n'))+'</code></pre>';code=false}return}if(code){codeLines.push(line);return}if(isTableRow(line)){flushPara();flushList();table.push(line);return}else flushTable();if(!line.trim()){flushPara();flushList();return}var h=line.match(/^\s*(#{1,4})\s+(.+)$/);if(h){flushPara();flushList();html+='<h'+h[1].length+'>'+inlineMd(h[2])+'</h'+h[1].length+'>';return}var li=line.match(/^\s*[-*+]\s+(.+)$/);var oi=line.match(/^\s*\d+[.)]\s+(.+)$/);if(li||oi){flushPara();var typ=li?'ul':'ol';if(list!==typ){flushList();list=typ;html+='<'+list+'>'}html+='<li>'+inlineMd((li||oi)[1])+'</li>';return}var bq=line.match(/^\s*&gt;\s?(.*)$/)||line.match(/^\s*>\s?(.*)$/);if(bq){flushPara();flushList();html+='<blockquote>'+inlineMd(bq[1])+'</blockquote>';return}flushList();para.push(line)});if(code)html+='<pre><code>'+esc(codeLines.join('\n'))+'</code></pre>';flushPara();flushList();flushTable();el.innerHTML=html||'<p></p>'}
 function hcIsNearBottom(){return !!msgs&&((msgs.scrollHeight-msgs.scrollTop-msgs.clientHeight)<90)}function scrollBottom(force){if(!msgs||force!==true)return;var jump=function(){msgs.scrollTop=msgs.scrollHeight};jump();window.requestAnimationFrame(jump);window.setTimeout(jump,80);}
 function typewriteText(target,text,done){var follow=hcIsNearBottom(),value=String(text||''),i=0,step=Math.max(1,Math.ceil(value.length/520));target.textContent='';function tick(){i=Math.min(value.length,i+step);renderMarkdown(target,value.slice(0,i));if(i%24===0)scrollBottom(follow);if(i<value.length){target._typeTimer=setTimeout(tick,Math.max(7,Math.min(18,950/Math.max(1,value.length))))}else{renderMarkdown(target,value);if(done)done();scrollBottom(follow)}}tick()}
 function add(text,who,sources,shouldRender,typewriter,messageId,trackCursor){var follow=hcIsNearBottom();var feedbackQuestion=lastQuestion;var feedbackAnswer=String(text||'');var feedbackSources=Array.isArray(sources)?sources.slice(0,8):[];if(welcome&&welcome.parentNode===msgs){welcome.remove()}hasMessages=true;var el=document.createElement('div');el.className='hc-ai-msg '+who;el.setAttribute('data-created-at',new Date().toISOString().slice(0,19).replace('T',' '));el.setAttribute('data-sender-id',who==='user'?'customer':(who==='bot'?'bot':'system'));if(messageId){el.dataset.hcMessageId=String(messageId);if(trackCursor!==false)aiSyncCursor=Math.max(aiSyncCursor,parseInt(messageId,10)||0)}var content=document.createElement('div');content.className='hc-ai-message-content';el.appendChild(content);if(who==='bot'&&shouldRender!==false){if(typewriter)typewriteText(content,text);else renderMarkdown(content,text)}else content.textContent=String(text||'');if(sources&&sources.length){var box=document.createElement('div');box.className='hc-ai-sources';box.appendChild(document.createTextNode('Sources'));sources.forEach(function(s){if(!s||!s.url||!/^https?:\/\//i.test(s.url))return;var a=document.createElement('a');a.href=s.url;a.textContent=s.title||'Help article';a.target='_blank';a.rel='noopener noreferrer';box.appendChild(a)});el.appendChild(box)}if(who==='bot'&&String(text||'').trim()&&String(text).indexOf('Searching the Help Center')!==0){var actions=document.createElement('div');actions.className='hc-ai-message-actions';var copy=document.createElement('button');copy.type='button';copy.innerHTML='<i class="fa-regular fa-copy" aria-hidden="true"></i>';copy.title='Copy answer';copy.setAttribute('aria-label','Copy this answer');copy.addEventListener('click',function(){var value=feedbackAnswer;function copied(){copy.innerHTML='<i class="fa-solid fa-check" aria-hidden="true"></i>';showBotToast('Markdown answer copied');window.setTimeout(function(){copy.innerHTML='<i class="fa-regular fa-copy" aria-hidden="true"></i>';copy.title='Copy answer';copy.setAttribute('aria-label','Copy this answer')},1250)}if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(value).then(copied).catch(function(){fallbackCopy(value,copied)})}else fallbackCopy(value,copied)});actions.appendChild(copy);var good=document.createElement('button');good.type='button';good.innerHTML='<i class="fa-regular fa-thumbs-up" aria-hidden="true"></i>';good.title='Helpful';good.setAttribute('aria-label','Mark answer helpful');var notGood=document.createElement('button');notGood.type='button';notGood.innerHTML='<i class="fa-regular fa-thumbs-down" aria-hidden="true"></i>';notGood.title='Not helpful';notGood.setAttribute('aria-label','Mark answer not helpful');good.addEventListener('click',function(){sendFeedback('helpful',good,notGood,feedbackQuestion,feedbackAnswer,feedbackSources)});notGood.addEventListener('click',function(){sendFeedback('not_helpful',notGood,good,feedbackQuestion,feedbackAnswer,feedbackSources)});actions.appendChild(good);actions.appendChild(notGood);el.appendChild(actions)}msgs.appendChild(el);if(who==='bot'&&(/couldn.t complete that answer right now/i.test(feedbackAnswer)||/assistant did not finish its reply/i.test(feedbackAnswer))){offerHumanHandoff('The automated assistant could not complete the latest response. Customer question: '+String(feedbackQuestion||'Please review the preceding customer question.'),el);}updateHeaderActions();hcApplyChatGrouping();scrollBottom(follow);return el}
 function showBotToast(message){var t=document.getElementById('hc-ai-toast');if(!t)return;t.textContent=message;t.classList.add('is-visible');clearTimeout(t._timer);t._timer=setTimeout(function(){t.classList.remove('is-visible')},1600)}function showSupportSendNotice(message,kind){var host=document.getElementById('hc-ai-send-status-stack');if(!host){host=document.createElement('div');host.id='hc-ai-send-status-stack';host.className='hc-ai-send-status-stack';host.setAttribute('aria-live','polite');host.setAttribute('aria-atomic','false');panel.appendChild(host);}var item=document.createElement('div');item.className='hc-ai-send-status '+(kind||'');var icon=document.createElement('i');icon.className='fa-solid '+(kind==='success'?'fa-circle-check':kind==='error'?'fa-circle-exclamation':'fa-paper-plane');icon.setAttribute('aria-hidden','true');var label=document.createElement('span');label.textContent=message;item.append(icon,label);host.appendChild(item);window.setTimeout(function(){item.classList.add('is-leaving');window.setTimeout(function(){item.remove();if(!host.children.length)host.remove();},180);},2400)}
 function fallbackCopy(value,done){var ta=document.createElement('textarea');ta.value=value;ta.style.position='fixed';ta.style.opacity='0';document.body.appendChild(ta);ta.select();try{document.execCommand('copy');done()}catch(e){showBotToast('Could not copy answer')}ta.remove()}
 function sendFeedback(rating,button,other,question,answer,sources){var original=button.innerHTML;button.disabled=true;other.disabled=true;button.innerHTML='<i class="fa-solid fa-check" aria-hidden="true"></i>';showBotToast(rating==='helpful'?'Thanks for your feedback':'Feedback received');var feedbackQuestion=String(question||'');if(root.dataset.ragFeedbackUrl&&root.dataset.ragFeedbackNonce){fetch(root.dataset.ragFeedbackUrl,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-WP-Nonce':root.dataset.ragFeedbackNonce},body:JSON.stringify({session_id:sessionId,question:feedbackQuestion,rating:rating==='helpful'?1:-1})}).then(function(response){return response.json().then(function(data){if(!response.ok||!data||!data.success)throw new Error(data&&data.message||'RAG feedback could not be saved');return data})}).then(function(data){if(rating!=='helpful'&&data&&data.handoff_available)offerHumanHandoff(data.handoff_summary,button.closest('.hc-ai-msg'));return data}).catch(function(){showBotToast('RAG feedback could not be saved')});}post('hc_ai_feedback',{session_id:sessionId,rating:rating,question:feedbackQuestion,answer:String(answer||''),source_urls:(sources||[]).map(function(s){return s&&s.url?s.url:''}).filter(Boolean).join('\\n'),sources_json:JSON.stringify((sources||[]).slice(0,8).map(function(s){return {title:s.title||'Help article',url:s.url||'',score:typeof s.score==='number'?s.score:null}}))}).then(function(r){if(!r.success)showBotToast('Feedback could not be saved')}).catch(function(){showBotToast('Feedback could not be saved')}).finally(function(){setTimeout(function(){button.disabled=false;other.disabled=false;button.innerHTML=original;},1300)})}

 function clearMessages(){msgs.textContent='';hasMessages=false;if(welcome)msgs.appendChild(welcome);}function post(action,fields,timeoutMs){var fd=new FormData();fd.append('action',action);fd.append('nonce',root.dataset.nonce);Object.keys(fields||{}).forEach(function(k){if(Array.isArray(fields[k]))fields[k].forEach(function(v){fd.append(k+'[]',v)});else fd.append(k,fields[k])});var limit=Math.max(1000,Number(timeoutMs)||60000),controller=window.AbortController?new window.AbortController():null,timedOut=false,timer=null,options={method:'POST',body:fd,credentials:'same-origin'};if(controller){options.signal=controller.signal;timer=window.setTimeout(function(){timedOut=true;controller.abort()},limit)}return fetch(root.dataset.ajax,options).then(function(r){if(!r.ok)throw new Error('Request failed ('+r.status+')');return r.json()}).catch(function(error){if(timedOut){var timeoutError=new Error('The server did not respond within '+Math.round(limit/1000)+' seconds. Please try again.');timeoutError.code='HC_AJAX_TIMEOUT';throw timeoutError}throw error}).finally(function(){if(timer)window.clearTimeout(timer)})}
 function labelFor(data,id){var first=(data.messages||[]).find(function(m){return m.role==='user'});return first?String(first.content).replace(/\s+/g,' ').slice(0,55):''}
 function updateHeaderActions(){
  var ids=readSessions(),linked=linkedAiSessionSet(),titles=readTitles();
  var otherAi=ids.filter(function(id){return id!==sessionId&&!linked[id];});
  var currentHumanId=Number(currentTicket&&currentTicket.id)||0;
  var otherHuman=humanHistoryItems.filter(function(item){return Number(item.ticket_id)!==currentHumanId;});
  var hasSupportContext=!!(supportSessionId&&supportTicketId),hasCurrentTicket=!!(supportMode&&currentTicket&&currentHumanId>0);
  var hasOtherHistory=otherAi.length+otherHuman.length>0;
  var count=msgs?msgs.querySelectorAll('.hc-ai-msg:not(.hc-ai-typing)').length:0;
  var canStartNew=!supportMode&&count>=12;
  var toolsRow=document.getElementById('hc-ai-header-tools');
  if(historyToggle){historyToggle.hidden=!hasOtherHistory;if(!hasOtherHistory&&historyWrap){historyWrap.hidden=true;historyToggle.setAttribute('aria-expanded','false');}}
  if(newBtn){newBtn.hidden=!canStartNew;newBtn.disabled=!!(busy||supportSending||supportUploadBusy);}
  if(aiReturnBtn)aiReturnBtn.hidden=!(supportMode&&!!aiSessionBeforeSupportView);
  updateTicketReturnButton();
  if(toolsRow)toolsRow.hidden=!(hasOtherHistory||canStartNew||(!supportMode&&hasSupportContext)||hasCurrentTicket);
 }
 function refreshConversationPicker(){
  if(!historySelect)return;
  var ids=readSessions(),titles=readTitles(),linked=linkedAiSessionSet(),previous=historySelect.value;
  historySelect.textContent='';
  var placeholder=document.createElement('option');placeholder.value='';placeholder.textContent='Select a conversation';historySelect.appendChild(placeholder);
  ids.forEach(function(id){
   // Once an AI conversation is linked to a human ticket, that transcript is
   // represented by the ticket entry below. Do not offer the same thread twice.
   if(linked[id])return;
   var option=document.createElement('option');option.value='ai:'+id;option.textContent='AI · '+String(titles[id]||'Conversation').slice(0,62);historySelect.appendChild(option);
  });
  humanHistoryItems.forEach(function(item){
   var option=document.createElement('option');option.value='human:'+String(item.ticket_id);
   var state=String(item.status||'').replace(/_/g,' ');
   option.textContent='Human · #'+item.ticket_id+' · '+String(item.title||'Support conversation').slice(0,48)+(state?' · '+state:'');
   historySelect.appendChild(option);
  });
  if(supportMode&&currentHumanIdForPicker()){
   var currentValue='human:'+currentHumanIdForPicker();
   if(!Array.from(historySelect.options).some(function(option){return option.value===currentValue;})){
    var currentOption=document.createElement('option');currentOption.value=currentValue;currentOption.textContent='Human · #'+currentHumanIdForPicker()+' · Current conversation';historySelect.appendChild(currentOption);
   }
   historySelect.value=currentValue;
  }else if(!linked[sessionId]&&ids.indexOf(sessionId)!==-1){historySelect.value='ai:'+sessionId;}
  else if(previous&&Array.from(historySelect.options).some(function(option){return option.value===previous;})){historySelect.value=previous;}
  else{historySelect.value='';}
  updateHeaderActions();
 }
 function currentHumanIdForPicker(){return Number(currentTicket&&currentTicket.id)||0;}
 function loadHumanHistory(){
  if(humanHistoryLoading)return Promise.resolve(humanHistoryItems);humanHistoryLoading=true;
  return post('hc_ai_escalation_history',{session_id:sessionId,visitor_id:visitorId},15000).then(function(r){
   if(!r.success)throw new Error((r.data&&r.data.message)||'Could not load conversation history');
   humanHistoryItems=Array.isArray(r.data&&r.data.tickets)?r.data.tickets:[];refreshConversationPicker();return humanHistoryItems;
  }).catch(function(error){console.warn('[HelpCenter] Conversation history could not be refreshed.',error);return humanHistoryItems;}).finally(function(){humanHistoryLoading=false;});
 }
 function returnToAiConversation(){
  if(!aiSessionBeforeSupportView)return;hcConversationGeneration++;hcHumanOpenGeneration++;hcHistoryGeneration++;hcPendingHumanTicket=0;if(hcPendingHumanTimer){clearTimeout(hcPendingHumanTimer);hcPendingHumanTimer=null;}
  var target=aiSessionBeforeSupportView,restoreIsolated=aiIsolatedBeforeSupportView;
  stopSupportTransport();stopAiRealtime();if(aiSyncTimer){clearInterval(aiSyncTimer);aiSyncTimer=null;}
  currentTicket=null;supportMode=false;supportCursor=0;supportTypingNode=null;stopSupportCountdown();isolatedAiChat=restoreIsolated;
  if(isolatedAiChat)hcTabSet(isolatedChatKey,'1');else hcTabRemove(isolatedChatKey);hcTabRemove(supportAiSessionKey);hcTabRemove(supportAiIsolatedKey)
  aiSessionBeforeSupportView='';aiIsolatedBeforeSupportView=false;persistSession(target);restoreBotIdentity();clearMessages();aiSyncCursor=0;activeConversationId=0;hcHistoryLoadedSession='';
  loadHistory(target,true,true).then(function(){startAiConversationSync();refreshConversationPicker();loadHumanHistory();});
 }
 var hcHumanOpenGeneration=0;
 function openHumanTicket(ticketId){
  ticketId=Number(ticketId)||0;if(!ticketId)return;
  if(busy||supportSending||supportUploadBusy||supportPendingCount>0||Object.keys(supportPendingSends).length){hcPendingHumanTicket=ticketId;showBotToast('Your support conversation is saved. It will open as soon as the current message or upload finishes.');if(!hcPendingHumanTimer){var waitAttempts=0;var retryPendingHuman=function(){if(!hcPendingHumanTicket){hcPendingHumanTimer=null;return;}if(!busy&&!supportSending&&!supportUploadBusy&&supportPendingCount<=0&&!Object.keys(supportPendingSends).length){var pendingTicket=hcPendingHumanTicket;hcPendingHumanTicket=0;hcPendingHumanTimer=null;openHumanTicket(pendingTicket);return;}if(++waitAttempts>=60){hcPendingHumanTimer=null;showBotToast('The current upload or message is taking longer than expected. Your support conversation is saved; tap Human to retry.');return;}hcPendingHumanTimer=window.setTimeout(retryPendingHuman,250);};hcPendingHumanTimer=window.setTimeout(retryPendingHuman,250);}return;}
  var requestGeneration=++hcHumanOpenGeneration;hcConversationGeneration++;hcHistoryGeneration++;hcPendingHumanTicket=0;if(hcPendingHumanTimer){clearTimeout(hcPendingHumanTimer);hcPendingHumanTimer=null;}
  var previousSession=sessionId,previousIsolated=isolatedAiChat,previousSupportMode=supportMode,previousTicket=currentTicket?Object.assign({},currentTicket):null,previousAiReturnSession=aiSessionBeforeSupportView,previousAiReturnIsolated=aiIsolatedBeforeSupportView;
  if(!previousSupportMode){
   if(!aiSessionBeforeSupportView){aiSessionBeforeSupportView=previousSession;aiIsolatedBeforeSupportView=previousIsolated;hcTabSet(supportAiSessionKey,aiSessionBeforeSupportView);hcTabSet(supportAiIsolatedKey,aiIsolatedBeforeSupportView?'1':'0');}
  }else{
   var linkedAiForTicket=ticketAiSession(ticketId);if(linkedAiForTicket){aiSessionBeforeSupportView=linkedAiForTicket;aiIsolatedBeforeSupportView=false;hcTabSet(supportAiSessionKey,linkedAiForTicket);hcTabSet(supportAiIsolatedKey,'0');}
  }
  var ticketHumanSession=humanSessionForTicket(ticketId);
  if(!ticketHumanSession){showHistoryLoadFailure('',true,new Error('The support session could not be saved in this browser. Enable site storage and retry.'));return;}
  supportSessionId=ticketHumanSession;supportTicketId=ticketId;
  persistSession(ticketHumanSession);hcTabSet(supportSessionKey,ticketHumanSession);hcTabSet(supportTicketKey,String(ticketId));try{if(localStorage.getItem(ticketHumanActiveKey)!==String(ticketId))localStorage.setItem(ticketHumanActiveKey,String(ticketId));}catch(storageError){}updateTicketReturnButton();isolatedAiChat=false;hcTabRemove(isolatedChatKey);
  if(supportPoll){clearInterval(supportPoll);supportPoll=null;}stopSupportTransport();stopAiRealtime();if(aiSyncTimer){clearInterval(aiSyncTimer);aiSyncTimer=null;}
  supportCursor=0;supportReadAckIds=[];supportReadAckLookup=Object.create(null);supportMode=true;currentTicket={id:ticketId,status:'loading',agent_connected:false};
  clearMessages();showHistoryLoading();setChatOpen(true);
  return post('hc_ai_escalation_status',{session_id:ticketHumanSession,visitor_id:visitorId,ticket_id:ticketId,source_session_id:ticketAiSession(ticketId),session_only:1,after_id:0},10000).then(function(r){
   if(requestGeneration!==hcHumanOpenGeneration||ticketId!==supportTicketId)return;
   if(!r.success||!r.data||!Number(r.data.ticket_id)||Number(r.data.ticket_id)!==ticketId)throw new Error((r.data&&r.data.message)||'The selected support conversation could not be loaded.');
   var d=r.data;msgs.textContent='';hasMessages=false;supportCursor=0;
   supportSessionId=ticketHumanSession;supportTicketId=ticketId;persistSession(ticketHumanSession);hcTabSet(supportSessionKey,ticketHumanSession);hcTabSet(supportTicketKey,String(ticketId));
   enterSupportMode(d,true);(d.messages||[]).forEach(appendSupportMessage);ensureOlderMessagesControl(!!(d.has_older_messages||d.has_older_ai_messages));refreshConversationPicker();
   if(['queued','active','waiting_agent','waiting_customer'].indexOf(String(d.status))!==-1)startSupportPolling();
   else{stopSupportTransport();pollSupport();var note=document.createElement('div');note.className='hc-ai-human-history-closed';note.textContent=d.status==='converted'?'This conversation has been transferred to your secure support ticket and is read-only. Please use the ticket link shown above for further replies.':'This human-support conversation is closed and read-only. The full transcript remains available here.';msgs.appendChild(note);}
   updateHeaderActions();
  }).catch(function(error){
   if(requestGeneration!==hcHumanOpenGeneration)return;
   stopSupportTransport();supportMode=false;currentTicket=null;
   if(previousSupportMode&&previousTicket){
    aiSessionBeforeSupportView=previousAiReturnSession;aiIsolatedBeforeSupportView=previousAiReturnIsolated;hcTabSet(supportAiSessionKey,aiSessionBeforeSupportView);hcTabSet(supportAiIsolatedKey,aiIsolatedBeforeSupportView?'1':'0');persistSession(previousSession);supportMode=false;openHumanTicket(previousTicket.id);return;
   }
   persistSession(previousSession);isolatedAiChat=previousIsolated;if(previousIsolated)hcTabSet(isolatedChatKey,'1');else hcTabRemove(isolatedChatKey);restoreBotIdentity();
   showHistoryLoadFailure('',true,error,function(){openHumanTicket(ticketId)});
   console.warn('[HelpCenter] Selected human ticket load failed:',error);
  });
 }
 // Push notification links carry the exact HelpCenter human-support ticket ID.
 // Restore that conversation after the widget has initialized instead of sending
 // the customer to a generic bot landing state.
 (function(){try{var requestedTicket=parseInt(new URLSearchParams(window.location.search).get('hc_support_ticket')||'0',10)||0;if(requestedTicket>0){window.setTimeout(function(){openHumanTicket(requestedTicket);},450);}}catch(e){}})();
 function stopAiRealtime(){if(realtimeAI){try{realtimeAI.close()}catch(e){}realtimeAI=null}realtimeAIConnected=false;realtimeAIConnecting=false;realtimeAISession='';}
 function updateAiSyncInterval(){if(aiSyncTimer)clearInterval(aiSyncTimer);aiSyncTimer=setInterval(pollAiConversation,realtimeAIConnected?15000:4000);}
 function applyAiRealtimeMessage(m,trackCursor){if(!m)return;var id=parseInt(m.id,10)||0;if(!id)return;if(m.role==='assistant'&&aiPendingWaitBubble){if(aiPendingWaitBubble.parentNode)aiPendingWaitBubble.remove();aiPendingWaitBubble=null;}if(msgs.querySelector('[data-hc-message-id="'+id+'"]')){if(trackCursor!==false)aiSyncCursor=Math.max(aiSyncCursor,id);return}var who=m.role==='user'?'user':'bot',duplicate=null,nodes=msgs.querySelectorAll('.hc-ai-msg.'+who);for(var i=nodes.length-1;i>=0;i--){if(!nodes[i].dataset.hcMessageId){var textNode=nodes[i].querySelector('.hc-ai-message-content');if(textNode&&textNode.textContent.trim()===String(m.content||'').trim()){duplicate=nodes[i];break}}}if(duplicate){duplicate.dataset.hcMessageId=String(id);if(trackCursor!==false)aiSyncCursor=Math.max(aiSyncCursor,id)}else{if(m.role==='user')lastQuestion=String(m.content||'');add(m.content,who,m.sources||[],true,who==='bot',id,trackCursor!==false);if(trackCursor!==false)aiSyncCursor=Math.max(aiSyncCursor,id)}}
 function startAiRealtime(){if(supportMode||panel.hidden||!sessionId||!window.HCRealtimeClient||!window.Ably)return;if(realtimeAISession===sessionId&&(realtimeAI||realtimeAIConnecting))return;if(realtimeAI||realtimeAIConnecting)stopAiRealtime();var requestedSession=sessionId,requestedGeneration=hcConversationGeneration;realtimeAISession=requestedSession;realtimeAIConnecting=true;window.HCRealtimeClient.connect({ajaxUrl:root.dataset.realtimeAjax||root.dataset.ajax,nonce:root.dataset.nonce,sessionId:requestedSession,channelType:'ai',recoveryScope:'ai-session:'+requestedSession},function(ev){if(requestedGeneration!==hcConversationGeneration||requestedSession!==sessionId||panel.hidden||supportMode||!ev.conversation_id||(activeConversationId&&Number(ev.conversation_id)!==Number(activeConversationId)))return;if(ev.message){var messageId=Number(ev.message.id)||0;applyAiRealtimeMessage(ev.message,false);pollAiConversation()}else pollAiConversation()},function(state){if(requestedGeneration!==hcConversationGeneration||requestedSession!==sessionId||supportMode)return;realtimeAIConnected=state==='connected';updateAiSyncInterval()}).then(function(connection){if(requestedGeneration!==hcConversationGeneration||requestedSession!==sessionId||supportMode||panel.hidden){connection.close();return}realtimeAI=connection;realtimeAIConnecting=false;updateAiSyncInterval();pollAiConversation()}).catch(function(){if(requestedGeneration===hcConversationGeneration&&requestedSession===sessionId&&!supportMode){realtimeAIConnecting=false;realtimeAIConnected=false;updateAiSyncInterval()}});}
 function pollAiConversation(){if(aiSyncBusy||busy){aiSyncAgain=true;return Promise.resolve()}if(document.hidden||panel.hidden||supportMode||!sessionId)return;aiSyncBusy=true;var requestedSession=sessionId,requestedGeneration=hcConversationGeneration,requestedCursor=aiSyncCursor;post('hc_ai_conversation_sync',{session_id:requestedSession,visitor_id:visitorId,isolated_chat:isolatedAiChat?1:0,after_id:requestedCursor}).then(function(r){if(requestedGeneration!==hcConversationGeneration||requestedSession!==sessionId||supportMode||!r.success||!r.data)return;if(r.data.conversation_id)activeConversationId=parseInt(r.data.conversation_id,10)||activeConversationId;(r.data.messages||[]).forEach(function(m){if(requestedGeneration===hcConversationGeneration&&requestedSession===sessionId&&!supportMode)applyAiRealtimeMessage(m)});}).catch(function(){}).finally(function(){aiSyncBusy=false;if(aiSyncAgain){aiSyncAgain=false;window.setTimeout(pollAiConversation,0)}})}
 function startAiConversationSync(){if(supportMode||panel.hidden)return;startAiRealtime();updateAiSyncInterval();pollAiConversation()}
 function showHistoryLoading(){msgs.innerHTML='<div class="hc-ai-history-loading" role="status"><span class="hc-ai-history-progress"><i></i></span><strong>Loading your latest messages</strong><small>Restoring your recent conversation…</small></div>';hasMessages=false;}
 function showHistoryLoadFailure(id,skipSupportRestore,error,retryAction){clearMessages();var box=document.createElement('div');box.className='hc-ai-history-loading hc-ai-history-error';box.setAttribute('role','alert');var title=document.createElement('strong');title.textContent='Your conversation could not be loaded';var detail=document.createElement('small');detail.textContent='The server could not complete this request. Your saved messages have not been deleted. Please try again.';var retry=document.createElement('button');retry.type='button';retry.className='hc-ai-history-retry';retry.textContent='Try again';retry.addEventListener('click',function(){retry.disabled=true;retry.textContent='Retrying…';if(typeof retryAction==='function'){retryAction();}else{loadHistory(id,true,!!skipSupportRestore)}});box.append(title,detail,retry);msgs.appendChild(box);hasMessages=false;if(error)console.warn('[HelpCenter] Conversation restore failed; retry is available.',error);}
 var hcHistoryLoadedSession='',hcHistoryLoadPromise=null;function loadHistory(id,force,skipSupportRestore){id=String(id||'');if(!force&&hcHistoryLoadedSession===id&&!hcHistoryLoadPromise)return Promise.resolve();var historyGeneration=++hcHistoryGeneration;hcConversationGeneration++;if(skipSupportRestore){hcHumanOpenGeneration++;hcPendingHumanTicket=0;if(hcPendingHumanTimer){clearTimeout(hcPendingHumanTimer);hcPendingHumanTimer=null;}if(supportTicketId){aiSessionBeforeSupportView=id;aiIsolatedBeforeSupportView=isolatedAiChat;hcTabSet(supportAiSessionKey,id);hcTabSet(supportAiIsolatedKey,isolatedAiChat?'1':'0');}}supportRestoreFailed=false;showHistoryLoading();
  // Restore an active human ticket on initial page load, but not when the visitor
  // explicitly selected an AI transcript from the history control.
  hcHistoryLoadPromise=(skipSupportRestore?Promise.resolve(false):restoreSupportTicket()).then(function(){
   if(historyGeneration!==hcHistoryGeneration)return;
   if(supportRestoreFailed){throw new Error('The active human-support conversation could not be restored.');}
   if(supportMode){hcHistoryLoadedSession=id;refreshConversationPicker();return;}
   return post('hc_ai_history',{session_id:id,visitor_id:visitorId,isolated_chat:isolatedAiChat?1:0},20000).then(function(r){
    if(historyGeneration!==hcHistoryGeneration||id!==sessionId||supportMode)return;
    if(!r.success)throw new Error((r.data&&r.data.message)||'Could not load conversation');
    var data=r.data||{};if(historyGeneration!==hcHistoryGeneration||id!==sessionId||supportMode)return;clearMessages();aiSyncCursor=0;activeConversationId=parseInt(data.conversation_id,10)||0;
    if(data.messages&&data.messages.length){data.messages.forEach(function(m){if(m.role==='user')lastQuestion=String(m.content||'');aiSyncCursor=Math.max(aiSyncCursor,parseInt(m.id,10)||0);add(m.content,m.role==='user'?'user':'bot',m.sources||[],true,false,m.id,false)});var title=labelFor(data,id);if(title)rememberConversation(id,title);var jumpLatest=function(){msgs.scrollTop=msgs.scrollHeight;var last=msgs.lastElementChild;if(last&&last.scrollIntoView)last.scrollIntoView({block:'end',behavior:'auto'});msgs.scrollTop=msgs.scrollHeight};window.requestAnimationFrame(function(){jumpLatest();window.setTimeout(jumpLatest,80);window.setTimeout(jumpLatest,260)});}
    else{
     // A newly-created AI conversation legitimately has no server transcript
     // until its first message is sent. Keep its local history entry so the
     // customer can switch away and back without losing the empty second chat.
     try{var emptyTitles=readTitles();if(!emptyTitles[id])setTitle(id,'New AI conversation');}catch(e){}
    }
    refreshConversationPicker();updateHeaderActions();if(!supportMode&&supportSessionId&&id===supportSessionId){input.disabled=true;send.disabled=true;input.placeholder='This conversation is preserved with your human-support ticket. Start a new conversation to continue with AI.';}else if(!supportMode)startAiConversationSync();
   });
  }).then(function(result){if(historyGeneration===hcHistoryGeneration)hcHistoryLoadedSession=id;return result}).catch(function(error){if(historyGeneration===hcHistoryGeneration)showHistoryLoadFailure(id,skipSupportRestore,error)}).finally(function(){if(historyGeneration===hcHistoryGeneration)hcHistoryLoadPromise=null});return hcHistoryLoadPromise;
 }
 // Notification state is local to this browser profile and does not touch message transport.
 var hcUnreadKey='hc_support_unread_'+String(visitorId||'visitor'),hcSeenKey='hc_support_last_seen_'+String(visitorId||'visitor'),hcChatOpenKey=historyKey+'_chat_open',hcUnreadCount=0,hcLastSeenId=0,hcHasSeenBaseline=false,hcInitialHydration=true,hcOriginalTitle=document.title,hcAlertAudio=null,hcAlertUnlocked=false,hcAlertsEnabled=root.dataset.alertsEnabled!=='0',hcMuted=false,hcMuteKey='hc_support_muted_'+String(visitorId||'visitor'),hcBrowserAlertsEnabled=root.dataset.browserNotifications!=='0',hcNotificationRegistration=null,hcNotificationRegistrationPromise=null,hcAlertPrefs={sound:root.dataset.alertSound||'urgent',volume:Math.max(.2,Math.min(1,Number(root.dataset.alertVolume)||.9))},hcWasChatOpen=false;
 // Keep the open/closed UI state for the current tab across full-page navigation.
 // sessionStorage survives refreshes and same-tab page changes without reopening chats in unrelated tabs.
 function hcReadChatOpenState(){try{return window.sessionStorage.getItem(hcChatOpenKey)==='1'}catch(e){return false}}
 function hcWriteChatOpenState(open){try{window.sessionStorage.setItem(hcChatOpenKey,open?'1':'0')}catch(e){}}
 try{hcUnreadCount=Math.max(0,parseInt(localStorage.getItem(hcUnreadKey)||'0',10)||0);hcLastSeenId=Math.max(0,parseInt(localStorage.getItem(hcSeenKey)||'0',10)||0);hcHasSeenBaseline=hcLastSeenId>0;hcWasChatOpen=hcReadChatOpenState();hcMuted=localStorage.getItem(hcMuteKey)==='1'}catch(e){}
 // On desktop, preserve the transcript across navigation but keep the panel closed on a newly loaded page. A manual refresh may restore the open panel.
 var hcSkipAutoRestoreOnDesktopNavigation=false;var hcLastPageKey='hc_ai_last_page_v49';var hcCurrentPageKey=String(window.location.pathname||'/')+String(window.location.search||'');try{var hcPreviousPageKey=window.sessionStorage.getItem(hcLastPageKey)||'';var hcNavEntries=performance.getEntriesByType?performance.getEntriesByType('navigation'):[];var hcNavType=hcNavEntries&&hcNavEntries[0]?hcNavEntries[0].type:'';var hcChangedPage=!!(hcPreviousPageKey&&hcPreviousPageKey!==hcCurrentPageKey);var hcRequestedTicketId=0;try{hcRequestedTicketId=Math.max(0,parseInt(new URLSearchParams(window.location.search).get('hc_support_ticket')||'0',10)||0)}catch(e){}if(hcRequestedTicketId>0){supportTicketId=hcRequestedTicketId;hcWasChatOpen=true;}if(window.matchMedia('(min-width:701px)').matches&&hcWasChatOpen&&!hcRequestedTicketId&&(hcChangedPage||hcNavType==='navigate')){hcWasChatOpen=false;hcSkipAutoRestoreOnDesktopNavigation=true;hcWriteChatOpenState(false);}}catch(e){}
 function hcPaintUnread(){var badge=launch.querySelector('.hc-ai-unread-badge');if(!badge){badge=document.createElement('span');badge.className='hc-ai-unread-badge';badge.setAttribute('aria-live','polite');badge.setAttribute('aria-atomic','true');launch.appendChild(badge)}badge.textContent=hcUnreadCount>99?'99+':String(hcUnreadCount);badge.hidden=hcUnreadCount<1;launch.setAttribute('aria-label',hcUnreadCount?'Open Help Center chat, '+hcUnreadCount+' unread replies':'Open Help Center chat');document.title=(hcUnreadCount?'('+hcUnreadCount+') ':'')+hcOriginalTitle;}
 function hcClearUnread(){var divider=msgs.querySelector('.hc-support-unread-divider');if(divider)divider.remove();hcUnreadCount=0;hcLastSeenId=Math.max(hcLastSeenId,supportCursor||0);try{localStorage.setItem(hcUnreadKey,'0');localStorage.setItem(hcSeenKey,String(hcLastSeenId))}catch(e){}hcPaintUnread();}
 function hcUnlockAlertAudio(){hcAlertUnlocked=true;try{var C=window.AudioContext||window.webkitAudioContext;if(C&&!hcAlertAudio)hcAlertAudio=new C();if(hcAlertAudio&&hcAlertAudio.state==='suspended')hcAlertAudio.resume()}catch(e){}}
 function hcPlayReplyTone(){if(!hcAlertsEnabled||hcMuted||!hcAlertUnlocked||!supportMode||!currentTicket||!currentTicket.agent_connected||hcInitialHydration||!hcHasSeenBaseline)return;try{var C=window.AudioContext||window.webkitAudioContext;if(!C)return;if(!hcAlertAudio)hcAlertAudio=new C();var c=hcAlertAudio;if(c.state==='suspended')c.resume();var patterns={chime:[880,1174,1568],bell:[660,990,1320,990],urgent:[1046,1318,1568,1318,1046],soft:[523,659,784],digital:[784,784,1174,784],classic:[988,784,988,784,1318]},notes=patterns[hcAlertPrefs.sound]||patterns.chime,base=c.currentTime;notes.forEach(function(hz,i){var o=c.createOscillator(),g=c.createGain(),start=base+i*.16;o.type=hcAlertPrefs.sound==='digital'?'square':'sine';o.frequency.setValueAtTime(hz,start);g.gain.setValueAtTime(.0001,start);g.gain.exponentialRampToValueAtTime(Math.max(.01,Math.min(1,Number(hcAlertPrefs.volume)||.85))*.85,start+.018);g.gain.exponentialRampToValueAtTime(.0001,start+.24);o.connect(g);g.connect(c.destination);o.start(start);o.stop(start+.26)})}catch(e){console.warn('[HelpCenter alerts] Audio unavailable',e)}}
 function hcRegisterNotificationWorker(){
  if(!('serviceWorker'in navigator)||!root.dataset.notificationSw)return Promise.resolve(null);
  if(!hcNotificationRegistrationPromise){
   hcNotificationRegistrationPromise=navigator.serviceWorker.register(root.dataset.notificationSw).then(function(reg){
    function waitUntilActive(){
     if(reg.active&&reg.active.state==='activated')return Promise.resolve(reg);
     var worker=reg.installing||reg.waiting||reg.active;if(!worker)return Promise.resolve(reg);
     return new Promise(function(resolve){var done=false,timer=setTimeout(function(){if(!done){done=true;resolve(reg)}},8000);function check(){if(!done&&(worker.state==='activated'||worker.state==='redundant')){done=true;clearTimeout(timer);resolve(reg)}}if(worker.state==='activated'){done=true;clearTimeout(timer);resolve(reg);return;}worker.addEventListener('statechange',check);});
    }
    return waitUntilActive().then(function(){hcNotificationRegistration=reg;return reg;});
   }).catch(function(error){console.warn('[HelpCenter notifications] Service worker registration failed.',error);hcNotificationRegistration=null;return null;});
  }
  return hcNotificationRegistrationPromise;
 }
 function hcDisplayAgentNotification(title,body,ticketId,messageId){
  var options={body:String(body||'New support reply').replace(/\s+/g,' ').slice(0,140),tag:'hc-customer-ticket-'+String(ticketId||'chat')+'-'+String(messageId||''),renotify:false,data:{url:window.location.href,ticket_id:Number(ticketId)||0,message_id:Number(messageId)||0}};
  function nativeFallback(){try{var notice=new Notification(title,options);notice.onclick=function(){window.focus();setChatOpen(true);notice.close();};return Promise.resolve(true);}catch(error){console.warn('[HelpCenter notifications] Native browser notification unavailable.',error);return Promise.resolve(false);}}
  if('serviceWorker'in navigator&&root.dataset.notificationSw){return hcRegisterNotificationWorker().then(function(reg){if(reg&&typeof reg.showNotification==='function'){return reg.showNotification(title,options).then(function(){return true;}).catch(function(error){console.warn('[HelpCenter notifications] Service-worker notification failed.',error);return nativeFallback();});}return nativeFallback();}).catch(function(){return nativeFallback();});}
  return nativeFallback();
 }
 function hcUpdateAlertStatus(){if(!alertStatus)return;if(!hcBrowserAlertsEnabled){alertStatus.textContent='Browser notifications are turned off by the site administrator.';return}if(!('Notification'in window)){alertStatus.textContent='This browser does not support browser notifications. Sound alerts remain available while the chat is open.';return}var pushActive=!!(window.HCWebPush&&window.HCWebPush.isEnabled&&window.HCWebPush.isEnabled());if(pushActive){alertStatus.textContent='Push notifications are enabled for this support conversation.';return}if(Notification.permission==='granted'){alertStatus.textContent=hcNotificationRegistration&&typeof hcNotificationRegistration.showNotification==='function'?'Notifications are enabled. Agent replies can show a system alert while this Help Center page is running, including when its tab is in the background. Closed-browser delivery requires server push setup.':'Browser notifications are enabled. Agent replies can alert you while this Help Center page remains open. Closed-browser delivery requires server push setup.';}else if(Notification.permission==='denied'){alertStatus.textContent='Notifications are blocked in your browser. Open this site’s browser settings, allow Notifications, then return and press Enable notifications.';}else{alertStatus.textContent='Enable browser notifications to receive an alert when your human-support agent replies while this page is open.';}}

 if(hcBrowserAlertsEnabled&&('serviceWorker'in navigator))hcRegisterNotificationWorker();
 function hcMaybeShowPermissionPrompt(){if(!supportMode||!currentTicket||!Number(currentTicket.id)||!(currentTicket.agent_connected||currentTicket.agent_joined)||!hcBrowserAlertsEnabled)return;updateSupportNotificationControls();hcUpdateAlertStatus();/* Use only the Alerts panel; never inject a second permission popup. */}
 hcPaintUnread();
 if(!document.getElementById('hc-support-unread-style')){var unreadStyle=document.createElement('style');unreadStyle.id='hc-support-unread-style';unreadStyle.textContent='.hc-support-unread-divider{display:flex;align-items:center;gap:10px;margin:14px 0;padding:7px 10px;color:#5547b8;font-size:12px;font-weight:700;background:#f0efff;border-radius:8px}.hc-support-unread-divider:before,.hc-support-unread-divider:after{content:"";height:1px;flex:1;background:#d7d3fa}.hc-ai-handoff-divider{display:flex;align-items:center;gap:12px;margin:18px 4px;padding:10px 4px;color:var(--hc-ai-accent,#7568e8);font-size:11px;font-weight:800;letter-spacing:.04em;text-transform:uppercase;text-align:center}.hc-ai-handoff-divider:before,.hc-ai-handoff-divider:after{content:"";height:1px;flex:1;background:rgba(117,104,232,.32)}';document.head.appendChild(unreadStyle);}
 var hcUserScrollIntent=false;
 function setChatOpen(open){
   hcWasChatOpen=!!open;hcWriteChatOpenState(hcWasChatOpen);
   if(open){
     panel.hidden=false;launch.hidden=true;
     panel.style.setProperty('display','flex','important');
     launch.style.setProperty('display','none','important');
     root.classList.add('hc-ai-open');
   }else{
     if(aiSyncTimer){clearInterval(aiSyncTimer);aiSyncTimer=null}stopAiRealtime();
     panel.hidden=true;launch.hidden=false;
     panel.style.setProperty('display','none','important');
     launch.style.setProperty('display','flex','important');
     root.classList.remove('hc-ai-open');
   }
 }
 launch.addEventListener('click',function(){setChatOpen(true);hcUserScrollIntent=false;var restorePromise=(supportSessionId&&supportTicketId)?(supportMode&&currentTicket&&Number(currentTicket.id)===Number(supportTicketId)?Promise.resolve(true):openHumanTicket(supportTicketId)):loadHistory(sessionId,false);Promise.resolve(restorePromise).then(function(){if(!panel.hidden){scrollBottom(true);if(window.matchMedia('(min-width:701px)').matches){try{input.focus({preventScroll:true})}catch(e){input.focus()}}}})});
 close.addEventListener('click',function(){setChatOpen(false);launch.focus()});
 newBtn.addEventListener('click',function(){if(busy||supportSending||supportUploadBusy)return;startIndependentAiChat();try{input.focus({preventScroll:true})}catch(e){input.focus()}});if(ticketReturnBtn)ticketReturnBtn.addEventListener('click',returnToSupportTicket);
 historyToggle.addEventListener('click',function(){historyWrap.hidden=!historyWrap.hidden;historyToggle.setAttribute('aria-expanded',String(!historyWrap.hidden));if(!historyWrap.hidden){refreshConversationPicker();historySelect.focus();}});
 historySelect.addEventListener('change',function(){
  if(busy||supportSending||supportUploadBusy||!historySelect.value)return;
  var selected=String(historySelect.value);historyWrap.hidden=true;historyToggle.setAttribute('aria-expanded','false');
  if(selected.indexOf('human:')===0){var ticketId=parseInt(selected.slice(6),10)||0;if(ticketId)openHumanTicket(ticketId);return;}
  if(selected.indexOf('ai:')!==0)return;
  var target=selected.slice(3);if(!/^[a-f0-9-]{32,64}$/i.test(target))return;
  if(supportTypingTimer){clearTimeout(supportTypingTimer);supportTypingTimer=null;}
  stopSupportTransport();stopAiRealtime();if(aiSyncTimer){clearInterval(aiSyncTimer);aiSyncTimer=null;}
  realtimeSupportConnected=false;activeConversationId=0;aiSyncCursor=0;currentTicket=null;supportMode=false;supportCursor=0;sessionId=target;persistSession(sessionId);hcHistoryLoadedSession='';isolatedAiChat=false;
  hcTabRemove(isolatedChatKey);hcTabRemove(supportAiSessionKey);hcTabRemove(supportAiIsolatedKey)
  aiSessionBeforeSupportView='';aiIsolatedBeforeSupportView=false;restoreBotIdentity();updateTicketReturnButton();updateHeaderActions();
  historyWrap.hidden=true;historyToggle.setAttribute('aria-expanded','false');loadHistory(sessionId,true,true);loadHumanHistory();
 });

 if(aiReturnBtn)aiReturnBtn.addEventListener('click',returnToAiConversation);
 hcUpdateAlertStatus();
 function paintMuteToggle(){if(!muteToggle)return;muteToggle.innerHTML=hcMuted?'<i class="fa-solid fa-volume-xmark" aria-hidden="true"></i>':'<i class="fa-solid fa-volume-high" aria-hidden="true"></i>';muteToggle.title=hcMuted?'Unmute chat sound':'Mute chat sound';muteToggle.setAttribute('aria-label',muteToggle.title);muteToggle.classList.toggle('is-muted',hcMuted)}paintMuteToggle();muteToggle&&muteToggle.addEventListener('click',function(){hcMuted=!hcMuted;try{localStorage.setItem(hcMuteKey,hcMuted?'1':'0')}catch(e){}paintMuteToggle();});
 alertSettingsToggle&&alertSettingsToggle.addEventListener('click',function(){if(!supportMode||!currentTicket||!(currentTicket.agent_connected||currentTicket.agent_joined))return;alertSettings.hidden=!alertSettings.hidden;hcUpdateAlertStatus();});
 alertTest&&alertTest.addEventListener('click',function(){hcUnlockAlertAudio();hcPlayReplyTone();});
 alertEnable&&alertEnable.addEventListener('click',function(){
  if(!supportMode||!currentTicket||!(currentTicket.agent_connected||currentTicket.agent_joined))return;
  hcUnlockAlertAudio();
  if(!hcBrowserAlertsEnabled){hcUpdateAlertStatus();return;}
  alertEnable.disabled=true;
  function finish(){alertEnable.disabled=false;hcUpdateAlertStatus();}
  function showFailure(message){if(alertStatus)alertStatus.textContent=message;alertEnable.disabled=false;}
  if(window.HCWebPush&&typeof window.HCWebPush.enableFromGesture==='function'){
   try{Promise.resolve(window.HCWebPush.enableFromGesture()).then(function(r){r=r||{};if(r.status==='active'){if(alertStatus)alertStatus.textContent='Push notifications are enabled for this support conversation.';}else if(r.status==='blocked'){showFailure('Notifications are blocked by your browser. Open this site’s browser settings, allow Notifications, then press Enable notifications again.');return;}else if(r.status==='disabled'){showFailure('Browser notifications are disabled by the site administrator.');return;}else if(r.status==='unsupported'){showFailure('This browser does not support push notifications.');return;}else if(r.status==='not-granted'){showFailure('Notification permission was not granted. Allow notifications in your browser settings and retry.');return;}else if(r.status==='error'){showFailure('Push setup failed: '+((r.error&&r.error.message)||'Unknown error'));return;}finish();}).catch(function(err){showFailure('Could not enable push notifications: '+((err&&err.message)||'Please retry.'));});}catch(e){showFailure('Could not start notification setup: '+(e.message||'Please retry.'));}
   return;
  }
  if(!('Notification'in window)){showFailure('This browser does not support browser notifications.');return;}
  if(Notification.permission==='granted'){finish();return;}
  if(Notification.permission==='denied'){showFailure('Notifications are blocked by your browser. Open the site information/settings for this website, change Notifications to Allow, then return and retry.');return;}
  var permissionRequest;
  try{permissionRequest=Notification.requestPermission();}catch(e){showFailure('The browser could not open the notification permission prompt: '+(e.message||'Please retry.'));return;}
  Promise.resolve(permissionRequest).then(function(permission){if(permission==='granted'){hcRegisterNotificationWorker().then(function(){if(alertStatus)alertStatus.textContent='Browser notifications are enabled. New agent replies can alert you while this Help Center page is running. Closed-browser delivery requires server push setup.';finish();});}else if(permission==='denied'){showFailure('Notifications were blocked. Open this website’s browser settings, allow Notifications, then retry.');}else{showFailure('Notification permission was not granted. Press Enable notifications and allow the browser prompt.');}}).catch(function(err){showFailure('The browser could not enable notifications: '+((err&&err.message)||'Please retry.'));});
 });
 document.addEventListener('click',function(){hcUnlockAlertAudio();},{once:true});
 window.addEventListener('storage',function(e){if(e.key===hcUnreadKey){hcUnreadCount=Math.max(0,parseInt(e.newValue||'0',10)||0);hcPaintUnread();}if(e.key===ticketHumanActiveKey&&!supportMode){var nextTicket=parseInt(e.newValue||'0',10)||0;if(nextTicket>0){var nextSession=humanSessionForTicket(nextTicket);supportTicketId=nextTicket;if(nextSession)supportSessionId=nextSession;hcTabSet(supportSessionKey,supportSessionId);hcTabSet(supportTicketKey,String(supportTicketId));updateTicketReturnButton();updateHeaderActions();}}if(e.key===ticketHumanSessionMapKey&&e.newValue&&supportMode&&currentTicket){try{var changedMap=JSON.parse(e.newValue)||{},changedEntry=changedMap[String(currentTicket.id)],changedSession=typeof changedEntry==='string'?changedEntry:(changedEntry&&changedEntry.session)||'';if(/^[a-f0-9-]{32,64}$/i.test(changedSession)&&changedSession!==sessionId){openHumanTicket(currentTicket.id);}}catch(storageError){}}});
 msgs.addEventListener('wheel',function(){hcUserScrollIntent=true;},{passive:true});
 msgs.addEventListener('touchstart',function(){hcUserScrollIntent=true;},{passive:true});
 msgs.addEventListener('keydown',function(e){if(['ArrowDown','PageDown','End',' '].indexOf(e.key)!==-1)hcUserScrollIntent=true;});
 msgs.addEventListener('scroll',function(){var atEnd=(msgs.scrollHeight-msgs.scrollTop-msgs.clientHeight)<50;if(hcUserScrollIntent&&!panel.hidden&&!document.hidden&&document.hasFocus()&&atEnd){hcClearUnread();hcUserScrollIntent=false;}if(supportMode&&currentTicket&&supportReadAckIds.length&&!panel.hidden&&!document.hidden&&document.hasFocus()&&atEnd&&['closed','converted','pending_email','archived'].indexOf(String(currentTicket.status))!==-1)pollSupport();},{passive:true});
 msgs.addEventListener('click',function(e){var b=e.target.closest('[data-prompt]');if(!b)return;input.value=b.getAttribute('data-prompt')||'';input.dispatchEvent(new Event('input'));if(form.requestSubmit)form.requestSubmit();else send.click()});
 input.addEventListener('input',function(){input.style.height='auto';input.style.height=Math.min(input.scrollHeight,120)+'px';if(currentTicket&&supportMode)pingVisitorTyping(true)});input.addEventListener('keydown',function(e){if(e.key==='Enter'&&!e.shiftKey){e.preventDefault();if(form.requestSubmit)form.requestSubmit();else send.click()}});
 function restoreBotIdentity(){stopSupportCountdown();supportMode=false;currentTicket=null;if(supportTypingTimer){clearTimeout(supportTypingTimer);supportTypingTimer=null}if(supportTypingNode){supportTypingNode.remove();supportTypingNode=null}root.classList.remove('hc-ai-human-mode');if(headingName)headingName.textContent=originalBotName;if(headingSubtitle)headingSubtitle.textContent=originalBotSubtitle;if(avatar)avatar.innerHTML=originalAvatar;if(footer)footer.textContent=footer.dataset.originalText||footer.textContent;input.placeholder=root.dataset.inputPlaceholder||'Ask anything about our Help Center…';input.maxLength=1200;input.disabled=false;send.disabled=false;send.style.visibility='';if(attachBtn)attachBtn.hidden=true;if(fileInput){fileInput.value='';fileInput.disabled=false}if(uploadProgress)uploadProgress.hidden=true;newBtn.disabled=false;updateTicketReturnButton();updateSupportNotificationControls();updateHeaderActions();}
 if(footer&&!footer.dataset.originalText)footer.dataset.originalText=footer.textContent;
 function supportStatusLabel(status){return status==='queued'?'Waiting for a support specialist':status==='pending_email'?'Legacy email follow-up':status==='converted'?'Moved to support ticket · read-only':status==='closed'?'Ticket closed':(status==='waiting_agent'||status==='waiting_customer'||status==='active')?'Connected to human support':'Human support';}
function updateSupportNotificationControls(){var connected=!!(supportMode&&currentTicket&&Number(currentTicket.id)>0&&(currentTicket.agent_connected||currentTicket.agent_joined)),enabled=connected;if(muteToggle){muteToggle.hidden=!connected;if(connected)muteToggle.style.setProperty('display','inline-flex','important');else muteToggle.style.setProperty('display','none','important');}if(alertSettingsToggle){alertSettingsToggle.hidden=!enabled;alertSettingsToggle.disabled=!enabled;if(!enabled&&alertSettings)alertSettings.hidden=true;}if(alertEnable)alertEnable.disabled=!enabled;if(alertTest)alertTest.disabled=!enabled;}
 function enterSupportMode(data,quiet){var status=data.status||'queued',wasAgentConnected=!!(currentTicket&&currentTicket.agent_connected);supportMode=true;if(supportMode)stopAiRealtime();if(supportMode&&aiSyncTimer){clearInterval(aiSyncTimer);aiSyncTimer=null}currentTicket={id:parseInt(data.ticket_id||data.id,10)||0,status:status,agent_name:data.agent_name||'',agent_id:parseInt(data.agent_id,10)||0,agent_joined:!!data.agent_joined,agent_connected:!!(data.agent_connected||data.agent_joined),agent_assigned:!!(data.agent_assigned||data.agent_id),ticket_portal_url:data.ticket_portal_url||'',guest_access_pending:!!data.guest_access_pending,guest_access_url:data.guest_access_url||'',guest_contact_email:data.guest_contact_email||'',hck_ticket_number:data.hck_ticket_number||'',auto_created:!!data.auto_created,queue_started_at:data.queue_started_at||'',wait_seconds_remaining:Math.max(0,parseInt(data.wait_seconds_remaining,10)||0)};updateSupportNotificationControls();if(currentTicket.agent_connected)hcMaybeShowPermissionPrompt();if(currentTicket.agent_connected&&!wasAgentConnected&&realtimeSupport&&!realtimeSupport.directPublish)scheduleSupportRealtimeRestart(180);/* If still connecting, the connection completion handler performs the same permission check. */queuedExtra=parseInt(data.queued_extra_messages,10)||0;maxWaitMessages=parseInt(data.max_wait_messages,10);if(!Number.isFinite(maxWaitMessages))maxWaitMessages=3;root.classList.toggle('hc-ai-human-mode',supportMode);if(headingName)headingName.textContent=supportMode?(status==='converted'?'Ticket Follow-up':(status==='pending_email'?'Email Support':(currentTicket.agent_name||'Human Support'))):originalBotName;if(headingSubtitle)headingSubtitle.textContent=supportMode?(status==='queued'||status==='pending_email'||status==='converted'?supportStatusLabel(status):(currentTicket.agent_connected?'Connected with '+(currentTicket.agent_name||'admin')+' · Ticket #'+currentTicket.id:(currentTicket.agent_assigned?'Assigned to '+(currentTicket.agent_name||'a support specialist')+' · Ticket #'+currentTicket.id:'Waiting for a support specialist · Ticket #'+currentTicket.id))):originalBotSubtitle;if(avatar)avatar.innerHTML='<i class="fa-solid fa-headset" aria-hidden="true"></i>';if(footer)footer.textContent=supportMode?'Human support · Ticket #'+currentTicket.id:'Your human-support conversation is saved in history.';input.placeholder=supportMode?(status==='closed'?'This human-support conversation is closed and read-only.':(status==='converted'?'This conversation is read-only. Continue in your support ticket.':(status==='pending_email'?'Chat closed · support will email you':('Message '+(currentTicket.agent_name||'the support team')+'…')))):(root.dataset.inputPlaceholder||'Ask anything about our Help Center…');input.maxLength=5000;input.required=!supportMode;var waitingForAgent=(status==='queued'||status==='active'||status==='waiting_agent'||status==='waiting_customer')&&!currentTicket.agent_connected;if(waitingForAgent&&queuedExtra>=maxWaitMessages)input.placeholder='You have used all 3 messages allowed before an agent connects. Please wait.';else if(waitingForAgent)input.placeholder='Message the support team… (2 more messages while waiting)';input.disabled=status==='pending_email'||status==='converted'||status==='closed'||status==='archived'||(waitingForAgent&&queuedExtra>=maxWaitMessages);send.disabled=input.disabled;if(attachBtn)attachBtn.disabled=input.disabled;saveSupportContext();updateSupportPresence(data);if(attachBtn)attachBtn.hidden=!(supportMode&&status!=='pending_email'&&status!=='closed'&&status!=='converted'&&status!=='archived');if(status==='pending_email'){input.value='';input.placeholder='This chat is closed. Please reply to the support email.';}if(status==='converted'){var handoff=document.getElementById('hc-ai-converted-banner');if(status==='converted'&&handoff){handoff.remove();}handoff=document.createElement('div');handoff.className='hc-ai-support-handoff';if(status==='converted')handoff.id='hc-ai-converted-banner';if(status==='converted'){var title=document.createElement('strong');title.textContent='This chat is now read-only · '+(currentTicket.hck_ticket_number||('HCK ticket #'+(data.hck_ticket_id||'')));handoff.appendChild(title);var detail=document.createElement('p');detail.textContent=(currentTicket.auto_created?'No support agent connected within five minutes, so we have recorded your concern as a follow-up ticket. ':'This conversation has been moved to a follow-up ticket. ')+(currentTicket.guest_access_pending?'Use the secure ticket link below. Enter the one-time code sent to '+(currentTicket.guest_contact_email||'your email address')+' and choose whether to create a website account. You can reply without creating an account. If the link is missing, use your ticket email or ask support to resend access.':'All further replies must be sent through the HCK ticket portal. This original chatbot conversation is read-only.');handoff.appendChild(detail);if(currentTicket.ticket_portal_url||currentTicket.guest_access_url){var link=document.createElement('a');link.href=currentTicket.ticket_portal_url||currentTicket.guest_access_url;link.target='_blank';link.rel='noopener';link.className='hc-ai-escalate-cta';link.textContent='View and reply to support ticket';handoff.appendChild(link);}}else handoff.textContent=status==='pending_email'?'No agent was available. This chat is now closed; we will reply to your email within 24 hours.':'Your request is with Human Support · Ticket #'+currentTicket.id;msgs.appendChild(handoff);scrollBottom();}}
 function openCustomerImageLightbox(url,name){
  if(!url)return;var modal=document.getElementById('hc-ai-customer-lightbox');
  if(!modal){modal=document.createElement('div');modal.id='hc-ai-customer-lightbox';modal.className='hc-ai-customer-lightbox';modal.hidden=true;modal.setAttribute('role','dialog');modal.setAttribute('aria-modal','true');modal.setAttribute('aria-label','Image preview');modal.innerHTML='<div class="hc-customer-lightbox-backdrop" data-customer-lightbox-close></div><div class="hc-customer-lightbox-panel"><div class="hc-customer-lightbox-head"><strong class="hc-customer-lightbox-title">Image preview</strong><button type="button" data-customer-lightbox-close aria-label="Close image preview" title="Close"><i class="fa-solid fa-xmark"></i></button></div><div class="hc-customer-lightbox-stage"><img alt="Attachment preview"></div><div class="hc-customer-lightbox-actions"><a class="hc-customer-lightbox-download" href="#" download><i class="fa-solid fa-download"></i> Download</a><button type="button" data-customer-lightbox-close>Cancel</button></div></div>';document.body.appendChild(modal);
   modal.addEventListener('click',function(e){if(e.target.closest('[data-customer-lightbox-close]'))closeCustomerImageLightbox()});
   modal.addEventListener('wheel',function(e){var img=modal.querySelector('img');if(!img.src)return;e.preventDefault();var z=Math.max(1,Math.min(4,(parseFloat(img.dataset.zoom||'1')+(e.deltaY<0?.15:-.15))));img.dataset.zoom=String(z);img.style.transform='scale('+z+')'},{passive:false});
  }
  var img=modal.querySelector('img'),download=modal.querySelector('.hc-customer-lightbox-download');img.src=url;img.alt=name||'Attachment preview';img.dataset.zoom='1';img.style.transform='scale(1)';modal.querySelector('.hc-customer-lightbox-title').textContent=name||'Image preview';download.href=url;download.setAttribute('download',name||'attachment');modal.hidden=false;document.body.classList.add('hc-customer-lightbox-open');
 }
 function closeCustomerImageLightbox(){var modal=document.getElementById('hc-ai-customer-lightbox');if(!modal)return;modal.hidden=true;var img=modal.querySelector('img');img.removeAttribute('src');img.style.transform='scale(1)';img.dataset.zoom='1';document.body.classList.remove('hc-customer-lightbox-open')}
 document.addEventListener('keydown',function(e){if(e.key==='Escape')closeCustomerImageLightbox()});
 function hcClaimAgentNoticeOnce(ticketId,m,id){
  var base=String(m.client_message_id||('id:'+String(id||0)+'|'+String(m.sender_name||'')+'|'+String(m.created_at||''))),hash=2166136261;
  for(var i=0;i<base.length;i++){hash^=base.charCodeAt(i);hash=Math.imul(hash,16777619);}
  var sig=String(ticketId||0)+'-'+(hash>>>0),storageKey='hc_support_agent_notices_'+String(visitorId||'visitor'),now=Date.now();
  try{var rows=JSON.parse(localStorage.getItem(storageKey)||'{}');if(!rows||typeof rows!=='object')rows={};Object.keys(rows).forEach(function(k){if(now-(Number(rows[k])||0)>86400000)delete rows[k];});if(rows[sig])return false;rows[sig]=now;localStorage.setItem(storageKey,JSON.stringify(rows));return true;}catch(e){return true;}
 }
 function hcFormatBubbleTime(value){var d=value?new Date(String(value).replace(' ','T')):new Date();if(!isFinite(d.getTime()))d=new Date();var months=['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];return d.getFullYear()+' '+months[d.getMonth()]+' '+String(d.getDate()).padStart(2,'0')+' '+String(d.getHours()).padStart(2,'0')+':'+String(d.getMinutes()).padStart(2,'0')+':'+String(d.getSeconds()).padStart(2,'0');}
 function hcApplyChatGrouping(){var nodes=Array.prototype.slice.call(msgs.querySelectorAll('.hc-ai-msg')).filter(function(n){return !n.classList.contains('hc-ai-typing')&&!n.classList.contains('hc-ai-slow-wait')&&!n.classList.contains('hc-ai-support-system')});var prev=null;nodes.forEach(function(node){var isCustomer=node.classList.contains('user'),isAgent=node.classList.contains('hc-ai-agent-reply'),type=isCustomer?'customer':isAgent?'agent':node.classList.contains('hc-ai-support-ai')||node.classList.contains('bot')?'bot':'system';var senderId=node.getAttribute('data-sender-id')||node.getAttribute('data-ticket-message-sender')||node.querySelector('.hc-ai-support-sender')?.textContent||type;var senderKey=type+':'+String(senderId);var stamp=node.getAttribute('data-created-at')||node.querySelector('.msg-meta')?.getAttribute('data-time-raw')||node.dataset.createdAt||'';var ms=stamp?new Date(String(stamp).replace(' ','T')).getTime():0;var gap=!!(prev&&prev.key===senderKey&&ms&&prev.ms&&ms-prev.ms>300000);var same=!!(prev&&prev.key===senderKey&&ms&&prev.ms&&ms-prev.ms>=0&&ms-prev.ms<=300000);node.classList.toggle('hc-chat-grouped',same);node.classList.toggle('hc-chat-group-start',!same);node.classList.toggle('hc-chat-group-gap',gap);if(!node.querySelector('.chat-avatar')){var av=document.createElement('span');av.className='chat-avatar';av.setAttribute('aria-hidden','true');if(type==='bot'){var logo=root.dataset.botLogo||'';if(logo){var im=document.createElement('img');im.src=logo;im.alt='';av.appendChild(im)}else av.textContent='AI';}else{var label=type==='customer'?'You':(node.querySelector('.hc-ai-support-sender')?.textContent||'Agent');av.textContent=(label.trim().charAt(0)||'A').toUpperCase();}node.appendChild(av);}var raw=node.getAttribute('data-created-at')||node.dataset.createdAt||node.querySelector('.hc-ai-support-time')?.textContent||'';var meta=node.querySelector('.msg-meta');if(!meta){meta=document.createElement('span');meta.className='msg-meta';node.appendChild(meta);}meta.setAttribute('data-time',hcFormatBubbleTime(raw));meta.setAttribute('data-time-raw',raw);meta.setAttribute('aria-hidden','true');var old=node.querySelector('.hc-ai-support-time');if(old)old.remove();if(gap&&!node.previousElementSibling?.classList.contains('time-divider')){var divider=document.createElement('div');divider.className='time-divider';divider.textContent='After 5+ min';node.parentNode.insertBefore(divider,node);}prev={key:senderKey,ms:ms};});}
  function appendSupportMessage(m,trackCursor,historical){
  var isAiTranscriptMessage=(m.sender_type==='ai'||(m.sender_type==='visitor'&&String(m.message_key||'').indexOf('ai:')===0));
  if(!isAiTranscriptMessage&&!msgs.querySelector('.hc-ai-handoff-divider')){var handoffDivider=document.createElement('div');handoffDivider.className='hc-ai-handoff-divider';handoffDivider.setAttribute('role','separator');handoffDivider.textContent='Human support conversation starts here';msgs.appendChild(handoffDivider);}
  var type=m.sender_type||'system';var shouldAutoScroll=!historical&&(type==='agent'||(msgs.scrollHeight-msgs.scrollTop-msgs.clientHeight)<90);var id=parseInt(m.id,10)||0;
  var messageKey=String(m.message_key||''),clientKey=m.client_message_id?'ticket-client-'+String(m.client_message_id):'',dedupeKey=(messageKey.indexOf('ai:')===0)?messageKey:(id?'ticket-message-'+id:(clientKey||('ticket-message-'+String(type)+'-'+String(m.created_at||'')+'-'+String(m.content||'').slice(0,120))));
  if(id&&(type==='agent'||type==='system')&&!supportReadAckLookup[String(id)]){supportReadAckLookup[String(id)]=true;supportReadAckIds.push(id);}
  var existing=msgs.querySelector('[data-support-message-key="'+CSS.escape(dedupeKey)+'"]');
  if(!existing&&m.client_message_id)existing=msgs.querySelector('[data-client-message-id="'+CSS.escape(String(m.client_message_id))+'"]');
  if(!existing&&id&&clientKey)existing=msgs.querySelector('[data-support-message-key="'+CSS.escape(clientKey)+'"]');
  if(!existing&&(type==='ai'||(type==='visitor'&&String(m.message_key||'').indexOf('ai:')===0))){
   var aiNodes=msgs.querySelectorAll(type==='ai'?'.hc-ai-msg.bot:not(.hc-ai-support-message)':'.hc-ai-msg.user:not(.hc-ai-support-message)');
   for(var ai=aiNodes.length-1;ai>=0;ai--){var aiBody=aiNodes[ai].querySelector('.hc-ai-message-content');if(aiBody&&aiBody.textContent.trim()===String(m.content||'').trim()){existing=aiNodes[ai];existing.classList.add('hc-ai-support-message');if(type==='ai')existing.classList.add('hc-ai-support-ai');existing.setAttribute('data-support-message-key',dedupeKey);break;}}
  }
  if(existing){
   if(id){existing.setAttribute('data-support-message-key',dedupeKey);existing.classList.remove('hc-ai-pending-message');existing.dataset.deliveryState='sent';var oldBody=existing.querySelector('.hc-ai-message-content');if(oldBody&&m.content!==undefined)oldBody.textContent=String(m.content||'');existing.setAttribute('data-created-at',String(m.created_at||''));var oldTime=existing.querySelector('.msg-meta');if(oldTime){oldTime.setAttribute('data-time',hcFormatBubbleTime(m.created_at||''));oldTime.setAttribute('data-time-raw',String(m.created_at||''));}hcApplyChatGrouping();}
   if(id)supportCursor=Math.max(supportCursor,id);
   return;
  }
  if(id&&id<=supportCursor&&type!=='ai'&&!historical)return;
  // Incoming-agent alerts run only after the existing duplicate checks. They never
  // call send/save/realtime functions and therefore remain outside the message path.
  if(type==='agent'&&!hcInitialHydration&&hcHasSeenBaseline&&supportMode&&currentTicket&&currentTicket.agent_connected&&id>0&&id>hcLastSeenId){
   var chatIsOpen=!panel.hidden&&root.classList.contains('hc-ai-open'),atLatest=(msgs.scrollHeight-msgs.scrollTop-msgs.clientHeight)<90,actuallyViewed=chatIsOpen&&!document.hidden&&document.hasFocus()&&atLatest;
   if(!actuallyViewed){hcUnreadCount++;if(!msgs.querySelector('.hc-support-unread-divider')){var unreadDivider=document.createElement('div');unreadDivider.className='hc-support-unread-divider';unreadDivider.textContent='New messages';msgs.appendChild(unreadDivider);}try{localStorage.setItem(hcUnreadKey,String(hcUnreadCount))}catch(e){}hcPaintUnread();}
   else if(id>0){hcLastSeenId=Math.max(hcLastSeenId,id);try{localStorage.setItem(hcSeenKey,String(hcLastSeenId))}catch(e){}}
   var browserNoticeRequested=false;
   if(hcBrowserAlertsEnabled&&!(window.HCWebPush&&window.HCWebPush.isEnabled&&window.HCWebPush.isEnabled())&&(document.hidden||!document.hasFocus()||!chatIsOpen)&&'Notification'in window&&Notification.permission==='granted'&&hcClaimAgentNoticeOnce(currentTicket&&currentTicket.id,m,id)){
    browserNoticeRequested=true;
    hcDisplayAgentNotification(m.sender_name||'Support specialist',m.content||'New support reply',currentTicket&&currentTicket.id,id).then(function(shown){if(!shown&&hcAlertsEnabled&&!document.hidden&&document.hasFocus())hcPlayReplyTone();});
   }
   if(hcAlertsEnabled&&!browserNoticeRequested&&!document.hidden&&document.hasFocus())hcPlayReplyTone();
  }
  var cls=type==='visitor'?'user':type==='system'?'hc-ai-support-system':type==='ai'?'hc-ai-support-ai':'hc-ai-agent-reply';
  var box=document.createElement('div');box.setAttribute('data-created-at',String(m.created_at||''));box.setAttribute('data-sender-id',String(m.sender_id||m.user_id||m.sender_name||type));box.className='hc-ai-msg '+(type==='visitor'?'user':'bot')+' hc-ai-support-message '+cls;box.setAttribute('data-support-message-key',dedupeKey);if(id)box.setAttribute('data-ticket-message-id',String(id));if(m.client_message_id)box.setAttribute('data-client-message-id',String(m.client_message_id));
  var name=document.createElement('small');name.className='hc-ai-support-sender';name.textContent=type==='visitor'?'You':type==='system'?'Support update':(m.sender_name||(type==='ai'?'AI Assistant':'Support specialist'));box.append(name);
  var body=document.createElement('div');body.className='hc-ai-message-content';
  if(type==='ai')renderMarkdown(body,String(m.content||''));else body.textContent=String(m.content||'');
  if(m.attachment&&m.attachment.expired){var expired=document.createElement('div');expired.className='hc-ai-support-expired';expired.textContent='Attachment expired: this file was automatically removed from HelpCenter storage under the administrator’s retention policy. Please ask the sender to upload it again.';box.appendChild(expired)}
  if(m.attachment&&m.attachment.url){if(m.attachment.kind==='image'||String(m.attachment.mime||'').indexOf('image/')===0){var imageButton=document.createElement('button');imageButton.type='button';imageButton.className='hc-ai-support-image-open';imageButton.setAttribute('aria-label','Open image '+(m.attachment.name||'attachment'));var img=document.createElement('img');img.src=m.attachment.url;img.alt=m.attachment.name||'Shared image';img.loading='lazy';img.className='hc-ai-support-image-preview';imageButton.appendChild(img);imageButton.addEventListener('click',function(){openCustomerImageLightbox(m.attachment.url,m.attachment.name||'Shared image')});box.appendChild(imageButton)}else if(m.attachment.kind==='video'||String(m.attachment.mime||'').indexOf('video/')===0){var video=document.createElement('video');video.src=m.attachment.url;video.controls=true;video.preload='metadata';video.className='hc-ai-support-video-preview';box.appendChild(video)}else if(m.attachment.mime==='application/pdf'||m.attachment.mime==='text/plain'||m.attachment.mime==='text/csv'){var frame=document.createElement('iframe');frame.src=m.attachment.url;frame.title=m.attachment.name||'Attachment preview';frame.loading='lazy';frame.setAttribute('sandbox','');frame.className='hc-ai-support-document-preview';box.appendChild(frame)}else{var unavailable=document.createElement('div');unavailable.className='hc-ai-support-preview-unavailable';unavailable.textContent='Preview is not available for this file type. No download link is provided in chat.';box.appendChild(unavailable)}}
  if(m.content)box.appendChild(body);var time=document.createElement('span');time.className='msg-meta';time.setAttribute('data-time',hcFormatBubbleTime(m.created_at||''));time.setAttribute('data-time-raw',String(m.created_at||''));time.setAttribute('aria-hidden','true');box.appendChild(time);if(historical){if(isAiTranscriptMessage){var firstAiNode=msgs.querySelector('[data-support-message-key^="ai:"]');if(firstAiNode)msgs.insertBefore(box,firstAiNode);else{var firstTicketNode=msgs.querySelector('[data-ticket-message-id]');if(firstTicketNode)msgs.insertBefore(box,firstTicketNode);else msgs.appendChild(box);}}else{var firstTicketNode=msgs.querySelector('[data-ticket-message-id]');if(firstTicketNode)msgs.insertBefore(box,firstTicketNode);else msgs.appendChild(box);}}else msgs.appendChild(box);updateHeaderActions();hcApplyChatGrouping();if(id)supportCursor=Math.max(supportCursor,id);if(shouldAutoScroll&&!historical)scrollBottom(true);
 }
 function ensureOlderMessagesControl(show){var button=msgs.querySelector('[data-hc-load-older]');if(!show){if(button)button.remove();return;}if(button)return;button=document.createElement('button');button.type='button';button.className='hc-ai-history-retry hc-ai-load-older';button.setAttribute('data-hc-load-older','1');button.textContent='Load earlier messages';button.addEventListener('click',loadOlderSupportMessages);msgs.insertBefore(button,msgs.firstChild);}
 function loadOlderSupportMessages(){if(!supportMode||!currentTicket||!sessionId)return Promise.resolve();var first=msgs.querySelector('[data-ticket-message-id]'),before=first?Number(first.getAttribute('data-ticket-message-id'))||0:0,firstAi=msgs.querySelector('[data-support-message-key^="ai:"]'),aiBefore=0;if(firstAi){var aiKey=firstAi.getAttribute('data-support-message-key')||'';aiBefore=parseInt(aiKey.slice(3),10)||0;}if(!before&&!aiBefore)return Promise.resolve();var button=msgs.querySelector('[data-hc-load-older]');if(button){button.disabled=true;button.textContent='Loading earlier messages…';}var ticketId=Number(currentTicket.id),sessionAtRequest=sessionId,generation=hcHumanOpenGeneration,oldHeight=msgs.scrollHeight,oldTop=msgs.scrollTop;return post('hc_ai_escalation_status',{session_id:sessionAtRequest,visitor_id:visitorId,ticket_id:ticketId,before_id:before,ai_before_id:aiBefore,after_id:0},12000).then(function(r){if(generation!==hcHumanOpenGeneration||!supportMode||!currentTicket||Number(currentTicket.id)!==ticketId||sessionId!==sessionAtRequest)return;if(!r.success||!r.data)throw new Error((r.data&&r.data.message)||'Earlier messages could not be loaded');var rows=Array.isArray(r.data.messages)?r.data.messages:[];for(var i=rows.length-1;i>=0;i--)appendSupportMessage(rows[i],false,true);ensureOlderMessagesControl(!!(r.data.has_older_messages||r.data.has_older_ai_messages));msgs.scrollTop=oldTop+(msgs.scrollHeight-oldHeight);}).catch(function(error){showBotToast('Earlier messages could not be loaded. Please try again.');console.warn('[HelpCenter] Older support transcript page failed:',error);}).finally(function(){var current=msgs.querySelector('[data-hc-load-older]');if(current){current.disabled=false;current.textContent='Load earlier messages';}});}

 function stopSupportCountdown(){if(supportCountdownTimer){clearInterval(supportCountdownTimer);supportCountdownTimer=null}supportCountdownDeadline=0;if(supportCountdownNode){supportCountdownNode.remove();supportCountdownNode=null}supportCountdownExpired=false;}
 function updateSupportCountdown(data){if(!supportMode||!currentTicket)return;var waiting=(data.status==='queued'||data.status==='active'||data.status==='waiting_agent'||data.status==='waiting_customer')&&!data.agent_assigned&&!data.agent_connected&&!data.agent_joined;var seconds=Math.max(0,parseInt(data.wait_seconds_remaining,10)||0);if(!waiting){stopSupportCountdown();return;}if(!supportCountdownNode){supportCountdownNode=document.createElement('div');supportCountdownNode.className='hc-ai-support-countdown';supportCountdownNode.setAttribute('role','timer');supportCountdownNode.setAttribute('aria-live','polite');if(msgs.parentNode)supportCountdownNode.textContent='';msgs.appendChild(supportCountdownNode);}if(!supportCountdownDeadline||Math.abs((supportCountdownDeadline-Date.now())/1000-seconds)>5){supportCountdownDeadline=Date.now()+seconds*1000;}function paint(){if(!supportCountdownNode)return;var left=Math.max(0,Math.ceil((supportCountdownDeadline-Date.now())/1000)),mm=String(Math.floor(left/60)).padStart(2,'0'),ss=String(left%60).padStart(2,'0');if(left>0){supportCountdownNode.classList.remove('is-expired');supportCountdownNode.innerHTML='We’ll try to assign a specialist within <strong>'+mm+':'+ss+'</strong>. If nobody is assigned, we’ll create a follow-up ticket.';}else{supportCountdownNode.classList.add('is-expired');supportCountdownNode.textContent='Five minutes have passed. Preparing your secure follow-up ticket…';if(!supportCountdownExpired){supportCountdownExpired=true;pollSupport();}}}paint();if(!supportCountdownTimer)supportCountdownTimer=setInterval(paint,1000);}
 function updateSupportPresence(data){
  if(!supportMode||!currentTicket)return;
  updateSupportCountdown(data);
  var connected=!!(data.agent_connected||data.agent_joined||currentTicket.agent_connected||currentTicket.agent_joined),terminal=['converted','pending_email','closed','archived'].indexOf(String(data.status||''))!==-1;
  // The heading already displays the connected agent and ticket number. Do not
  // replay a floating 'agent is connected' notice on every status poll/refresh.
  if(connected&&!data.agent_typing&&!terminal){if(supportTypingNode){supportTypingNode.remove();supportTypingNode=null;}return;}
  if(!supportTypingNode){
   supportTypingNode=document.createElement('div');supportTypingNode.className='hc-ai-support-presence is-connecting';supportTypingNode.setAttribute('role','status');supportTypingNode.setAttribute('aria-live','polite');
   supportTypingNode.innerHTML='<span class="hc-ai-support-presence-label"></span><span class="hc-ai-presence-dots" aria-hidden="true"><i></i><i></i><i></i></span>';
   msgs.insertBefore(supportTypingNode,msgs.firstChild);
  }
  if(!supportTypingNode.querySelector('.hc-ai-support-presence-label'))supportTypingNode.innerHTML='<span class="hc-ai-support-presence-label"></span><span class="hc-ai-presence-dots" aria-hidden="true"><i></i><i></i><i></i></span>';if(supportTypingNode.parentNode!==msgs)msgs.insertBefore(supportTypingNode,msgs.firstChild);
  var label='',offline=false;
  if(data.status==='pending_email'){label='No support agent was available. Your request is being handled by email.';offline=true;}
  else if(data.status==='closed'||data.status==='archived'){label='This human-support conversation is closed. Its full transcript remains available in Human history.';offline=true;}
  else if(data.status==='converted'){label='Your conversation has moved to a secure support ticket. Continue there to receive further replies.';}
  else if(data.agent_typing){label=(data.agent_name||currentTicket.agent_name||'Your support specialist')+' is typing…';}
  else if(connected){label='';}
  else if(data.agent_id&&data.agent_online){label=(data.agent_name||currentTicket.agent_name||'A support specialist')+' has been assigned and is joining this conversation.';}
  else if(data.agent_id&&!data.agent_online){label=(data.agent_name||currentTicket.agent_name||'A support specialist')+' has been assigned. We are waiting for the agent to come online and join.';offline=true;}
  else if(data.status==='queued'&&data.no_agents_online){label='Your request is in the support queue. We are checking for an available specialist and will keep this status here until someone connects.';offline=true;}
  else if(data.status==='queued'||data.status==='active'||data.status==='waiting_agent'||data.status==='waiting_customer'){label='Your request has been sent to Human Support. We are waiting for a specialist to connect.';}
  else{label='Your human-support conversation is being prepared.';}
  var labelNode=supportTypingNode.querySelector('.hc-ai-support-presence-label');if(labelNode)labelNode.textContent=label;
  supportTypingNode.classList.toggle('is-typing',!!data.agent_typing);supportTypingNode.classList.toggle('is-connecting',!connected&&!terminal);supportTypingNode.classList.toggle('is-connected',connected);supportTypingNode.classList.toggle('is-offline',offline);
 }
 function pingVisitorTyping(on){if(!currentTicket||!supportMode)return;var now=Date.now();if(on&&now-supportTypingSentAt>1500){supportTypingSentAt=now;post('hc_ai_escalation_typing',{session_id:sessionId,ticket_id:currentTicket.id,typing:1}).catch(function(){});}if(supportTypingTimer)clearTimeout(supportTypingTimer);supportTypingTimer=setTimeout(function(){if(currentTicket&&supportMode)post('hc_ai_escalation_typing',{session_id:sessionId,ticket_id:currentTicket.id,typing:0}).catch(function(){});},2600);}
 function syncSupportData(data,quiet){
  if(!data||data.status==='none'||!supportMode||!currentTicket)return;
  if(Number(data.ticket_id)!==Number(currentTicket.id))return;
  var status=String(data.status||'queued');
  if(data.ticket_id){try{localStorage.setItem(historyKey+'_last_ticket_'+sessionId,String(data.ticket_id));}catch(e){}}
  enterSupportMode(data,quiet);(data.messages||[]).forEach(function(message){appendSupportMessage(message,false)});
  if(hcInitialHydration){hcInitialHydration=false;hcLastSeenId=Math.max(hcLastSeenId,supportCursor||0);hcHasSeenBaseline=true;try{localStorage.setItem(hcSeenKey,String(hcLastSeenId))}catch(e){}}
  if(['closed','converted','pending_email','archived'].indexOf(status)!==-1){stopSupportCountdown();stopSupportTransport();loadHumanHistory();var terminal=msgs.querySelector('[data-hc-terminal-ticket="'+Number(data.ticket_id)+'"]');if(!terminal){terminal=document.createElement('div');terminal.className='hc-ai-human-history-closed';terminal.setAttribute('data-hc-terminal-ticket',String(data.ticket_id));terminal.textContent=status==='converted'?'This conversation has moved to your secure HCK ticket and is read-only. Please use the ticket link above for further replies.':'This human-support conversation is closed and read-only. Its complete transcript remains available in Human history.';msgs.appendChild(terminal);} }
  else{if(supportUploadBusy){input.disabled=true;send.disabled=true;send.style.visibility='hidden';if(attachBtn)attachBtn.disabled=true;}updateSupportPresence(data);}
  updateHeaderActions();
 }
 function pollSupport(){
  if(!sessionId||!supportMode||!currentTicket)return Promise.resolve();
  if(supportPollBusy){supportPollAgain=true;return Promise.resolve();}
  supportPollBusy=true;
  var ackBatchAccepted=false;var requestedTicket=Number(currentTicket.id),requestedSession=sessionId,requestedGeneration=hcHumanOpenGeneration,atTranscriptEnd=(msgs.scrollHeight-msgs.scrollTop-msgs.clientHeight)<90,ackReadIds=(!panel.hidden&&!document.hidden&&document.hasFocus()&&atTranscriptEnd)?supportReadAckIds.slice(0,500):[];
  return post('hc_ai_escalation_status',{session_id:requestedSession,visitor_id:visitorId,ticket_id:requestedTicket,after_id:supportCursor,ack_read_ids:ackReadIds},12000).then(function(r){
   if(requestedGeneration!==hcHumanOpenGeneration||!supportMode||!currentTicket||Number(currentTicket.id)!==requestedTicket||sessionId!==requestedSession)return;
   if(!r.success)throw new Error((r.data&&r.data.message)||'Support status check failed');
   supportPollFailures=0;if(ackReadIds.length&&r.data&&r.data.read_acknowledged){var ackSet=Object.create(null);ackReadIds.forEach(function(id){ackSet[String(id)]=true;delete supportReadAckLookup[String(id)]});supportReadAckIds=supportReadAckIds.filter(function(id){return !ackSet[String(id)]});ackBatchAccepted=true;}
   if(r.data&&supportMode)syncSupportData(r.data,true);
  }).catch(function(error){
   supportPollFailures++;
   // Keep the last saved transcript visible during temporary network failures.
   // Do not inject a false interruption banner into the customer's conversation.
   if(supportPollFailures===8)console.warn('[HelpCenter] Support status polling is still retrying; the last saved transcript remains visible.',error);
  }).finally(function(){
   supportPollBusy=false;
   if(supportPollAgain){supportPollAgain=false;window.setTimeout(pollSupport,0);}else if(ackBatchAccepted&&supportReadAckIds.length&&!panel.hidden&&!document.hidden&&document.hasFocus()&&(msgs.scrollHeight-msgs.scrollTop-msgs.clientHeight)<90){window.setTimeout(pollSupport,120);}
  });
 }
 function supportFallbackMs(){return Math.max(2000,Math.min(8000,parseInt(root.dataset.supportPoll||'2500',10)||2500));}
 function scheduleSupportRealtimeRestart(delay){
  if(supportRealtimeRestartTimer)clearTimeout(supportRealtimeRestartTimer);
  var fallback=Math.min(30000,1000*Math.pow(2,Math.min(supportRealtimeRetryAttempt++,5)));
  supportRealtimeRestartTimer=window.setTimeout(function(){supportRealtimeRestartTimer=null;if(supportMode&&sessionId)startSupportRealtime(true)},Math.max(100,Number(delay)||fallback));
 }
 function startSupportRealtime(force){
  if(!supportMode||!sessionId)return;
  if(!window.HCRealtimeClient||!window.Ably){
   console.error('[HC Support Realtime] Customer connection cannot start: Ably SDK or HelpCenter realtime module is missing. Check the Network panel, script order and Cloudflare Rocket Loader.');
   scheduleSupportRealtimeRestart();return;
  }
  if(force){realtimeSupportGeneration++;if(realtimeSupport){realtimeSupport.close();realtimeSupport=null;}realtimeSupportConnecting=null;realtimeSupportConnected=false;}
  if(realtimeSupport||realtimeSupportConnecting)return;
  var generation=++realtimeSupportGeneration,connectionSession=sessionId;
  realtimeSupportConnected=false;
  realtimeSupportConnecting=window.HCRealtimeClient.connect({ajaxUrl:root.dataset.realtimeAjax||root.dataset.ajax,nonce:root.dataset.nonce,sessionId:connectionSession,channelType:'support',ticketId:currentTicket&&currentTicket.id?currentTicket.id:0,recoveryScope:'helpcenter-customer-support:'+connectionSession+':'+(currentTicket&&currentTicket.id?currentTicket.id:0)},function(ev,eventName,channelName){
   if(generation!==realtimeSupportGeneration||!currentTicket||!ev.ticket_id||Number(ev.ticket_id)!==Number(currentTicket.id))return;
   if(channelName==='hc-agent-reply-'+Number(currentTicket.id)&&eventName==='agent.ready'){
    var wasAgentConnected=!!currentTicket.agent_connected;
    currentTicket.agent_connected=true;
    // Do not tear down a healthy socket merely because the agent-ready event
    // arrived after a page refresh. The token response already reports whether
    // this socket can publish; the connection completion handler below performs
    // a single re-auth only when that capability is genuinely missing.
    if(!supportUploadBusy)refreshSupportComposerControls();
    // The first token can be issued before the agent's presence timestamp is
    // committed. Once agent.ready arrives, obtain a token with the now-current
    // publish capability instead of silently using the database fan-out path.
    if(!realtimeSupport||!realtimeSupport.directPublish)scheduleSupportRealtimeRestart(100);
    return;
   }
   if(channelName==='hc-agent-reply-'+Number(currentTicket.id)&&eventName==='agent.message'&&ev.message){console.debug('[HC Support Realtime] Customer browser received an agent reply event.',{ticket_id:Number(currentTicket.id),client_message_id:ev.message.client_message_id||''});appendSupportMessage(Object.assign({},ev.message,{id:0,_hc_realtime:true,sender_type:'agent',sender_name:ev.message.sender_name||'Support specialist'}),false);return;}
   if(ev.message){appendSupportMessage(Object.assign({},ev.message,{_hc_realtime:true}),false);return;}
   pollSupport();
   if(eventName==='ticket.assigned'||eventName==='ticket.claimed'){if(generation===realtimeSupportGeneration&&sessionId===connectionSession)scheduleSupportRealtimeRestart(1200);}
  },function(state){
   if(generation!==realtimeSupportGeneration)return;
   realtimeSupportConnected=state==='connected';
   if(state==='connected'){
    supportRealtimeRetryAttempt=0;console.info('[HC Support Realtime] Customer channels attached; listening for agent replies.',{ticket_id:Number(currentTicket&&currentTicket.id)||0});pollSupport();
    var recoveryTicket=Number(currentTicket&&currentTicket.id)||0,recoveryGeneration=generation;
    [250,700,1500,3000,5000].forEach(function(delay){window.setTimeout(function(){if(recoveryGeneration===realtimeSupportGeneration&&supportMode&&currentTicket&&Number(currentTicket.id)===recoveryTicket&&!document.hidden)pollSupport();},delay);});
   }else if(state==='failed'||state==='closed'){
    console.error('[HC Support Realtime] Customer subscription failed; creating a fresh connection and token.',state||'');
    var staleSupport=realtimeSupport;realtimeSupport=null;realtimeSupportConnecting=null;realtimeSupportConnected=false;
    // Invalidate any late completion from the failed client before starting a new one.
    realtimeSupportGeneration++;
    if(staleSupport){try{staleSupport.close()}catch(closeError){}}
    scheduleSupportRealtimeRestart();
   }
   if(supportPoll){clearInterval(supportPoll);supportPoll=setInterval(function(){if(!document.hidden)pollSupport()},realtimeSupportConnected?20000:supportFallbackMs());}
  }).then(function(c){
   if(generation!==realtimeSupportGeneration||!supportMode||sessionId!==connectionSession){c.close();return null;}
   realtimeSupport=c;realtimeSupportConnecting=null;supportRealtimeRetryAttempt=0;if(currentTicket&&currentTicket.agent_connected&&!c.directPublish)scheduleSupportRealtimeRestart(180);pollSupport();return c;
  }).catch(function(error){
   if(generation!==realtimeSupportGeneration)return;
   console.warn('[HelpCenter Ably] Customer support realtime connection failed.',error);
   realtimeSupportConnecting=null;realtimeSupportConnected=false;
   scheduleSupportRealtimeRestart();
  });
 }
 function startSupportPolling(){if(supportPoll)clearInterval(supportPoll);pollSupport();var interval=document.hidden?5000:supportFallbackMs();supportPoll=setInterval(function(){if(!document.hidden)pollSupport()},interval);startSupportRealtime()} function showHumanHistoryCta(data){loadHumanHistory();updateHeaderActions();}
 var hcSupportRestorePromise=null;
 function restoreSupportTicket(){
  if(hcSupportRestorePromise)return hcSupportRestorePromise;
  hcSupportRestorePromise=Promise.resolve().then(function(){return restoreSupportTicketInternal()}).finally(function(){hcSupportRestorePromise=null});
  return hcSupportRestorePromise;
 }
 function restoreSupportTicketInternal(){
  if(supportMode&&currentTicket&&currentTicket.id&&sessionId===supportSessionId)return Promise.resolve(true);
  var restoreGeneration=++hcHumanOpenGeneration;
  var savedTicketId=Number(supportTicketId)||0;
  var restoreSession=(savedTicketId&&humanSessionForTicket(savedTicketId))||supportSessionId||'';
  if(savedTicketId&&!isolatedAiChat&&sessionId===supportSessionId&&restoreSession&&restoreSession!==sessionId)persistSession(restoreSession);
  var hadSavedSupportContext=!!(restoreSession&&savedTicketId);
  if(!hadSavedSupportContext){loadHumanHistory();return Promise.resolve(false);}
  // A separate AI conversation remains the default view on page restoration.
  // The launcher and the explicit Human button call openHumanTicket() to switch
  // back to the saved human ticket without losing that AI conversation.
  if(isolatedAiChat||sessionId!==restoreSession){loadHumanHistory();return Promise.resolve(false);}
  if(!/^[a-f0-9-]{32,64}$/i.test(restoreSession)){
   supportRestoreFailed=true;loadHumanHistory();return Promise.reject(new Error('The saved support session is invalid.'));
  }
  persistSession(restoreSession);
  stopSupportTransport();currentTicket=null;supportCursor=0;supportMode=false;supportRestoreFailed=false;updateTicketReturnButton();
  // The exact saved ticket ID is the source of truth. Do not fall back to a
  // visitor-wide "most recent ticket" search: that can silently open another
  // conversation and can add another 15-second wait to every failed restore.
  return post('hc_ai_escalation_status',{session_id:restoreSession,visitor_id:visitorId,ticket_id:savedTicketId,source_session_id:ticketAiSession(savedTicketId),session_only:1,after_id:0},10000).then(function(r){
   if(restoreGeneration!==hcHumanOpenGeneration)return false;
   if(!r||!r.success||!r.data||Number(r.data.ticket_id)!==savedTicketId||['queued','active','waiting_agent','waiting_customer','closed','converted','pending_email','archived'].indexOf(String(r.data.status))===-1){
    var message=r&&r.data&&r.data.message?r.data.message:'Your saved human-support conversation could not be found. Please open it from support history or try again.';
    throw new Error(message);
   }
   var data=r.data;
   supportSessionId=restoreSession;supportTicketId=savedTicketId;
   hcTabSet(supportSessionKey,supportSessionId);hcTabSet(supportTicketKey,String(supportTicketId));
   currentTicket={id:supportTicketId,status:data.status||'active',agent_connected:!!data.agent_connected};supportMode=true;
   msgs.textContent='';hasMessages=false;enterSupportMode(data,true);(data.messages||[]).forEach(appendSupportMessage);ensureOlderMessagesControl(!!(data.has_older_messages||data.has_older_ai_messages));
   if(hcInitialHydration){hcInitialHydration=false;hcLastSeenId=Math.max(hcLastSeenId,supportCursor||0);hcHasSeenBaseline=true;try{localStorage.setItem(hcSeenKey,String(hcLastSeenId))}catch(e){}}
   if(['queued','active','waiting_agent','waiting_customer'].indexOf(String(data.status))!==-1)startSupportPolling();else{stopSupportTransport();pollSupport();}
   loadHumanHistory();updateHeaderActions();return true;
  }).catch(function(error){
   if(restoreGeneration!==hcHumanOpenGeneration)return false;
   supportRestoreFailed=true;stopSupportTransport();currentTicket=null;supportMode=false;updateTicketReturnButton();
   console.warn('[HelpCenter] Active support ticket recovery failed.',error);loadHumanHistory();throw error;
  });
 }
 form.addEventListener
 function postWithRetry(action,fields,attempts,timeoutMs){var total=Math.max(1,attempts||3),remaining=total;function run(){return post(action,fields,timeoutMs).catch(function(error){if(--remaining<=0)throw error;return new Promise(function(resolve){setTimeout(resolve,400*Math.pow(2,total-remaining))}).then(run)})}return run()}
 function showExistingFollowup(data){if(msgs.querySelector('.hc-ai-support-handoff'))return;var notice=document.createElement('div');notice.className='hc-ai-support-handoff';var title=document.createElement('strong');title.textContent='You already have an open follow-up ticket · '+(data.hck_ticket_number||'');notice.appendChild(title);var detail=document.createElement('p');detail.textContent='Please reply in your existing support ticket. You can request human support again after an agent responds to that ticket.';notice.appendChild(detail);if(data.ticket_portal_url){var a=document.createElement('a');a.href=data.ticket_portal_url;a.className='hc-ai-escalate-cta';a.textContent='View and reply to your ticket';a.target='_blank';a.rel='noopener';notice.appendChild(a)}else{var guest=document.createElement('p');guest.textContent='We could not generate a secure link right now. Please use the ticket access link in your email or contact support to resend access.';notice.appendChild(guest)}msgs.appendChild(notice);scrollBottom()}
 function offerHumanHandoff(summary,anchor){if(currentTicket)return;var host=anchor&&anchor.appendChild?anchor:msgs;if(host.querySelector&&host.querySelector('.hc-ai-handoff-trigger'))return;var cta=document.createElement('button');cta.type='button';cta.className='hc-ai-escalate-cta hc-ai-handoff-trigger';cta.textContent='Connect to a human support specialist';cta.addEventListener('click',function(){showEscalationForm(String(summary||''))});host.appendChild(cta);}
 function showEscalationForm(prefillSummary){
  if(currentTicket){showBotToast('Your support request is already active.');return}
  if(msgs.querySelector('.hc-ai-escalation-form')||msgs.querySelector('.hc-ai-support-handoff'))return;
  var requestSession=sessionId,requestGeneration=hcConversationGeneration;
  if(hcEscalationCheck&&hcEscalationCheck.session===requestSession&&hcEscalationCheck.generation===requestGeneration)return;
  var check={session:requestSession,generation:requestGeneration};
  hcEscalationCheck=check;
  function isCurrent(){return hcEscalationCheck===check&&sessionId===requestSession&&hcConversationGeneration===requestGeneration&&!supportMode&&!currentTicket;}
  post('hc_ai_escalation_check_followup',{session_id:requestSession,visitor_id:visitorId}).then(function(r){
   if(!isCurrent())return;
   if(r.success&&r.data&&r.data.followup_blocked){showExistingFollowup(r.data);return}
   showEscalationFormReady(prefillSummary,requestSession,requestGeneration);
  }).catch(function(){
   if(isCurrent())showEscalationFormReady(prefillSummary,requestSession,requestGeneration);
  }).finally(function(){
   if(hcEscalationCheck===check)hcEscalationCheck=null;
  });
}
 function showEscalationFormReady(prefillSummary,expectedSession,expectedGeneration){if(currentTicket){showBotToast('Your support request is already active.');return}if(expectedSession&&sessionId!==expectedSession)return;if(typeof expectedGeneration==='number'&&hcConversationGeneration!==expectedGeneration)return;if(msgs.querySelector('.hc-ai-escalation-form'))return;var box=document.createElement('form');box.className='hc-ai-escalation-form';box.innerHTML='<div class="hc-ai-escalation-head"><strong><i class="fa-solid fa-headset" aria-hidden="true"></i> Connect to a human support specialist</strong><button type="button" class="hc-ai-escalation-cancel" aria-label="Cancel human support request" title="Cancel and return to AI chat"><i class="fa-solid fa-xmark"></i></button></div><p>Please write your complete concern in detail. A clear description helps our team understand the issue without asking you to repeat it. Before an agent connects, you have 3 messages in total, including this detailed concern. Once an agent joins, you can chat without this limit.</p>'+(root.dataset.loggedIn==='1'?'':'<input name="name" required maxlength="120" placeholder="Your name"><input name="email" type="email" required placeholder="Your email address">')+'<label class="hc-ai-escalation-concern-label">Describe your concern in detail</label><textarea name="issue" required minlength="100" maxlength="5000" rows="6" placeholder="Explain what happened, what you expected, relevant order or product details, and what help you need…"></textarea><small class="hc-ai-escalation-status">Minimum 100 characters. Maximum 5,000 characters.</small><div class="hc-ai-escalation-actions"><button type="button" class="hc-ai-escalation-cancel-text">Cancel · Continue with AI</button><button type="submit">Connect me to support <i class="fa-solid fa-arrow-right"></i></button></div>';root.classList.add('hc-ai-escalation-open');if(form)form.hidden=true;var stagedBox=document.getElementById('hc-ai-staged-files');if(stagedBox)stagedBox.hidden=true;msgs.appendChild(box);var preparedSummary=String(prefillSummary||'').trim(),issueField=box.querySelector('textarea[name="issue"]');if(preparedSummary&&issueField){issueField.value=preparedSummary.slice(0,4500);var preparedStatus=box.querySelector('.hc-ai-escalation-status');if(preparedStatus)preparedStatus.textContent='AI-prepared summary — review and edit it before submitting your support request.';}box.scrollIntoView({block:'end',behavior:'smooth'});function cancelEscalation(){box.remove();root.classList.remove('hc-ai-escalation-open');if(form){form.hidden=false;}showBotToast('Human support request cancelled. You can continue chatting with AI.');try{input.focus({preventScroll:true})}catch(e){input.focus()}}box.querySelectorAll('.hc-ai-escalation-cancel,.hc-ai-escalation-cancel-text').forEach(function(btn){btn.addEventListener('click',cancelEscalation)});box.addEventListener('submit',function(e){e.preventDefault();var fd=new FormData(box),btn=box.querySelector('[type="submit"]'),status=box.querySelector('.hc-ai-escalation-status'),issue=String(fd.get('issue')||'').trim();if(issue.length<100){status.textContent='Please provide a complete concern of at least 100 characters.';return}btn.disabled=true;status.textContent='Connecting you to support…';var sourceAiSession=sessionId;var activeHuman=humanHistoryItems.filter(function(item){return ['queued','active','waiting_agent','waiting_customer'].indexOf(String(item.status))!==-1;}).sort(function(a,b){return String(b.last_activity||b.created_at||'').localeCompare(String(a.last_activity||a.created_at||''));})[0];var dedicatedSupportSession=activeHuman?humanSessionForTicket(activeHuman.ticket_id):newId();if(!dedicatedSupportSession)dedicatedSupportSession=newId();post('hc_ai_escalate',{session_id:sourceAiSession,support_session_id:dedicatedSupportSession,visitor_id:visitorId,name:fd.get('name')||'',email:fd.get('email')||'',issue:issue}).then(function(r){if(!r.success)throw new Error(r.data&&r.data.message||'Could not create your support request');if(Number(r.data.ticket_id)>0&&!r.data.existing_ticket&&r.data.status!=='converted')rememberTicketAiSession(Number(r.data.ticket_id),sourceAiSession);if(r.data&&r.data.followup_blocked){box.remove();root.classList.remove('hc-ai-escalation-open');if(form)form.hidden=false;showExistingFollowup(r.data);return}box.remove();root.classList.remove('hc-ai-escalation-open');if(form)form.hidden=false;supportCursor=0;beginHumanSupportView(dedicatedSupportSession);if(r.data.status==='converted'){currentTicket={id:parseInt(r.data.ticket_id,10)||0,status:'converted'};enterSupportMode({ticket_id:currentTicket.id,status:'converted',hck_ticket_id:r.data.hck_ticket_id||0,hck_ticket_number:r.data.hck_ticket_number||'',ticket_portal_url:r.data.ticket_portal_url||'',guest_access_url:r.data.guest_access_url||'',guest_access_pending:!!r.data.guest_access_pending,guest_contact_email:r.data.guest_contact_email||'',auto_created:!!r.data.auto_created},false);if(r.data.message)showBotToast(r.data.message);return;}if(r.data.first_message)appendSupportMessage(r.data.first_message,false);currentTicket={id:parseInt(r.data.ticket_id,10)||0,status:r.data.status||'queued'};enterSupportMode({ticket_id:currentTicket.id,status:currentTicket.status,agent_id:r.data.agent_id||0,agent_name:r.data.agent_name||'',no_agents_online:!!r.data.no_agents_online,queued_extra_messages:parseInt(r.data.queued_extra_messages,10)||1,max_wait_messages:3,agent_connected:!!r.data.agent_connected,agent_assigned:!!r.data.agent_assigned,queue_started_at:r.data.queue_started_at||'',wait_seconds_remaining:r.data.wait_seconds_remaining},false);if(r.data.message)showBotToast(r.data.message);loadHumanHistory();startSupportPolling()}).catch(function(err){status.textContent=err.message||'Could not send request';btn.disabled=false})})}
 var supportSendSequence=0,stagedSupportFiles=[],activeStageXhr=null,cancelSupportUpload=null,stagedMax=Math.max(1,Math.min(3,Number(root.dataset.maxFiles)||3));
 function stagedSupportRender(){var box=document.getElementById('hc-ai-staged-files');if(!box)return;box.innerHTML='';stagedSupportFiles.forEach(function(f){var chip=document.createElement('div');chip.className='hc-ai-staged-file';var label=document.createElement('span');label.textContent=f.name+' · '+(f.size/1048576).toFixed(2)+' MB';var remove=document.createElement('button');remove.type='button';remove.setAttribute('aria-label','Remove '+f.name);remove.innerHTML='<i class="fa-solid fa-xmark"></i>';remove.addEventListener('click',function(){cancelStagedSupport(f.token,chip)});chip.append(label,remove);box.appendChild(chip);});box.hidden=!stagedSupportFiles.length;}
 function supportUploadProgress(show,pct,label){if(!uploadProgress)return;uploadProgress.hidden=!show;if(cancelSupportUpload)cancelSupportUpload.hidden=!show;if(show){var n=Math.max(0,Math.min(100,Number(pct)||0));uploadProgressBar.style.width=n+'%';uploadProgressText.textContent=label||'Uploading…';if(uploadProgressPct)uploadProgressPct.textContent=n+'%';}}
 function postSupportStaged(action,extra){return postWithRetry(action,Object.assign({session_id:sessionId,ticket_id:currentTicket.id},extra||{}),2);}
 function cancelStagedSupport(token,node){var item=stagedSupportFiles.find(function(x){return x.token===token});if(!item)return;var idx=stagedSupportFiles.indexOf(item);stagedSupportFiles.splice(idx,1);stagedSupportRender();postSupportStaged('hc_ai_escalation_cancel_staged',{staged_id:token}).catch(function(){});}
 function uploadSupportFiles(files){if(!currentTicket||!supportMode||supportUploadBusy||currentTicket.status==='pending_email'||currentTicket.status==='closed'){showBotToast('File sharing is unavailable for this conversation.');return;}var chosen=Array.from(files||[]);if(!chosen.length)return;if(stagedSupportFiles.length+chosen.length>stagedMax){showBotToast('You can attach up to '+stagedMax+' files to one message.');fileInput.value='';return;}supportUploadBusy=true;attachBtn.disabled=true;fileInput.disabled=false;var index=0;function next(){if(index>=chosen.length){supportUploadBusy=false;attachBtn.disabled=false;fileInput.value='';supportUploadProgress(false);stagedSupportRender();return;}var file=chosen[index++],xhr=new XMLHttpRequest();activeStageXhr=xhr;var fd=new FormData();fd.append('action','hc_ai_escalation_stage_upload');fd.append('nonce',root.dataset.nonce);fd.append('session_id',sessionId);fd.append('ticket_id',String(currentTicket.id));fd.append('file',file);supportUploadProgress(true,0,'Uploading '+file.name+'…');xhr.open('POST',root.dataset.ajax,true);xhr.withCredentials=true;xhr.timeout=120000;xhr.upload.onprogress=function(e){if(e.lengthComputable){var pct=Math.round(e.loaded/e.total*100);supportUploadProgress(true,pct,'Uploading '+file.name+' · '+pct+'%');}};xhr.onload=function(){var r;try{r=JSON.parse(xhr.responseText)}catch(e){r=null;}if(xhr.status>=200&&xhr.status<300&&r&&r.success){stagedSupportFiles.push({token:r.data.token,name:r.data.name||file.name,size:r.data.size||file.size});stagedSupportRender();next();}else{supportUploadBusy=false;attachBtn.disabled=false;activeStageXhr=null;fileInput.value='';supportUploadProgress(false);showBotToast(r&&r.data&&r.data.message||('File upload failed (HTTP '+xhr.status+'). Check the server upload limits if the file is large.'));}};xhr.onerror=function(){supportUploadBusy=false;attachBtn.disabled=false;activeStageXhr=null;fileInput.value='';supportUploadProgress(false);showBotToast('Network error while uploading. Please retry.');};xhr.ontimeout=function(){supportUploadBusy=false;attachBtn.disabled=false;activeStageXhr=null;fileInput.value='';supportUploadProgress(false);showBotToast('Upload timed out. Please try a smaller file.');};xhr.onabort=function(){supportUploadBusy=false;attachBtn.disabled=false;activeStageXhr=null;fileInput.value='';supportUploadProgress(false);};xhr.send(fd);}next();}
 if(attachBtn&&fileInput){attachBtn.addEventListener('click',function(){if(!attachBtn.disabled)fileInput.click();});fileInput.addEventListener('change',function(){if(fileInput.files&&fileInput.files.length)uploadSupportFiles(fileInput.files);});}
 cancelSupportUpload=document.createElement('button');cancelSupportUpload.type='button';cancelSupportUpload.className='hc-ai-upload-cancel';cancelSupportUpload.textContent='Cancel upload';cancelSupportUpload.hidden=true;if(uploadProgress&&uploadProgress.parentNode){uploadProgress.appendChild(cancelSupportUpload);cancelSupportUpload.addEventListener('click',function(){if(activeStageXhr)activeStageXhr.abort();});}
 function refreshSupportComposerControls(){
  var state=currentTicket?currentTicket.status:'closed';
  var waiting=(state==='queued'||state==='active'||state==='waiting_agent'||state==='waiting_customer')&&currentTicket&&!currentTicket.agent_connected;
  var blocked=!supportMode||!currentTicket||state==='closed'||state==='pending_email'||state==='converted'||(waiting&&queuedExtra>=maxWaitMessages);
  input.disabled=!!blocked;
  send.disabled=!!(blocked||supportUploadBusy);
  if(attachBtn)attachBtn.disabled=!!(blocked||supportUploadBusy);
 }
 function setSupportMessageState(clientId,label,failed){
  var node=msgs.querySelector('[data-client-message-id="'+CSS.escape(String(clientId))+'"]');
  if(!node)return;
  var time=node.querySelector('.hc-ai-support-time');
  if(time)time.textContent='';
  var retry=node.querySelector('.hc-ai-support-retry');
  if(failed){
   node.classList.add('hc-ai-delivery-uncertain');
   if(!retry){retry=document.createElement('button');retry.type='button';retry.className='hc-ai-support-retry';retry.textContent='Retry saving this message';retry.addEventListener('click',function(){retrySupportMessage(clientId)});node.appendChild(retry);}
  }else if(retry){retry.remove();node.classList.remove('hc-ai-delivery-uncertain');}
 }
 function enqueueSupportPersistence(ticketId,work){
  // Preserve sender order in the permanent transcript. This queue affects
  // database writes only; Ably publishes and the composer are never blocked.
  var previous=supportPersistenceQueues[ticketId]||Promise.resolve();
  var next=previous.catch(function(){}).then(work);
  supportPersistenceQueues[ticketId]=next.catch(function(){});
  return next;
 }
 function saveSupportMessage(entry){
  if(entry.savingPromise)return entry.savingPromise;
  entry.saving=true;supportPendingCount++;supportSending=supportPendingCount>0;
  var task=enqueueSupportPersistence(entry.ticketId,function(){
   return Promise.resolve(entry.directPromise).then(function(accepted){
    entry.realtimeDelivered=!!accepted;
    var fields=Object.assign({},entry.fields,{realtime_delivered:entry.realtimeDelivered?1:0});
    return post(entry.action,fields);
   });
  }).then(function(r){
   if(!r||!r.success)throw new Error((r&&r.data&&r.data.message)||'Message could not be saved.');
   if(r.data&&r.data.message_data)appendSupportMessage(r.data.message_data,false);
   (r.data&&r.data.messages||[]).forEach(function(m){appendSupportMessage(m,false);});
   delete supportPendingSends[entry.clientId];
   setSupportMessageState(entry.clientId,'Saved',false);
   return r;
  }).catch(function(error){
   entry.error=error;
   setSupportMessageState(entry.clientId,entry.realtimeDelivered?'Delivered · save failed':'Not confirmed · save failed',true);
   if(entry.realtimeDelivered)console.error('[HelpCenter] Ably delivered a customer message but WordPress persistence failed.',{ticket_id:entry.ticketId,client_message_id:entry.clientId,error:error});
   else console.warn('[HelpCenter] Message persistence failed; retry is available.',{ticket_id:entry.ticketId,client_message_id:entry.clientId,error:error});
   return null;
  }).finally(function(){
   entry.saving=false;entry.savingPromise=null;
   supportPendingCount=Math.max(0,supportPendingCount-1);supportSending=supportPendingCount>0||Object.keys(supportPendingSends).length>0;refreshSupportComposerControls();
  });
  entry.savingPromise=task;
  return task;
 }
 window.addEventListener('beforeunload',function(e){if(Object.keys(supportPendingSends).length){e.preventDefault();e.returnValue='';}});
 function retrySupportMessage(clientId){
  var entry=supportPendingSends[String(clientId)];
  if(!entry||entry.saving)return;
  // Reuse the original id and do not publish to Ably a second time. A prior
  // request may have committed even when its HTTP response was lost.
  entry.directPromise=Promise.resolve(!!entry.realtimeDelivered);
  setSupportMessageState(entry.clientId,'Retrying save…',false);
  saveSupportMessage(entry);
 }
 function relayCustomerMessageRealtime(ticketId,clientId,message){
  var fields={session_id:sessionId,ticket_id:ticketId,client_message_id:clientId,message:message};
  return post('hc_ai_escalation_realtime_publish',fields).then(function(r){
   if(!r||!r.success)throw new Error((r&&r.data&&r.data.message)||'Pre-save realtime relay failed.');
   console.info('[HelpCenter Ably] Server pre-save customer relay acknowledged.',{ticket_id:ticketId,client_message_id:clientId});
   setSupportMessageState(clientId,'Delivered · saving',false);return true;
  }).catch(function(error){console.warn('[HelpCenter Ably] Pre-save relay failed; database recovery will deliver after save.',{ticket_id:ticketId,client_message_id:clientId,error:error});return false;});
 }
 function publishCustomerMessageRealtime(ticketId,clientId,message){
  // Prefer the browser socket only when it is already connected and authorized.
  // Never wait for a token refresh/Ably attach after the customer presses Send.
  if(realtimeSupport&&realtimeSupportConnected&&realtimeSupport.directPublish){
   return realtimeSupport.publishTo('hc-customer-msg-'+ticketId,'customer.message',{ticket_id:ticketId,message:{id:0,client_message_id:clientId,sender_type:'visitor',sender_name:'Customer',content:message,created_at:new Date().toISOString()}}).then(function(){
    console.info('[HelpCenter Ably] Customer direct publish acknowledged.',{ticket_id:ticketId,client_message_id:clientId});setSupportMessageState(clientId,'Delivered · saving',false);return true;
   }).catch(function(error){console.warn('[HelpCenter Ably] Direct publish failed; using authenticated server pre-save relay.',error);return relayCustomerMessageRealtime(ticketId,clientId,message);});
  }
  // Server-side Ably publish is independent of the browser's reconnect state.
  return relayCustomerMessageRealtime(ticketId,clientId,message);
 }
 function sendSupportMessage(){
  var message=input.value.trim();
  if(supportTypingTimer){clearTimeout(supportTypingTimer);supportTypingTimer=null;}
  // Do not issue an extra typing-stop AJAX request for every message; the next
  // typing event or server-side expiry will update presence.
  if(!currentTicket||!supportMode||(!message&&!stagedSupportFiles.length)||supportUploadBusy)return;
  if(currentTicket.status==='pending_email'){showBotToast('This chat has moved to email follow-up. Please reply to your support email.');return;}
  if(currentTicket.status==='closed'||currentTicket.status==='converted')return;
  if(!currentTicket.agent_connected&&queuedExtra>=maxWaitMessages){showBotToast('Please wait for a support specialist to join');refreshSupportComposerControls();return;}

  var ticketId=Number(currentTicket.id),tokens=stagedSupportFiles.map(function(x){return x.token;}),queuedAtSend=!currentTicket.agent_connected;
  var clientId=newId(); // Every deliberate send gets its own id, even identical text.
  if(queuedAtSend)queuedExtra++;
  if(message){
   appendSupportMessage({id:0,client_message_id:clientId,sender_type:'visitor',sender_name:'You',content:message,created_at:''},false);
   var pendingNode=msgs.querySelector('[data-client-message-id="'+CSS.escape(clientId)+'"]');
   if(pendingNode)pendingNode.classList.add('hc-ai-pending-message');
  }
  input.value='';input.style.height='auto';
  if(tokens.length){stagedSupportFiles=[];stagedSupportRender();}
  var action=tokens.length?'hc_ai_escalation_send_staged':'hc_ai_escalation_send';
  var fields={session_id:sessionId,ticket_id:ticketId,message:message,client_message_id:clientId};
  if(tokens.length)fields.staged_ids=tokens;
  // Publish now. Saving is queued independently per ticket and never disables
  // the composer; one slow database response cannot block the next message.
  // Start the Ably publish immediately, including during the reconnect window.
  // Persistence waits for this attempt, but the composer remains available and
  // the per-ticket queue preserves database order for rapid consecutive sends.
  var canDirect=!tokens.length&&!!message&&!!window.HCRealtimeClient&&!!window.Ably;
  var directPromise=canDirect?publishCustomerMessageRealtime(ticketId,clientId,message):Promise.resolve(false);
  var entry={ticketId:ticketId,clientId:clientId,message:message,tokens:tokens,action:action,fields:fields,directPromise:directPromise,realtimeDelivered:false,saving:false,savingPromise:null,error:null};
  supportPendingSends[clientId]=entry;
  // Clear the spinner/lock immediately. The pending counter is only used to
  // protect ticket navigation while saves are unresolved, never to block sends.
  send.removeAttribute('aria-busy');send.innerHTML='<i class="fa-solid fa-paper-plane" aria-hidden="true"></i>';
  refreshSupportComposerControls();
  saveSupportMessage(entry);
 }

 function recoverAiSend(sessionAtSend,userBubble,waitBubble,attempt){
  attempt=attempt||0;
  function clearWait(){if(aiSlowWaitTimer){window.clearTimeout(aiSlowWaitTimer);aiSlowWaitTimer=null;}if(waitBubble&&waitBubble.parentNode)waitBubble.remove();if(aiPendingWaitBubble===waitBubble)aiPendingWaitBubble=null;}
  function hasAnswer(){
   var userId=parseInt(userBubble&&userBubble.dataset?userBubble.dataset.hcMessageId:'0',10)||0;
   if(!userId)return false;
   var replies=msgs.querySelectorAll('.hc-ai-msg.bot[data-hc-message-id]');
   for(var i=0;i<replies.length;i++){if((parseInt(replies[i].dataset.hcMessageId,10)||0)>userId)return true;}
   return false;
  }
  if(sessionId!==sessionAtSend||supportMode){clearWait();return Promise.resolve(false);}
  if(hasAnswer()){clearWait();return Promise.resolve(true);}
  return post('hc_ai_conversation_sync',{session_id:sessionAtSend,visitor_id:visitorId,isolated_chat:isolatedAiChat?1:0,after_id:Math.max(0,(parseInt(userBubble&&userBubble.dataset?userBubble.dataset.hcMessageId:'0',10)||0)-1)},12000).then(function(r){
   if(r&&r.success&&r.data){
    if(r.data.conversation_id)activeConversationId=parseInt(r.data.conversation_id,10)||activeConversationId;
    (r.data.messages||[]).forEach(applyAiRealtimeMessage);
   }
  }).catch(function(error){if(attempt===0)console.warn('[HelpCenter] Waiting for the saved AI response to finish.',error);}).then(function(){
   if(sessionId!==sessionAtSend||supportMode){clearWait();return false;}
   if(hasAnswer()){clearWait();return true;}
   // The server may still be completing a provider request. Keep the composer
   // locked while reconciling instead of leaving an orphaned typing bubble.
   if(attempt<44)return new Promise(function(resolve){window.setTimeout(resolve,3000)}).then(function(){return recoverAiSend(sessionAtSend,userBubble,waitBubble,attempt+1)});
   clearWait();
   add('I saved your question, but the assistant did not finish its reply. Please try again. Your earlier messages are still available.','bot',[],true,true,0,false);
   showBotToast('The reply is taking too long. Your question is saved.');
   return false;
  });
 }

 function sendQuestion(q){
  if(!q||busy)return;if(currentTicket&&supportMode){sendSupportMessage();return;}
  lastQuestion=q;busy=true;send.disabled=true;send.setAttribute('aria-busy','true');send.innerHTML='<i class="fa-solid fa-circle-notch fa-spin" aria-hidden="true"></i>';
  var sessionAtSend=sessionId,clientMessageId=newId(),userBubble=add(q,'user');persistSession(sessionAtSend);rememberConversation(sessionAtSend,q.replace(/\s+/g,' ').slice(0,55));
  input.value='';input.style.height='auto';var wait=add('','bot',[],false);wait.classList.add('hc-ai-typing');wait.setAttribute('aria-label','Assistant is preparing a response');wait.innerHTML='<span class="hc-ai-dot"></span><span class="hc-ai-dot"></span><span class="hc-ai-dot"></span>';aiPendingWaitBubble=wait;
  if(aiSlowWaitTimer)window.clearTimeout(aiSlowWaitTimer);aiSlowWaitTimer=window.setTimeout(function(){if(!wait.parentNode||sessionId!==sessionAtSend||supportMode)return;wait.classList.remove('hc-ai-typing');wait.classList.add('hc-ai-slow-wait');wait.setAttribute('role','status');wait.innerHTML='<span class="hc-ai-slow-wait-text">This is taking longer than usual. Your question is still being processed.</span> ';var view=document.createElement('button');view.type='button';view.className='hc-ai-slow-wait-view';view.textContent='View';view.addEventListener('click',function(){if(sessionId!==sessionAtSend)return;wait.remove();if(aiPendingWaitBubble===wait)aiPendingWaitBubble=null;if(aiSlowWaitTimer){window.clearTimeout(aiSlowWaitTimer);aiSlowWaitTimer=null;}loadHistory(sessionAtSend,true,true);});wait.appendChild(view);scrollBottom();},7000);
  var fields={message:q,session_id:sessionAtSend,visitor_id:visitorId,client_message_id:clientMessageId};
  postWithRetry('hc_ai_chat',fields,1,120000).then(function(r){
   if(sessionId!==sessionAtSend||supportMode)return;
   if(!r.success){if(aiSlowWaitTimer){window.clearTimeout(aiSlowWaitTimer);aiSlowWaitTimer=null;}if(wait.parentNode)wait.remove();if(aiPendingWaitBubble===wait)aiPendingWaitBubble=null;var msg=(r.data&&(r.data.answer||r.data.message))||'The assistant could not complete this reply. Your question may be saved; please check this conversation before sending it again.';add(msg,'bot',[],true,true,r.data&&r.data.assistant_message_id,false);if(r.data&&r.data.user_message_id){userBubble.dataset.hcMessageId=String(r.data.user_message_id);aiSyncCursor=Math.max(aiSyncCursor,Number(r.data.user_message_id)||0);}return;}
   if(r.data&&r.data.conversation_id)activeConversationId=parseInt(r.data.conversation_id,10)||activeConversationId;
   if(r.data&&r.data.user_message_id){userBubble.dataset.hcMessageId=String(r.data.user_message_id);aiSyncCursor=Math.max(aiSyncCursor,Number(r.data.user_message_id)||0);}
   if(r.data&&r.data.processing){return recoverAiSend(sessionAtSend,userBubble,wait,0);}
   if(aiSlowWaitTimer){window.clearTimeout(aiSlowWaitTimer);aiSlowWaitTimer=null;}if(wait.parentNode)wait.remove();if(aiPendingWaitBubble===wait)aiPendingWaitBubble=null;
   if(r.data&&r.data.human_takeover){window.hcAiHumanTakeover=true;if(r.data.conversation_read_only)userBubble.remove();add(r.data.answer,'bot',[],true);loadHumanHistory();restoreSupportTicket();return;}
   var answer=(r.data&&r.data.answer)||'I could not find that information in the Help Center.';
   var botMsg=add(answer,'bot',(r.data&&r.data.sources)||[],true,true,r.data&&r.data.assistant_message_id,false);
   if(r.data&&r.data.human_handoff_intent){showEscalationForm(r.data.handoff_summary||'');}else if(r.data&&r.data.handoff_available){offerHumanHandoff(r.data.handoff_summary,botMsg);}else if(/would you like me to connect|could not find a confirmed answer/i.test(answer)){offerHumanHandoff('',botMsg);}
   startAiConversationSync();
  }).catch(function(){
   // A transport failure is not proof that the server failed to save the message.
   // Reconcile the exact session/message instead of showing a false interruption toast.
   return recoverAiSend(sessionAtSend,userBubble,wait,0);
  }).finally(function(){
   busy=false;if(sessionId===sessionAtSend&&!supportMode){send.disabled=false;send.removeAttribute('aria-busy');send.innerHTML='<i class="fa-solid fa-paper-plane" aria-hidden="true"></i>';try{input.focus({preventScroll:true})}catch(e){input.focus()}refreshConversationPicker();pollAiConversation();}
  });
 }
 form.addEventListener('submit',function(e){e.preventDefault();if(supportMode&&stagedSupportFiles.length&&!input.value.trim())sendSupportMessage();else sendQuestion(input.value.trim())});
 document.addEventListener('visibilitychange',function(){if(!document.hidden){if(supportMode&&currentTicket){if(supportPoll)clearInterval(supportPoll);startSupportPolling();}else if(!panel.hidden){startAiConversationSync();}}});
 refreshConversationPicker();updateTicketReturnButton();
 // Restore the exact visible conversation after a same-tab page change.
 // First resolve an explicitly saved human ticket; otherwise load the selected AI transcript.
 if(hcWasChatOpen)setChatOpen(true);
 function hcInitialPageRestore(){
  // A desktop page-to-page navigation must leave the launcher closed and must not
  // hydrate a hidden chat panel. The saved ticket/session remains in sessionStorage;
  // clicking the launcher later invokes loadHistory(), which restores it on demand.
  if(!hcTabStorageHealthy||!hcLocalStorageHealthy){showBotToast('Your browser is restricting site storage. Human-support history remains on the server, but cross-tab recovery may be limited; reopen it from Human history if needed.');}
  if(hcSkipAutoRestoreOnDesktopNavigation){return Promise.resolve(false);}
  return restoreSupportTicket().then(function(restored){
   loadHumanHistory();
   if(restored||supportMode){if(hcWasChatOpen)setChatOpen(true);return true;}
   if(supportRestoreFailed){
    if(hcWasChatOpen){showHistoryLoadFailure(sessionId,true,new Error('The saved human-support conversation could not be restored.'),function(){hcInitialPageRestore();});}
    return false;
   }
   if(hcWasChatOpen){return loadHistory(sessionId,true,true).then(function(){return true;});}
   return false;
  }).catch(function(error){
   if(hcWasChatOpen)showHistoryLoadFailure(sessionId,true,error,function(){hcInitialPageRestore();});
   return false;
  });
 }
 function hcPersistPageState(){
  try{window.sessionStorage.setItem(hcLastPageKey,hcCurrentPageKey);}catch(e){}
  hcWriteChatOpenState(!!(panel&&!panel.hidden));
  if(sessionId){hcTabSet(sessionKey,sessionId)}
  if(supportMode&&currentTicket&&currentTicket.id)saveSupportContext();
 }
 window.addEventListener('pagehide',hcPersistPageState);
 window.addEventListener('beforeunload',hcPersistPageState);
 // Back/forward cache restores do not execute this inline script again. Resume the
 // existing view and its transport without creating a second widget initialization.
 window.addEventListener('pageshow',function(event){
  if(!event.persisted)return;
  // BFCache restores do not run the page bootstrap again. Compare the page we
  // returned from with this page so browser Back/Forward cannot reopen the panel.
  try{var lastPageAfterBfcache=window.sessionStorage.getItem(hcLastPageKey)||'';if(window.matchMedia('(min-width:701px)').matches&&lastPageAfterBfcache&&lastPageAfterBfcache!==hcCurrentPageKey){hcWriteChatOpenState(false);if(!panel.hidden)setChatOpen(false);return;}}catch(e){}
  var shouldOpen=hcReadChatOpenState();
  if(shouldOpen){
   if(panel.hidden)setChatOpen(true);
   if(supportMode&&currentTicket){startSupportPolling();}
   else if(msgs.querySelector('.hc-ai-history-loading')){loadHistory(sessionId,true,true);}
   else{startAiConversationSync();}
  }else if(!panel.hidden){setChatOpen(false);}
 });
 hcInitialPageRestore();
 })();