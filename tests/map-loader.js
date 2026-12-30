'use strict';

const assert = require('node:assert/strict');
const {pageURL, start} = require('../libs/visualization/ipsview-page.js');
const token = 'b'.repeat(64);
const configuration = {url: 'https://symcon.example.invalid/hook/map/page', token, title: 'WoIst', error: 'Configure server URL.'};
const opaque = {protocol: 'data:', origin: 'null'};
assert.equal(pageURL(configuration, opaque), configuration.url + '#token=' + token);
const scoped = {...configuration, forwardViewID: true};
assert.equal(pageURL(scoped, {...opaque, search: '?viewID=12345&other=private'}), configuration.url + '#token=' + token + '&view=12345');
assert.equal(pageURL(scoped, {...opaque, search: '?viewID=bad'}), configuration.url + '#token=' + token);
const location = {protocol: 'https:', origin: 'https://symcon.example.invalid'};
assert.equal(pageURL({...configuration, url: '/hook/map/page'}, location), configuration.url + '#token=' + token);
for (const url of ['/hook/map/page', '//foreign.example.invalid/page', 'javascript:alert(1)', 'https://user:pass@example.invalid/page', 'https://example.invalid/page?token=secret', 'https://example.invalid/page#other']) {
    assert.equal(pageURL({...configuration, url}, opaque), null, 'Ambiguous origins and credential-bearing URLs cannot launch a frame.');
}
assert.equal(pageURL({...configuration, url: '/\\foreign.example.invalid/page'}, location), null);
assert.equal(pageURL({...configuration, token: ''}, location), null);
const frame = {hidden: true};
const message = {hidden: true};
const elements = {'ipsview-page': frame, 'ipsview-page-error': message, 'ipsview-page-config': {textContent: JSON.stringify(configuration)}};
const environment = {location: opaque, document: {getElementById(id) { return elements[id]; }}};
start(environment);
assert.equal(frame.src, configuration.url + '#token=' + token, 'The real map is navigated over HTTP(S), never placed in srcdoc/data HTML.');
assert.equal(frame.hidden, false);
assert.equal(message.hidden, true);
assert.equal(frame.title, 'WoIst');
elements['ipsview-page-config'].textContent = JSON.stringify({...configuration, url: '/hook/map/page'});
start(environment);
assert.equal(message.textContent, configuration.error);
assert.equal(message.hidden, false, 'Missing server origin produces an actionable message.');
console.log('Library HTTP page loader contracts passed.');

const relative = {...configuration, url: '/hook/map/page'};
assert.equal(pageURL(relative, opaque, {location: opaque, document: {referrer: location.origin + '/#view'}}), configuration.url + '#token=' + token);
assert.equal(pageURL(relative, opaque, {location: {...opaque, ancestorOrigins: [location.origin]}}), configuration.url + '#token=' + token);
assert.equal(pageURL(configuration, opaque, {location: opaque, document: {referrer: 'https://other.invalid/'}}), configuration.url + '#token=' + token, 'Explicit configuration takes precedence over inferred origins.');
elements['ipsview-page-config'].textContent = JSON.stringify(relative);
message.hidden = true;
start({...environment, document: {...environment.document, referrer: location.origin + '/#view'}});
assert.equal(frame.src, configuration.url + '#token=' + token, 'An embedded data document must launch from its HTTP referrer without a configured URL.');
assert.equal(message.hidden, true);
