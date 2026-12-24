import { useState } from 'react';
import { api } from './api.js';
import { Billing } from './Billing.jsx';
import { useApi } from './hooks.js';
import { productName } from './merchant.js';
import { Messages } from './Messages.jsx';
import { Plans } from './Plans.jsx';
import { Welcome } from './Welcome.jsx';

export function App() {
    const me = useApi('/me');

    if (me.data) return <Product me={me.data} onSignOut={() => api('POST', '/logout').finally(() => window.location.reload())} />;
    if (me.error) return <Welcome onSignedIn={me.reload} />;

    return null;
}

function Product({ me, onSignOut }) {
    const [page, setPage] = useState('messages');
    const { data, error, reload } = useApi('/subscription');

    return (
        <>
            <header className="bar">
                <Logo />
                {data?.subscription && (
                    <nav>
                        <button aria-current={page === 'messages'} onClick={() => setPage('messages')}>Messages</button>
                        <button aria-current={page === 'billing'} onClick={() => setPage('billing')}>Plan and billing</button>
                    </nav>
                )}
                <span className="who">{me.company}</span>
                <button className="plain" onClick={onSignOut}>Sign out</button>
            </header>
            <main>
                {error && <p className="problem" role="alert">{error}</p>}
                {data && !data.subscription && (
                    <section>
                        <h1>Choose a plan to start sending</h1>
                        <p className="lead">You can change it at any time. For your first cycle, the price and the included messages are reduced to the days that are left.</p>
                        <Plans action="Choose" onChosen={reload} />
                    </section>
                )}
                {data?.subscription && page === 'messages' && <Messages usage={data.usage} onUsed={reload} />}
                {data?.subscription && page === 'billing' && <Billing subscription={data.subscription} usage={data.usage} onChanged={reload} />}
            </main>
        </>
    );
}

export function Logo() {
    return <strong className="logo"><span aria-hidden="true" />{productName}</strong>;
}
