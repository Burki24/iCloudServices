'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

class Element {
    constructor(tag = 'div') {
        this.tagName = tag; this.children = []; this.dataset = {}; this.attrs = {}; this.events = {};
        this.style = {setProperty(name, value) { this[name] = value; }};
        this.scrollTop = 0; this.scrollLeft = 0; this.textContent = ''; this.hidden = false;
    }
    set innerHTML(_) {
        this.parts = {};
        for (const name of ['avatar', 'copy', 'name', 'status', 'presence-label', 'detail', 'reason']) this.parts[name] = new Element();
    }
    querySelector(selector) { return this.parts[selector.slice(1)]; }
    addEventListener(name, fn) { this.events[name] = fn; }
    setAttribute(name, value) { this.attrs[name] = value; }
    appendChild(child) { return this.insertBefore(child, null); }
    insertBefore(child, before) {
        child.remove();
        const index = before ? this.children.indexOf(before) : this.children.length;
        this.children.splice(index, 0, child); child.parentElement = this; return child;
    }
    replaceChildren() { this.children = []; }
    remove() {
        if (this.parentElement) this.parentElement.children.splice(this.parentElement.children.indexOf(this), 1);
        this.parentElement = null;
    }
    get previousElementSibling() { return this.parentElement?.children[this.parentElement.children.indexOf(this) - 1] || null; }
    get nextElementSibling() { return this.parentElement?.children[this.parentElement.children.indexOf(this) + 1] || null; }
    get firstElementChild() { return this.children[0] || null; }
}
const source = fs.readFileSync(require('node:path').join(__dirname, '../iCloud Presence/visualization/app.js'), 'utf8');
const sample = {
    state: {title: 'Presence', summary: {label: 'Present', tone: 'positive', detail: '1 present'}, members: [
        {id: 'alpha', name: '<script>unsafe</script>', zone: 'Home', status: 'Present · Home', presenceLabel: 'Present', tone: 'positive',
            detail: 'Distance to reference zone: 14.0 km · Stay: 0:02:09',
            detailLines: [{label: 'Distance to reference zone', value: '14.0 km'}, {label: 'Stay', value: '0:02:09'}], image: ''},
        {id: 'beta', name: 'Second', zone: 'Unknown', status: 'Unknown', presenceLabel: 'Unknown', tone: 'unknown', reason: 'Inaccurate', image: 'https://example.invalid/image'}
    ]},
    options: {design: {photos: true, details: true, fontSize: '14px', spacing: 10}, tileHeaderInset: 58, empty: 'Empty', connectionError: 'Retry', transport: null}
};
function harness(transport, fragment, variant = 'Widget') {
    const nodes = Object.fromEntries(['widget-bootstrap', 'status-widget', 'widget-content', 'members', 'summary-label', 'summary-value', 'summary-detail', 'summary', 'empty', 'widget-theme', 'connection'].map(id => [id, new Element()]));
    nodes.connection.hidden = true;
    const input = structuredClone(sample);
    input.options.variant = variant;
    if (transport) input.options.transport = {url: '/hook/test', token: 'synthetic-token'};
    if (fragment !== undefined) Object.assign(input.options.transport, {token: '', fragmentToken: true});
    nodes['widget-bootstrap'].textContent = JSON.stringify(input);
    const tasks = new Map(); let seq = 0;
    const documentElement = new Element('html');
    documentElement.classList = {contains: name => transport && name === 'ipsview-mode'};
    const window = {document: {getElementById: id => nodes[id], createElement: tag => new Element(tag), documentElement}, events: {},
        addEventListener(name, fn) { this.events[name] = fn; },
        setTimeout(fn, ms) { tasks.set(++seq, {fn, ms}); return seq; }, clearTimeout(id) { tasks.delete(id); },
        SymconHTTPOrigin: {resolve: () => 'http://symcon.example.invalid'}, fetch: async () => { throw new Error('offline'); },
        location: {hash: '#token=' + (fragment || ''), pathname: '/hook/test/page', search: ''},
        history: {replaceState(_state, _title, url) { this.url = url; }}
    };
    Object.defineProperty(window, 'sessionStorage', {get() { throw new Error('Variant selection must not read old session preferences.'); }});
    vm.runInNewContext(source, {window, URL, URLSearchParams, AbortController, console});
    return {window, nodes, tasks};
}
async function settle() { for (let i = 0; i < 12; i++) await Promise.resolve(); }
(async () => {
    const {window, nodes} = harness(false);
    const list = nodes.members;
    const viewport = nodes['widget-content'];
    const first = list.children[0];
    assert.equal(first.parts.name.textContent, '<script>unsafe</script>', 'Names remain text.');
    assert.equal(first.parts['presence-label'].textContent, 'Present');
    assert.equal(first.dataset.tone, 'positive');
    assert.equal(first.parts.status.textContent, 'Present · Home');
    const detailLines = first.parts.detail.children;
    assert.equal(detailLines.length, 2, 'Distance and stay are separate lines in the native tile.');
    assert.equal(detailLines[0].children[0].textContent, '14.0 km');
    assert.equal(detailLines[1].children[0].textContent, '0:02:09');
    assert.equal(list.children[1].parts['presence-label'].textContent, 'Unknown');
    assert.equal(list.children[1].parts.avatar.children.length, 0, 'Remote images are never loaded.');
    assert.equal(nodes.summary.hidden, false, 'Legacy payloads show the summary.');
    first.events.click(); viewport.scrollTop = 170; viewport.scrollLeft = 9;
    const next = structuredClone(sample); next.state.members[0].status = 'Absent · Work'; next.state.members[0].presenceLabel = 'Absent';
    next.state.members[0].tone = 'neutral';
    next.options.design.showSummary = false;
    next.state.members[0].image = 'data:image/gif;base64,R0lGODlhAQABAIAAAAUEBAAAACwAAAAAAQABAAACAkQBADs=';
    window.handleMessage(JSON.stringify(next));
    assert.equal(list.children[0], first, 'Live updates preserve row identity and focus.');
    assert.equal(first.attrs['aria-pressed'], 'true');
    assert.equal(first.parts.status.textContent, 'Absent · Work');
    assert.equal(first.parts['presence-label'].textContent, 'Absent');
    assert.equal(first.dataset.tone, 'neutral', 'The existing member changes tone on departure.');
    assert.equal(first.dataset.hasPresenceLabel, 'true');
    assert.equal(first.parts.avatar.children[0].src, next.state.members[0].image, 'Uploaded raster pictures render through the existing safe avatar path.');
    assert.equal(nodes.summary.hidden, true, 'The designer can hide the complete summary.');
    assert.equal(viewport.scrollTop, 170); assert.equal(viewport.scrollLeft, 9);
    window.handleMessage('{invalid'); window.handleMessage({state: {}, options: {}});
    assert.equal(list.children[0], first, 'Malformed SDK messages keep the last usable view.');
    next.state.members.reverse(); next.options.design.photos = false; next.options.design.details = false; next.options.design.showSummary = true;
    window.handleMessage(next);
    assert.equal(list.children[1], first, 'Reordering retains selection by ID.');
    assert.equal(first.parts.avatar.hidden, true); assert.equal(first.parts.detail.hidden, true);
    assert.equal(nodes.summary.hidden, false, 'The designer can restore the summary.');
    delete next.state.members.find(member => member.id === 'alpha').presenceLabel;
    delete next.state.members.find(member => member.id === 'alpha').detailLines;
    next.options.design.details = true;
    window.handleMessage(next);
    assert.equal(first.dataset.hasPresenceLabel, 'false', 'Legacy rows retain their ordinary text at every tile height.');
    assert.equal(first.parts.detail.textContent, sample.state.members[0].detail, 'Older payloads retain readable details.');
    next.state.members = []; window.handleMessage(next);
    assert.equal(list.children.length, 0); assert.equal(nodes.empty.hidden, false);

    const web = harness(true); await settle();
    assert.equal(web.nodes.connection.hidden, false, 'Network errors are visible.');
    const row = web.nodes.members.children[0]; row.events.click(); web.nodes['widget-content'].scrollTop = 90;
    assert.equal(row.parts.detail.textContent, sample.state.members[0].detail, 'IPSView keeps its existing detail format.');
    let request;
    web.window.fetch = async (url, options) => { request = {url, options}; return {ok: true, json: async () => sample}; };
    let retry = [...web.tasks.values()].find(task => task.ms === 5000); assert.ok(retry);
    retry.fn(); await settle();
    assert.equal(request.url, 'http://symcon.example.invalid/hook/test');
    assert.equal(request.options.headers['X-Status-Widget-Token'], 'synthetic-token');
    assert.equal(request.options.credentials, 'omit');
    assert.equal(web.nodes.connection.hidden, true, 'Polling recovers without a document reload.');
    assert.equal(web.nodes.members.children[0], row); assert.equal(row.attrs['aria-pressed'], 'true'); assert.equal(web.nodes['widget-content'].scrollTop, 90);
    web.window.events.pagehide(); await settle();
    const pending = web.tasks.size;
    web.window.events.pageshow({persisted: true}); await settle();
    assert.equal(web.tasks.size, pending + 1, 'Returning from back-forward cache starts one polling cycle.');
    const secret = 'b'.repeat(64);
    const framed = harness(true, secret); await settle();
    assert.equal(framed.window.history.url, '/hook/test/page', 'The frame removes the fragment before polling.');
    const selected = framed.nodes.members.children[1]; selected.events.click(); framed.nodes['widget-content'].scrollTop = 73;
    framed.window.fetch = async (url, options) => {
        assert.equal(url, 'http://symcon.example.invalid/hook/test', 'HTTP page polling stays on its own origin, avoiding an opaque-origin preflight.');
        assert.equal(options.headers['X-Status-Widget-Token'], secret);
        return {ok: true, json: async () => ({...sample, state: {...sample.state, members: sample.state.members.map(m => ({...m, status: 'Changed'}))}})};
    };
    [...framed.tasks.values()].find(task => task.ms === 5000).fn(); await settle();
    assert.equal(framed.nodes.connection.hidden, true);
    assert.equal(selected.attrs['aria-pressed'], 'true'); assert.equal(framed.nodes['widget-content'].scrollTop, 73);
    assert.equal(selected.parts.status.textContent, 'Changed', 'The same selected row receives the HTTP update.');
    const invalid = harness(true, 'invalid'); await settle();
    assert.equal(invalid.nodes.connection.hidden, false, 'Malformed/missing fragment tokens fail closed.');
    const compact = harness(false, undefined, 'WidgetCompact');
    const compactList = compact.nodes.members;
    const compactRow = compactList.children[0];
    assert.equal(compact.nodes['status-widget'].dataset.variant, 'compact');
    assert.equal(compactRow.parts.status.textContent, 'Home', 'Compact devices show the zone without redundant presence labels.');
    assert.equal(compactRow.parts.detail.textContent, ''); assert.equal(compactRow.parts.detail.hidden, true);
    assert.equal(compactList.children[1].parts.reason.textContent, ''); assert.equal(compactList.children[1].parts.reason.hidden, true);
    assert.equal(compactList.children[1].parts.status.textContent, 'Unknown', 'Unknown must remain visible even without diagnostic details.');
    assert.equal(compact.nodes['summary-detail'].hidden, true, 'Compact aggregate uses a single heading row.');
    const compactViewport = compact.nodes['widget-content'];
    compactRow.events.click(); compactViewport.scrollTop = 81; compactViewport.scrollLeft = 4;
    const compactUpdate = structuredClone(sample); compactUpdate.options.variant = 'WidgetCompact'; compactUpdate.state.members[0].zone = 'Work';
    compact.window.handleMessage(compactUpdate);
    assert.equal(compactList.children[0], compactRow); assert.equal(compactRow.parts.status.textContent, 'Work');
    assert.equal(compactRow.attrs['aria-pressed'], 'true'); assert.equal(compactViewport.scrollTop, 81); assert.equal(compactViewport.scrollLeft, 4);
    compactUpdate.options.variant = 'Widget';
    compact.window.handleMessage(compactUpdate);
    assert.equal(compact.nodes['status-widget'].dataset.variant, 'normal', 'Designer changes control the native variant without a local override.');
    assert.equal(compactList.children[0], compactRow); assert.equal(compactRow.attrs['aria-pressed'], 'true');
    assert.equal(compactViewport.scrollTop, 81); assert.equal(compactViewport.scrollLeft, 4);
    compact.window.handleMessage({options: {variant: 'WidgetPictures'}, state: {members: [
        {id: 'alpha', tone: 'positive', presenceLabel: 'Present', image: ''},
        {id: 'beta', tone: 'unknown', image: 'data:image/png;base64,AAAA'}
    ]}});
    assert.equal(compact.nodes['summary'].hidden, true);
    assert.equal(compactList.children[0].parts.copy.hidden, true);
    assert.equal(compactList.children[0].parts.avatar.dataset.placeholder, 'true');
    assert.equal(compactList.children[1].parts.avatar.children.length, 1);
    const pictures = {options: {variant: 'WidgetPictures', design: {autoSize: true, pictureSize: 96, ringWidth: 7, spacing: 10}},
        state: {members: Array.from({length: 4}, (_, i) => ({id: String(i), tone: 'positive'}))}};
    compactViewport.offsetWidth = 210;
    compactViewport.offsetHeight = 210;
    compact.window.handleMessage(pictures);
    const diameter = () => compactList.style['--picture-diameter'];
    assert.equal(diameter(), '100px', 'Four pictures fit in two centered rows.');
    assert.equal(compactList.style['--picture-ring'], '7px');
    compactViewport.offsetWidth = 510;
    compactViewport.offsetHeight = 120;
    compact.window.events.resize();
    assert.equal(diameter(), '120px', 'A flat widget uses one row and grows past the manual setting.');
    pictures.state.members.pop();
    compactViewport.offsetHeight = 200;
    compact.window.handleMessage(pictures);
    assert.equal(diameter(), '163px', 'Count changes recalculate the best fit with exact gaps.');
    pictures.options.design.spacing = 0;
    compact.window.handleMessage(pictures);
    assert.equal(diameter(), '170px');
    compactViewport.offsetWidth = 2000;
    compactViewport.offsetHeight = 800;
    compact.window.events.resize();
    assert.equal(diameter(), '256px');
    compactViewport.offsetWidth = 60;
    compactViewport.offsetHeight = 25;
    compact.window.events.resize();
    assert.equal(diameter(), '24px', 'Use scrolling below the minimum diameter.');
    pictures.options.design.autoSize = false;
    compact.window.handleMessage(pictures);
    assert.equal(diameter(), '96px', 'Manual sizing bypasses automatic fitting.');
    compact.window.handleMessage(compactUpdate);
    assert.equal(compactList.children[0].parts.copy.hidden, false);
    console.log('Status widget SDK updates, keyed rows, selection, scroll, images and polling recovery passed.');
})().catch(error => { console.error(error); process.exitCode = 1; });
