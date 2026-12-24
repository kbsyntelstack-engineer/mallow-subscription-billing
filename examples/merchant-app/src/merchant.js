import { DEFAULT_MERCHANT, MERCHANTS } from '../merchants.js';

/** The merchant named in the address, e.g. ?merchant=globex. */
export const merchant = (new URLSearchParams(window.location.search).get('merchant') || DEFAULT_MERCHANT).toLowerCase();

/** Undefined if there is no such merchant. */
export const productName = Object.hasOwn(MERCHANTS, merchant) ? MERCHANTS[merchant] : undefined;
