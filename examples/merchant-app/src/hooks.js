import { useCallback, useEffect, useState } from 'react';
import { api } from './api.js';

/** Loads something, and again on reload(). Keeps the old data while reloading. */
export function useApi(path) {
    const [state, setState] = useState({ data: null, error: null });

    const reload = useCallback(() => api('GET', path).then(
        (data) => setState({ data, error: null }),
        (error) => setState((old) => ({ ...old, error: error.message })),
    ), [path]);

    useEffect(() => { reload(); }, [reload]);

    return { ...state, reload };
}

/** Runs an action once at a time and keeps its error for display. */
export function useAction(action) {
    const [state, setState] = useState({ busy: false, error: null });

    const run = async (...args) => {
        setState({ busy: true, error: null });
        try {
            await action(...args);
            setState({ busy: false, error: null });
        } catch (error) {
            setState({ busy: false, error: error.message });
        }
    };

    return { ...state, run };
}
