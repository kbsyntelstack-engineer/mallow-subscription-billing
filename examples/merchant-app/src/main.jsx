import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { App } from './App.jsx';
import { merchant, productName } from './merchant.js';
import { MERCHANTS } from '../merchants.js';
import './styles.css';

document.documentElement.dataset.merchant = merchant;
if (productName) document.title = productName;

createRoot(document.getElementById('root')).render(
    <StrictMode>{productName ? <App /> : <UnknownMerchant />}</StrictMode>,
);

/** Never fall back to another merchant: that would show the wrong data. */
function UnknownMerchant() {
    return (
        <main>
            <h1>There is no merchant called “{merchant}”</h1>
            <ul>
                {Object.entries(MERCHANTS).map(([name, product]) => <li key={name}><a href={`?merchant=${name}`}>{product}</a></li>)}
            </ul>
        </main>
    );
}
