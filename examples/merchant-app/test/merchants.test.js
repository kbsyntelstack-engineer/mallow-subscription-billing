import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import express from 'express';
import { createApp } from '../server/app.js';
import { byMerchant } from '../server/merchants.js';

const merchant = (name) => {
    const store = { data: { accounts: [], messages: [] }, save() {}, saveSoon() {} };
    const billing = {
        created: [],
        async plans() { return [{ name: `${name} plan` }]; },
        async createCustomer(customer) { return { id: this.created.push(customer) }; },
    };

    return { store, billing, app: createApp({ store, billing, outbox: { wake() {}, pausedUntil: null }, cookie: `session_${name}` }) };
};
const acme = merchant('acme');
const globex = merchant('globex');
let server;
let url;

before(async () => {
    server = express().use(byMerchant({ acme: acme.app, globex: globex.app })).listen(0);
    await new Promise((resolve) => server.once('listening', resolve));
    url = `http://127.0.0.1:${server.address().port}/api`;
});
after(() => server.close());

const call = (name, path, body, cookie) => fetch(url + path, {
    method: body ? 'POST' : 'GET',
    headers: { 'Content-Type': 'application/json', ...(name && { 'X-Merchant': name }), ...(cookie && { Cookie: cookie }) },
    body: body && JSON.stringify(body),
});
const account = { company: 'Same Company', email: 'same@example.test', password: 'long enough' };
const cookieOf = (response) => response.headers.get('set-cookie').split(';')[0];

test('a request goes to the merchant it names, and to Acme without a name', async () => {
    assert.deepEqual(await (await call('globex', '/plans')).json(), [{ name: 'globex plan' }]);
    assert.deepEqual(await (await call('acme', '/plans')).json(), [{ name: 'acme plan' }]);
    assert.deepEqual(await (await call(null, '/plans')).json(), [{ name: 'acme plan' }]);
});

test('an unknown merchant is refused instead of getting another one\'s data', async () => {
    for (const name of ['initech', 'constructor']) assert.equal((await call(name, '/plans')).status, 404);
});

test('accounts, sessions and messages of the merchants are separate', async () => {
    const atAcme = cookieOf(await call('acme', '/signup', account));

    // The account does not exist at the other merchant, nor does its session count there.
    assert.equal((await call('globex', '/login', account)).status, 401);
    assert.equal((await call('globex', '/me', null, atAcme)).status, 401);
    assert.equal((await call('globex', '/me', null, atAcme.replace('acme', 'globex'))).status, 401);
    assert.equal(globex.billing.created.length, 0);

    // The same email address can sign up there, and both sessions work in one browser.
    const atGlobex = cookieOf(await call('globex', '/signup', account));
    const both = `${atAcme}; ${atGlobex}`;

    assert.equal((await call('acme', '/messages', { body: 'Hello', recipients: 5 }, both)).status, 202);
    assert.equal((await (await call('acme', '/messages', null, both)).json()).latest.length, 1);
    assert.equal((await (await call('globex', '/messages', null, both)).json()).latest.length, 0);
});
