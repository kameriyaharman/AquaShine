import { createContext, useCallback, useContext, useEffect, useRef, useState } from 'react';
import { Camera, X } from 'lucide-react';
import { api, post, shrink } from './api';

export const Me = createContext(null);
export const useMe = () => useContext(Me);

/* ---- toast ---- */
let push = () => {};
export const toast = (text, bad) => push({ text, bad, id: Math.random() });
export function Toasts() {
    const [list, set] = useState([]);
    useEffect(() => {
        push = (t) => {
            set((l) => [...l.slice(-2), t]);
            setTimeout(() => set((l) => l.filter((x) => x.id !== t.id)), t.bad ? 6000 : 3000);
        };
    }, []);
    return <div className="toasts" role="status">{list.map((t) => <div key={t.id} className={'toast' + (t.bad ? ' bad' : '')}>{t.text}</div>)}</div>;
}

/** Runs an action once at a time and shows any error as a toast. */
export function useBusy() {
    const [busy, set] = useState(false);
    const lock = useRef(false);
    const run = useCallback(async (fn, ok) => {
        if (lock.current) return;
        lock.current = true;
        set(true);
        try {
            const r = await fn();
            if (ok) toast(ok);
            return r;
        } catch (e) {
            toast(e.message, true);
        } finally {
            lock.current = false;
            set(false);
        }
    }, []);
    return [busy, run];
}

/** Loads a GET endpoint; `every` refreshes it while the tab is visible. */
export function useApi(path, every) {
    const [state, set] = useState({ data: null, error: null });
    const latest = useRef(path);
    latest.current = path;
    const load = useCallback(async () => {
        if (!path) return;
        try {
            const data = await api(path);
            if (latest.current === path) set({ data, error: null });
        } catch (e) {
            if (latest.current === path) set((s) => ({ data: s.data, error: e.message }));
        }
    }, [path]);
    useEffect(() => {
        load();
        if (!every) return;
        const t = setInterval(() => !document.hidden && load(), every);
        return () => clearInterval(t);
    }, [load, every]);
    return { ...state, reload: load, set: (data) => set({ data, error: null }) };
}
export function Load({ q, children }) {
    if (q.data) return children(q.data);
    return <div className="empty">{q.error ? <>{q.error} <button className="link" onClick={q.reload}>Dobara try karein</button></> : 'Loading…'}</div>;
}

/* ---- WhatsApp ----
   Without the API, "send" opens WhatsApp with the message written and logs it as sent.
   The tab must be opened inside the click, so callers that first save something use waWindow(). */
export const waWindow = (me) => (me.wa_mode === 'cloud' ? null : window.open('about:blank', '_blank'));
export async function sendWa(msg, win) {
    if (!msg?.link || msg.status === 'sent') {
        win?.close();
        return;
    }
    if (!msg.body?.trim()) { // never open an empty chat and log it as sent
        win?.close();
        toast('Yeh message khaali hai, isliye nahi bheja.', true);
        return;
    }
    if (win) win.location.href = msg.link;
    else window.open(msg.link, '_blank', 'noopener');
    await post(`messages/${msg.id}/sent`).catch((e) => toast(e.message, true));
}
export const WaIcon = ({ size = 16 }) => (
    <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
        <path d="M3 21l1.7-5A8.5 8.5 0 1 1 8 19.3L3 21" /><path d="M9 10a.5.5 0 0 0 1 0V9a.5.5 0 0 0-1 0v1a5 5 0 0 0 5 5h1a.5.5 0 0 0 0-1h-1a.5.5 0 0 0 0 1" />
    </svg>
);

/** The message as the customer sees it: WhatsApp puts the shop's picture on top, taken from our link. */
export const WaPreview = ({ title, image, shop, children }) => <div className="wabox"><b className="t">{title}</b>{image && <span className="wacard"><img src={image} alt="Shop ki photo" />{shop && <b>{shop}</b>}</span>}{children}</div>;

/* ---- pieces ---- */
export const Btn = ({ kind = '', busy, className = '', ...p }) => <button type="button" {...p} className={`btn ${kind} ${className}`} disabled={busy || p.disabled} />;
export const Plate = ({ children }) => (children ? <span className="plate">{children}</span> : null);
export const Pill = ({ c, children }) => <span className={'pill ' + (c || String(children).toLowerCase().replace(/[^a-z]+/g, '-'))}>{children}</span>;
export const STAGE = { draft: 'Draft', received: 'Received', washing: 'Washing', detailing: 'Detailing', qc: 'QC', ready: 'Ready', delivered: 'Delivered', cancelled: 'Cancelled' };
export const Stage = ({ s }) => <Pill c={s}>{STAGE[s]}</Pill>;
export const Card = ({ title, right, children, className = '', ...p }) => (
    <section {...p} className={'card ' + className}>{(title || right) && <header><h3>{title}</h3>{right && <span className="mut sm">{right}</span>}</header>}{children}</section>
);
export const Kpi = ({ icon: I, label, value, note, tone, onClick }) => {
    const T = onClick ? 'button' : 'div';
    return <T className="card kpi" onClick={onClick}><span className="lab">{I && <I size={16} />}{label}</span><b>{value}</b>{note && <small className={tone}>{note}</small>}</T>;
};
export const Rows = ({ rows }) => <dl className="rows">{rows.map(([k, v, c], i) => <div key={i}><dt>{k}</dt><dd className={c}>{v}</dd></div>)}</dl>;
export const Bars = ({ rows, colors }) => {
    const max = Math.max(1, ...rows.map((r) => r[1]));
    return <div className="hbars">{rows.map(([l, v, t], i) => <div key={l}><span>{l}</span><i><u style={{ width: Math.max(v ? 3 : 0, (v / max) * 100) + '%', background: colors?.[i % colors.length] }} /></i><b>{t ?? v}</b></div>)}</div>;
};
export const Columns = ({ rows, hot = 2, showValue }) => {
    const max = Math.max(1, ...rows.map((r) => r[1]));
    const top = [...rows].map((r) => r[1]).sort((a, b) => b - a)[hot - 1] || Infinity;
    return <div className="cols">{rows.map(([l, v], i) => <div key={i} title={`${l}: ${v}`}>{showValue && <b>{v}</b>}<div className="bar"><i className={v >= top && v > 0 ? 'hot' : ''} style={{ height: (v / max) * 100 + '%' }} /></div><span>{l}</span></div>)}</div>;
};
export const Head = ({ title, sub, children }) => <div className="head"><div><h1>{title}</h1>{sub && <p>{sub}</p>}</div><div className="acts">{children}</div></div>;
export const Field = ({ label, children, className = '', hint }) => <label className={'field ' + className}><span>{label}</span>{children}{hint && <small className="mut">{hint}</small>}</label>;
export const Chip = ({ on, tone = '', ...p }) => <button type="button" aria-pressed={!!on} {...p} className={`chip ${on ? 'on' : ''} ${tone}`} />;
export const Pager = ({ page, pages, go }) => (pages > 1 ? <div className="pager"><Btn disabled={page <= 1} onClick={() => go(page - 1)}>Pichla</Btn><span>{page} / {pages}</span><Btn disabled={page >= pages} onClick={() => go(page + 1)}>Agla</Btn></div> : null);

export function Modal({ title, onClose, children, wide }) {
    const box = useRef(null);
    const close = useRef(onClose);
    close.current = onClose;
    useEffect(() => {
        const before = document.activeElement;
        const esc = (e) => e.key === 'Escape' && close.current();
        window.addEventListener('keydown', esc);
        box.current?.querySelector('input,select,textarea')?.focus();
        return () => { window.removeEventListener('keydown', esc); before?.focus?.(); };
    }, []);
    return (
        <div className="veil" onMouseDown={(e) => e.target === e.currentTarget && onClose()}>
            <div className={'modal' + (wide ? ' wide' : '')} role="dialog" aria-modal="true" aria-label={title} ref={box}>
                <header><h3>{title}</h3><button className="ico" onClick={onClose} aria-label="Band karein"><X size={18} /></button></header>{children}
            </div>
        </div>
    );
}
/** Form in a modal: fields = [name, label, props]; type select takes options [[value, label]]. */
export function FormModal({ title, fields, init = {}, submit, button = 'Save', onClose, children, wide }) {
    const [v, set] = useState(() => Object.fromEntries(fields.map(([n, , p = {}]) => [n, init[n] ?? p.value ?? (p.type === 'checkbox' ? false : '')])));
    const [busy, run] = useBusy();
    const go = (e) => {
        e.preventDefault();
        run(async () => { const out = await submit(Object.fromEntries(Object.entries(v).map(([k, x]) => [k, x === '' ? null : x]))); if (out !== false) onClose(); });
    };
    return (
        <Modal title={title} onClose={onClose} wide={wide}>
            <form onSubmit={go}>
                <div className="grid2">{fields.map(([n, label, { type, options, value, full, hint, ...p } = {}]) => {
                    const c = { ...p, value: v[n] ?? '', onChange: (e) => set({ ...v, [n]: e.target.value }) };
                    if (type === 'checkbox') return <label key={n} className={'check ' + (full ? 'full' : '')}><input type="checkbox" checked={!!v[n]} onChange={(e) => set({ ...v, [n]: e.target.checked })} />{label}</label>;
                    return <Field key={n} label={label} hint={hint} className={full ? 'full' : ''}>{type === 'select' ? <select {...c}>{options.map(([o, t]) => <option key={o} value={o}>{t}</option>)}</select> : type === 'textarea' ? <textarea rows="4" {...c} /> : <input type={type || 'text'} {...c} />}</Field>;
                })}</div>
                {typeof children === 'function' ? children(v, set) : children}
                <footer><Btn onClick={onClose}>Cancel</Btn><button className="btn dark" disabled={busy}>{busy ? 'Ruko…' : button}</button></footer>
            </form>
        </Modal>
    );
}
export const MOBILE = { inputMode: 'numeric', pattern: '\\d{10}', maxLength: 10, required: true, title: '10 digit mobile number' };
export const NUM = { type: 'number', step: 'any', min: 0 };
export const MODES = [['upi', 'UPI'], ['cash', 'Cash'], ['card', 'Card'], ['bank', 'Bank']];
export const VTYPES = [['hatch', 'Hatchback'], ['sedan', 'Sedan'], ['suv', 'SUV'], ['bike', 'Bike']];

/* ---- photos ---- */
export const Photo = ({ src, label, onDelete }) => <figure className="photo"><a href={src} target="_blank" rel="noreferrer"><img src={src} alt={label} loading="lazy" /></a><figcaption>{label}</figcaption>{onDelete && <button type="button" onClick={onDelete} aria-label={label + ' photo hatayein'}><X size={13} /></button>}</figure>;
export const AddPhoto = ({ onPick, label = 'Add', front }) => (
    <label className="addphoto"><Camera size={20} /><span>{label}</span><input type="file" accept="image/*" capture={front ? 'user' : 'environment'} onChange={(e) => { const f = e.target.files[0]; e.target.value = ''; if (f) onPick(f); }} /></label>
);
/** Photos taken before the job exists: kept in memory, uploaded right after it is created. */
export function useDraftPhotos(labels) {
    const [list, set] = useState([]);
    const next = labels.find((l) => !list.some((p) => p.label === l)) || `Extra ${list.length + 1}`;
    return { list, next, add: async (f) => { const blob = await shrink(f); set((l) => [...l, { blob, url: URL.createObjectURL(blob), label: next }]); }, remove: (p) => { URL.revokeObjectURL(p.url); set((l) => l.filter((x) => x !== p)); } };
}
export const getPlace = () => new Promise((ok, no) => {
    if (!navigator.geolocation) return no(new Error('Is phone me GPS nahi mil raha.'));
    navigator.geolocation.getCurrentPosition((p) => ok({ lat: p.coords.latitude, lng: p.coords.longitude }), (e) => no(new Error(e.code === 1 ? 'Location permission allow karein.' : 'Location nahi mili. GPS on karke try karein.')), { enableHighAccuracy: true, timeout: 20000, maximumAge: 10000 });
});
