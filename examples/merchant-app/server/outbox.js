const MAX_PARALLEL = 5;
const RETRY_SECONDS = 5;

/**
 * Reports sent messages to the billing API in the background.
 *
 * A message is stored first and reported afterwards, so usage survives an
 * outage, a rate limit or a restart. Because the message id is the idempotency
 * key, it is always safe to report again when the outcome is unknown.
 */
export class Outbox {
    #running = null;

    constructor({ store, billing, sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms)) }) {
        this.store = store;
        this.billing = billing;
        this.sleep = sleep;
        this.pausedUntil = null;
        this.pauseReason = null;
    }

    static event(message) {
        return {
            key: `message-${message.id}`,
            customerId: message.customerId,
            units: message.recipients,
            occurredAt: message.sentAt,
        };
    }

    /** Start reporting, unless that is already going on. */
    wake() {
        this.#running ??= this.#run().finally(() => {
            this.#running = null;
        });

        return this.#running;
    }

    async #run() {
        for (;;) {
            const batch = this.store.data.messages.filter((m) => m.status === 'waiting').slice(0, MAX_PARALLEL);

            if (batch.length === 0) return;

            const pauses = (await Promise.all(batch.map((message) => this.#report(message)))).filter(Boolean);
            this.store.saveSoon();

            if (pauses.length > 0) {
                const { reason } = pauses[0];
                const seconds = Math.max(...pauses.map((pause) => pause.seconds));

                this.pauseReason = reason;
                this.pausedUntil = new Date(Date.now() + seconds * 1000).toISOString();
                await this.sleep(seconds * 1000);
                this.pausedUntil = this.pauseReason = null;
            }
        }
    }

    /** @returns a pause if the message has to be tried again later */
    async #report(message) {
        try {
            await this.billing.recordUsage(Outbox.event(message));
            message.status = 'counted';
        } catch (error) {
            if (error.status === 429 && message.trafficTest) {
                // The test shows what the limit refuses, so it does not try again.
                message.status = 'refused';
                message.error = 'Refused by the rate limit (429).';

                return null;
            }

            if (error.status === 429) return { reason: 'rate_limit', seconds: error.retryAfter ?? 60 };
            if (error.status === 0 || error.status >= 500) return { reason: 'unavailable', seconds: RETRY_SECONDS };

            // Any other answer is final: trying again would not change it.
            message.status = 'refused';
            message.error = error.message;
        }

        return null;
    }
}
