import { strict as assert } from 'node:assert';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { runInNewContext } from 'node:vm';

const worker = readFileSync(new URL('../../public/order-push-sw.js', import.meta.url), 'utf8');
const origin = 'https://shop.example';

function fixture() {
    const events = {};
    const calls = [];
    const self = {
        location: { origin },
        addEventListener: (type, fn) => { events[type] = fn; },
        registration: {
            showNotification: async (title, options) => calls.push({ title, options }),
        },
        clients: {
            openWindow: async url => calls.push(url),
            matchAll: async () => [],
        },
    };
    function fire(type, payload) {
        let work;
        events[type]({ ...payload, waitUntil: promise => { work = promise; } });
        return work;
    }
    runInNewContext(worker, { self, URL });
    return { fire, calls, clients: self.clients };
}

test('waiting and ready use the same OS notification and open the matching order', async () => {
    const { fire, calls } = fixture();
    for (const body of ['انتظر', 'جاهز']) {
        const data = { title: 'سوق غزة', body, tag: 'order-5', url: '/delivery/orders/5/edit' };
        await fire('push', { data: { json: () => data } });
    }
    assert.equal(calls[0].options.tag, calls[1].options.tag);
    assert.equal(calls[1].options.body, 'جاهز');
    assert.equal(calls[1].options.dir, 'rtl');
    let closed = false;
    await fire('notificationclick', { notification: { ...calls[1].options, close() { closed = true; } } });
    assert.equal(closed, true);
    assert.equal(calls[2], origin + '/delivery/orders/5/edit');
});

test('notification click focuses a matching tab and rejects off-site links', async () => {
    const { clients, fire, calls } = fixture();
    const path = '/vendor/orders/56/edit';
    clients.matchAll = async () => [{ url: origin + path, focus: () => calls.push('focused') }];
    for (const url of [path, '//other.example', '/account#order-push']) {
        await fire('notificationclick', { notification: { data: { url }, close() {} } });
    }
    assert.deepEqual(calls, ['focused', origin + '/', origin + '/account#order-push']);
});
