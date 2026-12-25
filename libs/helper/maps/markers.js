(function (global) {
    'use strict';

    const markerPaths = {
        car: 'M4 16v3m16-3v3M4 10l2-5h12l2 5M3 16v-4l1-2h16l1 2v4zm4-3h1m8 0h1',
        person: 'M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zm-8 10v-2a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v2',
        phone: 'M8 3h8a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2zm3 15h2',
        tablet: 'M6 3h12v18H6zM11 18h2',
        watch: 'M8 6l1-4h6l1 4M8 18l1 4h6l1-4M7 6h10q2 0 2 2v8q0 2-2 2H7q-2 0-2-2V8q0-2 2-2M12 9v3l2 1',
        computer: 'M4 5h16v12H4zM2 19h20',
        paw: 'M12 20c-2 0-3 1-5 0-2-1-2-3 0-5l3-3a3 3 0 0 1 4 0l3 3c2 2 2 4 0 5-2 1-3 0-5 0zM3 11l1 1m3-7 1 2m4-4v3m5-1-1 2m5 4-1 1'
    };

    function colorCSS(color) {
        if (Number.isInteger(color) && color >= 0 && color <= 0xffffff) return '#' + color.toString(16).padStart(6, '0');
        return typeof color === 'string' && /^#[0-9a-f]{6}$/i.test(color) ? color : '';
    }

    function applyMarkerColor(node, color) {
        const custom = colorCSS(color);
        node.classList.toggle('has-marker-color', Boolean(custom));
        if (custom) node.style.setProperty('--object-marker-color', custom);
        else node.style.removeProperty('--object-marker-color');
    }

    function element(tag, className, value = '') {
        const node = global.document.createElement(tag);
        node.className = className;
        node.textContent = value;
        return node;
    }

    function decorateMarker(node, object) {
        const symbol = node.querySelector('.symbol');
        const initials = /^(?:[\p{L}\p{N}]\p{M}*){1,3}$/u.test(object.initials || '') ? object.initials : '';
        const iconName = Object.hasOwn(markerPaths, object.symbol) ? object.symbol : '';
        if (symbol.dataset.initials !== initials || symbol.dataset.icon !== iconName) {
            symbol.dataset.initials = initials;
            symbol.dataset.icon = iconName;
            symbol.replaceChildren();
            if (initials) {
                const label = element('span', 'marker-initials', initials);
                label.dataset.length = String(Array.from(initials.replace(/\p{M}/gu, '')).length);
                symbol.append(label);
            } else if (iconName) {
                const svg = global.document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                const path = global.document.createElementNS(svg.namespaceURI, 'path');
                svg.setAttribute('viewBox', '0 0 24 24');
                path.setAttribute('d', markerPaths[iconName]);
                svg.append(path);
                symbol.append(svg);
            }
        }
        if (initials || iconName) {
            const channels = global.getComputedStyle(symbol).backgroundColor.match(/[\d.]+/g).slice(0, 3)
                .map(value => value / 255)
                .map(value => value <= .04045 ? value / 12.92 : ((value + .055) / 1.055) ** 2.4);
            const luminance = .2126 * channels[0] + .7152 * channels[1] + .0722 * channels[2];
            symbol.style.color = luminance > .179 ? '#000' : '#fff';
        }
    }

    // Screen-space geometry. No projection or change to a measurement occurs here.
    const distance = (a, b) => Math.hypot(a.x - b.x, a.y - b.y);
    const box = (p, x, y = x) => ({left: p.x - x, right: p.x + x, top: p.y - y, bottom: p.y + y});
    const overlaps = (a, b) => a.left < b.right && a.right > b.left && a.top < b.bottom && a.bottom > b.top;
    const clamp = (n, min, max) => Math.max(min, Math.min(n, max));

    function bounds(points, margin = 0) {
        const rect = box(points[0], margin);
        for (const p of points) {
            rect.left = Math.min(rect.left, p.x - margin);
            rect.right = Math.max(rect.right, p.x + margin);
            rect.top = Math.min(rect.top, p.y - margin);
            rect.bottom = Math.max(rect.bottom, p.y + margin);
        }
        return rect;
    }

    function markerPointsOverlap(first, second, spacing) {
        return Math.abs(first.x - second.x) < spacing && Math.abs(first.y - second.y) < spacing;
    }

    function overlappingGroups(points, spacing) {
        const remaining = new Set(points);
        const groups = [];
        for (const first of remaining) {
            const members = [first];
            remaining.delete(first);
            for (const member of members) {
                for (const other of remaining) {
                    if (markerPointsOverlap(member.point, other.point, spacing)) {
                        members.push(other);
                        remaining.delete(other);
                    }
                }
            }
            const center = {x: 0, y: 0};
            for (const {point} of members) {
                center.x += point.x / members.length;
                center.y += point.y / members.length;
            }
            const anchor = members.reduce((closest, member) =>
                distance(member.point, center) < distance(closest.point, center) ? member : closest);
            groups.push({members, anchor, center});
        }
        return groups;
    }

    function controlBounds(map, viewport) {
        const container = map.getContainer();
        const rect = container.getBoundingClientRect();
        const scaleX = rect.width / container.offsetWidth;
        const scaleY = rect.height / container.offsetHeight;
        if (!scaleX || !scaleY) return [];
        const controls = [];
        for (const control of container.querySelectorAll('.leaflet-control')) {
            const r = control.getBoundingClientRect();
            const left = Math.max(0, (r.left - rect.left) / scaleX - container.clientLeft);
            const top = Math.max(0, (r.top - rect.top) / scaleY - container.clientTop);
            const right = Math.min(viewport.x, (r.right - rect.left) / scaleX - container.clientLeft);
            const bottom = Math.min(viewport.y, (r.bottom - rect.top) / scaleY - container.clientTop);
            if (left < right && top < bottom) controls.push({left, top, right, bottom});
        }
        return controls;
    }

    // Try the closest origin first, then slide along control edges. Combining x and y
    // candidates also finds the free corner between zoom buttons and attribution.
    function fitMarkerLayout(layout, center, viewport, inset, controls, blocked) {
        const offsets = layout.map(p => ({x: Math.round(p.x), y: Math.round(p.y)}));
        const frame = bounds(offsets, inset);
        const minX = Math.ceil(-frame.left), maxX = Math.floor(viewport.x - frame.right);
        const minY = Math.ceil(-frame.top), maxY = Math.floor(viewport.y - frame.bottom);
        if (minX > maxX || minY > maxY) return null;
        const x = clamp(Math.round(center.x - (frame.left + frame.right) / 2), minX, maxX);
        const y = clamp(Math.round(center.y - (frame.top + frame.bottom) / 2), minY, maxY);
        const xs = new Set([x, minX, maxX]), ys = new Set([y, minY, maxY]);
        for (const r of controls) {
            xs.add(clamp(Math.floor(r.left - frame.right), minX, maxX));
            xs.add(clamp(Math.ceil(r.right - frame.left), minX, maxX));
            ys.add(clamp(Math.floor(r.top - frame.bottom), minY, maxY));
            ys.add(clamp(Math.ceil(r.bottom - frame.top), minY, maxY));
        }
        const origins = [];
        for (const left of xs) for (const top of ys) origins.push({left, top, cost: Math.hypot(x - left, y - top)});
        for (const {left, top} of origins.sort((a, b) => a.cost - b.cost)) {
            const positions = offsets.map(p => ({x: p.x + left, y: p.y + top}));
            if (positions.every(p => !blocked(p) && !controls.some(r => overlaps(r, box(p, inset))))) return positions;
        }
        return null;
    }

    function fanPositions(group, viewport, markerSize, controls, spacing, occupied) {
        const count = group.members.length;
        const inset = markerSize / 2 + 5;
        const columnsThatFit = Math.floor((viewport.x - 2 * inset) / spacing) + 1;
        const rowsThatFit = Math.floor((viewport.y - 2 * inset) / spacing) + 1;
        if (columnsThatFit < 1 || rowsThatFit < 1 || count > columnsThatFit * rowsThatFit) return null;
        const radius = count === 2 ? spacing / 2 : spacing * Math.SQRT2 / (2 * Math.sin(Math.PI / count));
        const circle = group.members.map((_, index) => {
            const angle = 2 * Math.PI * index / count - (count === 2 ? Math.PI : Math.PI / 2);
            return {x: radius * Math.cos(angle), y: radius * Math.sin(angle)};
        });
        const layouts = [circle];
        const fewestColumns = Math.ceil(count / rowsThatFit);
        const mostColumns = Math.min(count, columnsThatFit);
        const balancedColumns = Math.min(mostColumns, Math.max(fewestColumns, Math.ceil(Math.sqrt(count))));
        for (const columns of new Set([balancedColumns, mostColumns, fewestColumns])) {
            layouts.push(group.members.map((_, index) => ({x: index % columns * spacing, y: Math.floor(index / columns) * spacing})));
        }
        const obstacles = [...occupied];
        const blocked = point => obstacles.some(other => markerPointsOverlap(point, other, spacing));
        for (const layout of layouts) {
            const positions = fitMarkerLayout(layout, group.center, viewport, inset, controls, blocked);
            if (positions) return positions;
        }
        return null;
    }

    function shortenMarkerLinks(members, positions) {
        // Swap destinations when their combined links become shorter. Keep equal-length assignments stable.
        const lengths = members.map(({point}, index) => distance(point, positions[index]));
        for (let pass = 0; pass < Math.min(8, members.length); pass++) {
            let changed = false;
            for (let i = 0; i < members.length; i++) {
                for (let j = i + 1; j < members.length; j++) {
                    const first = distance(members[i].point, positions[j]);
                    const second = distance(members[j].point, positions[i]);
                    if (first + second >= lengths[i] + lengths[j] - .1) continue;
                    [positions[i], positions[j]] = [positions[j], positions[i]];
                    [lengths[i], lengths[j]] = [first, second];
                    changed = true;
                }
            }
            if (!changed) break;
        }
    }

    function markerLayout(points, viewport, diameter, controls = []) {
        const spacing = Math.max(30, diameter + 8);
        const inset = diameter / 2 + 5;
        const visible = points.filter(({point}) => point.x >= -spacing && point.x <= viewport.x + spacing
            && point.y >= -spacing && point.y <= viewport.y + spacing);
        const groups = overlappingGroups(visible, spacing);
        const occupied = new Set(groups.map(group => group.anchor.point));
        const obstacles = [...controls];
        const displaced = new Map(), badges = [];
        for (const group of groups) {
            const {members, anchor} = group;
            if (members.length === 1) {
                obstacles.push(box(anchor.point, inset));
                continue;
            }
            occupied.delete(anchor.point);
            const positions = fanPositions(group, viewport, diameter, controls, spacing, occupied);
            if (positions) {
                shortenMarkerLinks(members, positions);
                members.forEach((member, index) => displaced.set(member.id, positions[index]));
                positions.forEach(point => occupied.add(point));
                obstacles.push(bounds([...positions, ...members.map(member => member.point)], inset));
                continue;
            }
            const blocked = p => [...occupied].some(other => markerPointsOverlap(p, other, 19 + inset));
            const origin = [{x: 0, y: 0}];
            const badge = fitMarkerLayout(origin, anchor.point, viewport, 19, controls, blocked)
                || fitMarkerLayout(origin, anchor.point, viewport, 15, controls, () => false);
            if (badge) {
                badges.push({members, center: badge[0]});
                occupied.add(badge[0]);
                obstacles.push(box(badge[0], 19));
            } else {
                // In a temporarily collapsed map leave the actual markers in place.
                occupied.add(anchor.point);
                obstacles.push(bounds(members.map(member => member.point), inset));
            }
        }
        return {displaced, badges, obstacles};
    }

    function labelPosition(anchor, viewport, width, height, obstacles) {
        if (anchor.x < 0 || anchor.y < 0 || anchor.x > viewport.x || anchor.y > viewport.y) return null;
        const x = width / 2 + 4, y = height / 2 + 4;
        if (2 * x > viewport.x || 2 * y > viewport.y) return null;
        const base = {x: clamp(anchor.x, x, viewport.x - x), y: clamp(anchor.y, y, viewport.y - y)};
        const candidates = [base];
        for (const r of obstacles) {
            candidates.push({x: base.x, y: r.top - y}, {x: base.x, y: r.bottom + y},
                {x: r.left - x, y: base.y}, {x: r.right + x, y: base.y});
        }
        for (const p of candidates.sort((a, b) => distance(a, anchor) - distance(b, anchor))) {
            const rect = box(p, x, y);
            if (rect.left < 0 || rect.top < 0 || rect.right > viewport.x || rect.bottom > viewport.y) continue;
            if (obstacles.some(r => overlaps(rect, r))) continue;
            obstacles.push(rect);
            return p;
        }
        return null;
    }

    function createOverlay(map, {onSelect, language, groupLabel = '%d overlapping positions'}) {
        const L = global.L;
        const numberFormat = new Intl.NumberFormat(language);
        const markers = new Map(), markerGroups = new Map();
        const zoneLabelPane = 'symcon-zone-labels';
        map.createPane(zoneLabelPane);
        const zones = L.featureGroup().addTo(map);
        const links = L.layerGroup().addTo(map);
        const markerLayer = L.layerGroup().addTo(map);
        let zoneGeometry = '', items = [], selected = null, zooming = false;
        let diameter = 22, emphasis = 0;

        function updateZones(rows) {
            const visible = rows.filter(zone => !zone.hidden && zone.visible !== false);
            const geometry = JSON.stringify(visible);
            if (geometry === zoneGeometry) return;
            zoneGeometry = geometry;
            zones.clearLayers();
            for (const zone of visible) {
                const color = colorCSS(zone.color);
                const circle = L.circle([zone.latitude, zone.longitude], {
                    radius: zone.radius, color: color || 'var(--map-accent)', fillOpacity: .12,
                    weight: 2, interactive: false, className: 'location-zone'
                });
                circle.bindTooltip(element('span', '', zone.name), {
                    permanent: true, direction: 'center', pane: zoneLabelPane, className: 'location-zone-label'
                }).addTo(zones);
                circle.bringToBack();
            }
        }

        function placeLabels(viewport, obstacles) {
            zones.eachLayer(zone => {
                const label = zone.getTooltip();
                const node = label.getElement();
                const anchor = map.latLngToContainerPoint(zone.getLatLng());
                const position = labelPosition(anchor, viewport, node.offsetWidth, node.offsetHeight, obstacles);
                node.style.visibility = position ? '' : 'hidden';
                if (position) {
                    const offset = L.point(position.x - anchor.x, position.y - anchor.y);
                    if (!offset.equals(label.options.offset)) {
                        label.options.offset = offset;
                        label.update();
                    }
                }
            });
        }

        // Keep the entire picker reachable even when the map cannot pan without
        // losing the selected location. Measure after Leaflet has wrapped the text.
        function placePopup(marker, popup) {
            const viewport = map.getSize();
            const anchor = map.latLngToContainerPoint(marker.getLatLng());
            const node = popup.getElement();
            const half = node.offsetWidth / 2 + 3;
            const bottom = node.offsetHeight + 3;
            const x = clamp(anchor.x, half, viewport.x - half);
            const y = clamp(anchor.y - 12, bottom, viewport.y - 3);
            popup.options.offset = L.point(x - anchor.x, y - anchor.y);
            popup.update();
        }

        function showMarkerGroup({members, center}, viewport) {
            const key = JSON.stringify(members.map(member => member.id));
            let entry = markerGroups.get(key);
            const location = map.containerPointToLatLng([center.x, center.y]);
            if (!entry) {
                const label = numberFormat.format(members.length);
                const icon = L.divIcon({className: 'location-marker-group', html: element('span', '', label),
                    iconSize: [30, 30], iconAnchor: [15, 15]});
                const marker = L.marker(location, {icon, autoPanOnFocus: false, zIndexOffset: 500}).addTo(markerLayer);
                const description = groupLabel.replace('%d', label);
                marker.getElement().setAttribute('aria-label', description);
                marker.getElement().setAttribute('aria-expanded', 'false');
                marker.getElement().title = description;
                marker.bindPopup(element('div', 'marker-group-list'), {className: 'marker-group-popup', maxWidth: 220, autoPan: false});
                marker.on('popupopen popupclose', event => {
                    const open = event.type === 'popupopen';
                    marker.getElement()?.setAttribute('aria-expanded', String(open));
                    if (open) {
                        placePopup(marker, event.popup);
                        event.popup.getElement()?.querySelector('.marker-group-list button')?.focus({preventScroll: true});
                    }
                });
                entry = {marker, labels: ''};
                markerGroups.set(key, entry);
            }
            const {marker} = entry;
            if (!marker.getLatLng().equals(location, 0)) marker.setLatLng(location);
            const popup = marker.getPopup();
            const maxHeight = Math.max(24, Math.min(180, viewport.y - 54));
            const labels = JSON.stringify(members.map(member => member.name));
            const maxWidth = Math.max(50, Math.min(220, viewport.x - 52));
            Object.assign(popup.options, {maxHeight, maxWidth, minWidth: Math.min(80, maxWidth)});
            if (entry.labels !== labels) {
                entry.labels = labels;
                const content = element('div', 'marker-group-list');
                for (const member of members) {
                    const button = element('button', '', member.name);
                    button.type = 'button';
                    button.addEventListener('click', () => {
                        marker.closePopup();
                        onSelect(member.id, true);
                        marker.getElement()?.focus({preventScroll: true});
                    });
                    content.append(button);
                }
                marker.setPopupContent(content);
            }
            if (marker.isPopupOpen()) placePopup(marker, popup);
            marker.getElement().dataset.selected = String(members.some(member => member.id === selected));
            return key;
        }

        function positionMarkers() {
            const viewport = map.getSize();
            const points = items.map(({id, name, location}) => ({
                id, name, location, point: map.latLngToContainerPoint(location)
            })).sort((a, b) => a.id.localeCompare(b.id));
            const size = diameter + (markers.has(selected) ? emphasis : 0);
            const layout = markerLayout(zooming ? [] : points, viewport, size, controlBounds(map, viewport));
            const grouped = new Set(), active = new Set();
            for (const badge of layout.badges) {
                active.add(showMarkerGroup(badge, viewport));
                badge.members.forEach(member => grouped.add(member.id));
            }
            for (const [key, {marker}] of markerGroups) {
                if (active.has(key)) continue;
                markerLayer.removeLayer(marker);
                markerGroups.delete(key);
            }
            links.clearLayers();
            for (const {id, location, point} of points) {
                const marker = markers.get(id);
                const target = layout.displaced.get(id);
                const spread = target && (point.x !== target.x || point.y !== target.y);
                const end = spread ? map.containerPointToLatLng([target.x, target.y]) : location;
                if (!marker.getLatLng().equals(end, 0)) marker.setLatLng(end);
                marker.getElement().hidden = grouped.has(id);
                if (spread) L.polyline([location, end], {
                    className: 'location-marker-link', weight: 1.5, interactive: false
                }).addTo(links);
            }
            if (!zooming) placeLabels(viewport, layout.obstacles);
        }

        function styleMarker(marker, item) {
            const active = selected === item.id;
            const size = diameter + (active ? emphasis : 0);
            const node = marker.getElement();
            node.dataset.kind = item.kind || '';
            node.dataset.stale = String(item.stale);
            node.dataset.selected = String(active);
            node.style.setProperty('--map-marker-size', size + 'px');
            node.style.setProperty('--map-marker-border', active && emphasis ? '4px' : '2px');
            node.style.width = node.style.height = size + 'px';
            node.style.marginLeft = node.style.marginTop = -size / 2 + 'px';
            if (item.defaultColor) node.style.setProperty('--default-marker-color', colorCSS(item.defaultColor));
            else node.style.removeProperty('--default-marker-color');
            applyMarkerColor(node, item.color);
            decorateMarker(node, item);
            node.setAttribute('aria-label', item.name);
            node.setAttribute('aria-pressed', String(active));
            node.title = item.title || item.name;
            marker.setZIndexOffset(active ? 1000 : 0);
        }

        function select(id) {
            if (id === selected) return;
            const previous = selected;
            selected = id;
            for (const item of items) {
                if (item.id === previous || item.id === id) styleMarker(markers.get(item.id), item);
            }
            positionMarkers();
        }

        function update(rows, circles, options) {
            items = rows;
            diameter = options.diameter;
            emphasis = options.emphasis || 0;
            selected = options.selected;
            map.getContainer().dataset.staleMarkerBorder = options.border;
            updateZones(circles || []);
            const active = new Set();
            for (const item of items) {
                const {id, location, popup} = item;
                active.add(id);
                let marker = markers.get(id);
                if (!marker) {
                    const icon = L.divIcon({className: 'location-marker', iconSize: [diameter, diameter],
                        html: '<span class="symbol" aria-hidden="true"></span>'});
                    marker = L.marker(location, {icon, autoPanOnFocus: false}).addTo(markerLayer);
                    if (popup) marker.bindPopup(popup, {autoPan: false});
                    marker.on('click', () => onSelect(id, false));
                    markers.set(id, marker);
                } else if (popup) marker.setPopupContent(popup);
                styleMarker(marker, item);
            }
            for (const [id, marker] of markers) {
                if (active.has(id)) continue;
                markerLayer.removeLayer(marker);
                markers.delete(id);
            }
            positionMarkers();
        }

        map.on('zoomstart', () => {
            zooming = true;
            map.getPane(zoneLabelPane).style.visibility = 'hidden';
            positionMarkers();
        });
        map.on('zoomend', () => {
            zooming = false;
            map.getPane(zoneLabelPane).style.visibility = '';
            positionMarkers();
        });
        map.on('moveend resize', positionMarkers);
        if (global.ResizeObserver) {
            const observer = new global.ResizeObserver(positionMarkers);
            map.getContainer().querySelectorAll('.leaflet-control').forEach(node => observer.observe(node));
            map.on('unload', () => observer.disconnect());
        }
        return {update, select, markers, zones};
    }

    const api = {createOverlay, applyMarkerColor, markerLayout, labelPosition};
    if (typeof module !== 'undefined' && module.exports) module.exports = api;
    global.SymconMapMarkers = api;
}(typeof window === 'undefined' ? globalThis : window));
