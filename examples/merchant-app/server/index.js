import { existsSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import express from 'express';
import { MERCHANTS } from '../merchants.js';
import { createApp } from './app.js';
import { BillingClient } from './billing.js';
import { byMerchant } from './merchants.js';
import { Outbox } from './outbox.js';
import { Store } from './store.js';

const path = (relative) => fileURLToPath(new URL(relative, import.meta.url));

if (existsSync(path('../.env'))) process.loadEnvFile(path('../.env'));

const { BILLING_API_URL, BILLING_API_KEY, BILLING_API_KEY_GLOBEX, PORT = 4000 } = process.env;

if (!BILLING_API_URL || !BILLING_API_KEY) {
    console.error('BILLING_API_URL and BILLING_API_KEY are missing. Copy .env.example to .env first.');
    process.exit(1);
}

const settings = {
    acme: { key: BILLING_API_KEY, file: '../data/store.json' },
    globex: { key: BILLING_API_KEY_GLOBEX, file: '../data/store-globex.json' },
};
const apps = {};
const outboxes = [];

for (const [name, { key, file }] of Object.entries(settings)) {
    if (!key) {
        console.warn(`${MERCHANTS[name]} is off, because its key is missing in .env (see .env.example).`);
        continue;
    }

    const store = new Store(path(file));
    const billing = new BillingClient({ url: BILLING_API_URL, key });
    const outbox = new Outbox({ store, billing });

    apps[name] = createApp({ store, billing, outbox, cookie: `session_${name}` });
    outboxes.push(outbox);
}

const app = express();

app.disable('x-powered-by');
app.use(byMerchant(apps));
app.use(express.static(path('../dist')));

app.listen(PORT, () => {
    for (const name of Object.keys(apps)) {
        console.log(`${MERCHANTS[name]} is running at http://localhost:${PORT}/?merchant=${name}`);
    }
    outboxes.forEach((outbox) => outbox.wake()); // whatever was not reported before the last stop
});
