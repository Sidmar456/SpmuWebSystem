import { useCallback, useEffect, useState } from 'react';
import { api, errorMessage } from './api';

const REFRESH_MS = 30000;

/**
 * GET a URL and keep { data, error, loading }. Refetches when url or params change.
 * Pass url = null to skip (e.g. a screen only admins may load).
 * Pass { live: true } to refresh every 30 s in the background. Not for forms: they copy data into inputs.
 */
export function useApi(url, params, { live = false } = {}) {
    const [state, setState] = useState({ data: null, error: '', loading: !!url });
    const [tick, setTick] = useState(0);
    const key = JSON.stringify(params ?? {});

    useEffect(() => {
        if (!url) return;
        let cancelled = false;

        // A background refresh shows no spinner, and if it fails the page keeps the last data.
        const load = (background) => {
            if (!background) setState((s) => ({ ...s, loading: true, error: '' }));
            api.get(url, { params: JSON.parse(key) })
                .then((res) => !cancelled && setState({ data: res.data, error: '', loading: false }))
                .catch((err) => !cancelled && !background && setState({ data: null, error: errorMessage(err), loading: false }));
        };

        load(false);
        const timer = live ? setInterval(() => document.hidden || load(true), REFRESH_MS) : null;

        return () => {
            cancelled = true;
            clearInterval(timer);
        };
    }, [url, key, tick, live]);

    const reload = useCallback(() => setTick((t) => t + 1), []);
    return { ...state, reload };
}
