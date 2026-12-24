/**
 * Sends more usage events than the limit allows, does not repeat the refused
 * ones, and checks that the dashboard total grows by the accepted ones only.
 *
 *     php artisan usage:aggregate --now        # start from up-to-date totals
 *     node examples/rate-limit-check.mjs [events] [customer id]
 *
 * Needs the billing application on port 8000 with its demo data. Every accepted
 * event adds one unit to the customer, number 1 unless you name another.
 */
const total = Number(process.argv[2] ?? 150);
const customerId = Number(process.argv[3] ?? 1);
const url = process.env.BILLING_API_URL ?? 'http://127.0.0.1:8000/api/v1';
const key = process.env.BILLING_API_KEY ?? 'mk_demo_acme_local_only_do_not_use_in_production';
const merchantId = process.env.BILLING_MERCHANT_ID ?? 1;
const run = Date.now();

const headers = { Accept: 'application/json', Authorization: `Bearer ${key}`, 'Content-Type': 'application/json' };
const pause = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

async function dashboardTotal() {
    const response = await fetch(`${url}/merchants/${merchantId}/dashboard`, { headers });
    if (!response.ok) throw new Error(`The dashboard answered ${response.status}.`);

    return (await response.json()).data.current_cycle.used_units;
}

async function sendAll() {
    const answers = {};
    let limit;
    let next = 0;

    await Promise.all(Array.from({ length: 10 }, async () => {
        while (next < total) {
            next += 1;
            const response = await fetch(`${url}/usage`, {
                method: 'POST',
                headers: { ...headers, 'Idempotency-Key': `rate-limit-check-${run}-${next}` },
                body: JSON.stringify({ customer_id: customerId, units: 1 }),
            });
            await response.arrayBuffer();
            answers[response.status] = (answers[response.status] ?? 0) + 1;
            limit ??= response.headers.get('X-RateLimit-Limit');
        }
    }));

    return { answers, limit };
}

async function check() {
    const before = await dashboardTotal();
    const { answers, limit } = await sendAll();
    const seconds = (Date.now() - run) / 1000;
    const { 201: accepted = 0, 429: refused = 0, ...others } = answers;
    const expected = before + accepted;

    console.log(`Sent ${total} different events of 1 unit for customer ${customerId} in ${seconds.toFixed(1)} s. Limit: ${limit} per minute.`);
    console.log(`  201 recorded: ${accepted}`);
    console.log(`  429 refused:  ${refused} (not sent again)`);
    for (const [status, count] of Object.entries(others)) console.log(`  ${status} unexpected: ${count}`);
    if (refused > 0 && accepted < Number(limit)) console.log('Part of this minute was already used up. Wait a minute and run it again.');
    if (seconds > 60) console.log('This took over a minute, so the limit started afresh in between.');
    console.log(`Dashboard total before: ${before}. Expected after the aggregation job: ${expected}.`);
    console.log('Waiting for the job. To run it at once: php artisan usage:aggregate --now');

    // A scheduled run may add up a part while the events are still being sent,
    // so wait for the full number instead of for the first change.
    let after = before;
    for (const end = Date.now() + 180_000; Date.now() < end && after < expected; await pause(2000)) {
        after = await dashboardTotal();
    }

    console.log(`Dashboard total after: ${after}, an increase of ${after - before}.`);
    if (after === expected) console.log('Correct: only the accepted events were counted.');
    else if (after > expected) console.log('More than expected: was other usage sent as well?');
    else console.log('Less than expected after 3 minutes: did the aggregation run?');

    return after === expected;
}

try {
    process.exitCode = await check() ? 0 : 1;
} catch (error) {
    console.error(error.cause ? `No answer from ${url}. Is "php artisan serve" running?` : error.message);
    process.exitCode = 1;
}
