import { useState } from 'react';
import { api } from './api.js';
import { Logo } from './App.jsx';
import { useAction } from './hooks.js';

export function Welcome({ onSignedIn }) {
    const [isNew, setIsNew] = useState(true);
    const { busy, error, run } = useAction(async (form) => {
        await api('POST', isNew ? '/signup' : '/login', Object.fromEntries(new FormData(form)));
        onSignedIn();
    });

    return (
        <div className="welcome">
            <div className="pitch">
                <Logo />
                <h1>One message to all your customers.</h1>
                <p>Pay for a monthly allowance. Go over it, and pay only for the extra messages.</p>
                <p className="bubble">Your order is on its way and arrives today before 6 pm.</p>
                <p className="bubble reply">Great, thank you!</p>
            </div>
            <form onSubmit={(event) => { event.preventDefault(); run(event.currentTarget); }}>
                <h2>{isNew ? 'Create your account' : 'Sign in'}</h2>
                {isNew && <label>Company<input name="company" autoComplete="organization" maxLength="255" required /></label>}
                <label>Email<input name="email" type="email" autoComplete="email" required /></label>
                <label>
                    Password
                    <input name="password" type="password" minLength={isNew ? 8 : undefined} autoComplete={isNew ? 'new-password' : 'current-password'} required />
                </label>
                {error && <p className="problem" role="alert">{error}</p>}
                <button disabled={busy}>{isNew ? 'Create account' : 'Sign in'}</button>
                <button type="button" className="plain" onClick={() => setIsNew(!isNew)}>
                    {isNew ? 'I already have an account' : 'Create a new account'}
                </button>
            </form>
        </div>
    );
}
