const cookie = (n) => decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith(n + '='))?.split('=').slice(1).join('=') || '');

/** One fetch wrapper for the whole app. Throws an Error with a message that can be shown as it is. */
export async function api(path, { method = 'GET', body, form } = {}) {
    let r;
    try {
        r = await fetch('/api/' + path, {
            method,
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-XSRF-TOKEN': cookie('XSRF-TOKEN'), ...(body ? { 'Content-Type': 'application/json' } : {}) },
            body: form || (body ? JSON.stringify(body) : undefined),
        });
    } catch {
        throw new Error('Internet connection check karein.');
    }
    const data = await r.json().catch(() => null);
    if (r.ok) return data;
    if (r.status === 401 && !['login', 'me', 'otp', 'otp/verify'].includes(path)) window.dispatchEvent(new Event('signed-out'));
    const first = data?.errors && Object.values(data.errors)[0]?.[0];
    const e = new Error(first || { 401: 'Login karein.', 404: 'Record nahi mila.', 413: 'File bahut badi hai.', 419: 'Page purana ho gaya. Refresh karein.', 429: 'Bahut jaldi jaldi. Thodi der ruk kar try karein.', 500: 'Server me dikkat aayi. Dobara try karein.' }[r.status] || data?.message || 'Kuch galat ho gaya.');
    e.status = r.status;
    e.errors = data?.errors || {};
    throw e;
}
export const post = (p, body = {}) => api(p, { method: 'POST', body });
export const put = (p, body = {}) => api(p, { method: 'PUT', body });

/** Shrinks a phone photo to about 1400px before upload. */
export async function shrink(file, max = 1400, type = 'image/jpeg') {
    try {
        const img = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const k = Math.min(1, max / Math.max(img.width, img.height));
        const c = Object.assign(document.createElement('canvas'), { width: Math.round(img.width * k), height: Math.round(img.height * k) });
        c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
        const blob = await new Promise((ok) => c.toBlob(ok, type, 0.82));
        return blob || file;
    } catch {
        return file;
    }
}
export async function upload(path, file, fields = {}, name = 'photo') {
    const form = new FormData();
    form.append(name, await shrink(file), 'photo.jpg');
    Object.entries(fields).forEach(([k, v]) => form.append(k, v));
    return api(path, { method: 'POST', form });
}

/* ---- formatting, always in Indian time ---- */
const TZ = 'Asia/Kolkata';
const f = (o) => new Intl.DateTimeFormat('en-IN', { timeZone: TZ, ...o });
const asDate = (d) => (d instanceof Date ? d : new Date(/^\d{4}-\d\d-\d\d$/.test(d) ? d + 'T12:00:00+05:30' : d));
export const time = (d) => (d ? f({ hour: 'numeric', minute: '2-digit', hour12: true }).format(asDate(d)).toUpperCase() : '—');
export const day = (d) => (d ? f({ day: '2-digit', month: 'short' }).format(asDate(d)) : '—');
export const fullDay = (d) => (d ? f({ weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' }).format(asDate(d)) : '—');
export const ymd = (d = new Date()) => new Intl.DateTimeFormat('en-CA', { timeZone: TZ }).format(asDate(d));
export const hourOf = (d) => +new Intl.DateTimeFormat('en-GB', { timeZone: TZ, hour: '2-digit', hourCycle: 'h23' }).format(asDate(d));
export const addDays = (s, n) => ymd(new Date(asDate(s).getTime() + n * 864e5));
export const relDay = (d) => (!d ? '—' : ymd(d) === ymd() ? 'Today' : ymd(d) === addDays(ymd(), -1) ? 'Yesterday' : day(d));
export const localInput = (d) => (d ? new Date(asDate(d).getTime() + 5.5 * 36e5).toISOString().slice(0, 16) : '');
export const fromLocal = (s) => (s ? s + ':00+05:30' : null);
export const monthLabel = (m) => f({ month: 'short', year: 'numeric' }).format(asDate(m + '-15'));
export const inr = (n) => (n < 0 ? '−₹' : '₹') + Math.abs(Math.round((+n || 0) * 100) / 100).toLocaleString('en-IN');
export const lakh = (n) => (Math.abs(n) >= 1e7 ? inr((n / 1e7).toFixed(2)) + ' Cr' : Math.abs(n) >= 1e5 ? inr((n / 1e5).toFixed(2)) + ' L' : inr(Math.round(n)));
export const hour12 = (h) => `${h % 12 || 12}${h < 12 || h === 24 ? 'a' : 'p'}`;
