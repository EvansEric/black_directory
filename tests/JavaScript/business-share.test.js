import assert from 'node:assert/strict';
import test from 'node:test';
import businessShare from '../../resources/js/business-share.js';

function component(browser) {
    return Object.assign(businessShare(browser), {
        $root: { dataset: { shareTitle: 'Local Shop', shareUrl: 'https://example.test/businesses/local-shop' } },
    });
}

test('shares the business profile through the device share sheet', async () => {
    let payload;
    const share = component({ share: async (data) => { payload = data; } });

    await share.share();

    assert.equal(share.canShare, true);
    assert.deepEqual(payload, { title: 'Local Shop', url: 'https://example.test/businesses/local-shop' });
    assert.equal(share.error, '');
});

test('allows cancellation but surfaces share failures', async () => {
    const share = component({ share: async () => { throw Object.assign(new Error(), { name: 'AbortError' }); } });
    await share.share();
    assert.equal(share.error, '');

    const failed = component({ share: async () => { throw new Error('Unavailable'); } });
    await failed.share();
    assert.match(failed.error, /Copy the link/);
});

test('copies the profile link and offers a manual fallback on failure', async () => {
    let copied;
    const share = component({ clipboard: { writeText: async (value) => { copied = value; } } });
    await share.copy();
    assert.equal(copied, 'https://example.test/businesses/local-shop');
    assert.equal(share.copied, true);
    assert.equal(share.canShare, false);

    const unavailable = component({});
    await unavailable.copy();
    assert.equal(unavailable.copied, false);
    assert.match(unavailable.error, /copy manually/);
});
