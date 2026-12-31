/**
 * HCK Ticket System - Customer JS v5.0
 */
(function() {
    'use strict';

    var data = window.hckData || {};
    var maxAttachmentSizeMb = Math.max(1, Number(data.maxAttachmentSizeMb) || 10);
    var maxAttachmentSizeBytes = maxAttachmentSizeMb * 1024 * 1024;
    var allowedAttachmentTypes = Array.isArray(data.allowedAttachmentTypes)
        ? data.allowedAttachmentTypes.map(function(ext) { return String(ext || '').trim().toLowerCase(); }).filter(function(ext) { return /^[a-z0-9]+$/.test(ext); })
        : ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'zip', 'doc', 'docx'];
    function hckCustomerCanStageFile(file) {
        if (!file || Number(file.size) <= 0) {
            toast('The selected file is empty.', 'error');
            return false;
        }
        if (Number(file.size) > maxAttachmentSizeBytes) {
            toast('File "' + String(file.name || 'attachment') + '" exceeds ' + maxAttachmentSizeMb + 'MB.', 'error');
            return false;
        }
        var parts = String(file.name || '').toLowerCase().split('.');
        var extension = parts.length > 1 ? parts.pop() : '';
        if (!extension || allowedAttachmentTypes.indexOf(extension) < 0) {
            var allowedLabel = allowedAttachmentTypes.length ? allowedAttachmentTypes.join(', ') : 'none';
            toast('File type .' + (extension || 'unknown') + ' is not allowed. Allowed types: ' + allowedLabel + '.', 'error');
            return false;
        }
        return true;
    }
    var hckRealtimeConnection = null, hckRealtimeConnectPromise = null, hckRealtimeConnected = false;
    var hckCustomerTypingTimer = null, hckCustomerTypingLastSentAt = 0, hckCustomerTypingActive = false, hckAgentTypingNode = null, hckAgentTypingExpiry = null;
    var hckCustomerThread = document.querySelector('.hck-admin-thread');
    var hckCustomerAfterId = hckCustomerThread ? Number(hckCustomerThread.getAttribute('data-after-id') || 0) : 0;
    var hckCustomerPollBusy = false, hckCustomerPollTimer = null;
    function hckCustomerReflowGroups() {
        if (!hckCustomerThread) return;
        hckCustomerThread.querySelectorAll('[data-hc-time-gap="1"]').forEach(function(node){node.remove();});
        var previous = null;
        Array.prototype.forEach.call(hckCustomerThread.querySelectorAll('.hck-admin-msg'), function(row) {
            var key = row.getAttribute('data-sender-key') || '', at = Date.parse(String(row.getAttribute('data-created-at') || '').replace(' ','T'));
            var adjacent = !!(previous && previous.node && previous.node.nextElementSibling === row);
            var delta = adjacent && Number.isFinite(at) && Number.isFinite(previous.at) ? at - previous.at : 0;
            var grouped = !!(adjacent && key && previous.key === key && delta >= 0 && delta <= 300000);
            row.classList.toggle('is-grouped', grouped);
            previous = {node:row,key:key,at:at};
        });
    }
    function hckCustomerFormatMessageTime(value) {
        var raw=String(value||'').trim();
        if(!raw)return 'Time unavailable';
        var parsed=new Date(raw.indexOf('T')>=0?raw:raw.replace(' ','T'));
        if(!Number.isFinite(parsed.getTime()))return raw.replace('T',' ');
        var months=['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
        var hour=parsed.getHours(),ampm=hour>=12?'pm':'am';hour=hour%12||12;
        return parsed.getDate()+' '+months[parsed.getMonth()]+' · '+hour+':'+String(parsed.getMinutes()).padStart(2,'0')+':'+String(parsed.getSeconds()).padStart(2,'0')+' '+ampm;
    }
    function hckCustomerRenderAttachments(body, attachments) {
        if (!body) return;
        var files = body.querySelector('.hck-admin-msg-files');
        var list = Array.isArray(attachments) ? attachments : [];
        var valid = list.filter(function(att) {
            var url = String(att && att.url || '');
            return url && (/^https?:\/\//i.test(url) || url.charAt(0) === '/');
        });
        if (!valid.length) { if (files) files.remove(); return; }
        if (!files) { files = document.createElement('div'); files.className = 'hck-admin-msg-files hck-attachment-preview-grid'; body.appendChild(files); }
        files.replaceChildren();
        valid.forEach(function(att) {
            var url = String(att.url || ''), name = String(att.name || att.filename || 'Attachment');
            var mime = String(att.mime || att.mime_type || '').toLowerCase();
            var card = document.createElement('div'); card.className = 'hck-attachment-preview-card';
            if (mime.indexOf('image/') === 0) {
                var imageLink = document.createElement('a'); imageLink.className = 'hck-attachment-image-preview'; imageLink.href = url; imageLink.target = '_blank'; imageLink.rel = 'noopener'; imageLink.setAttribute('aria-label','Open '+name);
                var image = document.createElement('img'); image.src = url; image.alt = name; image.loading = 'lazy'; image.decoding = 'async'; imageLink.appendChild(image); card.appendChild(imageLink);
            } else if (mime === 'application/pdf') {
                var frame = document.createElement('iframe'); frame.className = 'hck-attachment-pdf-preview'; frame.src = url; frame.title = name; frame.loading = 'lazy'; frame.setAttribute('sandbox',''); card.appendChild(frame);
            } else if (mime.indexOf('video/') === 0) {
                var video = document.createElement('video'); video.className = 'hck-attachment-video-preview'; video.src = url; video.controls = true; video.preload = 'metadata'; video.playsInline = true; card.appendChild(video);
            } else {
                var file = document.createElement('div'); file.className = 'hck-attachment-file-icon'; var icon = document.createElement('i'); icon.className = 'fas fa-paperclip'; icon.setAttribute('aria-hidden','true'); file.appendChild(icon); var label = document.createElement('span'); label.textContent = name; file.appendChild(label); card.appendChild(file);
            }
            var meta = document.createElement('div'); meta.className = 'hck-attachment-preview-meta';
            var filename = document.createElement('span'); filename.className = 'hck-attachment-preview-name'; filename.textContent = name; meta.appendChild(filename);
            var download = document.createElement('a'); download.className = 'hck-file-download'; download.href = url; download.download = name; download.setAttribute('aria-label','Download '+name);
            var downloadIcon = document.createElement('i'); downloadIcon.className = 'fas fa-download'; downloadIcon.setAttribute('aria-hidden','true'); download.appendChild(downloadIcon);
            var downloadText = document.createElement('span'); downloadText.textContent = 'Download'; download.appendChild(downloadText); meta.appendChild(download);
            card.appendChild(meta); files.appendChild(card);
        });
    }
    function hckCustomerRenderIncoming(message) {
        hckCustomerSetAgentTyping(false);
        if (!hckCustomerThread || !message || message.is_internal || message.sender_type !== 'agent') return;
        var clientId = String(message.client_message_id || ''), id = Number(message.id) || 0;
        var existing = clientId ? hckCustomerThread.querySelector('[data-client-message-id="' + CSS.escape(clientId) + '"]') : null;
        if (existing) {
            if (id) { existing.id='msg-'+id; existing.setAttribute('data-message-id',String(id)); }
            if (message.created_at) {
                existing.setAttribute('data-created-at',String(message.created_at));
                var existingTime=existing.querySelector('.hck-msg-time');
                if(existingTime){existingTime.setAttribute('data-time',String(message.created_at));existingTime.setAttribute('title',String(message.created_at));existingTime.textContent=hckCustomerFormatMessageTime(message.created_at);}
            }
            hckCustomerRenderAttachments(existing.querySelector('.hck-admin-msg-body'),message.attachments);
            hckCustomerAfterId=Math.max(hckCustomerAfterId,id);hckCustomerReflowGroups();return;
        }
        if (id && document.getElementById('msg-' + id)) return;
        var empty = hckCustomerThread.querySelector('.hck-empty-mini'); if (empty) empty.remove();
        var row = document.createElement('div'); row.className = 'hck-admin-msg hck-admin-msg-admin';
        row.setAttribute('data-sender-type','agent');row.setAttribute('data-sender-key','agent:'+String(message.user_id||message.sender_name||'support').toLowerCase());row.setAttribute('data-user-id',String(message.user_id||''));row.setAttribute('data-created-at',String(message.created_at||new Date().toISOString()));row.setAttribute('data-sender-name',String(message.sender_name||'Support'));
        if (id) { row.id = 'msg-' + id; row.setAttribute('data-message-id', String(id)); }
        if (clientId) row.setAttribute('data-client-message-id', clientId);
        var avatar = document.createElement('div'); avatar.className = 'hck-admin-msg-avatar';
        var icon = document.createElement('i'); icon.className = 'fas fa-headset'; avatar.appendChild(icon);
        var content = document.createElement('div'); content.className = 'hck-admin-msg-content';
        var head = document.createElement('div'); head.className = 'hck-admin-msg-head';
        var name = document.createElement('strong'); name.textContent = message.sender_name || 'Support';
        var role = document.createElement('span'); role.className = 'hck-role hck-role-admin'; role.textContent = 'Agent';
        head.appendChild(name); head.appendChild(role);
        var body = document.createElement('div'); body.className = 'hck-admin-msg-body';
        var text = document.createElement('div'); text.className = 'hck-msg-text'; text.textContent = message.content || ''; body.appendChild(text);
        hckCustomerRenderAttachments(body,message.attachments);
        var time = document.createElement('span'); time.className = 'hck-msg-time'; time.setAttribute('data-time',String(message.created_at||new Date().toISOString())); time.setAttribute('title',String(message.created_at||'')); time.textContent=hckCustomerFormatMessageTime(message.created_at||new Date().toISOString());body.appendChild(time);
        content.appendChild(head); content.appendChild(body); row.appendChild(avatar); row.appendChild(content); hckCustomerThread.appendChild(row);
        hckCustomerAfterId = Math.max(hckCustomerAfterId, id); hckCustomerReflowGroups(); hckCustomerThread.scrollTop = hckCustomerThread.scrollHeight;
    }
    if (hckCustomerThread) hckCustomerReflowGroups();
    function hckCustomerPublishTyping(typing) {
        var ticketId = Number(data.ticketId || 0);
        if (!ticketId || !hckRealtimeConnectPromise) return Promise.resolve(false);
        return hckRealtimeConnectPromise.then(function(connection) {
            if (!connection) return false;
            return connection.publishTo('hck-customer-' + ticketId, 'hck.typing', {
                ticket_id: ticketId,
                typing: !!typing,
                sender_type: 'customer'
            }).then(function() { return true; }).catch(function(error) {
                console.debug('[HCK Ably] Customer typing signal could not be sent.', error);
                return false;
            });
        }).catch(function() { return false; });
    }
    function hckCustomerStopTyping() {
        if (hckCustomerTypingTimer) { clearTimeout(hckCustomerTypingTimer); hckCustomerTypingTimer = null; }
        if (hckCustomerTypingActive) hckCustomerPublishTyping(false);
        hckCustomerTypingActive = false;
    }
    function hckCustomerPingTyping(hasText) {
        if (!hasText) { hckCustomerStopTyping(); return; }
        var now = Date.now();
        if (!hckCustomerTypingActive || now - hckCustomerTypingLastSentAt > 1500) {
            hckCustomerTypingActive = true;
            hckCustomerTypingLastSentAt = now;
            hckCustomerPublishTyping(true);
        }
        if (hckCustomerTypingTimer) clearTimeout(hckCustomerTypingTimer);
        hckCustomerTypingTimer = setTimeout(hckCustomerStopTyping, 2700);
    }
    function hckCustomerSetAgentTyping(typing) {
        if (!hckCustomerThread) return;
        if (hckAgentTypingExpiry) { clearTimeout(hckAgentTypingExpiry); hckAgentTypingExpiry = null; }
        if (!typing) {
            if (hckAgentTypingNode) { hckAgentTypingNode.remove(); hckAgentTypingNode = null; }
            return;
        }
        if (!hckAgentTypingNode || !hckAgentTypingNode.isConnected) {
            var node = document.createElement('div');
            node.className = 'hck-typing-indicator hck-typing-agent';
            node.setAttribute('role', 'status');
            node.setAttribute('aria-live', 'polite');
            var label = document.createElement('span');
            label.className = 'hck-typing-label';
            label.textContent = 'Support is typing';
            var dots = document.createElement('span');
            dots.className = 'hck-typing-dots';
            dots.setAttribute('aria-hidden', 'true');
            for (var i = 0; i < 3; i++) { var dot = document.createElement('i'); dots.appendChild(dot); }
            node.appendChild(label); node.appendChild(dots);
            hckAgentTypingNode = node;
        }
        hckCustomerThread.appendChild(hckAgentTypingNode);
        hckAgentTypingExpiry = setTimeout(function() { hckCustomerSetAgentTyping(false); }, 4800);
    }
    function hckCustomerReceive(event, eventName, channelName) {
        var ticketChannel = 'hck-agent-' + Number(data.ticketId || 0);
        if (channelName !== ticketChannel) return;
        if (eventName === 'hck.typing') { hckCustomerSetAgentTyping(!!(event && event.typing)); return; }
        if (eventName !== 'hck.message') return;
        hckCustomerSetAgentTyping(false);
        hckCustomerRenderIncoming(event && event.message);
    }
    if (data.ticketId && data.realtimeEnabled && window.HCRealtimeClient && window.Ably) {
        hckRealtimeConnectPromise = window.HCRealtimeClient.connect({ajaxUrl:data.ajaxUrl,nonce:data.nonce,channelType:'hck_ticket',ticketId:Number(data.ticketId)},hckCustomerReceive,function(state){
            hckRealtimeConnected = state === 'connected';
            hckCustomerConfigurePolling();
            if (window.console && console.debug) console.debug('[HCK Ably] Customer ticket realtime:', state);
        }).then(function(connection){ hckRealtimeConnection=connection; hckRealtimeConnected=true; hckCustomerConfigurePolling(); return connection; }).catch(function(error){ hckRealtimeConnected=false; console.warn('[HCK Ably] Customer ticket realtime unavailable; using save fallback/recovery.',error); return null; });
    }
    function hckCustomerPublish(message) {
        if (!hckRealtimeConnectPromise) return Promise.resolve(false);
        return hckRealtimeConnectPromise.then(function(connection){
            if (!connection || message._hcPublishCancelled) return false;
            var publicMessage = Object.assign({}, message); delete publicMessage._hcPublishCancelled;
            return connection.publishTo('hck-customer-' + Number(data.ticketId), 'hck.message', {ticket_id:Number(data.ticketId),message:publicMessage}).then(function(){ return true; }).catch(function(error){ console.warn('[HCK Ably] Customer direct publish failed.',error); return false; });
        }).catch(function(){ return false; });
    }
    function hckCustomerServerRelay(message) {
        var fd = new FormData(); fd.append('action','hck_publish_realtime_message'); fd.append('nonce',data.nonce || '');
        fd.append('ticket_id',String(data.ticketId)); fd.append('client_message_id',String(message.client_message_id)); fd.append('message',String(message.content || ''));
        return fetch(data.ajaxUrl,{method:'POST',body:fd,credentials:'same-origin',cache:'no-store'}).then(function(r){return r.json();}).then(function(r){if(!r || !r.success) throw new Error(r && r.data && r.data.message || 'Realtime server relay failed.'); console.info('[HCK Realtime] Customer pre-save relay acknowledged.',{ticket_id:data.ticketId,client_message_id:message.client_message_id}); return true;}).catch(function(error){console.warn('[HCK Realtime] Customer relay failed; database recovery remains available.',error); return false;});
    }
    function hckCustomerDeliver(message) {
        // Do not race/cancel the browser publish after 650ms. On a page refresh,
        // Ably may still be completing its token/connection handshake. Keep that
        // publish alive while the permanent transcript save proceeds independently.
        return hckCustomerPublish(message).then(function(delivered){
            if (delivered) {
                if (window.console && console.info) console.info('[HCK Ably] Customer message delivered directly.', {ticket_id:data.ticketId,client_message_id:message.client_message_id});
                return true;
            }
            // Only use the server relay after the direct browser path has actually
            // failed. This fallback also runs independently of the DB save request.
            return hckCustomerServerRelay(message);
        }).catch(function(error){
            console.warn('[HCK Ably] Customer direct delivery failed; trying server relay.', error);
            return hckCustomerServerRelay(message);
        });
    }
    function hckCustomerConfigurePolling() {
        if (hckCustomerPollTimer) window.clearInterval(hckCustomerPollTimer);
        hckCustomerPollTimer = null;
        if (!hckCustomerThread || !data.ticketId) return;
        hckCustomerPollTimer = window.setInterval(hckCustomerPoll, hckRealtimeConnected ? 30000 : 1800);
    }
    function hckCustomerPoll() {
        if (!hckCustomerThread || hckCustomerPollBusy || document.hidden || !data.ticketId) return;
        hckCustomerPollBusy = true;
        var fd = new FormData(); fd.append('action','hck_poll_new_messages'); fd.append('nonce',data.nonce || ''); fd.append('ticket_id',String(data.ticketId)); fd.append('after_id',String(hckCustomerAfterId));
        fetch(data.ajaxUrl,{method:'POST',body:fd,credentials:'same-origin',cache:'no-store'}).then(function(r){return r.json();}).then(function(r){ if(!r || !r.success || !r.data) return; (r.data.messages||[]).forEach(hckCustomerRenderIncoming); hckCustomerAfterId=Math.max(hckCustomerAfterId,Number(r.data.last_id)||0); }).catch(function(){}).finally(function(){hckCustomerPollBusy=false;});
    }
    if (hckCustomerThread && data.ticketId) hckCustomerConfigurePolling();
    document.addEventListener('visibilitychange',function(){if(!document.hidden)hckCustomerPoll();});

    // =============================================
    // TOAST
    // =============================================
    function toast(msg, type) {
        type = type || 'success';
        var colors = { success: '#10B981', error: '#EF4444', info: '#3B82F6', warning: '#D97706' };
        var icons  = { success: 'check-circle', error: 'exclamation-circle', info: 'info-circle', warning: 'exclamation-triangle' };
        var el = document.createElement('div');
        el.style.cssText = 'position:fixed;bottom:100px;left:50%;transform:translateX(-50%);padding:14px 24px;background:' + (colors[type] || colors.info) + ';color:#fff;border-radius:12px;font-size:14px;font-weight:600;z-index:99999;box-shadow:0 10px 30px rgba(0,0,0,0.25);display:flex;gap:8px;align-items:center;max-width:90%;';
        var icon = document.createElement('i');
        icon.className = 'fas fa-' + (icons[type] || 'info-circle');
        var message = document.createElement('span');
        message.textContent = String(msg == null ? '' : msg);
        el.appendChild(icon);
        el.appendChild(message);
        document.body.appendChild(el);
        setTimeout(function() {
            el.style.transition = 'opacity 0.3s';
            el.style.opacity = '0';
            setTimeout(function() { el.remove(); }, 300);
        }, 3000);
    }

    // Expose the same toast system to small page-local controllers.
    window.hckCustomerToast = toast;

    // =============================================
    // AJAX HELPER
    // =============================================
    function ajax(action, formData, onSuccess, onError) {
        formData = formData || new FormData();
        formData.append('action', action);
        formData.append('nonce', data.nonce);
        var xhr = new XMLHttpRequest();
        function fail(error, ambiguous) {
            error = error || { message: 'Request failed' };
            if (ambiguous) error.ambiguous = true;
            if (onError) onError(error);
            else toast(error.message || 'Request failed', 'error');
        }
        xhr.open('POST', data.ajaxUrl, true);
        xhr.timeout = 60000;
        xhr.onload = function() {
            var res = null;
            try {
                res = JSON.parse(xhr.responseText);
            } catch (e) {
                fail({ message: 'The server returned an invalid response.' }, true);
                return;
            }
            if (xhr.status < 200 || xhr.status >= 300) {
                // The create-ticket rate limiter explicitly rolls its transaction
                // back before returning 429, so this response is safe to retry.
                fail({ message: (res && res.data && res.data.message) || 'Request failed (HTTP ' + xhr.status + ').' }, xhr.status !== 429);
                return;
            }
            if (res && res.success) {
                if (onSuccess) onSuccess(res.data || {});
                return;
            }
            fail((res && res.data) || { message: 'The request could not be completed.' });
        };
        xhr.onerror = function() { fail({ message: 'Network error. The ticket may still have been created; check your ticket list before retrying.' }, true); };
        xhr.ontimeout = function() { fail({ message: 'Request timed out. The ticket may still have been created; check your ticket list before retrying.' }, true); };
        xhr.onabort = function() { fail({ message: 'The request was interrupted. The ticket may still have been created; check your ticket list before retrying.' }, true); };
        try {
            xhr.send(formData);
        } catch (error) {
            fail({ message: error && error.message ? error.message : 'The request could not be started.' });
        }
    }

    // =============================================
    // REPLY FORM — pre-upload files
    // =============================================
    var replyFiles = [];

    window.hckAddReplyFiles = function(input) {
        if (!input || !input.files) return;
        for (var i = 0; i < input.files.length; i++) {
            var f = input.files[i];
            if (!hckCustomerCanStageFile(f)) continue;
            var dup = false;
            for (var j = 0; j < replyFiles.length; j++) {
                if (replyFiles[j].name === f.name && replyFiles[j].size === f.size) { dup = true; break; }
            }
            if (dup) continue;
            var item = { id: null, name: f.name, size: f.size, status: 'uploading', pct: 0, file: f };
            replyFiles.push(item);
            startUpload(item, 'reply');
        }
        renderFiles('reply');
        input.value = '';
    };

    function startUpload(item, context) {
        var fd = new FormData();
        fd.append('action', 'hck_upload_temp');
        fd.append('nonce', data.nonce);
        fd.append('ticket_id', data.ticketId || 0);
        fd.append('file', item.file);

        var xhr = new XMLHttpRequest();
        var uploadSettled = false;
        function failUpload(message) {
            if (uploadSettled) return;
            uploadSettled = true;
            item.id = null;
            item.status = 'error';
            item.pct = 0;
            item.errorMessage = String(message || 'Upload failed');
            renderFiles(context);
            toast('Could not upload "' + String(item.name || 'attachment') + '": ' + item.errorMessage, 'error');
        }
        xhr.open('POST', data.ajaxUrl, true);
        xhr.timeout = 60000;
        xhr.upload.addEventListener('progress', function(ev) {
            if (uploadSettled || item.status !== 'uploading') return;
            if (ev.lengthComputable && ev.total > 0) {
                item.pct = Math.min(99, Math.round((ev.loaded / ev.total) * 100));
            } else {
                item.pct = Math.max(item.pct, 20);
            }
            renderFiles(context);
        });
        xhr.onload = function() {
            if (uploadSettled) return;
            var res = null;
            try {
                res = JSON.parse(xhr.responseText);
            } catch (e) {
                failUpload('The server returned an invalid response.');
                return;
            }
            if (xhr.status < 200 || xhr.status >= 300) {
                failUpload((res && res.data && res.data.message) || 'Upload failed (HTTP ' + xhr.status + ').');
                return;
            }
            if (res && res.success && res.data && res.data.attachment_id) {
                uploadSettled = true;
                item.id = res.data.attachment_id;
                item.status = 'done';
                item.pct = 100;
                renderFiles(context);
            } else {
                failUpload((res && res.data && res.data.message) || 'Upload failed.');
            }
        };
        xhr.onerror = function() { failUpload('Network error. Please check your connection.'); };
        xhr.ontimeout = function() { failUpload('Upload timed out after 60 seconds. Please select the file again.'); };
        xhr.onabort = function() { failUpload('Upload was cancelled. Please select the file again.'); };
        try {
            xhr.send(fd);
        } catch (error) {
            failUpload(error && error.message ? error.message : 'The upload could not be started.');
        }
    }

    function renderFiles(context) {
        var list, items;
        if (context === 'reply') {
            list = document.getElementById('hckReplyFiles');
            items = replyFiles;
        } else {
            list = document.getElementById('hckFileList');
            items = createFiles;
        }
        if (!list) return;
        list.replaceChildren();
        for (var i = 0; i < items.length; i++) {
            (function(idx) {
                var item = items[idx];
                var row = document.createElement('div');
                row.className = 'hck-reply-file-chip' + (item.status === 'error' ? ' is-error' : '');

                var fileIcon = document.createElement('i');
                fileIcon.className = 'fas fa-paperclip';
                row.appendChild(fileIcon);

                var fileName = document.createElement('span');
                fileName.className = 'hck-reply-file-chip-name';
                fileName.textContent = String(item.name || 'Attachment') + ' (' + (Number(item.size || 0) / 1048576).toFixed(2) + ' MB)';
                row.appendChild(fileName);

                if (item.status === 'uploading') {
                    var progress = document.createElement('div');
                    progress.className = 'hck-chip-progress';
                    var fill = document.createElement('div');
                    fill.className = 'hck-chip-progress-fill';
                    fill.style.width = Math.max(0, Math.min(100, Number(item.pct) || 0)) + '%';
                    progress.appendChild(fill);
                    row.appendChild(progress);
                } else if (item.status === 'done') {
                    var doneIcon = document.createElement('i');
                    doneIcon.className = 'fas fa-check-circle hck-chip-done';
                    row.appendChild(doneIcon);
                } else if (item.status === 'error') {
                    var errorIcon = document.createElement('i');
                    errorIcon.className = 'fas fa-exclamation-circle hck-chip-error';
                    errorIcon.setAttribute('title', String(item.errorMessage || 'Error'));
                    row.appendChild(errorIcon);
                }

                var remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'hck-reply-file-chip-remove';
                remove.title = 'Remove';
                remove.textContent = '×';
                remove.addEventListener('click', function(e) {
                    e.preventDefault();
                    items.splice(idx, 1);
                    renderFiles(context);
                });
                row.appendChild(remove);
                list.appendChild(row);
            })(i);
        }
    }

    // Reply form: each text message gets its own request and idempotency key.
    // A slow save never disables the composer for the next message.
    var replyForm = document.getElementById('hckReplyForm');
    if (replyForm) {
        var replyTextarea = document.getElementById('hckReplyText');
        if (replyTextarea) {
            replyTextarea.addEventListener('input', function() { hckCustomerPingTyping(!!String(replyTextarea.value || '').trim()); });
            replyTextarea.addEventListener('blur', hckCustomerStopTyping);
        }
        document.addEventListener('visibilitychange', function() { if (document.hidden) hckCustomerStopTyping(); });
        window.addEventListener('pagehide', hckCustomerStopTyping);
        var replyButton = document.getElementById('hckReplyBtn');
        var hckPendingReplies = Object.create(null);
        var hckReplyPersistenceQueue = Promise.resolve();
        var replyThread = document.querySelector('.hck-admin-thread');
        window.addEventListener('beforeunload', function (e) {
            if (Object.keys(hckPendingReplies).length) { e.preventDefault(); e.returnValue = ''; }
        });
        function newReplyId() {
            if (window.crypto && typeof window.crypto.randomUUID === 'function') return window.crypto.randomUUID();
            return 'hck-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12);
        }
        function addPendingReply(entry) {
            if (!replyThread) return null;
            var empty = replyThread.querySelector('.hck-empty-mini');
            if (empty) empty.remove();
            var row = document.createElement('div');
            var createdAt = new Date().toISOString();
            var customerId=Number(data.userId||replyThread.getAttribute('data-user-id')||0);
            var senderKey = 'customer:' + String(customerId || 'you').toLowerCase();
            row.className = 'hck-admin-msg hck-admin-msg-customer hck-pending-reply';
            row.setAttribute('data-client-message-id', entry.clientId);
            row.setAttribute('data-sender-type','customer');
            row.setAttribute('data-sender-key',senderKey);
            row.setAttribute('data-user-id',String(customerId||''));
            row.setAttribute('data-is-internal','0');
            row.setAttribute('data-sender-name','You');
            row.setAttribute('data-created-at',createdAt);
            var avatar = document.createElement('div');
            avatar.className = 'hck-admin-msg-avatar';
            avatar.textContent = 'Y';
            var content = document.createElement('div');
            content.className = 'hck-admin-msg-content';
            var head = document.createElement('div');
            head.className = 'hck-admin-msg-head';
            var who = document.createElement('strong');
            who.textContent = 'You';
            var role = document.createElement('span');
            role.className = 'hck-role hck-role-customer';
            role.textContent = 'Customer';
            head.appendChild(who);
            head.appendChild(role);
            var body = document.createElement('div');
            body.className = 'hck-admin-msg-body';
            if (entry.message) {
                var text = document.createElement('div');
                text.className = 'hck-msg-text';
                text.textContent = entry.message;
                body.appendChild(text);
            }
            if (Array.isArray(entry.fileNames) && entry.fileNames.length) {
                var files = document.createElement('div');
                files.className = 'hck-admin-msg-files';
                entry.fileNames.forEach(function (fileName) {
                    var file = document.createElement('span');
                    file.className = 'hck-file-link';
                    file.textContent = fileName;
                    files.appendChild(file);
                });
                body.appendChild(files);
            }
            var time = document.createElement('span');
            time.className = 'hck-msg-time hck-reply-save-state';
            time.setAttribute('data-time',createdAt);
            time.setAttribute('title',createdAt);
            time.textContent = 'Sending…';
            body.appendChild(time);
            content.appendChild(head);
            content.appendChild(body);
            row.appendChild(avatar);
            row.appendChild(content);
            replyThread.appendChild(row);
            hckCustomerReflowGroups();
            row.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            return row;
        }
        function setReplyState(entry, label, failed) {
            var row = entry.node || (replyThread && replyThread.querySelector('[data-client-message-id="' + CSS.escape(entry.clientId) + '"]'));
            if (!row) return;
            var status = row.querySelector('.hck-reply-save-state');
            if (status) status.textContent = label;
            row.classList.toggle('hck-reply-save-failed', !!failed);
            var retry = row.querySelector('.hck-reply-retry');
            if (failed && !retry) {
                retry = document.createElement('button');
                retry.type = 'button';
                retry.className = 'hck-reply-retry';
                retry.textContent = 'Retry saving';
                retry.addEventListener('click', function () { sendHckReply(entry); });
                row.querySelector('.hck-admin-msg-body').appendChild(retry);
            } else if (!failed && retry) retry.remove();
        }
        function sendHckReply(entry) {
            if (!entry || entry.saving) return;
            entry.saving = true;
            setReplyState(entry, 'Saving…', false);
            var formData = new FormData();
            formData.append('action', 'hck_send_reply');
            formData.append('nonce', data.nonce);
            formData.append('ticket_id', String(data.ticketId || replyForm.querySelector('[name="ticket_id"]').value));
            formData.append('message', entry.message);
            formData.append('client_message_id', entry.clientId);
            formData.append('uploaded_file_ids', JSON.stringify(entry.fileIds || []));
            var xhr = new XMLHttpRequest();
            xhr.open('POST', data.ajaxUrl, true);
            xhr.timeout = 60000;
            xhr.onload = function () {
                var res = null;
                try { res = JSON.parse(xhr.responseText); } catch (e) {}
                entry.saving = false;
                if (xhr.status >= 200 && xhr.status < 300 && res && res.success) {
                    var messageId = Number(res.data && res.data.message_id) || 0;
                    if (messageId && entry.node) { entry.node.id = 'msg-' + messageId; entry.node.setAttribute('data-message-id',String(messageId)); }
                    setReplyState(entry, 'Saved', false);
                    if(entry.node){
                        var savedAt=String(res.data&&res.data.created_at||new Date().toISOString());
                        entry.node.setAttribute('data-created-at',savedAt);
                        var savedStamp=entry.node.querySelector('.hck-msg-time');
                        if(savedStamp){savedStamp.setAttribute('data-time',savedAt);savedStamp.setAttribute('title',savedAt);savedStamp.textContent=hckCustomerFormatMessageTime(savedAt);savedStamp.classList.remove('hck-reply-save-state');}
                        hckCustomerReflowGroups();
                    }
                    delete hckPendingReplies[entry.clientId];
                } else {
                    setReplyState(entry, (res && res.data && res.data.message) || 'Save failed · retry', true);
                    console.warn('[HCK] Customer reply save failed; retry is available.', {
                        ticket_id: data.ticketId || 0,
                        client_message_id: entry.clientId,
                        http_status: xhr.status
                    });
                }
            };
            xhr.onerror = function () {
                entry.saving = false;
                setReplyState(entry, 'Network error · retry', true);
            };
            xhr.ontimeout = function () {
                entry.saving = false;
                setReplyState(entry, 'Timed out · retry', true);
            };
            xhr.onabort = function () {
                entry.saving = false;
                setReplyState(entry, 'Cancelled · retry', true);
            };
            // Persist immediately and independently. The Ably publish started
            // above continues in parallel; never make the customer wait for the
            // token handshake or publish acknowledgement before saving the row.
            // Mark that realtime was attempted so PHP does not issue a duplicate
            // post-save event. hckCustomerDeliver performs its own server-relay
            // fallback if the direct browser publish fails.
            var queuedRequest = hckReplyPersistenceQueue.catch(function () {}).then(function () {
                formData.append('realtime_attempted', entry.fileIds.length ? '0' : '1');
                formData.append('realtime_delivered', '0');
                return new Promise(function (resolve) {
                    ['onload', 'onerror', 'ontimeout', 'onabort'].forEach(function (name) {
                        var handler = xhr[name];
                        xhr[name] = function (event) {
                            try { if (typeof handler === 'function') handler.call(xhr, event); }
                            finally { resolve(); }
                        };
                    });
                    try { xhr.send(formData); }
                    catch (error) {
                        entry.saving = false;
                        setReplyState(entry, 'Could not send · retry', true);
                        resolve();
                    }
                });
            });
            hckReplyPersistenceQueue = queuedRequest.catch(function () {});
        }
        replyForm.addEventListener('submit', function (e) {
            e.preventDefault();
            hckCustomerStopTyping();
            var message = (replyTextarea && replyTextarea.value || '').trim();
            var uploading = replyFiles.filter(function (f) { return f.status === 'uploading'; });
            if (uploading.length > 0) { toast('Please wait for files to finish uploading', 'info'); return; }
            var failedFiles = replyFiles.filter(function (f) { return f.status === 'error'; });
            if (failedFiles.length > 0) { toast('Remove failed attachments or upload them again.', 'error'); return; }
            var completedFiles = replyFiles.filter(function (f) { return f.status === 'done' && f.id; });
            var fileIds = completedFiles.map(function (f) { return f.id; });
            if (!message && !fileIds.length) {
                if (replyTextarea) replyTextarea.focus();
                toast('Write a reply or attach at least one file.', 'error');
                return;
            }
            var entry = {
                clientId: newReplyId(),
                message: message,
                fileIds: fileIds,
                fileNames: completedFiles.map(function (f) { return f.name; }),
                saving: false,
                node: null
            };
            entry.directPromise = fileIds.length ? Promise.resolve(false) : hckCustomerDeliver({client_message_id:entry.clientId,sender_type:'customer',sender_name:'You',content:message,created_at:new Date().toISOString(),attachments:[]});
            entry.node = addPendingReply(entry);
            hckPendingReplies[entry.clientId] = entry;
            if (replyTextarea) { replyTextarea.value = ''; replyTextarea.style.height = 'auto'; }
            // Detach the files from this message so the next text reply can be sent
            // while this one is being saved. Files are never shared between messages.
            replyFiles = [];
            renderFiles('reply');
            if (replyButton) {
                replyButton.disabled = false;
                replyButton.innerHTML = '<i class="fas fa-paper-plane"></i> Send Reply';
            }
            sendHckReply(entry);
        });
    }

    // Scroll to reply after reload
    (function() {
        try {
            if (sessionStorage.getItem('hck_scroll_to_reply') === '1') {
                sessionStorage.removeItem('hck_scroll_to_reply');
                var el = document.getElementById('hckReplyForm');
                if (el) setTimeout(function() {
                    var y = el.getBoundingClientRect().top + window.pageYOffset - 80;
                    window.scrollTo({ top: y, behavior: 'instant' });
                }, 80);
            }
        } catch (e) {}
    })();

    // =============================================
    // CREATE TICKET FORM
    // =============================================
    var createFiles = [];
    var createForm = document.getElementById('hckCreateForm');
    if (createForm) {
        var createSubmitting = false;
        var createRequestId = '';
        var createRequestStorageKey = 'hck_create_ticket_request_v1';
        function getCreateRequestId() {
            if (createRequestId) return createRequestId;
            try {
                var stored = sessionStorage.getItem(createRequestStorageKey) || '';
                if (/^[a-f0-9-]{16,80}$/i.test(stored)) {
                    createRequestId = stored.toLowerCase();
                    return createRequestId;
                }
            } catch (e) { /* session storage can be disabled; retain the id in memory. */ }
            if (window.crypto && typeof window.crypto.randomUUID === 'function') {
                createRequestId = window.crypto.randomUUID().toLowerCase();
            } else {
                var random = new Uint8Array(16);
                if (window.crypto && typeof window.crypto.getRandomValues === 'function') {
                    window.crypto.getRandomValues(random);
                } else {
                    for (var ri = 0; ri < random.length; ri++) random[ri] = Math.floor(Math.random() * 256);
                }
                createRequestId = Array.prototype.map.call(random, function(value) {
                    return value.toString(16).padStart(2, '0');
                }).join('');
            }
            try { sessionStorage.setItem(createRequestStorageKey, createRequestId); } catch (e) {}
            return createRequestId;
        }
        function clearCreateRequestId() {
            createRequestId = '';
            try { sessionStorage.removeItem(createRequestStorageKey); } catch (e) {}
        }
        var selectedOrders = [];
        var fileInput = document.getElementById('hckFileInput');
        var fileList  = document.getElementById('hckFileList');
        var dropzone  = document.getElementById('hckDropzone');

        // File input change
        if (fileInput) {
            fileInput.addEventListener('change', function() {
                if (!this.files) return;
                for (var i = 0; i < this.files.length; i++) {
                    var f = this.files[i];
                    if (!hckCustomerCanStageFile(f)) continue;
                    var dup = false;
                    for (var j = 0; j < createFiles.length; j++) {
                        if (createFiles[j].name === f.name && createFiles[j].size === f.size) { dup = true; break; }
                    }
                    if (dup) continue;
                    var item = { id: null, name: f.name, size: f.size, status: 'uploading', pct: 0, file: f };
                    createFiles.push(item);
                    startUpload(item, 'create');
                }
                renderFiles('create');
                this.value = '';
            });
        }

        // Drag & drop
        if (dropzone) {
            ['dragenter', 'dragover'].forEach(function(evt) {
                dropzone.addEventListener(evt, function(e) { e.preventDefault(); dropzone.classList.add('dragover'); });
            });
            ['dragleave', 'drop'].forEach(function(evt) {
                dropzone.addEventListener(evt, function(e) { e.preventDefault(); dropzone.classList.remove('dragover'); });
            });
            dropzone.addEventListener('drop', function(e) {
                if (!e.dataTransfer.files.length || !fileInput) return;
                var dt = new DataTransfer();
                for (var i = 0; i < e.dataTransfer.files.length; i++) dt.items.add(e.dataTransfer.files[i]);
                fileInput.files = dt.files;
                fileInput.dispatchEvent(new Event('change'));
            });
        }

        // Order selection
        window.hckToggleOrder = function(orderId, el) {
            var idx = selectedOrders.indexOf(orderId);
            if (idx === -1) { selectedOrders.push(orderId); el.classList.add('selected'); }
            else { selectedOrders.splice(idx, 1); el.classList.remove('selected'); }
            renderSelectedOrderTags();
            var inp = document.getElementById('hckOrdersInput');
            if (inp) inp.value = JSON.stringify(selectedOrders);
        };

        window.hckRemoveOrder = function(orderId) {
            var idx = selectedOrders.indexOf(orderId);
            if (idx > -1) selectedOrders.splice(idx, 1);
            var card = document.querySelector('.hck-order-card[data-order-id="' + orderId + '"]');
            if (card) card.classList.remove('selected');
            renderSelectedOrderTags();
            var inp = document.getElementById('hckOrdersInput');
            if (inp) inp.value = JSON.stringify(selectedOrders);
        };

        function renderSelectedOrderTags() {
            var container = document.getElementById('hckSelectedOrders');
            var counter = document.getElementById('hckOrderCount');
            if (!container) return;
            if (selectedOrders.length === 0) {
                container.innerHTML = '';
                if (counter) { counter.textContent = '0 selected'; counter.classList.remove('has-selection'); }
                return;
            }
            var html = '<span class="hck-selected-orders-label">Selected:</span>';
            selectedOrders.forEach(function(id) {
                html += '<span class="hck-selected-order-tag">Order #' + id + ' <button type="button" onclick="event.stopPropagation();hckRemoveOrder(' + id + ')">&times;</button></span>';
            });
            container.innerHTML = html;
            if (counter) { counter.textContent = selectedOrders.length + ' selected'; counter.classList.add('has-selection'); }
        }

        // Submit
        createForm.addEventListener('submit', function(e) {
            e.preventDefault();
            if (createSubmitting) {
                toast('Your ticket is already being submitted. Please wait for the current request.', 'info');
                return;
            }
            var uploading = createFiles.filter(function(f) { return f.status === 'uploading'; });
            if (uploading.length > 0) { toast('Please wait for files to finish uploading', 'info'); return; }
            var failedFiles = createFiles.filter(function(f) { return f.status === 'error'; });
            if (failedFiles.length > 0) { toast('Remove failed attachments or upload them again.', 'error'); return; }

            var btn = document.getElementById('hckSubmitBtn');
            if (!btn) return;
            var orig = btn.innerHTML;
            createSubmitting = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Submitting...';
            btn.disabled = true;

            var fileIds = createFiles.filter(function(f) { return f.status === 'done' && f.id; }).map(function(f) { return f.id; });
            var formData = new FormData(createForm);
            formData.set('orders', JSON.stringify(selectedOrders));
            formData.set('client_request_id', getCreateRequestId());
            formData.append('uploaded_file_ids', JSON.stringify(fileIds));

            ajax('hck_create_ticket', formData, function(res) {
                if (res && typeof res.redirect === 'string' && res.redirect) {
                    clearCreateRequestId();
                    toast('Ticket created!');
                    setTimeout(function() { window.location.href = res.redirect; }, 500);
                    return;
                }
                toast('Ticket created, but the server did not provide a destination. Open your ticket list to continue.', 'warning');
                btn.innerHTML = 'Ticket created';
                btn.disabled = true;
            }, function(err) {
                if (err && err.ambiguous) {
                    btn.innerHTML = 'Submission status unknown';
                    btn.disabled = true;
                    toast(err.message || 'We could not confirm whether your ticket was created. Check your ticket list before retrying.', 'warning');
                    return;
                }
                createSubmitting = false;
                toast(err.message || 'The ticket could not be created. Please try again.', 'error');
                btn.innerHTML = orig;
                btn.disabled = false;
            });
        });
    }

    // =============================================
    // RATE FORM
    // =============================================
    var stars = document.querySelectorAll('.hck-stars .hck-star');
    if (stars.length) {
        var starGroup = stars[0].parentElement;
        function applyStarPreview(rating) {
            rating = Math.max(0, Math.min(5, parseInt(rating, 10) || 0));
            if (starGroup) starGroup.classList.toggle('is-previewing', rating > 0);
            stars.forEach(function(st) {
                var value = parseInt(st.getAttribute('data-rating'), 10) || 0;
                st.classList.toggle('is-preview', value > 0 && value <= rating);
            });
        }
        function clearStarPreview() {
            if (starGroup) starGroup.classList.remove('is-previewing');
            stars.forEach(function(st) { st.classList.remove('is-preview'); });
        }
        function setRating(rating) {
            rating = Math.max(0, Math.min(5, parseInt(rating, 10) || 0));
            var inp = document.getElementById('hckRatingValue');
            if (inp) inp.value = String(rating);
            stars.forEach(function(st, index) {
                var value = parseInt(st.getAttribute('data-rating'), 10) || 0;
                var selected = value > 0 && value <= rating;
                st.classList.toggle('active', selected);
                st.classList.remove('is-preview');
                st.classList.remove('is-rating-pop');
                st.style.animationDelay = selected ? (index * 55) + 'ms' : '';
                st.setAttribute('aria-pressed', selected ? 'true' : 'false');
                if (selected) {
                    void st.offsetWidth;
                    st.classList.add('is-rating-pop');
                }
            });
            if (starGroup) starGroup.classList.remove('is-previewing');
        }
        stars.forEach(function(st) {
            st.setAttribute('role', 'button');
            st.setAttribute('tabindex', '0');
            st.setAttribute('aria-pressed', st.classList.contains('active') ? 'true' : 'false');
            st.setAttribute('aria-label', (st.getAttribute('data-rating') || '0') + ' out of 5 stars');
            st.addEventListener('pointerenter', function() { applyStarPreview(this.getAttribute('data-rating')); });
            st.addEventListener('focus', function() { applyStarPreview(this.getAttribute('data-rating')); });
            st.addEventListener('click', function() { setRating(this.getAttribute('data-rating')); });
            st.addEventListener('animationend', function(event) {
                if (event.animationName === 'hck-star-rating-pop') {
                    this.classList.remove('is-rating-pop');
                    this.style.animationDelay = '';
                }
            });
            st.addEventListener('keydown', function(event) {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    setRating(this.getAttribute('data-rating'));
                } else if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
                    event.preventDefault();
                    var current = parseInt(this.getAttribute('data-rating'), 10) || 1;
                    var next = Math.max(1, Math.min(5, current + (event.key === 'ArrowRight' ? 1 : -1)));
                    var target = starGroup.querySelector('[data-rating="' + next + '"]');
                    if (target) { target.focus(); applyStarPreview(next); }
                }
            });
        });
        if (starGroup) {
            starGroup.addEventListener('pointerleave', clearStarPreview);
            starGroup.addEventListener('focusout', function(event) {
                if (!starGroup.contains(event.relatedTarget)) clearStarPreview();
            });
        }
    }

    var rateForm = document.getElementById('hckRateForm');
    if (rateForm) {
        rateForm.addEventListener('submit', function(e) {
            e.preventDefault();
            var ratingEl = document.getElementById('hckRatingValue');
            var rating = ratingEl ? ratingEl.value : 0;
            if (!rating || rating === '0') { toast('Please select a rating', 'error'); return; }
            var btn = this.querySelector('button[type="submit"]');
            if (!btn) return;
            var originalLabel = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Submitting...';
            btn.disabled = true;
            var formData = new FormData(rateForm);
            ajax('hck_rate_ticket', formData, function() {
                toast('Thank you!');
                setTimeout(function() { location.reload(); }, 800);
            }, function(err) {
                toast(err.message || 'Error', 'error');
                btn.innerHTML = originalLabel;
                btn.disabled = false;
            });
        });
    }

})();
