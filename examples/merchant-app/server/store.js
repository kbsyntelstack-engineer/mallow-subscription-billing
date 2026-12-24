import { mkdirSync, readFileSync, renameSync, writeFileSync } from 'node:fs';
import { dirname } from 'node:path';

/**
 * This product's own data, in a JSON file. Enough for a sample; a real product
 * would use a database.
 */
export class Store {
    #timer = null;

    constructor(file) {
        this.file = file;
        this.data = { accounts: [], messages: [] };

        try {
            this.data = JSON.parse(readFileSync(file, 'utf8'));
        } catch (error) {
            if (error.code !== 'ENOENT') throw error;
        }
    }

    /** Write now. Used before confirming something to a customer. */
    save() {
        clearTimeout(this.#timer);
        this.#timer = null;
        mkdirSync(dirname(this.file), { recursive: true });
        writeFileSync(`${this.file}.tmp`, JSON.stringify(this.data, null, 1));
        renameSync(`${this.file}.tmp`, this.file);
    }

    /** Write soon. For changes that would only be repeated if they got lost. */
    saveSoon() {
        this.#timer ??= setTimeout(() => this.save(), 200);
    }
}
