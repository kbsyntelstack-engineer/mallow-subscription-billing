import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { createApp } from '../server/app.js';
import { BillingError } from '../server/billing.js';

const store = { data: { accounts: [], messages: [] }, save() {}, saveSoon() {} };
const billing = {
    down: false,
    created: [],
    async createCustomer(customer) {
        if (this.down) throw new BillingError(0, 'down');
        this.created.push(customer);
        return { id: 100 + this.created.length };
    },
    async recordUsage() { return { replayed: true }; },
};
let server;
let url;

before(async () => {
    server = createApp({ store, billing, outbox: { wake() {}, pausedUntil: null } }).listen(0);
    await new Promise((resolve) => server.once('listening', resolve));
    url = `http://127.0.0.1:${server.address().port}/api`;
});
after(() => server.close());

const call = (path, body, cookie) => fetch(url + path, {
    method: body ? 'POST' : 'GET',
    headers: { 'Content-Type': 'application/json', ...(cookie && { Cookie: cookie }) },
    body: body && JSON.stringify(body),
});
const signUp = async (company) => {
    const response = await call('/signup', { company, email: `${company}@example.test`, password: 'long enough' });
    return { response, cookie: response.headers.get('set-cookie')?.split(';')[0] };
};

test('signing up creates a billing customer and a session', async () => {
    const { response, cookie } = await signUp('one');

    assert.equal(response.status, 201);
    assert.match(response.headers.get('set-cookie'), /HttpOnly; SameSite=Strict/);
    assert.equal(billing.created.at(-1).externalId, store.data.accounts.at(-1).id);
    assert.match(billing.created.at(-1).externalId, /^cus_[0-9a-f]{8}$/);
    assert.deepEqual(await (await call('/me', null, cookie)).json(), { company: 'one', email: 'one@example.test' });
    assert.equal((await call('/me')).status, 401);
});

test('if billing is down, no account is left behind', async () => {
    billing.down = true;
    const { response } = await signUp('unlucky');
    billing.down = false;

    assert.equal(response.status, 503);
    assert.ok(!store.data.accounts.some((account) => account.company === 'unlucky'));
});

test('signing in needs the right password', async () => {
    await signUp('two');

    assert.equal((await call('/login', { email: 'two@example.test', password: 'wrong' })).status, 401);
    assert.equal((await call('/login', { email: 'nobody@example.test', password: 'wrong' })).status, 401);
    assert.equal((await call('/login', { email: 'TWO@example.test', password: 'long enough' })).status, 200);
});

test('customers cannot reach the messages of others', async () => {
    const [mine, other] = [await signUp('three'), await signUp('four')];
    const message = await (await call('/messages', { body: 'Hello', recipients: 5 }, mine.cookie)).json();

    assert.equal((await call(`/messages/${message.id}/report-again`, {}, other.cookie)).status, 404);
    assert.deepEqual(await (await call(`/messages/${message.id}/report-again`, {}, mine.cookie)).json(), { replayed: true });
    assert.equal((await (await call('/messages', null, other.cookie)).json()).latest.length, 0);
});

test('input is validated', async () => {
    const { cookie } = await signUp('five');

    for (const recipients of [0, 1.5, 'many', 1e9]) {
        assert.equal((await call('/messages', { body: 'Hello', recipients }, cookie)).status, 422);
    }
    assert.equal((await call('/signup', { company: 'x', email: 'no', password: 'long enough' })).status, 422);
    assert.equal((await call('/signup', { company: 'x', email: 'x@example.test', password: 'short' })).status, 422);
});
