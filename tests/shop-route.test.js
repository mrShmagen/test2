const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(require('node:path').join(__dirname, '../shop-route.js'), 'utf8');

function browser(userAgent, platform = '', maxTouchPoints = 0) {
    const listeners = new Map(), timers = new Map(), navigations = [];
    let id = 0;
    const document = {
        hidden: false,
        addEventListener(name, fn) { listeners.set(name, fn); },
        removeEventListener(name, fn) { if (listeners.get(name) === fn) listeners.delete(name); }
    };
    const window = {
        location: { set href(value) { navigations.push(value); } },
        addEventListener(name, fn) { listeners.set(name, fn); },
        removeEventListener(name, fn) { if (listeners.get(name) === fn) listeners.delete(name); }
    };
    vm.runInNewContext(source, {
        document, window, navigator: { userAgent, platform, maxTouchPoints },
        setTimeout(fn) { timers.set(++id, fn); return id; },
        clearTimeout(n) { timers.delete(n); }
    });
    function click() {
        let prevented = false;
        listeners.get('click')({
            target: { closest() { return { dataset: { pvRouteLat: '44.95', pvRouteLng: '34.1' } }; } },
            button: 0, preventDefault() { prevented = true; }, stopPropagation() {}
        });
        return prevented;
    }
    function runTimers() { for (const fn of [...timers.values()]) fn(); }
    return { markup: window.PvShopRoute.markup, click, runTimers, document, listeners, navigations };
}

const maps = 'https://yandex.ru/maps/?rtext=~44.95,34.1&rtt=auto';
const navi = 'yandexnavi://build_route_on_map?lat_to=44.95&lon_to=34.1';

test('iPhone and iPad open Navigator from current location; fallback when app fails to open', () => {
    for (const b of [browser('iPhone'), browser('Safari', 'MacIntel', 5)]) {
        assert.match(b.markup(44.95, 34.1), /Открыть в Яндекс Картах/);
        assert.equal(b.click(), true);
        assert.deepEqual(b.navigations, [navi]);
        b.runTimers();
        assert.deepEqual(b.navigations, [navi, maps]);
    }
});
test('successful app switch cancels fallback even after returning', () => {
    for (const event of ['visibilitychange', 'pagehide']) {
        const b = browser('iPhone');
        b.click();
        b.document.hidden = true;
        b.listeners.get(event)();
        b.document.hidden = false;
        b.runTimers();
        assert.deepEqual(b.navigations, [navi]);
    }
});
test('Android Chrome intent targets Navigator package and contains encoded fallback', () => {
    const b = browser('Android Chrome/130.0.0.0');
    assert.equal(b.click(), true);
    assert.equal(b.navigations[0], 'intent://build_route_on_map?lat_to=44.95&lon_to=34.1#Intent;scheme=yandexnavi;package=ru.yandex.yandexnavi;S.browser_fallback_url=' + encodeURIComponent(maps) + ';end');
    b.runTimers();
    assert.equal(b.navigations.length, 1);
});
test('non-Chrome Android uses scheme with web fallback; desktop uses regular link', () => {
    const android = browser('Android Firefox');
    android.click();
    android.runTimers();
    assert.deepEqual(android.navigations, [navi, maps]);
    const desktop = browser('Windows Chrome/130');
    assert.match(desktop.markup(44.95, 34.1), /rtext=~44.95,34.1&amp;rtt=auto/);
    assert.doesNotMatch(desktop.markup(44.95, 34.1), /Открыть в Яндекс Картах/);
    assert.equal(desktop.click(), false);
});
test('invalid coordinates cannot generate route links', () => {
    const b = browser('iPhone');
    for (const [lat, lng] of [[91, 34], [44, -181], [NaN, 34], ['44', 34]]) assert.equal(b.markup(lat, lng), '');
});
