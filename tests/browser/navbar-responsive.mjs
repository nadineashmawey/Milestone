// Run against a local seeded app with Vite running. CHROME_PATH can override Chrome's location.
import { spawn } from 'node:child_process';
import { mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import assert from 'node:assert/strict';

const base = process.env.APP_URL || 'http://127.0.0.1:8000';
const chrome = process.env.CHROME_PATH || 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
const profile = await mkdtemp(join(tmpdir(), 'milestone-navbar-'));
const browser = spawn(chrome, ['--headless=new', '--disable-gpu', '--no-first-run', '--remote-debugging-port=0', `--user-data-dir=${profile}`, 'about:blank']);
const delay = ms => new Promise(resolve => setTimeout(resolve, ms));
let socket;
try {
    const endpoint = await new Promise((resolve, reject) => {
        let output = '';
        browser.on('error', reject);
        browser.stderr.on('data', data => {
            output += data;
            const match = output.match(/DevTools listening on (ws:\/\/[^/]+)/);
            if (match) resolve(match[1].replace('ws:', 'http:'));
        });
        browser.on('exit', code => reject(new Error(`Chrome exited: ${code}`)));
    });
    const pages = await (await fetch(`${endpoint}/json/list`)).json();
    socket = new WebSocket(pages.find(page => page.type === 'page').webSocketDebuggerUrl);
    await new Promise((resolve, reject) => { socket.onopen = resolve; socket.onerror = reject; });
    let sequence = 0;
    const pending = new Map();
    socket.onmessage = event => {
        const message = JSON.parse(event.data);
        if (!pending.has(message.id)) return;
        const { resolve, reject } = pending.get(message.id);
        pending.delete(message.id);
        message.error ? reject(new Error(message.error.message)) : resolve(message.result);
    };
    const send = (method, params = {}) => new Promise((resolve, reject) => {
        const id = ++sequence;
        pending.set(id, { resolve, reject });
        socket.send(JSON.stringify({ id, method, params }));
    });
    const evaluate = async expression => {
        const result = await send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
        if (result.exceptionDetails) throw new Error(result.exceptionDetails.text);
        return result.result.value;
    };
    const waitFor = async expression => {
        for (let i = 0; i < 100; i++) {
            if (await evaluate(expression).catch(() => false)) return;
            await delay(100);
        }
        throw new Error(`Timed out waiting for ${expression}`);
    };
    const navigate = async path => {
        await send('Page.navigate', { url: base + path });
        await waitFor(`location.pathname === ${JSON.stringify(path)} && document.readyState === 'complete'`);
    };
    await send('Page.enable');
    for (const [role, email, labels] of [
        ['professor', 'professor@demo.milestone.test', ['Dashboard', 'Courses', 'My projects', 'Teams', 'Submissions', 'Calendar', 'Extensions', 'Risk Radar', 'Reports']],
        ['admin', 'admin@demo.milestone.test', ['Dashboard', 'Users', 'Imports', 'Courses & terms', 'Project records', 'Announcements', 'Audit log', 'System']],
        ['student', 'student@demo.milestone.test', ['Dashboard', 'My projects', 'Tasks', 'Milestones', 'Team', 'Calendar', 'Assistant']],
        ['ta', 'ta@demo.milestone.test', ['Dashboard', 'Reviews', 'Issues', 'Assignments', 'Calendar']],
    ]) {
        await send('Network.clearBrowserCookies');
        await navigate('/sign-in');
        const destination = await evaluate(`(async () => {
            const form = [...document.forms].find(f => f.querySelector('input[name=email]')?.value === ${JSON.stringify(email)});
            if (!form) throw Error('Demo login form unavailable');
            const response = await fetch(form.action, { method: 'POST', body: new FormData(form) });
            return new URL(response.url).pathname;
        })()`);
        assert.notEqual(destination, '/sign-in', `${role} login failed`);
        await navigate(destination);
        await waitFor("document.querySelector('[data-navbar-role]') && document.readyState === 'complete'");
        for (const width of [1920, 1440, 1280, 1024, 768, 375]) {
            await send('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: false });
            await delay(200);
            const state = await evaluate(`(() => {
                const bar = document.querySelector('[data-navbar-role]');
                const nav = bar.querySelector('.ms-navbar__nav');
                const items = [...nav.querySelector('.ms-navbar__list').children];
                const more = nav.querySelector('.ms-navbar__more');
                return {
                    labels: items.map(i => i.querySelector('[data-label]')?.dataset.label),
                    pageWidth: document.documentElement.scrollWidth, viewport: innerWidth,
                    navWidth: nav.clientWidth, navRight: nav.getBoundingClientRect().right,
                    moreRight: more.hidden ? 0 : more.getBoundingClientRect().right,
                    activeHidden: items.some(i => i.hidden && i.querySelector('[aria-current=page]')),
                    overflow: items.filter(i => i.hidden).length, moreHidden: more.hidden,
                    tools: [...bar.querySelectorAll('.ms-navbar__actions > [data-global-search-open], .ms-navbar__actions > [data-navbar-theme], .ms-navbar__actions > a[title=Help], .ms-navbar__avatar-button, .ms-navbar__bell')].map(e => ({ visible: e.getBoundingClientRect().width > 0, right: e.getBoundingClientRect().right }))
                };
            })()`);
            assert.deepEqual(state.labels, labels, `${role} ${width}: missing links`);
            assert.ok(state.pageWidth <= state.viewport, `${role} ${width}: page overflows`);
            assert.ok(!state.activeHidden, `${role} ${width}: active page hidden`);
            assert.ok(state.moreRight <= width && state.navRight <= width, `${role} ${width}: nav clipped`);
            assert.equal(state.tools.length, 5);
            assert.ok(state.tools.every(tool => tool.visible && tool.right <= width), `${role} ${width}: tools clipped`);
            if (!state.moreHidden) {
                await evaluate("document.querySelector('.ms-navbar__more-button').click()");
                assert.equal(await evaluate("document.querySelector('.ms-navbar__more-button').getAttribute('aria-expanded')"), 'true');
                await evaluate("document.querySelector('.ms-navbar__more-button').dispatchEvent(new KeyboardEvent('keydown', {key:'ArrowDown', bubbles:true}))");
                assert.ok(await evaluate("document.activeElement.closest('.ms-navbar__more-list') !== null"));
                await evaluate("document.activeElement.dispatchEvent(new KeyboardEvent('keydown', {key:'Escape', bubbles:true}))");
                assert.equal(await evaluate("document.querySelector('.ms-navbar__more-button').getAttribute('aria-expanded')"), 'false');
            }
            console.log(`${role} ${width}px passed`);
        }
    }
} finally {
    socket?.close();
    browser.kill();
    await delay(300);
    await rm(profile, { recursive: true, force: true, maxRetries: 5, retryDelay: 200 });
}
