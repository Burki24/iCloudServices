(function (global) {
    'use strict';

    // Leaflet normally rounds the center when the container changes size.
    // Keep this separate from fitting new data and from explicit user movement.
    function resizeMap(map) {
        const center = map.getCenter();
        const zoom = map.getZoom();
        map.invalidateSize({pan: false});
        map.setView(center, zoom, {animate: false, reset: true});
    }

    function observeMap(container, resize) {
        if (typeof global.ResizeObserver === 'function') {
            const observer = new global.ResizeObserver(resize);
            observer.observe(container);
            return () => observer.disconnect();
        }
        global.addEventListener('resize', resize);
        return () => global.removeEventListener('resize', resize);
    }

    // The width preference remains in its original unit. A narrower viewport
    // temporarily clamps a pixel preference without overwriting it in storage.
    function bindDivider(handle, panel, {storageKey, variable, minimum, maximum, step, unit, initial, label, title}) {
        const area = handle.parentElement;
        const percent = unit === '%';
        const formatter = new Intl.NumberFormat(global.document.documentElement.lang || undefined, {style: 'percent'});
        const limit = () => percent ? maximum : Math.max(minimum, Math.floor(area.clientWidth * maximum / 100));
        let preference = initial;
        let width;
        let drag = null;
        try {
            const stored = storageKey && Number(global.localStorage.getItem(storageKey));
            if (Number.isFinite(stored) && stored >= minimum && (!percent || stored <= maximum)) preference = stored;
        } catch (_) { /* Storage is optional in embedded pages. */ }

        function apply() {
            const max = limit();
            if (preference === null) {
                area.style.removeProperty(variable);
                width = Math.min(max, Math.max(minimum, panel.offsetWidth));
            } else {
                width = Math.min(max, Math.max(minimum, Math.round(preference)));
                area.style.setProperty(variable, width + unit);
            }
            handle.setAttribute('aria-valuemin', String(minimum));
            handle.setAttribute('aria-valuemax', String(max));
            handle.setAttribute('aria-valuenow', String(width));
            handle.setAttribute('aria-valuetext', percent ? formatter.format(width / 100) : width + ' px');
        }

        function save() {
            try {
                if (storageKey) global.localStorage.setItem(storageKey, String(preference ?? 0));
            } catch (_) { /* Width still applies until the next page load. */ }
        }

        handle.dataset.mapDivider = '';
        handle.setAttribute('aria-label', label);
        if (panel.id) handle.setAttribute('aria-controls', panel.id);
        if (title) handle.title = title;
        apply();
        if (!percent && typeof global.ResizeObserver === 'function') {
            const observer = new global.ResizeObserver(apply);
            observer.observe(area);
            observer.observe(panel);
        }
        handle.addEventListener('pointerdown', event => {
            if (event.isPrimary === false || event.button !== 0 || drag || !area.clientWidth) return;
            event.preventDefault();
            handle.focus({preventScroll: true});
            handle.setPointerCapture(event.pointerId);
            drag = {id: event.pointerId, x: event.clientX, width, preference, scale: percent ? 100 / area.clientWidth : 1};
        });
        // Fast drags across embedded maps can reach the document before
        // pointer capture takes effect. Match the originating pointer only.
        const events = handle.ownerDocument;
        events.addEventListener('pointermove', event => {
            if (!drag || drag.id !== event.pointerId) return;
            preference = drag.width + (drag.x - event.clientX) * drag.scale;
            apply();
            preference = width;
        }, true);
        function finish(event) {
            if (!drag || drag.id !== event.pointerId) return;
            if (event.type === 'pointerup') save();
            else {
                preference = drag.preference;
                apply();
            }
            drag = null;
        }
        events.addEventListener('pointerup', finish, true);
        events.addEventListener('pointercancel', finish, true);
        handle.addEventListener('lostpointercapture', finish);
        handle.addEventListener('keydown', event => {
            const values = {ArrowLeft: width + step, ArrowRight: width - step, Home: minimum, End: limit()};
            if (!Object.hasOwn(values, event.key)) return;
            event.preventDefault();
            preference = values[event.key];
            apply();
            preference = width;
            save();
        });
        handle.addEventListener('dblclick', () => {
            preference = initial;
            apply();
            save();
        });
    }

    // Keep a focused select intact across incoming data updates. Values are
    // opaque strings. The caller decides when an absent choice expires.
    const choiceCache = new WeakMap();
    function syncChoices(select, choices, value) {
        const signature = JSON.stringify(choices);
        if (signature !== choiceCache.get(select)) {
            select.replaceChildren();
            for (const [id, label] of choices) {
                const option = global.document.createElement('option');
                option.value = id;
                option.textContent = label;
                select.appendChild(option);
            }
            choiceCache.set(select, signature);
        }
        select.value = value;
    }

    function bindFilter(control, {label, choices, buttons = false, change}) {
        control.setAttribute('aria-label', label);
        if (!buttons) {
            syncChoices(control, choices, choices[0][0]);
            control.addEventListener('change', () => change(control.value));
            return;
        }
        let current;
        for (const [value, caption] of choices) {
            const button = global.document.createElement('button');
            button.type = 'button';
            button.value = value;
            button.textContent = caption;
            button.setAttribute('aria-pressed', String(!current));
            current ??= button;
            button.addEventListener('click', () => {
                if (button === current) return;
                current.setAttribute('aria-pressed', 'false');
                current = button;
                current.setAttribute('aria-pressed', 'true');
                change(value);
            });
            control.appendChild(button);
        }
    }

    function matchesFilters(...criteria) {
        return criteria.every(([selection, value]) => !selection || selection === value);
    }

    // Each callback receives only the opaque row key and the key to insert it
    // before (empty string means append). Persistence belongs to the host.
    function createOrder({list, panel, toggle, reset, labels, move, restore, render, busy}) {
        let active = false;
        let drag = null;
        let target = null;
        function setActive(value) {
            active = value;
            panel.dataset.sort = String(active);
            if (toggle) {
                toggle.setAttribute('aria-pressed', String(active));
                toggle.textContent = active && labels.done ? labels.done : labels.sort;
            }
            if (reset) {
                reset.hidden = !active;
                reset.textContent = labels.reset;
            }
        }
        setActive(false);
        toggle?.addEventListener('click', () => { setActive(!active); render(); });
        reset?.addEventListener('click', restore);

        function clearTarget() {
            if (target) delete target.dataset.orderPlacement;
            target = null;
        }
        function locate(row) {
            clearTarget();
            drag.before = null;
            if (!row || row.parentElement !== list || !row.dataset.orderKey || row.dataset.orderKey === drag.key) return;
            const box = row.getBoundingClientRect();
            const below = drag.y > box.top + box.height / 2;
            drag.before = below ? row.nextElementSibling?.dataset.orderKey || '' : row.dataset.orderKey;
            row.dataset.orderPlacement = below ? 'after' : 'before';
            target = row;
        }
        function hit() {
            return global.document.elementFromPoint(drag.x, drag.y)?.closest('[data-order-key]');
        }
        function autoScroll() {
            if (!drag) return;
            const box = panel.getBoundingClientRect();
            const {x, y} = drag;
            const edge = Math.min(40, box.height / 3);
            if (x >= box.left && x <= box.right && y >= box.top && y <= box.bottom) {
                const delta = y < box.top + edge ? -10 : y > box.bottom - edge ? 10 : 0;
                if (delta) {
                    panel.scrollTop += delta;
                    locate(hit());
                }
            }
            drag.frame = global.requestAnimationFrame(autoScroll);
        }
        function update(event, row) {
            event.preventDefault();
            drag.x = event.clientX;
            drag.y = event.clientY;
            locate(row || hit());
            if (drag.frame === undefined && global.requestAnimationFrame) drag.frame = global.requestAnimationFrame(autoScroll);
        }
        function finish(commit) {
            const operation = drag;
            drag = null;
            clearTarget();
            if (operation.frame !== undefined) global.cancelAnimationFrame(operation.frame);
            if (commit && operation.before !== null && operation.before !== operation.key) move(operation.key, operation.before);
            render();
        }

        function append(item, keys, index, enabled = true) {
            const key = keys[index];
            if (!key) return;
            item.dataset.orderKey = key;
            const tools = global.document.createElement('div');
            tools.className = 'order-tools';
            const buttons = {};
            for (const [control, icon] of [['handle', '↕'], ['up', '↑'], ['down', '↓']]) {
                const button = global.document.createElement('button');
                button.type = 'button';
                button.dataset.id = key;
                button.dataset.orderControl = control;
                button.textContent = icon;
                button.title = labels[control];
                button.setAttribute('aria-label', labels[control]);
                button.disabled = !enabled || (control === 'up' && !keys[index - 1]) || (control === 'down' && !keys[index + 1]);
                tools.appendChild(button);
                buttons[control] = button;
            }
            item.appendChild(tools);
            const {handle, up, down} = buttons;
            const shift = direction => {
                if (enabled && !busy() && keys[index + direction]) move(key, keys[index + (direction < 0 ? -1 : 2)] || '');
            };
            up.addEventListener('click', () => shift(-1));
            down.addEventListener('click', () => shift(1));
            handle.addEventListener('keydown', event => {
                if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') return;
                event.preventDefault();
                shift(event.key === 'ArrowUp' ? -1 : 1);
            });

            // Mouse uses native drag and drop. Touch and pen retain pointer
            // capture so they can scroll the list while crossing other rows.
            handle.draggable = enabled;
            handle.addEventListener('dragstart', event => {
                if (drag || busy() || !enabled) { event.preventDefault(); return; }
                drag = {key, before: null, native: true};
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', 'reorder');
            });
            handle.addEventListener('dragend', () => { if (drag?.native) finish(false); });
            item.addEventListener('dragover', event => { if (drag?.native) update(event, item); });
            item.addEventListener('dragleave', event => {
                if (drag?.native && target === item && !item.contains(event.relatedTarget)) {
                    clearTarget();
                    drag.y = NaN;
                }
            });
            item.addEventListener('drop', event => {
                if (!drag?.native) return;
                update(event, item);
                finish(true);
            });
            handle.addEventListener('pointerdown', event => {
                if (event.pointerType === 'mouse' || event.button !== 0 || event.isPrimary === false || !enabled || busy() || drag) return;
                event.preventDefault();
                handle.setPointerCapture?.(event.pointerId);
                drag = {key, pointer: event.pointerId, start: event.clientY, before: null};
            });
            handle.addEventListener('pointermove', event => {
                if (!drag || drag.pointer !== event.pointerId || (drag.y === undefined && Math.abs(event.clientY - drag.start) < 6)) return;
                update(event);
            });
            for (const type of ['pointerup', 'pointercancel', 'lostpointercapture']) {
                handle.addEventListener(type, event => {
                    if (drag && drag.pointer === event.pointerId) finish(type === 'pointerup');
                });
            }
        }
        return {append, setActive, get active() { return active; }, get dragging() { return Boolean(drag); }};
    }

    const api = {resizeMap, observeMap, bindDivider, syncChoices, bindFilter, matchesFilters, createOrder};
    if (typeof module !== 'undefined' && module.exports) module.exports = api;
    global.SymconMapControls = api;
}(typeof window === 'undefined' ? globalThis : window));
