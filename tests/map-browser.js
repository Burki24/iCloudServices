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
    async filter(frame, mode, state) {
        const tile = mode === 'tile';
        const status = frame.locator(tile ? '#status-filter' : '#status-buttons');
        const position = frame.locator('#position-filter');
        const sort = frame.locator('#sort');
        const choose = async value => {
            if (tile) return status.selectOption({value});
            await status.locator('button[value="' + value + '"]').click();
            assert.equal(await status.locator('[aria-pressed="true"]').getAttribute('value'), value);
        };
        assert.ok(await frame.locator('#woist-devices > h2 + #filters > #sort').isVisible());
        assert.ok(await status.isVisible() && await position.isVisible());
        assert.ok(await frame.locator(tile ? '#status-buttons' : '#status-filter').isHidden());
        const choices = status.locator(tile ? 'option' : 'button');
        assert.deepEqual(await choices.evaluateAll(items => items.map(item => item.value)), ['all', 'online', 'offline']);
        assert.ok(['All', 'Alle'].includes(await choices.first().innerText()));
        if (tile) {
            assert.ok(await choices.first().evaluate(item => {
                const style = getComputedStyle(item);
                return style.backgroundColor !== 'rgba(0, 0, 0, 0)' && style.color !== style.backgroundColor;
            }), 'Native menu options must specify contrasting foreground and background colors');
        }
        await sort.click();
        await choose('offline');
        assert.ok(await sort.isVisible(), 'A filtered list must still allow leaving sort mode');
        await sort.click();
        assert.ok(await sort.isHidden());
        await choose('online');
        if (tile) {
            const design = changes => frame.evaluate(([snapshot, changes]) => {
                Object.assign(snapshot.options.design, changes);
                window.handleMessage(snapshot);
            }, [state, changes]);
            await design({showDevices: false});
            assert.ok(await frame.locator('.toolbar #status-filter').isVisible() && await sort.isHidden());
            assert.equal(await status.inputValue(), 'online');
            await design({showControls: false});
            assert.ok(await status.isHidden() && await position.isHidden() && await sort.isVisible());
            await design({});
            assert.ok(await frame.locator('#woist-devices #status-filter').isVisible());
        }
        for (const [online, fix, name] of [
            ['online', 'stale', 'Test 01'],
            ['online', 'noLocation', 'Test 02'],
            ['offline', 'current', 'Test 03']
        ]) {
            await choose(online);
            await position.selectOption({value: fix});
            assert.equal(await frame.locator('.device').count(), 1);
            assert.ok((await frame.locator('.device-name').innerText()).includes(name));
        }
        await choose('all');
        await position.selectOption({value: 'all'});
    }
};

module.exports = visit => run(adapter, visit);
if (require.main === module) module.exports().catch(error => { console.error(error); process.exitCode = 1; });
