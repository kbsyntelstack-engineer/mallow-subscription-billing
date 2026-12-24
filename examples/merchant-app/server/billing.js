/** An answer of the billing API that is not a success, or no answer at all (status 0). */
export class BillingError extends Error {
    constructor(status, message, { code = null, retryAfter = null } = {}) {
        super(message);
        this.status = status;
        this.code = code;
        this.retryAfter = retryAfter;
    }
}

/** The billing API, as far as this product needs it. */
export class BillingClient {
    constructor({ url, key, fetch = globalThis.fetch }) {
        this.url = url.replace(/\/$/, '');
        this.key = key;
        this.fetch = fetch;
    }

    async plans() {
        const plans = (await this.request('GET', '/plans')).data;

        return plans.filter((plan) => plan.archived_at === null);
    }

    async createCustomer({ externalId, name, email }) {
        return (await this.request('POST', '/customers', { external_id: externalId, name, email })).data;
    }

    async subscription(customerId) {
        return (await this.request('GET', `/customers/${customerId}`)).data.subscription;
    }

    async subscribe(customerId, planId) {
        return (await this.request('POST', `/customers/${customerId}/subscription`, { plan_id: planId })).data;
    }

    async changePlan(customerId, planId) {
        return (await this.request('PUT', `/customers/${customerId}/subscription`, { plan_id: planId })).data;
    }

    async cancel(customerId) {
        return (await this.request('DELETE', `/customers/${customerId}/subscription`)).data;
    }

    async usage(customerId) {
        return (await this.request('GET', `/customers/${customerId}/usage`)).data;
    }

    async invoices(customerId) {
        return (await this.request('GET', `/invoices?customer_id=${customerId}`)).data;
    }

    async invoice(id) {
        return (await this.request('GET', `/invoices/${id}`)).data;
    }

    /**
     * Report usage. The key identifies the event: reporting it again with the
     * same key is safe, and "replayed" tells whether it was already known.
     */
    async recordUsage({ key, customerId, units, occurredAt }) {
        const { data, headers } = await this.request(
            'POST',
            '/usage',
            { customer_id: customerId, units, occurred_at: occurredAt },
            { 'Idempotency-Key': key },
        );

        return { event: data, replayed: headers.get('Idempotent-Replayed') === 'true' };
    }

    async request(method, path, body, headers = {}) {
        let response;

        try {
            response = await this.fetch(this.url + path, {
                method,
                headers: {
                    Accept: 'application/json',
                    Authorization: `Bearer ${this.key}`,
                    ...(body && { 'Content-Type': 'application/json' }),
                    ...headers,
                },
                body: body && JSON.stringify(body),
                signal: AbortSignal.timeout(15_000),
            });
        } catch {
            throw new BillingError(0, 'The billing service cannot be reached.');
        }

        const json = await response.json().catch(() => ({}));

        if (!response.ok) {
            throw new BillingError(response.status, json.message ?? 'The billing service reported an error.', {
                code: json.code,
                retryAfter: Number(response.headers.get('Retry-After')) || null,
            });
        }

        return { data: json.data, headers: response.headers };
    }
}
