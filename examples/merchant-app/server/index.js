import { existsSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import express from 'express';
import { createApp } from './app.js';
import { BillingClient } from './billing.js';
import { Outbox } from './outbox.js';
import { Store } from './store.js';

const path = (relative) => fileURLToPath(new URL(relative, import.meta.url));

if (existsSync(path('../.env'))) process.loadEnvFile(path('../.env'));

const { BILLING_API_URL, BILLING_API_KEY, PORT = 4000 } = process.env;

if (!BILLING_API_URL || !BILLING_API_KEY) {
    console.error('BILLING_API_URL and BILLING_API_KEY are missing. Copy .env.example to .env first.');
    process.exit(1);
}

const store = new Store(path('../data/store.json'));
const billing = new BillingClient({ url: BILLING_API_URL, key: BILLING_API_KEY });
const outbox = new Outbox({ store, billing });
const app = createApp({ store, billing, outbox });

app.use(express.static(path('../dist')));

app.listen(PORT, () => {
    console.log(`Acme Messages is running at http://localhost:${PORT}`);
    outbox.wake(); // whatever was not reported before the last stop
});
