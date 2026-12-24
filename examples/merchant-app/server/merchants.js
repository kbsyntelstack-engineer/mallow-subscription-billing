import express from 'express';
import { DEFAULT_MERCHANT } from '../merchants.js';

/**
 * Hands every API request to the app of the merchant it is meant for. Each
 * merchant has an app of its own, with its own billing key, accounts and
 * sessions, so nothing can cross over from one to the other.
 *
 * @param {Record<string, import('express').Express>} apps by merchant name
 */
export function byMerchant(apps) {
    const router = express.Router();

    router.use('/api', (req, res, next) => {
        const name = req.get('X-Merchant') ?? DEFAULT_MERCHANT;

        if (!Object.hasOwn(apps, name)) {
            return res.status(404).json({ message: `The merchant "${name}" is not set up on this server. Check the keys in .env.` });
        }

        // The merchant's app expects the full path.
        req.url = req.originalUrl;

        return apps[name](req, res, next);
    });

    return router;
}
