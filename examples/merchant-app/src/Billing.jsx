import { api } from './api.js';
import { day, lastDay, money, number } from './format.js';
import { useAction, useApi } from './hooks.js';
import { Plans } from './Plans.jsx';

export function Billing({ subscription, usage, onChanged }) {
    const invoices = useApi('/invoices');
    const cancel = useAction(async () => {
        await api('DELETE', '/subscription');
        await onChanged();
    });
    const total = usage.segments.reduce((sum, part) => sum + Number(part.base) + Number(part.overage), 0);

    return (
        <>
            <section>
                <h1>Plan and billing</h1>
                <p className="lead">Your bill for {day(usage.period.from)} to {lastDay(usage.period.until)}, as it stands now:</p>
                <div className="scroll">
                    <table>
                        <thead><tr><th>Plan</th><th>Days</th><th>Messages</th><th>Base price</th><th>Extra messages</th></tr></thead>
                        <tbody>
                            {usage.segments.map((part) => (
                                <tr key={part.from}>
                                    <td>{part.plan_name}</td>
                                    <td>{day(part.from)} to {lastDay(part.until)}</td>
                                    <td>{number(part.used_units)} of {number(part.included_units)}</td>
                                    <td>{money(part.base, usage.currency)}</td>
                                    <td>{money(part.overage, usage.currency)}</td>
                                </tr>
                            ))}
                        </tbody>
                        <tfoot><tr><th colSpan="4">Total so far</th><td><strong>{money(total, usage.currency)}</strong></td></tr></tfoot>
                    </table>
                </div>
            </section>
            <section>
                <h2>Change plan</h2>
                <p>The new plan starts today. Days on the old plan are billed at the old price.</p>
                <Plans action="Change to" currentPlanId={subscription.plan_id} onChosen={onChanged} />
            </section>
            <section>
                <h2>Invoices</h2>
                {invoices.error && <p className="problem" role="alert">{invoices.error}</p>}
                {invoices.data?.length === 0 && <p>None yet. You get the first one after this billing cycle ends.</p>}
                <ul className="invoices">
                    {invoices.data?.map((invoice) => (
                        <li key={invoice.id}>
                            {invoice.number}, {day(invoice.period.from)} to {lastDay(invoice.period.until)}
                            <strong>{money(invoice.total, invoice.currency)}</strong>
                        </li>
                    ))}
                </ul>
            </section>
            <details>
                <summary>Cancel my subscription</summary>
                <p>It ends at the end of today, and you are billed for the days until then.</p>
                {cancel.error && <p className="problem" role="alert">{cancel.error}</p>}
                <button className="stop" disabled={cancel.busy} onClick={() => cancel.run()}>Cancel subscription</button>
            </details>
        </>
    );
}
