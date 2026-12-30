(function (global) {
    'use strict';

    const fallback = {
        overlappingPositions: '%d overlapping positions',
        title: 'iCloud WoIst', refresh: 'Refresh devices', fit: 'Show all', devices: 'Devices',
        noDevices: 'No devices available.', noLocation: 'No location available', stale: 'Last known location',
        current: 'Current location', offline: 'Offline', battery: 'Battery', updated: 'Updated',
        accuracy: 'Accuracy', mapUnavailable: 'Map unavailable. Device data remains available below.',
        loadError: 'Some map tiles could not be loaded. Check the internet connection.',
        refreshing: 'Refreshing…', cacheError: 'Account unavailable. Cached locations may be out of date.',
        ago: 'ago', unknown: 'Unknown',
        transportError: 'Live updates unavailable. Retrying…',
        transportConfiguration: 'Configure the Symcon server URL for IPSView live updates.',
        accounts: 'Account filter', allAccounts: 'All accounts', unavailableAccount: 'Unavailable account',
        dragDevice: 'Drag to reorder', moveUp: 'Move up', moveDown: 'Move down', resetOrder: 'Alphabetical order',
        orderError: 'Order could not be saved. Please try again.'
    };

    function validLocation(location) {
        return location !== null && typeof location === 'object'
            && typeof location.latitude === 'number' && Number.isFinite(location.latitude)
            && typeof location.longitude === 'number' && Number.isFinite(location.longitude)
            && Math.abs(location.latitude) <= 90 && Math.abs(location.longitude) <= 180;
    }

    function ageSeconds(timestamp, now) {
        return typeof timestamp === 'number' && Number.isFinite(timestamp) && timestamp > 0
            ? Math.max(0, Math.floor(now - timestamp)) : null;
    }

    function isStale(location, state, now) {
        const age = ageSeconds(location.timestamp, now);
        return state.success === false || location.isOld === true || age === null || age > Math.max(1, Number(state.staleAfter) || 900);
    }

    function parseState(value) {
        try {
            let state = typeof value === 'string' ? JSON.parse(value) : value;
            if (state && state.state) state = state.state;
            return state && typeof state === 'object' && Array.isArray(state.devices) ? state : null;
        } catch (_) {
            return null;
        }
    }

    function transportURL(value, location) {
        try {
            if (typeof value !== 'string' || !value) return null;
            const absolute = /^https?:\/\//i.test(value);
            if (!absolute && (!value.startsWith('/') || value.startsWith('//') || !/^https?:$/.test(location.protocol))) return null;
            const url = absolute ? new URL(value) : new URL(value, location.origin);
            if (!absolute && url.origin !== location.origin) return null;
            return /^https?:$/.test(url.protocol) && !url.username && !url.password && !url.hash && !url.search ? url.href : null;
        } catch (_) { return null; }
    }

    // The public HTTP page receives its bearer only in the navigation fragment.
    // Remove it from the document URL before any map or state request starts.
    function consumeFragmentToken(configuration, environment) {
        if (!configuration || configuration.fragmentToken !== true) return configuration;
        const result = Object.assign({}, configuration, {token: ''});
        try {
            const url = new URL(environment.location.href);
            if (!/^https?:$/.test(url.protocol)) return result;
            const match = /^#token=([a-f0-9]{64})(?:&view=([1-9][0-9]{0,9}))?$/i.exec(url.hash);
            url.hash = '';
            environment.history.replaceState(null, '', url.pathname + url.search);
            if (match) result.token = match[1];
            if (match?.[2]) result.viewID = match[2];
        } catch (_) { /* Fail closed if the credential cannot be removed. */ }
        return result;
    }

    // Only the cached map envelope is read. Tokens stay in a request header and
    // the standalone map document resolves its endpoint on the Symcon HTTP origin.
    function createIPSViewTransport(configuration, environment, receive, status) {
        const url = transportURL(configuration && configuration.url, environment.location || {});
        const token = configuration && configuration.token;
        const interval = Math.min(30000, Math.max(1000, Number(configuration && configuration.pollInterval) || 5000));
        let timer = null;
        let controller = null;
        let active = false;
        let epoch = 0;
        let failures = 0;
        let refreshing = false;
        const valid = url && typeof token === 'string' && /^[a-f0-9]{64}$/i.test(token)
            && typeof environment.fetch === 'function' && typeof environment.AbortController === 'function';
        const hidden = () => environment.document && environment.document.hidden;
        function cancel() {
            epoch++;
            if (timer !== null) environment.clearTimeout(timer);
            timer = null;
            if (controller) controller.abort();
            controller = null;
        }
        function schedule(delay) {
            if (active && !hidden()) timer = environment.setTimeout(poll, delay);
        }
        async function poll(refresh = false, order = null) {
            timer = null;
            if (!active || hidden()) return false;
            const generation = epoch;
            const requestController = new environment.AbortController();
            controller = requestController;
            let deadline;
            try {
                const result = await Promise.race([
                    (async () => {
                        const response = await environment.fetch(order ? url + '/order' : refresh ? url + '/refresh' : url, {
                            method: 'POST', headers: Object.assign({'X-WoIst-Token': token}, order ? {'Content-Type': 'application/json'} : {}), credentials: 'omit',
                            ...(order ? {body: JSON.stringify(order)} : {}),
                            mode: 'cors', cache: 'no-store', redirect: 'error', signal: requestController.signal
                        });
                        if (!response.ok) throw new Error('Transport failed');
                        const envelope = await response.json();
                        if (!parseState(envelope)) throw new Error('Invalid map state');
                        return envelope;
                    })(),
                    new Promise((_, reject) => {
                        deadline = environment.setTimeout(() => {
                            requestController.abort();
                            reject(new Error('Transport timeout'));
                        }, refresh ? 30000 : 10000);
                    })
                ]);
                if (!active || hidden() || generation !== epoch) return false;
                receive(result);
                failures = 0;
                status('');
                return true;
            } catch (_) {
                if (!active || hidden() || generation !== epoch) return false;
                failures++;
                status(order ? 'orderError' : 'transportError');
                return false;
            } finally {
                environment.clearTimeout(deadline);
                if (generation === epoch) {
                    controller = null;
                    schedule(Math.min(30000, interval * (2 ** Math.min(failures, 5))));
                }
            }
        }
        function visibility() {
            cancel();
            if (active && !hidden()) schedule(0);
        }
        function pagehide() { cancel(); }
        const transport = {
            canRefresh: Boolean(valid),
            async refresh() {
                if (!active || hidden() || refreshing) return false;
                cancel();
                refreshing = true;
                try { return await poll(true); } finally { refreshing = false; }
            },
            async order(operation) {
                if (!active || hidden() || refreshing) return false;
                cancel();
                refreshing = true;
                try { return await poll(false, operation); } finally { refreshing = false; }
            },
            start() {
                if (active) return;
                if (!valid) { status('transportConfiguration'); return; }
                active = true;
                environment.document.addEventListener('visibilitychange', visibility);
                environment.addEventListener('pagehide', pagehide);
                environment.addEventListener('pageshow', visibility);
                environment.addEventListener('beforeunload', transport.stop);
                schedule(0);
            },
            stop() {
                active = false;
                cancel();
                environment.document.removeEventListener('visibilitychange', visibility);
                environment.removeEventListener('pagehide', pagehide);
                environment.removeEventListener('pageshow', visibility);
                environment.removeEventListener('beforeunload', transport.stop);
            }
        };
        return transport;
    }

    const controls = global.SymconMapControls || require('../../libs/helper/maps/controls.js');

    const statuses = ['all', 'online', 'offline'];
    const positionChoices = ['all', 'current', 'stale', 'noLocation'];

    // Keep filters independent of the short-lived camera state. Never persist URLs or device data.
    function filterMemory(environment, key, mode, viewID) {
        if (typeof key !== 'string' || !key || key.length > 256) return null;
        const query = typeof URLSearchParams === 'function' && new URLSearchParams(environment.location?.search || '');
        const view = viewID || (query && (query.get('viewID') || query.get('viewId') || query.get('visuID')));
        const name = 'woist-filters:v1:' + JSON.stringify([key, mode, /^[1-9][0-9]{0,9}$/.test(view) ? view : '']);
        return {
            read() {
                try {
                    const value = JSON.parse(environment.localStorage.getItem(name));
                    if (!value || typeof value !== 'object') return null;
                    return {
                        status: statuses.includes(value.status) ? value.status : null,
                        position: positionChoices.includes(value.position) ? value.position : null,
                        account: typeof value.account === 'string' && /^(?:[1-9][0-9]{0,9})?$/.test(value.account) ? value.account : null
                    };
                } catch (_) { return null; }
            },
            write(status, position, account) {
                try {
                    environment.localStorage.setItem(name, JSON.stringify({status, position, account}));
                } catch (_) { /* Private or restricted WebViews can still filter in memory. */ }
            }
        };
    }

    function matchesFilters(device, status, position, state, time) {
        const activity = device.online === true ? 'online' : device.online === false ? 'offline' : '';
        const quality = !validLocation(device.location) ? 'noLocation'
            : device.accountAvailable === false || isStale(device.location, state, time) ? 'stale' : 'current';
        return controls.matchesFilters([status === 'all' ? '' : status, activity], [position === 'all' ? '' : position, quality]);
    }

    function markerSymbol(device) {
        const {symbol} = device.marker || {};
        const model = device.model || '';
        return symbol === 'auto' ? (/watch/i.test(model) ? 'watch' : /ipad/i.test(model) ? 'tablet'
            : /mac/i.test(model) ? 'computer' : /iphone/i.test(model) ? 'phone' : '') : symbol;
    }

    function markerCaption(device) {
        const kind = markerSymbol(device);
        if (kind === 'initials') return device.marker.initials || '';
        return ({phone: '📱', watch: '⌚', tablet: '▯', computer: '💻'})[kind] || '';
    }

    const api = {matchesFilters, filterMemory, markerCaption, validLocation, ageSeconds, isStale, parseState, transportURL, consumeFragmentToken, createIPSViewTransport};
    if (typeof module !== 'undefined' && module.exports) module.exports = api;
    if (!global.document) return;

    let state = {success: false, devices: []};
    let labels = fallback;
    let design = {};
    let map = null;
    let vectorController = null;
    let vectorInitialization = null;
    let vectorOptions = null;
    let overlay = null;
    let accuracy = null;
    let pins = [];
    let selected = null;
    let accountFilter = '';
    let statusFilter = 'all';
    let positionFilter = 'all';
    let filtersMemory;
    let selectedAccount = '';
    let fitted = false;
    let ready = false;
    let outputMode = '';
    let resizing = false;
    let refreshTimer;
    let refreshPending = false;
    let ordering;
    let orderPending = false;
    let orderTimer = null;
    let ipsViewTransport = null;
    let viewMemory = null;
    let viewPersistenceReady = false;
    let pendingViewSelection = null;
    let markers = new Map();
    const el = (id) => global.document.getElementById(id);
    const text = (key) => labels[key] || fallback[key] || key;
    const now = () => Date.now() / 1000;
    const canRefresh = () => outputMode === 'ipsview'
        ? Boolean(ipsViewTransport && ipsViewTransport.canRefresh) : typeof global.requestAction === 'function';

    function orderFailure() {
        const message = el('order-message');
        if (message) { message.textContent = text('orderError'); message.hidden = false; }
    }

    function sendOrder(operation) {
        if (orderPending || !canRefresh()) return;
        orderPending = true;
        const message = el('order-message');
        if (message) message.hidden = true;
        orderTimer = global.setTimeout(() => { orderPending = false; orderFailure(); }, 12000);
        try {
            if (outputMode === 'ipsview') {
                ipsViewTransport.order(operation).then(ok => { orderPending = false; global.clearTimeout(orderTimer); if (!ok) orderFailure(); });
            } else {
                const result = global.requestAction('ChangeDeviceOrder', JSON.stringify(operation));
                if (result && typeof result.catch === 'function') result.catch(() => { orderPending = false; global.clearTimeout(orderTimer); orderFailure(); });
            }
        } catch (_) { orderPending = false; global.clearTimeout(orderTimer); orderFailure(); }
    }

    function finishRefresh() {
        if (refreshTimer) global.clearTimeout(refreshTimer);
        refreshPending = false;
        el('refresh').disabled = !canRefresh();
        el('refresh').textContent = text('refresh');
    }

    function node(tag, className, value) {
        const element = global.document.createElement(tag);
        if (className) element.className = className;
        if (value !== undefined) element.textContent = String(value);
        return element;
    }

    function ageText(timestamp) {
        const age = ageSeconds(timestamp, now());
        if (age === null) return text('unknown');
        const amount = age < 60 ? age + ' s' : age < 3600 ? Math.floor(age / 60) + ' min' : age < 86400 ? Math.floor(age / 3600) + ' h' : Math.floor(age / 86400) + ' d';
        return amount + ' ' + text('ago');
    }

    function details(device) {
        const lines = [];
        if ((state.accounts || []).length > 1 && device.accountName) lines.push(String(device.accountName));
        if (device.zone) {
            const minutes = Math.floor(device.stay / 60);
            const duration = minutes >= 60 ? Math.floor(minutes / 60) + ' h ' + minutes % 60 : minutes;
            lines.push(device.zone + (device.stay != null ? ' · ' + duration + ' min' : ''));
        }
        if (device.model) lines.push(String(device.model));
        if (device.online === false) lines.push(text('offline'));
        if (typeof device.batteryLevel === 'number' && Number.isFinite(device.batteryLevel)) lines.push(text('battery') + ': ' + Math.round(device.batteryLevel * 100) + '%');
        if (validLocation(device.location)) {
            lines.push(text(device.accountAvailable === false || isStale(device.location, state, now()) ? 'stale' : 'current') + ' · ' + ageText(device.location.timestamp));
            if (typeof device.address === 'string' && device.address) lines.push(device.address);
            if (typeof device.addressNotice === 'string' && device.addressNotice) lines.push(device.addressNotice);
            if (typeof device.location.horizontalAccuracy === 'number' && device.location.horizontalAccuracy > 0) lines.push(text('accuracy') + ': ' + Math.ceil(device.location.horizontalAccuracy) + ' m');
        } else lines.push(text('noLocation'));
        return lines;
    }

    function popup(device) {
        const content = node('div');
        content.appendChild(node('div', 'popup-title', device.name || text('unknown')));
        details(device).forEach((line) => content.appendChild(detailNode(device, line, 'div', 'popup-detail')));
        return content;
    }

    function detailNode(device, line, tag, className) {
        const warning = typeof device.addressNotice === 'string' && device.addressNotice !== '' && line === device.addressNotice;
        const result = node(tag, className + (warning ? ' address-warning' : ''), line);
        if (warning) result.setAttribute('role', 'note');
        return result;
    }

    // Resolve the live layer separately from the saved design so clearing it restores the map immediately.
    function markerColors() {
        const style = global.getComputedStyle?.(global.document.documentElement);
        return {
            current: style?.getPropertyValue('--visu-toolkit-blue').trim() || design.currentColor || '#168d80',
            stale: style?.getPropertyValue('--visu-toolkit-neutral').trim() || design.staleColor || '#b47722'
        };
    }

    function updatePins() {
        const colors = markerColors();
        for (const pin of pins) pin.defaultColor = pin.stale ? colors.stale : colors.current;
        overlay?.update(pins, state.zones, {
            diameter: design.markerDiameter ?? 2 * (design.markerSize || 9), emphasis: 10, selected,
            border: design.staleMarkerBorderMode ?? (['off', 'custom', 'all'][design.staleBorder] || 'off')
        });
        accuracy?.setStyle({color: colors.current});
    }

    function selectDevice(device, focus, open = true) {
        const previous = markers.get(selected);
        if (selected !== device.id && previous && typeof previous.closePopup === 'function') previous.closePopup();
        selected = device.id;
        selectedAccount = device.accountId || '';
        overlay?.select(selected);
        if (accuracy && map) { map.removeLayer(accuracy); accuracy = null; }
        const marker = markers.get(device.id);
        if (marker && map) {
            if (focus) map.setView([device.location.latitude, device.location.longitude], Math.max(map.getZoom(), 15), {animate: false});
            if (open) marker.openPopup();
            const radius = device.location.horizontalAccuracy;
            if (typeof radius === 'number' && Number.isFinite(radius) && radius > 0) {
                accuracy = global.L.circle([device.location.latitude, device.location.longitude], {radius, color: markerColors().current, weight: 1, fillOpacity: 0.08, interactive: false}).addTo(map);
            }
        }
        global.document.querySelectorAll('.device').forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.id === selected)));
        saveView();
    }

    function saveView() {
        if (!viewMemory || !viewPersistenceReady || !map || state.success === false) return;
        const center = map.getCenter();
        const location = typeof center.wrap === 'function' ? center.wrap() : center;
        const marker = markers.get(selected);
        viewMemory.write({center: [location.lat, location.lng], zoom: map.getZoom(), selected,
            popup: Boolean(marker && marker.isPopupOpen && marker.isPopupOpen()), filter: accountFilter ?? undefined,
            scroll: Math.max(0, Number(el('woist-devices').scrollTop) || 0)});
    }

    function fit() {
        if (!map || markers.size === 0) return;
        const positions = state.devices.filter(device => markers.has(device.id)).map(device => [device.location.latitude, device.location.longitude]);
        map.fitBounds(global.L.latLngBounds(positions), {padding: [35, 35], maxZoom: 15});
        fitted = true;
    }

    function configureTiles(options) {
        if (!map) return;
        vectorOptions = options.openFreeMap || vectorOptions;
        const status = (message) => {
            el('map-message').textContent = message ? text(message) : '';
            el('map-message').hidden = !message;
        };
        const initialize = () => {
            vectorController = global.SymconOpenFreeMap.createController(map, global, status);
            vectorController.update(vectorOptions);
        };
        try {
            if (vectorController) vectorController.update(vectorOptions);
            else if (!vectorInitialization) {
                if (global.SymconVectorAssetsReady) {
                    vectorInitialization = global.SymconVectorAssetsReady.then(initialize).catch(() => status('mapUnavailable'));
                } else initialize();
            }
        } catch (_) { status('mapUnavailable'); }
    }

    function configureTileHeader(options) {
        const root = global.document.documentElement;
        const inset = outputMode === 'symcon' ? options.tileHeaderInset : 0;
        if (root && root.style && Number.isFinite(inset) && inset >= 0) root.style.setProperty('--symc-tile-header-inset', inset + 'px');
        const actionInset = outputMode === 'symcon' ? options.tileActionInset : 0;
        if (root && root.style && actionInset !== undefined) root.style.setProperty('--symc-tile-action-inset', Number.isFinite(actionInset) && actionInset >= 0 ? Math.min(actionInset, 96) + 'px' : '0px');
    }

    function resizeMap() {
        if (!map) return;
        const wasFitted = fitted;
        resizing = true;
        try {
            controls.resizeMap(map);
        } finally {
            fitted = wasFitted;
            resizing = false;
        }
    }

    function configureDesign(options) {
        if (!options || typeof options !== 'object') return;
        const layout = (value) => JSON.stringify([value.height, value.fontSize, value.showTitle, value.showDevices, value.showControls]);
        const layoutChanged = layout(design) !== layout(options);
        design = options;
        const theme = el('woist-theme');
        if (theme && typeof design.themeCSS === 'string' && theme.textContent !== design.themeCSS) theme.textContent = design.themeCSS;
        const root = global.document.documentElement;
        if (root && root.style) {
            for (const [key, variable, minimum, maximum] of [['height', '--woist-height', 0, 1200], ['fontSize', '--woist-font-size', outputMode === 'ipsview' ? 8 : 10, outputMode === 'ipsview' ? 64 : 28]]) {
                if (Number.isFinite(design[key])) root.style.setProperty(variable, (key === 'height' && design[key] === 0 ? 480 : Math.max(minimum, Math.min(maximum, design[key]))) + 'px');
            }
            for (const [key, variable] of [['currentColor', '--woist-current'], ['staleColor', '--woist-stale']]) {
                if (/^#[0-9a-f]{6}$/i.test(design[key])) root.style.setProperty(variable, design[key]);
            }
        }
        for (const [key, id] of [['showTitle', 'woist-heading'], ['showDevices', 'woist-devices'], ['showControls', 'woist-controls']]) {
            if (el(id) && typeof design[key] === 'boolean') el(id).hidden = !design[key];
        }
        const workspace = global.document.querySelector && global.document.querySelector('.workspace');
        const filters = el('filters');
        if (filters) {
            // Keep the filters accessible on map-only layouts without duplicating their state.
            const anchor = el(design.showDevices === false ? 'woist-controls' : 'empty');
            if (filters.parentNode !== anchor.parentNode) anchor.parentNode.insertBefore(filters, anchor);
            filters.hidden = design.showDevices === false && design.showControls === false;
            el('status-filter').hidden = design.showControls === false || outputMode === 'ipsview';
            el('status-buttons').hidden = design.showControls === false || outputMode !== 'ipsview';
            el('position-filter').hidden = design.showControls === false;
        }
        if (el('divider')) el('divider').hidden = design.showDevices === false;
        if (workspace) {
            workspace.style.gridTemplateColumns = design.showDevices === false ? 'minmax(0, 1fr)' : '';
            workspace.style.gridTemplateRows = design.showDevices === false ? 'minmax(0, 1fr)' : '';
        }
        // ResizeObserver handles real size changes. Invalidating an unchanged
        // Leaflet map discards its exact center and introduces pixel rounding.
        if (map && layoutChanged && typeof global.ResizeObserver !== 'function') resizeMap();
    }

    function render() {
        if (!ready || ordering.dragging) return;
        const orderFocus = global.document.activeElement?.dataset;
        const scroll = Number(el('woist-devices').scrollTop) || 0;
        let restoredScroll = null;
        const accounts = Array.isArray(state.accounts) ? state.accounts : [];
        const filter = el('account-filter');
        if (filter) {
            // A tile can start with data. IPSView receives the account list later.
            const removed = accountFilter && !accounts.some(account => account.id === accountFilter);
            if (accounts.length && (accountFilter === null || removed)) {
                const preferred = state.defaultAccount;
                accountFilter = accounts.some(account => account.id === preferred) ? preferred : '';
                if (removed) filtersMemory?.write(statusFilter, positionFilter, accountFilter);
            }
            const choices = accounts.map(account => [account.id,
                String(account.name || text('unknown')) + (account.success === false ? ' · ' + text('unavailableAccount') : '')]);
            controls.syncChoices(filter, [['', text('allAccounts')], ...choices], accountFilter ?? '');
            el('account-filter-label').textContent = text('accounts');
            el('woist-account-filter').hidden = accounts.length < 2;
        }
        const geocoding = state.geocoding || {};
        if (el('geocoding-attribution')) el('geocoding-attribution').hidden = geocoding.provider !== 'geoapify';
        if (el('geocoding-message')) {
            el('geocoding-message').textContent = typeof geocoding.notice === 'string' ? geocoding.notice : '';
            el('geocoding-message').hidden = !el('geocoding-message').textContent;
        }
        const selectedMarker = markers.get(selected);
        const reopenPopup = selectedMarker && typeof selectedMarker.isPopupOpen === 'function' && selectedMarker.isPopupOpen();
        const error = state.success === false || accounts.some(account => account.success === false) ? (state.error || text('cacheError')) : '';
        el('account-message').textContent = error;
        el('account-message').hidden = !error;
        el('updated').textContent = text('updated') + ': ' + ageText(state.updatedAt);
        el('device-list').replaceChildren();
        if (accuracy && map) { map.removeLayer(accuracy); accuracy = null; }
        const allDevices = state.devices.filter((device) => device && typeof device === 'object');
        const devices = allDevices.filter(device => (!accountFilter || device.accountId === accountFilter)
            && matchesFilters(device, statusFilter, positionFilter, state, now()));
        if (el('sort')) el('sort').hidden = !canRefresh() || (!ordering.active && allDevices.length < 2);
        if (el('reset-order')) el('reset-order').disabled = !canRefresh() || allDevices.length === 0;
        pins = [];
        if (el('status-filter')) el('status-filter').dataset.filter = statusFilter;
        if (el('position-filter')) el('position-filter').dataset.filter = positionFilter;
        const missingSource = accounts.find(account => account.id === selectedAccount);
        if (!allDevices.some((device) => device.id === selected) && state.success !== false && (!missingSource || missingSource.success !== false)) selected = null;
        el('empty').hidden = devices.length !== 0;
        el('empty').textContent = text('noDevices');
        const orderKeys = devices.map(device => /^account:[1-9][0-9]{0,9}:[a-f0-9]{64}$/.test(device.orderKey || '') ? device.orderKey : '');
        devices.forEach((device, index) => {
            const located = validLocation(device.location);
            const stale = located && (device.accountAvailable === false || isStale(device.location, state, now()));
            const button = node('button', 'device' + (!located ? ' unlocated' : stale ? ' stale' : ''));
            button.type = 'button';
            if (device.marker?.color) button.style.borderInlineStartColor = device.marker.color;
            button.dataset.id = String(device.id);
            button.setAttribute('aria-pressed', String(selected === device.id));
            button.appendChild(node('span', 'device-name', (markerCaption(device) + ' ' + (device.name || text('unknown'))).trim()));
            details(device).forEach((line) => button.appendChild(detailNode(device, line, 'span', 'device-meta')));
            button.addEventListener('click', () => selectDevice(device, true));
            const item = node('li');
            item.appendChild(button);
            ordering.append(item, orderKeys, index, canRefresh());
            el('device-list').appendChild(item);
            if (located && overlay) {
                const symbol = markerSymbol(device);
                pins.push({
                    id: device.id, name: device.name || text('unknown'), stale, symbol,
                    location: [device.location.latitude, device.location.longitude], popup: popup(device),
                    initials: symbol === 'initials' ? device.marker.initials : '', color: device.marker?.color
                });
            }
        });
        updatePins();
        el('fit').disabled = markers.size === 0;
        if (!fitted && markers.size > 0) fit();
        if (orderFocus?.orderControl) {
            global.document.querySelectorAll('button[data-order-control]').forEach(button => {
                if (button.dataset.id === orderFocus.id && button.dataset.orderControl === orderFocus.orderControl && !button.disabled) {
                    button.focus({preventScroll: true});
                }
            });
        }
        if (selected !== null) {
            const device = devices.find((entry) => entry.id === selected);
            if (device) selectDevice(device, false, Boolean(reopenPopup));
        }
        if (pendingViewSelection && state.success !== false) {
            const restored = pendingViewSelection;
            const device = allDevices.find(entry => entry.id === restored.selected);
            if (device) {
                pendingViewSelection = null;
                restoredScroll = restored.scroll;
                selectDevice(device, false, restored.popup && (!accountFilter || device.accountId === accountFilter));
            } else {
                const source = accounts.find(account => typeof restored.selected === 'string' && restored.selected.startsWith('account:' + account.id + ':')) || accounts[0];
                if (restored.selected === null || !source || source.success !== false) {
                    pendingViewSelection = null;
                    restoredScroll = restored.scroll;
                }
            }
        }
        el('woist-devices').scrollTop = Number.isFinite(restoredScroll) ? restoredScroll : pendingViewSelection ? pendingViewSelection.scroll || scroll : scroll;
        saveView();
    }

    global.handleMessage = function (value) {
        const next = parseState(value);
        if (!next) return;
        const envelope = typeof value === 'string' ? JSON.parse(value) : value;
        if (envelope.labels) labels = Object.assign({}, fallback, envelope.labels);
        if (envelope.options) { configureTileHeader(envelope.options); configureDesign(envelope.options.design); configureTiles(envelope.options); }
        state = next;
        if (orderPending) { orderPending = false; global.clearTimeout(orderTimer); }
        if (next.orderError === true) orderFailure();
        if (ready && (outputMode !== 'ipsview' || !refreshPending)) finishRefresh();
        render();
    };

    function filtersChanged() {
        if (!ready) return;
        filtersMemory?.write(statusFilter, positionFilter, accountFilter);
        render();
    }

    function setupControls(key) {
        const buttons = outputMode === 'ipsview';
        const status = el(buttons ? 'status-buttons' : 'status-filter');
        if (status) controls.bindFilter(status, {
            label: text('status'), buttons,
            choices: statuses.map(value => [value, text(value)]),
            change(value) { statusFilter = value; filtersChanged(); }
        });
        if (status && buttons && statusFilter !== 'all') {
            // Let the shared button group restore its own active button and ARIA state.
            Array.from(status.children).find(button => button.value === statusFilter)?.click();
        } else if (status && !buttons) status.value = statusFilter;
        const position = el('position-filter');
        if (position) controls.bindFilter(position, {
            label: text('position'), change(value) { positionFilter = value; filtersChanged(); },
            choices: positionChoices.map(value =>
                [value, value === 'all' ? text('position') + ': ' + text(value) : text(value)])
        });
        if (position) position.value = positionFilter;
        const panel = el('woist-devices');
        ordering = controls.createOrder({
            list: el('device-list'), panel, toggle: el('sort'), reset: el('reset-order'), render,
            labels: {
                sort: text('sort'), done: text('done'), reset: text('resetOrder'),
                handle: text('dragDevice'), up: text('moveUp'), down: text('moveDown')
            },
            busy: () => orderPending,
            move: (device, before) => sendOrder({device, before}),
            restore: () => sendOrder({reset: true})
        });
        const handle = el('divider');
        if (handle) controls.bindDivider(handle, panel, {
            storageKey: key && 'woist-width:' + outputMode + ':' + key, variable: '--list-width',
            minimum: 190, maximum: 60, initial: null, unit: 'px', step: 16, label: text('split')
        });
    }

    function start() {
        let bootstrap = {};
        try { bootstrap = JSON.parse(el('woist-bootstrap').textContent); } catch (_) { /* Show empty state. */ }
        const transportConfiguration = bootstrap.mode === 'ipsview'
            ? consumeFragmentToken((bootstrap.options || {}).ipsViewTransport, global) : null;
        outputMode = bootstrap.mode || '';
        const key = bootstrap.options?.viewStateKey;
        const viewID = transportConfiguration?.viewID;
        if (global.SymconOpenFreeMap && global.SymconOpenFreeMap.createViewState) {
            viewMemory = global.SymconOpenFreeMap.createViewState(key && viewID ? key + ':view:' + viewID : key, global);
        }
        const restoredView = viewMemory && viewMemory.read();
        pendingViewSelection = restoredView;
        filtersMemory = filterMemory(global, key, outputMode, viewID);
        const defaults = bootstrap.options;
        const restoreFilters = defaults?.filterOnOpen !== 'defaults';
        const saved = restoreFilters ? filtersMemory?.read() : null;
        // The camera snapshot can also contain an account. Null waits for the configured default.
        accountFilter = restoreFilters ? (saved?.account ?? restoredView?.filter ?? null) : null;
        statusFilter = saved?.status ?? (statuses.includes(defaults?.defaultStatus) ? defaults.defaultStatus : 'all');
        positionFilter = saved?.position ?? (positionChoices.includes(defaults?.defaultPosition) ? defaults.defaultPosition : 'all');
        if (restoredView && Number.isFinite(restoredView.scroll)) el('woist-devices').scrollTop = restoredView.scroll;
        configureTileHeader(bootstrap.options || {});
        labels = Object.assign({}, fallback, bootstrap.labels || {});
        setupControls(key);
        state = parseState(bootstrap.state) || state;
        configureDesign(bootstrap.options?.design || {});
        ['title', 'refresh', 'fit'].forEach((key) => { el(key).textContent = text(key); });
        el('devices-title').textContent = text('devices');
        el('map').setAttribute('aria-label', text('title'));
        try {
            if (!global.L) throw new Error('Leaflet unavailable');
            map = global.L.map('map', {trackResize: false}).setView(restoredView ? restoredView.center : [20, 0], restoredView ? restoredView.zoom : 2);
            if (bootstrap.mode === 'ipsview' && global.SymconVisualizationInteraction) {
                map.scrollWheelZoom.disable();
                global.SymconVisualizationInteraction.registerWheelRegion(el('map'), (event) => {
                    if (!event.deltaY) return false;
                    const box = el('map').getBoundingClientRect();
                    const change = Math.sign(event.deltaY) * Math.min(3, Math.max(1, Math.round(Math.abs(event.deltaY) / 120)));
                    map.setZoomAround(global.L.point(event.clientX - box.left, event.clientY - box.top), map.getZoom() - change);
                    return true;
                });
            }
            if (restoredView) fitted = true;
            map.on('movestart', () => { if (!resizing) fitted = true; });
            configureTiles(bootstrap.options || {});
            overlay = global.SymconMapMarkers.createOverlay(map, {
                language: global.document.documentElement.lang || 'en', groupLabel: text('overlappingPositions'),
                onSelect(id, grouped) {
                    const device = state.devices.find(entry => entry.id === id);
                    if (device) selectDevice(device, grouped);
                }
            });
            markers = overlay.markers;
            controls.observeMap(el('map'), resizeMap);
        } catch (_) {
            el('map-message').textContent = text('mapUnavailable');
            el('map-message').hidden = false;
        }
        ready = true;
        if (el('account-filter')) el('account-filter').addEventListener('change', () => {
            accountFilter = el('account-filter').value;
            filtersChanged();
        });
        el('woist-devices').addEventListener('scroll', saveView, {passive: true});
        el('fit').addEventListener('click', fit);
        el('refresh').disabled = !canRefresh();
        el('refresh').addEventListener('click', () => {
            if (!canRefresh() || refreshPending) return;
            refreshPending = true;
            el('refresh').disabled = true;
            el('refresh').textContent = text('refreshing');
            if (outputMode !== 'ipsview') refreshTimer = global.setTimeout(finishRefresh, 30000);
            const failed = () => {
                el('account-message').textContent = text('cacheError');
                el('account-message').hidden = false;
                finishRefresh();
            };
            if (outputMode === 'ipsview') {
                ipsViewTransport.refresh().then((success) => { if (success) finishRefresh(); else failed(); }).catch(failed);
                return;
            }
            try { Promise.resolve(global.requestAction('RefreshDevices', '')).catch(failed); } catch (_) { failed(); }
        });
        render();
        viewPersistenceReady = true;
        if (map) {
            for (const event of ['moveend', 'zoomend', 'popupopen', 'popupclose']) map.on(event, saveView);
        }
        global.addEventListener('visu-toolkit-colors', updatePins);
        global.addEventListener('pagehide', saveView);
        saveView();
        global.setInterval(render, 30000);
        if (bootstrap.mode === 'ipsview') {
            ipsViewTransport = createIPSViewTransport(transportConfiguration, global, global.handleMessage, (key) => {
                el('transport-message').textContent = key ? text(key) : '';
                el('transport-message').hidden = !key;
            });
            ipsViewTransport.start();
            el('refresh').disabled = !canRefresh();
        } else if (typeof global.requestAction === 'function') {
            try { Promise.resolve(global.requestAction('GetState', '')).catch(() => {}); } catch (_) { /* Bootstrap remains usable. */ }
        }
    }

    global.WoIstMap = api;
    if (global.document.readyState === 'loading') global.document.addEventListener('DOMContentLoaded', start, {once: true});
    else start();
}(typeof window === 'undefined' ? globalThis : window));
