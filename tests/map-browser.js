'use strict';

// Optional integration test. Provide Playwright and a sibling Symcon_ModuleHelper checkout.
const assert = require('node:assert/strict');
const path = require('node:path');
const helper = process.env.SYMCON_MODULE_HELPER || path.resolve(__dirname, '../../Symcon_ModuleHelper');
const run = require(path.join(helper, 'tests/map-browser.js'));

const adapter = {
    root: path.resolve(__dirname, '..'),
    php: ['tests/map-browser.php'],
    tokenHeader: 'x-woist-token', stateSuffix: '', orderAction: 'ChangeDeviceOrder',
    row: '.device', sort: '#sort',
    items: envelope => envelope.state.devices,
    order(envelope, operation, move) {
        const devices = this.items(envelope);
        envelope.state.devices = operation.reset
            ? devices.sort((a, b) => a.name.localeCompare(b.name))
            : move(devices, operation.device, operation.before, item => item.orderKey);
        return envelope;
    },
    async filter(frame) {
        const status = frame.locator('#status-filter');
        const position = frame.locator('#position-filter');
        for (const [online, fix, name] of [
            ['online', 'stale', 'Test 01'],
            ['online', 'noLocation', 'Test 02'],
            ['offline', 'current', 'Test 03']
        ]) {
            await status.selectOption({value: online});
            await position.selectOption({value: fix});
            assert.equal(await frame.locator('.device').count(), 1);
            assert.ok((await frame.locator('.device-name').innerText()).includes(name));
        }
        await status.selectOption({value: 'all'});
        await position.selectOption({value: 'all'});
    }
};

module.exports = visit => run(adapter, visit);
if (require.main === module) module.exports().catch(error => { console.error(error); process.exitCode = 1; });
