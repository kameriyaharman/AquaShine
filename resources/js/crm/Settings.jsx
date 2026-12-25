import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { Headphones } from 'lucide-react';
import { post, put } from '../api';
import { Btn, Card, Field, FormModal, Head, Load, NUM, Rows, getPlace, toast, useApi, useBusy, useMe } from '../ui';

const PRICES = ['price_hatch', 'price_sedan', 'price_suv', 'price_bike'];
export default function Settings() {
    const me = useMe();
    const q = useApi('settings');
    const [v, set] = useState(null);
    const [branch, setBranch] = useState(null);
    const [busy, run] = useBusy();
    useEffect(() => { q.data && set({ settings: { ...q.data.settings, wa_token: '' }, services: q.data.services, templates: q.data.templates }); }, [q.data]);
    if (!v) return <Load q={q}>{() => null}</Load>;
    const s = v.settings;
    const F = (k, label, p = {}) => <Field key={k} label={label} hint={p.hint} className={p.full ? 'full' : ''}>{p.options ? <select value={s[k]} onChange={(e) => set({ ...v, settings: { ...s, [k]: e.target.value } })}>{p.options.map(([a, b]) => <option key={a} value={a}>{b}</option>)}</select> : <input type={p.type || 'text'} placeholder={p.placeholder} autoComplete="off" value={s[k] ?? ''} onChange={(e) => set({ ...v, settings: { ...s, [k]: e.target.value } })} />}</Field>;
    const svc = (i, d) => set({ ...v, services: v.services.map((x, k) => (k === i ? { ...x, ...d } : x)) });
    const tpl = (i, d) => set({ ...v, templates: v.templates.map((x, k) => (k === i ? { ...x, ...d } : x)) });
    const num = (x) => (x === '' || x === null ? null : +x);
    const save = () => run(async () => {
        const { wa_token_set, demo, ...settings } = s;
        q.set(await put('settings', { settings, services: v.services.map((x) => ({ ...x, id: x.id || undefined, ...Object.fromEntries(PRICES.map((p) => [p, num(x[p])])), minutes: num(x.minutes) })), templates: v.templates }));
        me.set((m) => ({ ...m, business: settings.business_name, wa_mode: settings.wa_mode === 'cloud' && settings.wa_phone_id && (wa_token_set || settings.wa_token) ? 'cloud' : 'link' }));
    }, 'Settings save ho gayi.');
    const place = () => run(async () => { const p = await getPlace(); setBranch((b) => ({ ...b, ...p })); toast('Location mil gayi. Save dabayein.'); });
    return <>
        <Head title="Settings & 24/7 Support" sub="Service price list (vehicle type wise), WhatsApp templates, review links, roles, branches, help desk"><Btn kind="dark" busy={busy} onClick={save}>Save</Btn></Head>
        <div className="split" style={{ gridTemplateColumns: 'minmax(0,1.9fr) minmax(290px,1fr)' }}>
            <div className="stack">
                <Card title="Services & price list" right={<button className="link" onClick={() => set({ ...v, services: [...v.services, { name: '', category: 'wash', price_hatch: null, price_sedan: null, price_suv: null, price_bike: null, minutes: 30, remind_days: 15, active: true }] })}>+ Service</button>}>
                    <div className="tw"><table className="pt"><thead><tr><th>Service</th><th>Hatch</th><th>Sedan</th><th>SUV</th><th>Bike</th><th>Minutes</th><th>Remind (din)</th><th>Incentive</th><th>On</th></tr></thead><tbody>{v.services.map((x, i) => <tr key={x.id || 'n' + i}><td><input style={{ minWidth: 120 }} value={x.name} onChange={(e) => svc(i, { name: e.target.value })} aria-label="Service" /></td>{PRICES.map((p) => <td key={p}><input type="number" min="0" placeholder="—" value={x[p] ?? ''} onChange={(e) => svc(i, { [p]: e.target.value })} aria-label={`${x.name} ${p.slice(6)} price`} /></td>)}<td><input type="number" min="1" value={x.minutes ?? ''} onChange={(e) => svc(i, { minutes: e.target.value })} aria-label="Minutes" /></td><td><input type="number" min="1" value={x.remind_days} onChange={(e) => svc(i, { remind_days: e.target.value })} aria-label="Reminder days" /></td><td><select value={x.category} onChange={(e) => svc(i, { category: e.target.value })} aria-label="Incentive type"><option value="wash">Wash</option><option value="detailing">Detailing</option></select></td><td><input type="checkbox" style={{ minWidth: 0, width: 17 }} checked={x.active} onChange={(e) => svc(i, { active: e.target.checked })} aria-label="Active" /></td></tr>)}</tbody></table></div><p className="mut sm">Price khaali = us vehicle type me service nahi.</p></Card>
                <Card title="WhatsApp templates"><div className="grid2">{v.templates.map((t, i) => t.key !== 'otp' && <div key={t.key} className="wabox"><b className="t">{t.title}</b><textarea className="inp" rows="4" style={{ marginTop: 6, fontSize: 13 }} value={t.body} onChange={(e) => tpl(i, { body: e.target.value })} aria-label={t.title} />{s.wa_mode === 'cloud' && <input className="inp" style={{ marginTop: 6 }} placeholder="Meta template name" value={t.meta_name ?? ''} onChange={(e) => tpl(i, { meta_name: e.target.value || null })} aria-label={`${t.title} Meta template name`} />}</div>)}</div><p className="mut sm" style={{ marginTop: 8 }}>{'{name} {car} {plate}'} jaise shabd apne aap bharte hain, unhe mat badlein.</p></Card>
                <Card title="WhatsApp sending"><div className="grid2">{F('wa_mode', 'Kaise bhejna hai', { options: [['link', 'Ek tap me WhatsApp kholo (free)'], ['cloud', 'Auto: WhatsApp Cloud API (Meta)']] })}{F('reminders_on', 'Roz ke reminder', { options: [['1', 'On'], ['0', 'Off']] })}{s.wa_mode === 'cloud' && <>{F('wa_phone_id', 'Phone number ID')}{F('wa_token', 'Access token', { type: 'password', placeholder: s.wa_token_set ? 'Saved hai, badalna ho to likhein' : '' })}{F('wa_version', 'Graph API version')}{v.templates.map((t, i) => t.key === 'otp' && <Field key="otp" label="OTP template name (Meta)"><input value={t.meta_name ?? ''} onChange={(e) => tpl(i, { meta_name: e.target.value || null })} /></Field>)}</>}</div>{s.wa_mode === 'cloud' && <p className="mut sm" style={{ marginTop: 8 }}>Har template Meta Business me approve hona zaroori hai, aur {'{}'} wale shabd usi order me {'{{1}}, {{2}}'} hone chahiye.</p>}</Card>
                <Card title="Business & GST"><div className="grid2">{F('business_name', 'Business name')}{F('gstin', 'GSTIN')}{F('phone', 'Phone')}{F('upi_id', 'UPI ID (QR ke liye)', { placeholder: 'name@bank' })}{F('gst_rate', 'GST %', { type: 'number' })}{F('gst_mode', 'Price list me GST', { options: [['exclusive', 'Alag se lagega'], ['inclusive', 'Price me shaamil hai']] })}</div></Card>
                <Card title="Salary & incentive"><div className="grid3">{F('incentive_wash', 'Per wash ₹', { type: 'number' })}{F('incentive_detailing', 'Per detailing ₹', { type: 'number' })}{F('incentive_qc', 'Per QC ₹', { type: 'number' })}{F('work_days', 'Mahine ke work days', { type: 'number' })}{F('late_grace_min', 'Late grace (min)', { type: 'number' })}{F('payout_day', 'Payout tareekh', { type: 'number' })}</div></Card>
            </div>
            <div className="stack">
                <Card title="Links on bill"><div className="stack" style={{ gap: 10 }}>{F('google_review', 'Google review', { placeholder: 'https://g.page/…' })}{F('instagram', 'Instagram', { placeholder: 'https://instagram.com/…' })}{F('facebook', 'Facebook', { placeholder: 'https://facebook.com/…' })}</div></Card>
                <Card title="Roles"><Rows rows={[['Owner', 'Everything'], ['Manager', 'Jobs, bills, staff'], ['Front desk', 'Job sheet, bills'], ['Washer (app)', 'Own jobs, photos, attendance']]} /></Card>
                <Card title="Branches" right={<button className="link" onClick={() => setBranch({ name: '', radius_m: 50, bays: 4, cars_per_hour: 6, open_hour: 9, close_hour: 18 })}>+ Branch</button>}>{q.data.branches.map((b) => <div key={b.id} style={{ display: 'flex', justifyContent: 'space-between', gap: 8, padding: '6px 0' }}><span><b>{b.name}</b><br /><span className="mut sm">{b.bays} bays · {b.lat ? `GPS set, ${b.radius_m} m` : <span className="red">GPS location set nahi hai</span>}</span></span><button className="link" onClick={() => setBranch(b)}>Edit</button></div>)}</Card>
                <Link className="support" to="/support"><Headphones size={26} /><span><b>24/7 Customer Support</b><small>Chat · call · ticket in app</small></span></Link>
                <Card title="Support contact"><div className="stack" style={{ gap: 10 }}>{F('support_phone', 'Support phone / WhatsApp')}{F('support_email', 'Ticket email', { type: 'email' })}</div></Card>
            </div>
        </div>
        {branch && <FormModal key={branch.lat ?? 'x'} title={branch.id ? branch.name : 'Nayi branch'} init={branch} onClose={() => setBranch(null)} fields={[['name', 'Naam', { required: true }], ['phone', 'Phone', {}], ['address', 'Address', { full: true }], ['lat', 'Latitude', { type: 'number', step: 'any' }], ['lng', 'Longitude', { type: 'number', step: 'any' }], ['radius_m', 'Attendance radius (m)', { type: 'number', min: 20, required: true }], ['bays', 'Bays', { type: 'number', min: 1, required: true }], ['cars_per_hour', 'Cars / hour', { type: 'number', min: 1, required: true }], ['open_hour', 'Khulne ka ghanta (0-23)', { ...NUM, step: 1, max: 23, required: true }], ['close_hour', 'Band ka ghanta (1-24)', { ...NUM, step: 1, max: 24, required: true }]]}
            submit={async (b) => { const r = branch.id ? await put('branches/' + branch.id, b) : await post('branches', b); q.set(r); me.set((m) => ({ ...m, branches: r.branches.map(({ id, name }) => ({ id, name })), branch: r.branches.find((x) => x.id === m.branch.id) })); toast('Branch save ho gayi.'); }}><div style={{ marginTop: 10 }}><Btn kind="s" busy={busy} onClick={place}>Main abhi shop par hoon, yahi location lein</Btn></div></FormModal>}
    </>;
}
