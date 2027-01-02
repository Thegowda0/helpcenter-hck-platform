(function (window, document) {
    'use strict';

    var config = window.HCCPAgentDirectory;
    if (!config || !config.ajaxUrl || !config.nonce) return;

    var directoryGrid = document.getElementById('hcpAgentDirectoryGrid');
    var profileRoot = document.querySelector('[data-hcp-agent-profile]');
    var liveNodes = Array.prototype.slice.call(document.querySelectorAll('[data-hcp-live-status]'));
    var filters = document.querySelector('.hcp-directory-filters');
    var agents = [];
    var previousAccounts = [];
    var previousPageMeta = { page: Number(config.previousPage) || 1, pages: 1, total: 0 };
    var requestBusy = false;
    var refreshQueued = false;
    var refreshTimer = null;
    var pollTimer = null;
    var retryTimer = null;
    var retryAttempt = 0;
    var realtimeConnection = null;
    var realtimePromise = null;
    var realtimeGeneration = 0;
    var realtimeConnected = false;
    var destroyed = false;

    function text(node, value) {
        if (node) node.textContent = value == null ? '' : String(value);
    }

    function make(tag, className, value) {
        var node = document.createElement(tag);
        if (className) node.className = className;
        if (value !== undefined && value !== null) node.textContent = String(value);
        return node;
    }

    function setLiveState(label, connected) {
        liveNodes.forEach(function (node) {
            node.classList.toggle('is-connected', !!connected);
            node.classList.toggle('is-reconnecting', !connected);
            text(node.querySelector('[data-hcp-live-label]'), label);
        });
    }

    function stampUpdated() {
        var now = new Date();
        var value = now.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
        liveNodes.forEach(function (node) {
            var updated = node.querySelector('[data-hcp-live-updated]');
            text(updated, 'Updated ' + value);
            if (updated) updated.dateTime = now.toISOString();
        });
    }

    function formValue(name) {
        if (!filters) return '';
        var input = filters.elements.namedItem(name);
        return input ? String(input.value || '').trim() : '';
    }

    function agentMatchesFilters(agent) {
        var query = formValue('q').toLowerCase();
        if (query) {
            var haystack = [agent.name, agent.email, agent.login].join(' ').toLowerCase();
            if (haystack.indexOf(query) === -1) return false;
        }

        var availability = formValue('availability');
        if (availability === 'online' && !agent.online) return false;
        if (availability === 'offline' && agent.online) return false;

        var managerId = formValue('manager_id');
        if (managerId && Number(agent.manager_id) !== Number(managerId)) return false;

        var queue = formValue('queue');
        if (queue === 'helpcenter-excluded' && !(agent.queue && agent.queue.helpcenter && agent.queue.helpcenter.excluded)) return false;
        if (queue === 'hck-excluded' && !(agent.queue && agent.queue.hck && agent.queue.hck.excluded)) return false;

        if (formValue('workload') === 'at-capacity') {
            var hcAtCapacity = agent.helpcenter_workload_available && Number(agent.helpcenter_active) >= Number(agent.helpcenter_capacity);
            var hckAtCapacity = agent.hck_workload_available && Number(agent.hck_active) >= Number(agent.hck_capacity);
            if (!hcAtCapacity && !hckAtCapacity) return false;
        }
        return true;
    }

    function renderCard(agent) {
        var id = Number(agent.id) || 0;
        var name = agent.name || agent.login || 'Support agent';
        var card = make('article', 'hcp-agent-card');
        card.dataset.agentId = String(id);

        var head = make('header', 'hcp-agent-card-head');
        head.appendChild(make('span', 'hcp-agent-avatar', name.slice(0, 1).toUpperCase()));
        var identity = make('div');
        identity.appendChild(make('strong', '', name));
        identity.appendChild(make('small', '', agent.email || ''));
        head.appendChild(identity);
        head.appendChild(make('span', 'hcp-presence-pill ' + (agent.online ? 'is-online' : 'is-offline'), agent.online ? 'Online' : 'Offline'));
        card.appendChild(head);

        var manager = make('div', 'hcp-agent-meta');
        manager.appendChild(make('span', '', 'Manager'));
        manager.appendChild(make('strong', '', agent.manager_name || 'Administrator fallback'));
        card.appendChild(manager);

        var loads = make('div', 'hcp-product-load-grid');
        var hcText = agent.helpcenter_workload_available ? (Number(agent.helpcenter_active) + ' / ' + Number(agent.helpcenter_capacity)) : 'Unavailable';
        var hckText = agent.hck_workload_available ? (Number(agent.hck_active) + ' / ' + Number(agent.hck_capacity)) : 'Unavailable';
        var hcTotal = agent.tickets && agent.tickets.helpcenter ? Number(agent.tickets.helpcenter.total) || 0 : 0;
        var hckTotal = agent.tickets && agent.tickets.hck ? Number(agent.tickets.hck.total) || 0 : 0;

        var hcCell = make('div');
        hcCell.appendChild(make('span', '', 'HelpCenter'));
        hcCell.appendChild(make('strong', '', hcText));
        hcCell.appendChild(make('small', '', hcTotal + ' tickets total'));

        var hckCell = make('div');
        hckCell.appendChild(make('span', '', 'HCK Ticket'));
        hckCell.appendChild(make('strong', '', hckText));
        hckCell.appendChild(make('small', '', hckTotal + ' tickets total'));

        loads.appendChild(hcCell);
        loads.appendChild(hckCell);
        card.appendChild(loads);

        var queueState = make('div', 'hcp-agent-queue-state');
        var hcExcluded = !!(agent.queue && agent.queue.helpcenter && agent.queue.helpcenter.excluded);
        var hckExcluded = !!(agent.queue && agent.queue.hck && agent.queue.hck.excluded);
        queueState.appendChild(make('span', hcExcluded ? 'is-excluded' : 'is-included', 'HelpCenter: ' + (hcExcluded ? 'Read-only' : 'In queue')));
        queueState.appendChild(make('span', hckExcluded ? 'is-excluded' : 'is-included', 'HCK: ' + (hckExcluded ? 'Read-only' : 'In queue')));
        card.appendChild(queueState);

        var footer = make('footer');
        var link = make('a', 'hcp-home-link');
        link.href = config.directoryUrl.replace(/\/$/, '') + '/' + id + '/';
        link.appendChild(document.createTextNode('View agent profile '));
        link.appendChild(make('i', 'fa-solid fa-arrow-right'));
        footer.appendChild(link);
        card.appendChild(footer);
        return card;
    }

    function renderDirectory() {
        if (!directoryGrid) return;
        var visible = agents.filter(agentMatchesFilters);
        var fragment = document.createDocumentFragment();
        visible.forEach(function (agent) { fragment.appendChild(renderCard(agent)); });
        directoryGrid.replaceChildren(fragment);

        var count = document.getElementById('hcpAgentDirectoryCount');
        text(count, visible.length + ' agent' + (visible.length === 1 ? '' : 's'));

        var emptyNode = document.querySelector('.hcp-directory-empty-state');
        if (!emptyNode && !visible.length) {
            emptyNode = make('div', 'hcp-empty-state hcp-directory-empty-state', 'No agents match these filters. Clear the filters or check the manager assignment and queue settings.');
            directoryGrid.insertAdjacentElement('beforebegin', emptyNode);
        }
        if (emptyNode) emptyNode.hidden = visible.length > 0;
        directoryGrid.hidden = visible.length === 0;
    }

    function updateProfile() {
        if (!profileRoot || !config.agentId) return;
        var agent = agents.find(function (item) { return Number(item.id) === Number(config.agentId); });
        if (!agent) return;

        var profileContainer = profileRoot.parentElement;
        var presence = profileContainer.querySelector('[data-hcp-live-presence]');
        if (presence) {
            presence.classList.toggle('is-online', !!agent.online);
            presence.classList.toggle('is-offline', !agent.online);
            text(presence, agent.online ? 'Online' : 'Offline');
        }

        text(profileRoot.querySelector('[data-hcp-live-helpcenter]'),
            agent.helpcenter_workload_available ? (agent.helpcenter_active + ' / ' + agent.helpcenter_capacity) : 'Unavailable');
        text(profileRoot.querySelector('[data-hcp-live-hck]'),
            agent.hck_workload_available ? (agent.hck_active + ' / ' + agent.hck_capacity) : 'Unavailable');
        text(profileRoot.querySelector('[data-hcp-live-manager]'), agent.manager_name || 'Administrator fallback');
        text(profileContainer.querySelector('[data-hcp-live-availability]'), agent.online ? 'Online' : 'Offline');

        var managerSelect = profileContainer.querySelector('select[name="manager_id"]');
        if (managerSelect && document.activeElement !== managerSelect && agent.manager_id) managerSelect.value = String(agent.manager_id);

        Array.prototype.forEach.call(profileContainer.querySelectorAll('[data-hcp-queue-product]'), function (editor) {
            var product = editor.getAttribute('data-hcp-queue-product');
            var state = agent.queue && agent.queue[product] ? agent.queue[product] : {};
            var excluded = !!state.excluded;
            var stateLabel = editor.querySelector('[data-hcp-queue-state-label]');
            text(stateLabel, (excluded ? 'Removed from queue · read-only access' : 'Included · eligible for new assignments') +
                (state.expires_at ? ' · Until ' + state.expires_at : ''));

            var modeBadge = editor.querySelector('[data-hcp-queue-mode]');
            if (modeBadge) {
                modeBadge.classList.toggle('is-readonly', excluded);
                modeBadge.classList.toggle('is-included', !excluded);
                text(modeBadge, excluded ? 'READ-ONLY' : 'IN QUEUE');
            }

            var records = agent.tickets && agent.tickets[product] ? agent.tickets[product] : {};
            var workloadVerified = !!records.available;
            var unresolved = Math.max(0, (Number(records.total) || 0) - (Number(records.resolved) || 0));
            var workload = editor.querySelector('[data-hcp-queue-workload]');
            if (workload) {
                workload.classList.toggle('is-unknown', !workloadVerified);
                workload.classList.toggle('has-open-work', workloadVerified && unresolved > 0);
                workload.classList.toggle('is-clear', workloadVerified && unresolved === 0);
                text(workload, !workloadVerified
                    ? 'Workload could not be verified. Queue removal is blocked until the record count is available.'
                    : unresolved > 0
                        ? unresolved + ' unresolved assigned record(s) (' + (Number(records.active) || 0) + ' active · ' + (Number(records.waiting) || 0) + ' waiting). Resolve or close every assigned record before removal.'
                        : 'No unresolved assigned work. This agent is eligible for queue removal.');
            }

            var select = editor.querySelector('select[name="excluded"]');
            var removeOption = select ? select.querySelector('option[value="1"]') : null;
            var blocked = !excluded && (!workloadVerified || unresolved > 0);
            if (removeOption) removeOption.disabled = blocked;
            if (select && document.activeElement !== select) select.value = excluded ? '1' : '0';
            var submit = editor.querySelector('button[type="submit"]');
            if (submit) {
                submit.disabled = blocked;
                text(submit, excluded ? 'Restore Queue Access' : (blocked ? 'Resolve / Verify Work First' : 'Remove from Queue'));
            }

            var expiry = editor.querySelector('input[name="expires_at"]');
            if (expiry && document.activeElement !== expiry) expiry.value = excluded && state.expires_at ? state.expires_at.replace(' ', 'T').slice(0, 16) : '';
        });
    }

    function renderPreviousAccounts() {
        var rows = document.querySelector('[data-hcp-previous-account-rows]');
        if (!rows) return;
        var count = document.querySelector('[data-hcp-previous-count]');
        text(count, previousPageMeta.total + ' deleted');
        var empty = document.querySelector('[data-hcp-previous-empty]');
        var section = document.getElementById('hcpPreviousAccountHistory');
        var tableWrap = section ? section.querySelector('.hcp-previous-account-table-wrap') : null;
        if (!previousAccounts.length) {
            rows.replaceChildren();
            if (empty) empty.hidden = false;
            if (tableWrap) tableWrap.hidden = true;
            return;
        }
        if (empty) empty.hidden = true;
        if (tableWrap) tableWrap.hidden = false;
        var fragment = document.createDocumentFragment();
        previousAccounts.forEach(function (account) {
            var tr = make('tr');
            var identity = make('td');
            identity.appendChild(make('strong', '', account.display_name || account.user_login || 'Previous support user'));
            identity.appendChild(make('small', '', account.user_email || ''));
            identity.appendChild(make('small', '', '@' + (account.user_login || '') + ' · ID ' + (account.user_id || '')));
            tr.appendChild(identity);
            var accountStatus = make('td');
            accountStatus.appendChild(make('span', 'hcp-previous-deleted-status', account.status === 'deleted' ? 'Deleted' : (account.status || 'Unknown')));
            tr.appendChild(accountStatus);
            tr.appendChild(make('td', '', account.role_snapshot || 'Support Agent'));
            tr.appendChild(make('td', '', account.manager_name || 'No manager recorded'));
            var availability = make('td');
            availability.appendChild(make('strong', '', account.availability_status || 'Unknown'));
            if (account.last_seen) availability.appendChild(make('small', '', 'Last seen ' + account.last_seen));
            tr.appendChild(availability);
            tr.appendChild(make('td', '', String(account.heartbeat_status || 'unknown').replace(/_/g, ' ')));
            tr.appendChild(make('td', '', account.helpcenter_queue_status || 'Unknown'));
            tr.appendChild(make('td', '', account.hck_queue_status || 'Unknown'));
            var actor = make('td');
            actor.appendChild(make('strong', '', account.actor_name || 'System'));
            if (account.actor_email) actor.appendChild(make('small', '', account.actor_email));
            tr.appendChild(actor);
            tr.appendChild(make('td', '', account.deleted_at || ''));
            fragment.appendChild(tr);
        });
        rows.replaceChildren(fragment);
        var nav = document.querySelector('[data-hcp-previous-pagination]');
        var pageLabel = nav && nav.querySelector('[data-hcp-previous-page-label]');
        var links = nav && nav.querySelector('[data-hcp-previous-page-links]');
        text(pageLabel, 'Page ' + previousPageMeta.page + ' of ' + previousPageMeta.pages);
        if (links) {
            var linkFragment = document.createDocumentFragment();
            if (previousPageMeta.page > 1) {
                var previousLink = make('a', '', 'Previous');
                previousLink.href = config.directoryUrl + '?previous_page=' + (previousPageMeta.page - 1);
                linkFragment.appendChild(previousLink);
            }
            if (previousPageMeta.page < previousPageMeta.pages) {
                var nextLink = make('a', '', 'Next');
                nextLink.href = config.directoryUrl + '?previous_page=' + (previousPageMeta.page + 1);
                linkFragment.appendChild(nextLink);
            }
            links.replaceChildren(linkFragment);
        }
    }

    function refresh() {
        if (destroyed) return Promise.resolve();
        if (requestBusy) {
            refreshQueued = true;
            return Promise.resolve();
        }
        requestBusy = true;

        var body = new FormData();
        body.append('action', 'hc_cp_agent_snapshot');
        body.append('nonce', config.nonce);
        body.append('previous_page', String(config.previousPage || 1));

        return window.fetch(config.ajaxUrl, {
            method: 'POST',
            body: body,
            credentials: 'same-origin',
            cache: 'no-store'
        }).then(function (response) {
            return response.json().then(function (json) {
                if (!response.ok || !json || json.success !== true || !json.data || !Array.isArray(json.data.agents)) {
                    throw new Error(json && json.data && json.data.message ? json.data.message : 'Live directory refresh failed.');
                }
                agents = json.data.agents;
                if (json.data.previous_history_available !== false) {
                    previousAccounts = Array.isArray(json.data.previous_accounts) ? json.data.previous_accounts : [];
                    previousPageMeta = {
                        page: Number(json.data.previous_page) || Number(config.previousPage) || 1,
                        pages: Math.max(1, Number(json.data.previous_pages) || 1),
                        total: Math.max(0, Number(json.data.previous_total) || 0)
                    };
                    renderPreviousAccounts();
                }
                renderDirectory();
                renderPreviousAccounts();
                updateProfile();
                stampUpdated();
            });
        }).catch(function (error) {
            setLiveState('Live refresh retrying · ' + (error.message || 'connection issue'), false);
        }).finally(function () {
            requestBusy = false;
            if (refreshQueued) {
                refreshQueued = false;
                window.setTimeout(refresh, 100);
            }
        });
    }

    function scheduleRefresh() {
        if (refreshTimer) window.clearTimeout(refreshTimer);
        refreshTimer = window.setTimeout(refresh, 250);
    }

    function configurePolling() {
        if (pollTimer) window.clearInterval(pollTimer);
        pollTimer = window.setInterval(function () {
            if (!document.hidden) refresh();
        }, realtimeConnected ? 20000 : 5000);
        setLiveState(realtimeConnected ? 'Live updates connected' : 'Live updates reconnecting · automatic refresh active', realtimeConnected);
    }

    function scheduleReconnect() {
        if (retryTimer || destroyed) return;
        var delay = Math.min(30000, 1000 * Math.pow(2, Math.min(retryAttempt++, 5)));
        retryTimer = window.setTimeout(function () {
            retryTimer = null;
            connectRealtime();
        }, delay);
    }

    function connectRealtime() {
        if (destroyed || realtimePromise) return;
        if (!window.Ably || !window.HCRealtimeClient || !config.realtimeNonce) {
            realtimeConnected = false;
            configurePolling();
            scheduleReconnect();
            return;
        }

        var generation = ++realtimeGeneration;
        realtimePromise = window.HCRealtimeClient.connect({
            ajaxUrl: config.ajaxUrl,
            nonce: config.realtimeNonce,
            channelType: 'support',
            recoveryScope: 'control-panel-agent-directory'
        }, function (_event, eventName) {
            if (/^agent\.(presence|queue|assignment|workload|profile)$/.test(String(eventName || ''))) scheduleRefresh();
        }, function (state) {
            if (generation !== realtimeGeneration) return;
            realtimeConnected = state === 'connected';
            configurePolling();

            if (realtimeConnected) {
                retryAttempt = 0;
                if (retryTimer) { window.clearTimeout(retryTimer); retryTimer = null; }
                refresh();
            } else if (state === 'failed' || state === 'closed') {
                var old = realtimeConnection;
                realtimeConnection = null;
                realtimePromise = null;
                realtimeGeneration++;
                if (old) { try { old.close(); } catch (error) {} }
                scheduleReconnect();
            }
        }).then(function (connection) {
            if (generation !== realtimeGeneration) {
                connection.close();
                return null;
            }
            realtimeConnection = connection;
            retryAttempt = 0;
            return connection;
        }).catch(function () {
            if (generation !== realtimeGeneration) return null;
            realtimeConnected = false;
            realtimeConnection = null;
            configurePolling();
            scheduleReconnect();
            return null;
        }).finally(function () {
            if (generation === realtimeGeneration) realtimePromise = null;
        });
    }

    if (filters) {
        var query = filters.querySelector('input[name="q"]');
        var debounce = null;
        if (query) query.addEventListener('input', function () {
            if (debounce) window.clearTimeout(debounce);
            debounce = window.setTimeout(renderDirectory, 120);
        });
        filters.querySelectorAll('select').forEach(function (select) {
            select.addEventListener('change', renderDirectory);
        });
    }

    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) refresh();
    });

    window.addEventListener('pagehide', function () {
        destroyed = true;
        if (refreshTimer) window.clearTimeout(refreshTimer);
        if (pollTimer) window.clearInterval(pollTimer);
        if (retryTimer) window.clearTimeout(retryTimer);
        if (realtimeConnection) {
            try { realtimeConnection.close(); } catch (error) {}
        }
    });

    // If the first server render contains no rows, create the grid so later
    // assignment/creation events can populate it without navigating away.
    if (!directoryGrid && filters) {
        directoryGrid = make('div', 'hcp-agent-card-grid');
        filters.insertAdjacentElement('afterend', directoryGrid);
    }

    setLiveState('Connecting live agent updates…', false);
    refresh();
    configurePolling();
    connectRealtime();
})(window, document);
