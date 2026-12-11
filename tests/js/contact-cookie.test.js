const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const script = fs.readFileSync(path.join(__dirname, '../../omnisend/assets/js/contact-cookie.js'), 'utf8');

function createConsentManager(consent) {
    const handlers = [];

    return {
        handlers,
        getConsent: () => consent,
        subscribeConsent(handler) {
            handlers.push(handler);
            return () => handlers.splice(handlers.indexOf(handler), 1);
        },
        setConsent(next) {
            consent = next;
            handlers.slice().forEach((handler) => handler(next));
        }
    };
}

function load({ consentManager, contactID = 'contact-1', cookie = '', hostname = 'www.shop.test' } = {}) {
    const timers = [];
    const clock = { now: 0 };
    const written = [];
    const window = {};
    if (contactID) {
        window.omnisendContact = { contactID };
    }
    if (consentManager) {
        window.__omnisend_api = { consent: { consentManager } };
    }
    const document = {
        get cookie() {
            return cookie;
        },
        set cookie(value) {
            written.push(value);
            cookie = (cookie ? cookie + '; ' : '') + value.split(';')[0];
        }
    };

    vm.runInContext(
        script,
        vm.createContext({
            window,
            document,
            location: { hostname },
            setTimeout: (callback, delay) => timers.push({ callback, at: clock.now + delay }),
            Date: { now: () => clock.now }
        })
    );

    return {
        window,
        written,
        advance(ms) {
            clock.now += ms;
            let due;
            while ((due = timers.findIndex((timer) => timer.at <= clock.now)) !== -1) {
                timers.splice(due, 1)[0].callback();
            }
        },
        pendingTimers: () => timers.length
    };
}

test('sets the contact cookie when marketing consent is given', () => {
    const page = load({ consentManager: createConsentManager({ marketing: true }) });

    assert.deepStrictEqual(page.written, [
        'omnisendContactID=contact-1; path=/; domain=.shop.test; max-age=31536000'
    ]);
});

test('sets no cookie while no consent choice exists', () => {
    const page = load({ consentManager: createConsentManager(null) });

    assert.deepStrictEqual(page.written, []);
});

test('sets no cookie when marketing is denied', () => {
    const consentManager = createConsentManager({ marketing: false });
    const page = load({ consentManager });

    consentManager.setConsent({ marketing: false, analytics: true });

    assert.deepStrictEqual(page.written, []);
});

test('sets the cookie once when consent is given later', () => {
    const consentManager = createConsentManager(null);
    const page = load({ consentManager });

    consentManager.setConsent({ marketing: true });
    consentManager.setConsent({ marketing: true });

    assert.strictEqual(page.written.length, 1);
    assert.strictEqual(consentManager.handlers.length, 0);
});

test('keeps a contact cookie with the same contact ID', () => {
    const page = load({
        consentManager: createConsentManager({ marketing: true }),
        cookie: 'omnisendContactID=contact-1'
    });

    assert.deepStrictEqual(page.written, []);
});

test('replaces a contact cookie of another contact', () => {
    const page = load({
        consentManager: createConsentManager({ marketing: true }),
        cookie: 'omnisendContactID=contact-2',
        hostname: 'shop.test'
    });

    assert.deepStrictEqual(page.written, [
        'omnisendContactID=contact-1; path=/; domain=.shop.test; max-age=31536000'
    ]);
});

test('removes another contact cookie on the www host before setting the cookie', () => {
    const page = load({
        consentManager: createConsentManager({ marketing: true }),
        cookie: 'omnisendContactID=contact-2'
    });

    assert.deepStrictEqual(page.written, [
        'omnisendContactID=; path=/; domain=www.shop.test; max-age=0',
        'omnisendContactID=contact-1; path=/; domain=.shop.test; max-age=31536000'
    ]);
});

test('sets no cookie of another contact before marketing consent', () => {
    const page = load({
        consentManager: createConsentManager(null),
        cookie: 'omnisendContactID=contact-2'
    });

    assert.deepStrictEqual(page.written, []);
});

test('waits for the consent API to load', () => {
    const page = load();

    page.advance(500);
    page.window.__omnisend_api = { consent: { consentManager: createConsentManager({ marketing: true }) } };
    page.advance(100);

    assert.strictEqual(page.written.length, 1);
});

test('stops waiting when the consent API never loads', () => {
    const page = load();

    page.advance(10000);

    assert.deepStrictEqual(page.written, []);
    assert.strictEqual(page.pendingTimers(), 0);
});

test('does nothing without a contact ID', () => {
    const page = load({ consentManager: createConsentManager({ marketing: true }), contactID: '' });

    assert.deepStrictEqual(page.written, []);
});
