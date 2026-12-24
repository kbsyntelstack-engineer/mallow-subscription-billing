import { api } from './api.js';
import { money, number, rate } from './format.js';
import { useAction, useApi } from './hooks.js';

const PER = { monthly: 'month', quarterly: 'quarter', yearly: 'year' };

export function Plans({ action, currentPlanId, onChosen }) {
    const plans = useApi('/plans');
    const choose = useAction(async (planId) => {
        await api('PUT', '/subscription', { planId });
        await onChosen();
    });
    const error = plans.error ?? choose.error;

    return (
        <>
            {error && <p className="problem" role="alert">{error}</p>}
            <ul className="plans">
                {plans.data?.map((plan) => (
                    <li key={plan.id} className={plan.id === currentPlanId ? 'current' : undefined}>
                        <h2>{plan.name}</h2>
                        <p className="price">{money(plan.base_price, plan.currency)} <small>per {PER[plan.billing_interval]}</small></p>
                        <p>{number(plan.included_units)} messages included</p>
                        <p>then {rate(plan.overage_rate, plan.currency)} each</p>
                        {plan.id === currentPlanId
                            ? <p className="mark">Your plan</p>
                            : <button disabled={choose.busy} onClick={() => choose.run(plan.id)}>{action} {plan.name}</button>}
                    </li>
                ))}
            </ul>
            {plans.data?.length === 0 && <p>No plans are on offer at the moment.</p>}
        </>
    );
}
