# Acme Messages

A sample product of the merchant Acme Corp. Customers sign up, choose a plan and send messages; the billing application in this repository meters and bills them. Nothing is really delivered.

## Run it

You need Node.js 20.12 or newer, and the billing application running on port 8000 with its demo data.

```sh
npm install
cp .env.example .env
npm start            # http://localhost:4000
npm test
```

Set `BILLING_API_URL` and `BILLING_API_KEY` in `.env` to use another billing server or merchant. Accounts and messages are stored in `data/store.json`. Delete that file after `php artisan migrate:fresh`, because its customers no longer exist in billing then.

To work on the code, run `npm run dev:server` and `npm run dev:client` in two terminals and open http://localhost:5173.

## Structure

| File | Role |
|---|---|
| `server/billing.js` | Client for the billing API |
| `server/outbox.js` | Reports usage in the background; survives outages, rate limits and restarts |
| `server/app.js` | The product's own API, used by the browser |
| `server/accounts.js`, `server/store.js` | Accounts, sessions, storage |
| `src/` | The React screens |

## What to try

- **Report again** on a sent message reports the same usage twice. It is counted once.
- **Send 150 messages** exceeds the billing API's limit of 120 requests a minute. 120 are counted, 30 are refused and, in this test only, not sent again. Ordinary messages wait and are reported later.
- **Stop the billing application**, send a message, and start it again. The message is counted then.
