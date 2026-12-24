export const number = (value) => new Intl.NumberFormat('en-IN').format(value);

export const money = (amount, currency) => new Intl.NumberFormat('en-IN', { style: 'currency', currency }).format(amount);

/** A price per unit can be a fraction of a paisa, so it keeps its decimals. */
export const rate = (amount, currency) => new Intl.NumberFormat('en-IN', {
    style: 'currency', currency, minimumFractionDigits: 2, maximumFractionDigits: 6,
}).format(amount);

const DAY = { day: 'numeric', month: 'short', timeZone: 'UTC' };

export const day = (date) => new Date(date).toLocaleDateString('en-IN', DAY);

/** The API's "until" is the first day no longer included. */
export const lastDay = (until) => new Date(new Date(until) - 86_400_000).toLocaleDateString('en-IN', DAY);

export const time = (instant) => new Date(instant).toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit' });
