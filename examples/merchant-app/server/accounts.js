import { randomBytes, scryptSync, timingSafeEqual } from 'node:crypto';

const hash = (password, salt) => scryptSync(password, salt, 32).toString('hex');

/** Short enough to read out, e.g. cus_9f3a61c4. Billing refuses a duplicate, so one can never be reused by accident. */
const newId = () => `cus_${randomBytes(4).toString('hex')}`;

/** Accounts and sessions. Sessions live in memory and end when the server restarts. */
export class Accounts {
    #sessions = new Map();

    constructor(store) {
        this.store = store;
    }

    findByEmail(email) {
        return this.store.data.accounts.find((account) => account.email === email.toLowerCase());
    }

    build({ company, email, password }) {
        const salt = randomBytes(16).toString('hex');

        return { id: newId(), company, email: email.toLowerCase(), salt, password: hash(password, salt), customerId: null };
    }

    add(account) {
        this.store.data.accounts.push(account);
        this.store.save();
    }

    verify(email, password) {
        const account = this.findByEmail(email);
        // Hash in any case, so that the timing does not reveal which emails exist.
        const actual = Buffer.from(hash(password, account?.salt ?? 'none'), 'hex');

        return account && timingSafeEqual(actual, Buffer.from(account.password, 'hex')) ? account : null;
    }

    openSession(account) {
        const token = randomBytes(32).toString('hex');
        this.#sessions.set(token, account.id);

        return token;
    }

    closeSession(token) {
        this.#sessions.delete(token);
    }

    bySession(token) {
        const id = this.#sessions.get(token);

        return id && this.store.data.accounts.find((account) => account.id === id);
    }
}
