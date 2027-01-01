'use strict';

// Optional integration test. Provide Playwright and a sibling Symcon_ModuleHelper checkout.
const assert = require('node:assert/strict');
const path = require('node:path');
const helper = process.env.SYMCON_MODULE_HELPER || path.resolve(__dirname, '../../Symcon_ModuleHelper');
const run = require(path.join(helper, 'tests/map-browser.js'));

const design = process.argv.includes('--design');
const toolkit = design || process.argv.includes('--toolkit');

async function checkToolkit(frame, tile) {
    const border = selector => frame.locator(selector).first().evaluate(node => getComputedStyle(node).borderInlineStartColor);
    const protectedStyle = !tile && await frame.evaluate(() => matchMedia('(prefers-color-scheme: dark)').matches);
    const current = '.device:not(.stale):not(.unlocated)';
    const pin = () => frame.locator('.location-marker[data-stale="false"] .symbol').first().evaluate(node => getComputedStyle(node).backgroundColor);
    assert.equal(await pin(), protectedStyle ? 'rgb(22, 141, 128)' : 'rgb(18, 86, 188)');
    assert.equal(await border(current), protectedStyle ? 'rgb(22, 141, 128)' : 'rgb(18, 86, 188)');
    assert.equal(await border('.device.stale'), 'rgb(255, 238, 17)', 'A personal marker color has priority.');
    if (protectedStyle) return;
    assert.equal(await border('.device.unlocated'), 'rgb(144, 145, 146)');
    assert.equal(await border(tile ? '#status-filter' : '#status-buttons [aria-pressed="true"]'), 'rgb(85, 68, 51)');
    if (design) {
        await frame.locator(current).first().click();
        const selected = frame.locator('.device[aria-pressed="true"]').first();
        const colors = await selected.evaluate(node => {
            const style = getComputedStyle(node);
            return [style.outlineColor, style.backgroundColor, style.color];
        });
        const dark = await frame.evaluate(() => matchMedia('(prefers-color-scheme: dark)').matches);
        const background = tile ? (dark ? 'rgb(0, 37, 31)' : 'rgb(209, 246, 240)') : 'rgb(0, 205, 171)';
        assert.deepEqual(colors, ['rgb(0, 205, 171)', background, dark ? 'rgb(255, 255, 255)' : 'rgb(0, 0, 0)']);
        await frame.locator('#fit').click();
    }
    if (tile) {
        const change = colors => frame.evaluate(value => window.handleMessage({type: 'visu-toolkit-status', colors: value}), colors);
        await frame.locator(current).first().click();
        const accuracy = frame.locator('path[fill-opacity="0.08"]').first();
        assert.equal(await accuracy.getAttribute('stroke'), '#1256BC');
        await change({'--visu-toolkit-blue': '#000102'});
        assert.equal(await pin(), 'rgb(0, 1, 2)');
        assert.equal(await accuracy.getAttribute('stroke'), '#000102');
        assert.equal(await border(current), 'rgb(0, 1, 2)');
        await change({});
        assert.equal(await pin(), 'rgb(22, 141, 128)');
        await frame.locator('#fit').click();
        assert.equal(await border(current), 'rgb(22, 141, 128)');
    }
}

const adapter = {
    root: path.resolve(__dirname, '..'),
    php: ['tests/map-browser.php', ...(toolkit ? ['--toolkit'] : []), ...(design ? ['--design'] : [])],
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
        if (toolkit) await checkToolkit(frame, tile);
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
        await position.selectOption({value: 'current'});
        assert.ok(await sort.isVisible(), 'A filtered list must still allow leaving sort mode');
        await sort.click();
        assert.ok(await sort.isVisible(), 'The shared alphabetical reset must remain reachable with one visible device.');
        await position.selectOption({value: 'all'});
        for (const [value, first, second, count] of [['offline', 'Test 03', 'Test 05', 2], ['online', 'Test 00', 'Test 01', 25]]) {
            await choose(value);
            await sort.click();
            await frame.locator('[data-order-control="down"]').first().click();
            await frame.waitForFunction(name => document.querySelector('.device-name')?.textContent.includes(name), second);
            await frame.locator('#reset-order').click();
            await frame.waitForFunction(name => document.querySelector('.device-name')?.textContent.includes(name), first);
            assert.equal(await frame.locator('.device').count(), count, 'Alphabetical reset must preserve the ' + value + ' filter.');
            await sort.click();
        }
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
        // Recreate the full output including the IPSView loader, as when returning to the page.
        const page = frame.page();
        await page.evaluate(() => {
            const copy = document.createElement('iframe');
            copy.id = 'returning-view';
            copy.src = '/output';
            document.body.appendChild(copy);
        });
        const outer = page.frameLocator('#returning-view');
        const returned = tile ? outer : outer.frameLocator('#ipsview-page');
        try {
            await returned.locator('.device-name').first().waitFor();
            assert.equal(await returned.locator('#position-filter').inputValue(), 'current');
            assert.equal(tile ? await returned.locator('#status-filter').inputValue()
                : await returned.locator('#status-buttons [aria-pressed="true"]').getAttribute('value'), 'offline');
            assert.equal(await returned.locator('.device').count(), 1);
            assert.ok((await returned.locator('.device-name').innerText()).includes('Test 03'));
        } finally {
            await page.locator('#returning-view').evaluate(node => node.remove());
        }
        await choose('all');
        await position.selectOption({value: 'all'});
    }
};

module.exports = visit => run(adapter, visit);
if (require.main === module) module.exports().catch(error => { console.error(error); process.exitCode = 1; });
