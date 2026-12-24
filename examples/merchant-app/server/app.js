import { randomUUID } from 'node:crypto';
import express from 'express';
import { Accounts } from './accounts.js';
import { BillingError } from './billing.js';
import { Outbox } from './outbox.js';

const MAX_RECIPIENTS = 100_000;
const TRAFFIC_TEST_MESSAGES = 150;

class InputError extends Error {}

const text = (value, name, max) => {
    const trimmed = typeof value === 'string' ? value.trim() : '';
    if (trimmed === '' || trimmed.length > max) throw new InputError(`${name} is required (at most ${max} characters).`);
    return trimmed;
};

/** @param cookie name of the session cookie; browsers share cookies between the merchants on one host */
export function createApp({ store, billing, outbox, cookie = 'session' }) {
    const app = express();
    const accounts = new Accounts(store);

    app.disable('x-powered-by');
    app.use(express.json());

    const sessionCookie = new RegExp(`(?:^|;\\s*)${cookie}=([a-f0-9]{64})`);
    const tokenOf = (req) => sessionCookie.exec(req.headers.cookie ?? '')?.[1];
    const signIn = (res, account) => res.cookie(cookie, accounts.openSession(account), {
        httpOnly: true,
        sameSite: 'strict',
        secure: process.env.NODE_ENV === 'production',
    });
    const profile = (account) => ({ company: account.company, email: account.email });
    /** Express 4 does not catch rejected promises. */
    const handle = (action) => (req, res, next) => Promise.resolve(action(req, res)).catch(next);

    const send = (account, body, recipients, extra = {}) => {
        const message = {
            id: randomUUID(),
            accountId: account.id,
            customerId: account.customerId,
            body,
            recipients,
            sentAt: new Date().toISOString(),
            status: 'waiting',
            ...extra,
        };
        store.data.messages.push(message);

        return message;
    };

    app.get('/api/plans', handle(async (req, res) => {
        res.json(await billing.plans());
    }));

    app.post('/api/signup', handle(async (req, res) => {
        const company = text(req.body.company, 'The company name', 255);
        const email = text(req.body.email, 'The email address', 255);
        const password = typeof req.body.password === 'string' ? req.body.password : '';

        if (!/^\S+@\S+\.\S+$/.test(email)) throw new InputError('Enter a valid email address.');
        if (password.length < 8) throw new InputError('The password needs at least 8 characters.');
        if (accounts.findByEmail(email)) throw new InputError('An account with this email address already exists.');

        const account = accounts.build({ company, email, password });
        // If billing is down, sign-up fails as a whole and leaves no half-finished account.
        account.customerId = (await billing.createCustomer({ externalId: account.id, name: company, email })).id;
        accounts.add(account);

        signIn(res, account);
        res.status(201).json(profile(account));
    }));

    app.post('/api/login', (req, res) => {
        const account = accounts.verify(String(req.body.email ?? ''), String(req.body.password ?? ''));

        if (!account) return res.status(401).json({ message: 'The email address or password is wrong.' });

        signIn(res, account);
        res.json(profile(account));
    });

    app.post('/api/logout', (req, res) => {
        accounts.closeSession(tokenOf(req));
        res.clearCookie(cookie).status(204).end();
    });

    // Everything below needs a signed-in customer and only ever uses that customer's id.
    app.use('/api', (req, res, next) => {
        req.account = accounts.bySession(tokenOf(req));

        return req.account ? next() : res.status(401).json({ message: 'Please sign in.' });
    });

    app.get('/api/me', (req, res) => res.json(profile(req.account)));

    app.get('/api/subscription', handle(async (req, res) => {
        const { customerId } = req.account;
        const subscription = await billing.subscription(customerId);

        res.json({ subscription, usage: subscription && await billing.usage(customerId) });
    }));

    app.put('/api/subscription', handle(async (req, res) => {
        const { customerId } = req.account;
        const planId = Number(req.body.planId);
        const current = await billing.subscription(customerId);

        await (current ? billing.changePlan(customerId, planId) : billing.subscribe(customerId, planId));
        res.status(204).end();
    }));

    app.delete('/api/subscription', handle(async (req, res) => {
        await billing.cancel(req.account.customerId);
        res.status(204).end();
    }));

    app.get('/api/invoices', handle(async (req, res) => {
        res.json(await billing.invoices(req.account.customerId));
    }));

    app.get('/api/messages', (req, res) => {
        const mine = store.data.messages.filter((message) => message.accountId === req.account.id);
        const count = (messages) => {
            const having = (status) => messages.filter((message) => message.status === status).length;

            return { waiting: having('waiting'), counted: having('counted'), refused: having('refused') };
        };
        const lastTest = mine.findLast((message) => message.trafficTest)?.trafficTest;

        res.json({
            latest: mine.slice(-20).reverse(),
            counts: count(mine),
            trafficTest: lastTest ? count(mine.filter((message) => message.trafficTest === lastTest)) : null,
            paused: outbox.pausedUntil && { until: outbox.pausedUntil, reason: outbox.pauseReason },
        });
    });

    app.post('/api/messages', handle(async (req, res) => {
        const body = text(req.body.body, 'The message', 500);
        const recipients = Number(req.body.recipients);

        if (!Number.isInteger(recipients) || recipients < 1 || recipients > MAX_RECIPIENTS) {
            throw new InputError(`Choose between 1 and ${MAX_RECIPIENTS} recipients.`);
        }

        const message = send(req.account, body, recipients);
        store.save();
        outbox.wake();
        res.status(202).json(message);
    }));

    /** More separate events at once than the rate limit allows. What it refuses is not sent again. */
    app.post('/api/messages/traffic-test', (req, res) => {
        const trafficTest = randomUUID();

        for (let i = 1; i <= TRAFFIC_TEST_MESSAGES; i++) send(req.account, `Traffic test ${i}`, 1, { trafficTest });

        store.save();
        outbox.wake();
        res.status(202).json({ sent: TRAFFIC_TEST_MESSAGES });
    });

    /** Report a message a second time, as after a lost response. */
    app.post('/api/messages/:id/report-again', handle(async (req, res) => {
        const message = store.data.messages.find((m) => m.id === req.params.id && m.accountId === req.account.id);

        if (!message) return res.status(404).json({ message: 'Message not found.' });

        const { replayed } = await billing.recordUsage(Outbox.event(message));
        message.status = 'counted';
        store.saveSoon();
        res.json({ replayed });
    }));

    app.use('/api', (req, res) => res.status(404).json({ message: 'Not found.' }));

    // eslint-disable-next-line no-unused-vars
    app.use((error, req, res, next) => {
        if (error instanceof InputError) return res.status(422).json({ message: error.message });

        if (error instanceof BillingError) {
            // Rejections of a request are for the customer; anything else is our problem.
            const status = [404, 409, 422, 429].includes(error.status) ? error.status : 503;
            if (status === 503) console.error(`Billing API: ${error.status} ${error.message}`);

            return res.status(status).json({
                message: status === 503 ? 'Billing is not available at the moment. Please try again shortly.' : error.message,
            });
        }

        if (error.type === 'entity.parse.failed') return res.status(400).json({ message: 'Invalid JSON.' });

        console.error(error);
        res.status(500).json({ message: 'Something went wrong.' });
    });

    return app;
}
