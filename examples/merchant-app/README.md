# Acme Messages and Globex Messages

A sample product, run once for each of the two demo merchants, Acme Corp and Globex. Customers sign up, choose a plan and send messages; the billing application in this repository meters and bills them. Nothing is really delivered.

## Run it

You need Node.js 20.12 or newer, and the billing application running on port 8000 with its demo data.

```sh
npm install
cp .env.example .env
npm start            # http://localhost:4000/?merchant=acme and ?merchant=globex
npm test
```

`?merchant=` in the address chooses the merchant; without it you get Acme. Each merchant has its own billing key, accounts, messages and sign-in, so you can use both side by side in one browser. The keys are set in `.env`, as `BILLING_API_KEY` (Acme) and `BILLING_API_KEY_GLOBEX`, and never reach the browser. Accounts and messages are stored in `data/`. Delete that folder after `php artisan migrate:fresh`, because their customers no longer exist in billing then.

To work on the code, run `npm run dev:server` and `npm run dev:client` in two terminals and open http://localhost:5173.

## Structure

| File | Role |
|---|---|
| `merchants.js`, `server/merchants.js` | The merchants, and sending each request to the right one |
| `server/billing.js` | Client for the billing API |
| `server/outbox.js` | Reports usage in the background; survives outages, rate limits and restarts |
| `server/app.js` | The product's own API, used by the browser |
| `server/accounts.js`, `server/store.js` | Accounts, sessions, storage |
| `src/` | The React screens |

## What to try

- **Two merchants**: open `?merchant=acme` and `?merchant=globex` in two tabs and sign up in both. Each shows its own plans and currency, and each customer appears only in the dashboard of its own merchant (`admin@acme.test` and `admin@globex.test`).

- **Report again** on a sent message reports the same usage twice. It is counted once.
- **Send 150 messages** exceeds the billing API's limit of 120 requests a minute. 120 are counted, 30 are refused and, in this test only, not sent again. Ordinary messages wait and are reported later.
- **Stop the billing application**, send a message, and start it again. The message is counted then.
