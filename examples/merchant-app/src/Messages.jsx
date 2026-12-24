import { useEffect, useRef, useState } from 'react';
import { api } from './api.js';
import { number, time } from './format.js';
import { useAction, useApi } from './hooks.js';
import { Meter } from './Usage.jsx';

const STATUS = { waiting: 'Waiting to be counted', counted: 'Counted', refused: 'Not counted' };

export function Messages({ usage, onUsed }) {
    const { data, reload } = useApi('/messages');
    const waiting = data?.counts.waiting ?? 0;
    const counted = data?.counts.counted;
    const before = useRef(counted);

    // While messages are being counted, follow the progress.
    useEffect(() => {
        if (waiting === 0) return undefined;
        const timer = setInterval(reload, 1000);

        return () => clearInterval(timer);
    }, [waiting, reload]);

    useEffect(() => {
        if (before.current !== undefined && before.current !== counted) onUsed();
        before.current = counted;
    }, [counted, onUsed]);

    const send = useAction(async (form) => {
        const { body, recipients } = Object.fromEntries(new FormData(form));
        await api('POST', '/messages', { body, recipients: Number(recipients) });
        form.reset();
        await reload();
    });
    const test = useAction(async () => {
        await api('POST', '/messages/traffic-test');
        await reload();
    });

    return (
        <div className="split">
            <section>
                <h1>Send a message</h1>
                <form className="compose" onSubmit={(event) => { event.preventDefault(); send.run(event.currentTarget); }}>
                    <label>Message<textarea name="body" rows="3" maxLength="500" placeholder="Your order is on its way." required /></label>
                    <label>Recipients<input name="recipients" type="number" min="1" max="100000" defaultValue="500" required /></label>
                    {send.error && <p className="problem" role="alert">{send.error}</p>}
                    <button disabled={send.busy}>Send</button>
                    <small>This is a sample: nothing is really delivered, but every recipient counts as one message.</small>
                </form>
                <h2>Sent</h2>
                {data?.latest.length === 0 && <p>Nothing yet.</p>}
                <ul className="sent">
                    {data?.latest.map((message) => <Sent key={message.id} message={message} />)}
                </ul>
            </section>
            <aside>
                <section className="card">
                    <h2>This cycle</h2>
                    <Meter usage={usage} />
                    <Paused paused={data?.paused} waiting={waiting} />
                </section>
                <section className="card">
                    <h2>Traffic test</h2>
                    <p>Sends 150 separate messages at once, more than the billing service accepts in a minute. What it refuses is not sent again.</p>
                    <TestResult result={data?.trafficTest} />
                    {test.error && <p className="problem" role="alert">{test.error}</p>}
                    <button className="quiet" disabled={test.busy || waiting > 0} onClick={() => test.run()}>Send 150 messages</button>
                </section>
            </aside>
        </div>
    );
}

function Sent({ message }) {
    const [note, setNote] = useState(null);
    const again = useAction(async () => {
        const { replayed } = await api('POST', `/messages/${message.id}/report-again`);
        setNote(replayed ? 'Reported again: already known, not counted twice.' : 'Counted now.');
    });

    return (
        <li>
            <p className="bubble">{message.body}</p>
            <p className="meta">
                {time(message.sentAt)}, {number(message.recipients)} {message.recipients === 1 ? 'recipient' : 'recipients'}
                <span className={`status ${message.status}`}>{STATUS[message.status]}</span>
                {message.status === 'counted' && !note && (
                    <button className="plain" disabled={again.busy} onClick={() => again.run()}>Report again</button>
                )}
            </p>
            {(note ?? again.error ?? message.error) && <p className="meta" role="status">{note ?? again.error ?? message.error}</p>}
        </li>
    );
}

function TestResult({ result }) {
    if (!result) return null;

    return (
        <div className="notice" role="status">
            <p><strong>{number(result.counted)}</strong> counted</p>
            <p><strong>{number(result.refused)}</strong> refused, not sent again</p>
            {result.waiting > 0 && <p>{number(result.waiting)} still to be sent</p>}
        </div>
    );
}

/** Ordinary messages are never given up: they wait and are reported later. */
function Paused({ paused, waiting }) {
    const [now, setNow] = useState(Date.now());

    useEffect(() => {
        if (!paused) return undefined;
        const timer = setInterval(() => setNow(Date.now()), 500);

        return () => clearInterval(timer);
    }, [paused]);

    if (!paused || waiting === 0) return null;

    const seconds = Math.max(0, Math.ceil((new Date(paused.until) - now) / 1000));
    const reason = paused.reason === 'rate_limit' ? 'The rate limit is reached (429)' : 'The billing service cannot be reached';

    return <p className="notice" role="status">{reason}. {number(waiting)} waiting, next try in {seconds} s.</p>;
}
