(function (global) {
    'use strict';
    const doc = global.document;
    if (!doc) return;
    const bootstrap = JSON.parse(doc.getElementById('widget-bootstrap').textContent);
    const root = doc.getElementById('status-widget');
    const content = doc.getElementById('widget-content');
    const list = doc.getElementById('members');
    const connection = doc.getElementById('connection');
    const nativeTile = !doc.documentElement.classList.contains('ipsview-mode');
    const rows = new Map();
    let selected = '';
    let stopped = false;
    let timer = null;
    let activeRequest = null;
    let generation = 0;
    let pictureDesign = null;
    function sizePictures() {
        const count = rows.size;
        if (!pictureDesign || !count) return;
        const {autoSize, pictureSize = 96, spacing = 10} = pictureDesign;
        let diameter = pictureSize;
        if (autoSize) {
            // Measure the viewport, not the list, which can already be overflowing.
            const width = content.offsetWidth;
            const height = content.offsetHeight - (connection.hidden ? 0 : connection.offsetHeight);
            diameter = 24;
            for (let columns = 1; columns <= count; columns++) {
                const lines = Math.ceil(count / columns);
                const across = (width - (columns - 1) * spacing) / columns;
                const down = (height - (lines - 1) * spacing) / lines;
                diameter = Math.max(diameter, Math.floor(Math.min(across, down, 256)));
            }
        }
        list.style.setProperty('--picture-diameter', diameter + 'px');
    }
    if (typeof global.ResizeObserver === 'function') {
        const observer = new global.ResizeObserver(sizePictures);
        observer.observe(content);
        observer.observe(connection);
    } else {
        global.addEventListener('resize', sizePictures);
    }
    const text = (id, value) => { doc.getElementById(id).textContent = typeof value === 'string' ? value : ''; };
    const tone = value => ['positive', 'neutral'].includes(value) ? value : 'unknown';
    function renderDetails(element, member, compact) {
        element.replaceChildren();
        if (compact || !nativeTile || !Array.isArray(member.detailLines)) {
            element.textContent = !compact && typeof member.detail === 'string' ? member.detail : '';
            return;
        }
        for (const item of member.detailLines) {
            if (typeof item?.label !== 'string' || typeof item.value !== 'string') continue;
            const line = doc.createElement('span');
            line.className = 'detail-line';
            line.textContent = item.label + ': ';
            const value = doc.createElement('span');
            value.className = 'detail-value';
            value.textContent = item.value;
            line.appendChild(value);
            element.appendChild(line);
        }
    }
    function render(payload) {
        if (!payload || !payload.state || !Array.isArray(payload.state.members) || !payload.options) return;
        const state = payload.state;
        const options = payload.options;
        const design = options.design || {};
        const compact = options.variant === 'WidgetCompact';
        const pictures = options.variant === 'WidgetPictures';
        root.dataset.variant = pictures ? 'pictures' : compact ? 'compact' : 'normal';
        const scrollTop = content.scrollTop;
        const scrollLeft = content.scrollLeft;
        root.style.setProperty('--symc-tile-header-inset', Math.max(0, Math.min(100, Number(options.tileHeaderInset) || 0)) + 'px');
        for (const [key, css] of [['pictureSize', 'picture-size'], ['radius', 'radius'], ['spacing', 'spacing']]) {
            if (Number.isFinite(design[key])) root.style.setProperty('--widget-' + css, design[key] + 'px');
        }
        if (/^\d+(?:\.\d+)?px$/.test(design.fontSize)) doc.documentElement.style.fontSize = design.fontSize;
        if (typeof options.themeCSS === 'string') doc.getElementById('widget-theme').textContent = options.themeCSS;
        text('summary-label', state.title);
        text('summary-value', state.summary && state.summary.label);
        text('summary-detail', state.summary && state.summary.detail);
        doc.getElementById('summary-detail').hidden = compact;
        const summary = doc.getElementById('summary');
        summary.hidden = pictures || design.showSummary === false;
        summary.dataset.tone = tone(state.summary && state.summary.tone);
        const members = Array.isArray(state.members) ? state.members : [];
        const keep = new Set();
        let previous = null;
        for (const member of members) {
            if (!member || typeof member.id !== 'string' || keep.has(member.id)) continue;
            keep.add(member.id);
            let row = rows.get(member.id);
            if (!row) {
                row = doc.createElement('button');
                row.type = 'button'; row.className = 'member'; row.dataset.id = member.id;
                row.innerHTML = '<span class="avatar"></span><span class="copy"><strong class="name"></strong><span class="status"></span><span class="presence-label"></span><span class="detail"></span><span class="reason"></span></span>';
                row.addEventListener('click', () => {
                    selected = selected === member.id ? '' : member.id;
                    for (const [id, element] of rows) element.setAttribute('aria-pressed', String(id === selected));
                });
                rows.set(member.id, row);
            }
            if (row.previousElementSibling !== previous || row.parentElement !== list) list.insertBefore(row, previous ? previous.nextElementSibling : list.firstElementChild);
            previous = row;
            row.dataset.tone = tone(member.tone);
            row.querySelector('.copy').hidden = pictures;
            if (pictures) row.setAttribute('aria-label', (keep.size + ' · ' + (member.presenceLabel || '')).trim());
            else row.removeAttribute?.('aria-label');
            row.setAttribute('aria-pressed', String(selected === member.id));
            for (const key of ['name', 'status', 'reason']) {
                const value = key === 'status' && compact ? member.zone : key === 'reason' && compact ? '' : member[key];
                row.querySelector('.' + key).textContent = typeof value === 'string' ? value : '';
            }
            const presenceLabel = row.querySelector('.presence-label');
            presenceLabel.textContent = typeof member.presenceLabel === 'string' ? member.presenceLabel : '';
            row.dataset.hasPresenceLabel = String(presenceLabel.textContent !== '');
            const detail = row.querySelector('.detail');
            renderDetails(detail, member, compact);
            detail.hidden = compact || design.details === false;
            row.querySelector('.reason').hidden = compact || design.details === false || !member.reason;
            const avatar = row.querySelector('.avatar');
            avatar.hidden = design.photos === false;
            const image = typeof member.image === 'string' && /^data:image\/(png|jpeg|gif|webp);base64,[A-Za-z0-9+/=]+$/.test(member.image) ? member.image : '';
            const fallback = () => {
                avatar.replaceChildren();
                avatar.dataset.placeholder = String(pictures);
                if (!pictures) avatar.textContent = (member.name || '?').trim().split(/\s+/).map(word => word[0]).slice(0, 2).join('').toUpperCase();
            };
            if (avatar.dataset.image !== image || avatar.dataset.variant !== root.dataset.variant) {
                avatar.dataset.variant = root.dataset.variant;
                avatar.dataset.placeholder = 'false';
                avatar.replaceChildren();
                if (image) {
                    const img = doc.createElement('img'); img.src = image; img.alt = ''; img.addEventListener('error', () => { if (img.parentElement === avatar) fallback(); }, {once: true}); avatar.appendChild(img);
                }
                avatar.dataset.image = image;
            }
            if (!image) fallback();
            row.style.gridTemplateColumns = design.photos === false ? 'minmax(0, 1fr)' : '';
        }
        for (const [id, row] of rows) if (!keep.has(id)) { row.remove(); rows.delete(id); }
        if (!keep.has(selected)) selected = '';
        text('empty', options.empty);
        doc.getElementById('empty').hidden = keep.size > 0;
        pictureDesign = pictures ? design : null;
        if (pictures) {
            list.style.setProperty('--picture-ring', (design.ringWidth ?? 3) + 'px');
            sizePictures();
        }
        content.scrollTop = scrollTop; content.scrollLeft = scrollLeft;
    }
    global.handleMessage = value => {
        try { render(typeof value === 'string' ? JSON.parse(value) : value); } catch (_) { /* Keep last usable state. */ }
    };
    render(bootstrap);
    const transport = bootstrap.options.transport;
    if (transport && transport.fragmentToken === true) {
        transport.token = '';
        try {
            const fragment = new URLSearchParams(global.location.hash.slice(1));
            const token = fragment.get('token') || '';
            if (/^[a-f0-9]{64}$/i.test(token)) transport.token = token;
            // Keep the secret in memory and the authorization header, not in URLs/referrers/history.
            global.history.replaceState(null, '', global.location.pathname + global.location.search);
        } catch (_) { /* Missing/invalid access remains a visible transport error. */ }
    }
    async function poll() {
        if (stopped) return;
        const currentGeneration = generation;
        const controller = new AbortController();
        activeRequest = controller;
        const timeout = global.setTimeout(() => controller.abort(), 8000);
        try {
            if (!transport.url || !transport.token) throw new Error('Transport unavailable');
            const origin = global.SymconHTTPOrigin.resolve(global);
            const endpoint = new URL(transport.url, origin || undefined);
            if (!/^https?:$/.test(endpoint.protocol)) throw new Error('Invalid origin');
            const response = await global.fetch(endpoint.href, {method: 'POST', headers: {'X-Status-Widget-Token': transport.token}, cache: 'no-store', credentials: 'omit', signal: controller.signal});
            if (!response.ok) throw new Error('Transport unavailable');
            const payload = await response.json();
            if (!payload || !Array.isArray(payload.state && payload.state.members) || !payload.options) throw new Error('Invalid state');
            if (!stopped && currentGeneration === generation) { connection.hidden = true; render(payload); }
        } catch (_) {
            if (!stopped && currentGeneration === generation) { connection.textContent = bootstrap.options.connectionError; connection.hidden = false; sizePictures(); }
        } finally {
            global.clearTimeout(timeout); if (activeRequest === controller) activeRequest = null;
            if (!stopped && currentGeneration === generation) timer = global.setTimeout(poll, 5000);
        }
    }
    global.addEventListener('pagehide', () => { stopped = true; generation++; global.clearTimeout(timer); if (activeRequest) activeRequest.abort(); });
    global.addEventListener('pageshow', event => { if (event.persisted && stopped) { stopped = false; if (transport) poll(); } });
    if (transport) poll();
}(window));
