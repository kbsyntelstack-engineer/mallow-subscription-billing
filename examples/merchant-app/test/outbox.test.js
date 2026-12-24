import assert from 'node:assert/strict';
import { test } from 'node:test';
import { BillingClient, BillingError } from '../server/billing.js';
import { Outbox } from '../server/outbox.js';

const message = (id) => ({ id, customerId: 7, recipients: 3, sentAt: '2026-12-24T10:00:00.000Z', status: 'waiting' });

/** An outbox whose billing API gives the prepared answers in turn, then succeeds. */
function setUp(messages, answers = []) {
    const calls = [];
    const pauses = [];
    const outbox = new Outbox({
        store: { data: { messages }, saveSoon() {} },
        billing: {
            async recordUsage(event) {
                calls.push(event);
                const answer = answers.shift();
                if (answer) throw answer;
            },
        },
        sleep: async (ms) => pauses.push([ms / 1000, outbox.pauseReason]),
    });

    return { outbox, calls, pauses };
}

test('a message is reported with its id as the idempotency key', async () => {
    const messages = [message('a')];
    const { outbox, calls } = setUp(messages);

    await outbox.wake();

    assert.deepEqual(calls, [{ key: 'message-a', customerId: 7, units: 3, occurredAt: '2026-12-24T10:00:00.000Z' }]);
    assert.equal(messages[0].status, 'counted');
});

test('after a lost connection it is reported again with the same key', async () => {
    const messages = [message('a')];
    const { outbox, calls, pauses } = setUp(messages, [new BillingError(0, 'down'), new BillingError(503, 'down')]);

    await outbox.wake();

    assert.deepEqual(calls.map((call) => call.key), ['message-a', 'message-a', 'message-a']);
    assert.deepEqual(pauses, [[5, 'unavailable'], [5, 'unavailable']]);
    assert.equal(messages[0].status, 'counted');
});

test('at the rate limit it waits as long as the API asks, and loses nothing', async () => {
    const messages = ['a', 'b', 'c'].map(message);
    const { outbox, pauses } = setUp(messages, [null, new BillingError(429, 'slow down', { retryAfter: 42 })]);

    await outbox.wake();

    assert.deepEqual(pauses, [[42, 'rate_limit']]);
    assert.ok(messages.every((m) => m.status === 'counted'));
    assert.equal(outbox.pausedUntil, null);
});

test('a traffic test does not send again what the rate limit refused', async () => {
    const messages = ['a', 'b', 'c'].map((id) => ({ ...message(id), trafficTest: 'test-1' }));
    const { outbox, calls, pauses } = setUp(messages, [null, new BillingError(429, 'slow down', { retryAfter: 42 })]);

    await outbox.wake();

    assert.equal(calls.length, 3);
    assert.deepEqual(pauses, []);
    assert.deepEqual(messages.map((m) => m.status), ['counted', 'refused', 'counted']);
});

test('a final refusal is not repeated and does not block the others', async () => {
    const messages = [message('a'), message('b')];
    const { outbox, calls } = setUp(messages, [new BillingError(422, 'No subscription.')]);

    await outbox.wake();

    assert.equal(calls.length, 2);
    assert.deepEqual(messages.map((m) => m.status), ['refused', 'counted']);
    assert.equal(messages[0].error, 'No subscription.');
});

test('the client sends the key as a header and understands replays and limits', async () => {
    const requests = [];
    const answers = [
        new Response('{"data":{"id":1}}', { status: 200, headers: { 'Idempotent-Replayed': 'true' } }),
        new Response('{"message":"Too Many Attempts."}', { status: 429, headers: { 'Retry-After': '30' } }),
    ];
    const client = new BillingClient({
        url: 'http://billing.test/api/v1/',
        key: 'mk_test',
        fetch: async (url, options) => {
            requests.push([url, options.headers]);
            return answers.shift();
        },
    });
    const event = { key: 'message-a', customerId: 7, units: 3, occurredAt: '2026-12-24T10:00:00Z' };

    assert.equal((await client.recordUsage(event)).replayed, true);
    await assert.rejects(client.recordUsage(event), { status: 429, retryAfter: 30 });
    assert.equal(requests[0][0], 'http://billing.test/api/v1/usage');
    assert.equal(requests[0][1]['Idempotency-Key'], 'message-a');
    assert.equal(requests[0][1].Authorization, 'Bearer mk_test');
});
