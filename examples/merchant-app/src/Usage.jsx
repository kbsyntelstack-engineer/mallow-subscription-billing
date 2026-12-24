import { day, lastDay, money, number } from './format.js';

/** How much of the allowance is used, on the plan that is active now. */
export function Meter({ usage }) {
    const now = usage.segments.at(-1);
    const share = now.included_units > 0 ? now.used_units / now.included_units : 1;

    return (
        <div className={now.overage_units > 0 ? 'meter over' : 'meter'}>
            <p><strong>{number(now.used_units)}</strong> of {number(now.included_units)} included messages used</p>
            <progress max="1" value={Math.min(share, 1)} />
            <p>
                {now.overage_units > 0
                    ? `${number(now.overage_units)} extra messages, ${money(now.overage, usage.currency)} so far`
                    : `${number(now.included_units - now.used_units)} left on ${now.plan_name}`}
            </p>
            {now.billed_days < now.cycle_days && (
                <small>
                    {now.plan_name} includes {number(now.plan_included_units)} messages for a full cycle.
                    You get a share of them for {day(now.from)} to {lastDay(now.until)}, {now.billed_days} of {now.cycle_days} days.
                </small>
            )}
        </div>
    );
}
