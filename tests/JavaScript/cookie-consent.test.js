import assert from 'node:assert/strict';
import test from 'node:test';
import cookieConsent from '../../resources/js/cookie-consent.js';

function browser(t, { blocked = false, tracking = 'enabled' } = {}) {
    let cookie = '';
    const scripts = [];
    const channels = [];
    const reloads = [];
    const document = {
        documentElement: { dataset: { consentTracking: tracking } },
        head: { append: (script) => scripts.push(script) },
        createElement: () => ({}),
        addEventListener: () => {},
        get cookie() { return cookie; },
        set cookie(value) { if (!blocked) cookie = value.split(';')[0]; },
    };
    class Channel {
        constructor() { channels.push(this); }
        addEventListener(event, callback) { this.callback = callback; }
        postMessage() { channels.filter((channel) => channel !== this).forEach((channel) => channel.callback()); }
    }

    for (const [name, value] of Object.entries({
        document,
        window: { location: { reload: () => reloads.push(true) } },
        location: { protocol: 'https:' },
        BroadcastChannel: Channel,
    })) {
        const previous = Object.getOwnPropertyDescriptor(globalThis, name);
        Object.defineProperty(globalThis, name, { value, configurable: true, writable: true });
        t.after(() => previous ? Object.defineProperty(globalThis, name, previous) : delete globalThis[name]);
    }

    return { document, scripts, reloads };
}

test('requires a choice, persists custom preferences and reloads after analytics is withdrawn', (t) => {
    const { document, scripts, reloads } = browser(t);
    const consent = cookieConsent();
    consent.init();
    assert.equal(consent.open, true);
    assert.equal(scripts.length, 0);

    consent.rejectAll();
    assert.equal(document.cookie, 'noir_cookie_consent=v1.0.0');
    assert.equal(consent.open, false);
    assert.equal(scripts.length, 0);

    consent.openSettings();
    consent.mediaChoice = true;
    consent.saveChoices();
    assert.equal(document.cookie, 'noir_cookie_consent=v1.0.1');
    assert.equal(consent.media, true);
    assert.equal(scripts.length, 0);

    consent.openSettings();
    consent.acceptAll();
    assert.equal(document.cookie, 'noir_cookie_consent=v1.1.1');
    assert.match(scripts[0].src, /^https:\/\/www\.googletagmanager\.com\/gtm\.js\?/);
    consent.rejectAll();
    assert.equal(document.cookie, 'noir_cookie_consent=v1.0.0');
    assert.equal(reloads.length, 1);
});

test('synchronizes consent in another tab without loading tracking in draft previews', (t) => {
    const { scripts } = browser(t, { tracking: 'disabled' });
    const first = cookieConsent();
    const second = cookieConsent();
    first.init();
    second.init();
    first.acceptAll();

    assert.equal(second.open, false);
    assert.equal(second.analytics, true);
    assert.equal(second.media, true);
    assert.equal(scripts.length, 0);
});

test('treats a malformed preference as no consent', (t) => {
    const { document, scripts } = browser(t);
    document.cookie = 'noir_cookie_consent=v1.1.1.extra';
    const consent = cookieConsent();
    consent.init();

    assert.equal(consent.open, true);
    assert.equal(consent.analytics, false);
    assert.equal(consent.media, false);
    assert.equal(scripts.length, 0);
});

test('keeps preferences open and reports a cookie write failure', (t) => {
    const { scripts } = browser(t, { blocked: true });
    t.mock.method(console, 'error', () => {});
    const consent = cookieConsent();
    consent.init();
    consent.acceptAll();

    assert.equal(consent.open, true);
    assert.match(consent.error, /could not be saved/);
    assert.equal(consent.analytics, false);
    assert.equal(scripts.length, 0);
});
