import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { Headphones } from 'lucide-react';
import { api, post, put, shrink } from '../api';
import { Btn, Card, Field, FormModal, Head, Load, NUM, Rows, getPlace, toast, useApi, useBusy, useMe } from '../ui';

const PRICES = ['price_hatch', 'price_sedan', 'price_suv', 'price_bike'];
function ShopImages({ init, children }) {
    const [images, onChange] = useState(init); // kept apart, so an upload does not undo unsaved changes on this page
    const [busy, run] = useBusy();
    const save = (kind, file) => file && run(async () => {
        const form = new FormData();
        const png = kind === 'logo'; // a logo may have a see-through background, which JPG would turn black
        form.append('image', await shrink(file, png ? 800 : 1600, png ? 'image/png' : 'image/jpeg'), png ? 'logo.png' : 'photo.jpg');
        onChange(await api('settings/image/' + kind, { method: 'POST', form }));
    }, 'Photo save ho gayi.');
    return <Card title="Shop ki photo aur logo"><div className="grid2">{[['photo', 'Shop ki photo'], ['logo', 'Logo']].map(([k, label]) => <div key={k}><p className="sec" style={{ marginTop: 0 }}>{label}</p><div className="shoppic">{images[k] ? <img src={images[k]} alt={label} /> : <span className="mut sm">Abhi nahi hai</span>}</div>
        <div className="acts" style={{ marginTop: 8 }}><label className="btn s">{busy ? 'Ruk jaiye…' : images[k] ? 'Badlein' : 'Upload karein'}<input type="file" accept="image/*" hidden disabled={busy} aria-label={label} onChange={(e) => { save(k, e.target.files[0]); e.target.value = ''; }} /></label>{images[k] && <button className="link red sm" disabled={busy} onClick={() => window.confirm(`${label} hatayein?`) && run(async () => onChange(await api('settings/image/' + k, { method: 'DELETE' })))}>Hatayein</button>}</div></div>)}</div>
        <div style={{ marginTop: 12 }}>{children}</div>
        <p className="mut sm" style={{ marginTop: 8 }}>WhatsApp yeh photo message ke link se uthata hai, isliye template me {'{link}'} zaroor rakhein. Send dabane se pehle 2 second rukein, taaki photo aa jaye. Logo bill, invoice PDF aur booking page par bhi dikhta hai.</p></Card>;
}

export default function Settings() {
    const me = useMe();
    const q = useApi('settings');
    const [v, set] = useState(null);
    const [branch, setBranch] = useState(null);
    const [clear, setClear] = useState(false);
    const [busy, run] = useBusy();
    useEffect(() => { q.data && set({ settings: { ...q.data.settings, wa_token: '' }, services: q.data.services, templates: q.data.templates }); }, [q.data]);
    if (!v) return <Load q={q}>{() => null}</Load>;
    const s = v.settings;
    const F = (k, label, p = {}) => <Field key={k} label={label} hint={p.hint} className={p.full ? 'full' : ''}>{p.options ? <select value={s[k]} onChange={(e) => set({ ...v, settings: { ...s, [k]: e.target.value } })}>{p.options.map(([a, b]) => <option key={a} value={a}>{b}</option>)}</select> : <input type={p.type || 'text'} placeholder={p.placeholder} autoComplete="off" value={s[k] ?? ''} onChange={(e) => set({ ...v, settings: { ...s, [k]: e.target.value } })} />}</Field>;
    const svc = (i, d) => set({ ...v, services: v.services.map((x, k) => (k === i ? { ...x, ...d } : x)) });
    const tpl = (i, d) => set({ ...v, templates: v.templates.map((x, k) => (k === i ? { ...x, ...d } : x)) });
    const num = (x) => (x === '' || x === null ? null : +x);
    const save = () => run(async () => {
        const { wa_token_set, ...settings } = s;
        q.set(await put('settings', { settings, services: v.services.map((x) => ({ ...x, id: x.id || undefined, ...Object.fromEntries(PRICES.map((p) => [p, num(x[p])])), minutes: num(x.minutes) })), templates: v.templates }));
        me.set((m) => ({ ...m, business: settings.business_name, wa_mode: settings.wa_mode === 'cloud' && settings.wa_phone_id && (wa_token_set || settings.wa_token) ? 'cloud' : 'link' }));
    }, 'Settings save ho gayi.');
    const place = () => run(async () => { const p = await getPlace(); setBranch((b) => ({ ...b, ...p })); toast('Location mil gayi. Save dabayein.'); });
    return <>
        <Head title="Settings & 24/7 Support" sub="Service types, price list, shop photo aur logo, WhatsApp templates, review links, roles, branches, help desk"><Btn kind="dark" busy={busy} onClick={save}>Save</Btn></Head>
        <div className="split" style={{ gridTemplateColumns: 'minmax(0,1.9fr) minmax(290px,1fr)' }}>
            <div className="stack">
                <Card title="Service types" right={<button className="link" onClick={() => set({ ...v, services: [...v.services, { name: '', category: 'wash', price_hatch: null, price_sedan: null, price_suv: null, price_bike: null, minutes: 30, remind_days: 15, active: true }] })}>+ Service type</button>}>
                    <div className="tw"><table className="pt"><thead><tr><th>Service</th><th>Minutes</th><th>Remind (din)</th><th>Incentive</th><th>On</th></tr></thead><tbody>{v.services.map((x, i) => <tr key={x.id || 'n' + i}><td><input style={{ minWidth: 150 }} value={x.name} onChange={(e) => svc(i, { name: e.target.value })} aria-label="Service" /></td><td><input type="number" min="1" value={x.minutes ?? ''} onChange={(e) => svc(i, { minutes: e.target.value })} aria-label="Minutes" /></td><td><input type="number" min="1" value={x.remind_days} onChange={(e) => svc(i, { remind_days: e.target.value })} aria-label="Reminder days" /></td><td><select value={x.category} onChange={(e) => svc(i, { category: e.target.value })} aria-label="Incentive type"><option value="wash">Wash</option><option value="detailing">Detailing</option></select></td><td><input type="checkbox" style={{ minWidth: 0, width: 17 }} checked={x.active} onChange={(e) => svc(i, { active: e.target.checked })} aria-label="Active" /></td></tr>)}</tbody></table></div></Card>
                <Card title="Price list">{F('price_mode', 'Bill ka amount', { options: [['manual', 'Last me haath se bharein'], ['list', 'Price list se apne aap']], hint: s.price_mode === 'manual' ? 'Job me sirf service chuni jayegi. Customer jitna de, woh amount gaadi ready hone par bharein. Neeche ke price sirf yaad dilane ke liye dikhenge, khaali bhi chhod sakte hain.' : 'Nayi job me neeche ka price apne aap lagega. Khaali price = us vehicle type me service nahi.' })}
                    <div className="tw" style={{ marginTop: 11 }}><table className="pt"><thead><tr><th>Service</th><th>Hatch</th><th>Sedan</th><th>SUV</th><th>Bike</th></tr></thead><tbody>{v.services.map((x, i) => <tr key={x.id || 'n' + i}><td>{x.name || '—'}</td>{PRICES.map((p) => <td key={p}><input type="number" min="0" placeholder="—" value={x[p] ?? ''} onChange={(e) => svc(i, { [p]: e.target.value })} aria-label={`${x.name} ${p.slice(6)} price`} /></td>)}</tr>)}</tbody></table></div></Card>
                <ShopImages init={q.data.images}>{F('wa_image', 'WhatsApp message me kya dikhe', { options: [['photo', 'Shop ki photo'], ['logo', 'Logo']] })}</ShopImages>
                <Card title="WhatsApp templates"><div className="grid2">{v.templates.map((t, i) => t.key !== 'otp' && <div key={t.key} className="wabox"><b className="t">{t.title}</b><textarea className="inp" rows="4" style={{ marginTop: 6, fontSize: 13 }} value={t.body} onChange={(e) => tpl(i, { body: e.target.value })} aria-label={t.title} />{s.wa_mode === 'cloud' && <input className="inp" style={{ marginTop: 6 }} placeholder="Meta template name" value={t.meta_name ?? ''} onChange={(e) => tpl(i, { meta_name: e.target.value || null })} aria-label={`${t.title} Meta template name`} />}</div>)}</div><p className="mut sm" style={{ marginTop: 8 }}>{'{name} {car} {plate}'} jaise shabd apne aap bharte hain, unhe mat badlein.</p></Card>
                <Card title="WhatsApp sending"><div className="grid2">{F('wa_mode', 'Kaise bhejna hai', { options: [['link', 'Ek tap me WhatsApp kholo (free)'], ['cloud', 'Auto: WhatsApp Cloud API (Meta)']] })}{F('reminders_on', 'Roz ke reminder', { options: [['1', 'On'], ['0', 'Off']] })}{s.wa_mode === 'cloud' && <>{F('wa_phone_id', 'Phone number ID')}{F('wa_token', 'Access token', { type: 'password', placeholder: s.wa_token_set ? 'Saved hai, badalna ho to likhein' : '' })}{F('wa_version', 'Graph API version')}{F('wa_header', 'Template me image header', { options: [['0', 'Nahi'], ['1', 'Haan, sab me shop photo jaye']], hint: 'Haan tabhi karein jab Meta me har template image header ke saath approve ho.' })}{v.templates.map((t, i) => t.key === 'otp' && <Field key="otp" label="OTP template name (Meta)"><input value={t.meta_name ?? ''} onChange={(e) => tpl(i, { meta_name: e.target.value || null })} /></Field>)}</>}</div>{s.wa_mode === 'cloud' && <p className="mut sm" style={{ marginTop: 8 }}>Har template Meta Business me approve hona zaroori hai, aur {'{}'} wale shabd usi order me {'{{1}}, {{2}}'} hone chahiye.</p>}</Card>
                <Card title="Business & GST"><div className="grid2">{F('business_name', 'Business name')}{F('gstin', 'GSTIN')}{F('phone', 'Phone')}{F('upi_id', 'UPI ID (QR ke liye)', { placeholder: 'name@bank' })}{F('gst_rate', 'GST %', { type: 'number' })}{F('gst_mode', 'Price list me GST', { options: [['exclusive', 'Alag se lagega'], ['inclusive', 'Price me shaamil hai']] })}</div></Card>
                <Card title="Salary & incentive"><div className="grid3">{F('incentive_wash', 'Per wash ₹', { type: 'number' })}{F('incentive_detailing', 'Per detailing ₹', { type: 'number' })}{F('incentive_qc', 'Per QC ₹', { type: 'number' })}{F('work_days', 'Mahine ke work days', { type: 'number' })}{F('late_grace_min', 'Late grace (min)', { type: 'number' })}{F('payout_day', 'Payout tareekh', { type: 'number' })}</div></Card>
            </div>
            <div className="stack">
                <Card title="Links on bill"><div className="stack" style={{ gap: 10 }}>{F('google_review', 'Google review', { placeholder: 'https://g.page/…' })}{F('instagram', 'Instagram', { placeholder: 'https://instagram.com/…' })}{F('facebook', 'Facebook', { placeholder: 'https://facebook.com/…' })}</div></Card>
                <Card title="Roles"><Rows rows={[['Owner', 'Everything'], ['Manager', 'Jobs, bills, staff'], ['Front desk', 'Job sheet, bills'], ['Washer (app)', 'Own jobs, photos, attendance']]} /></Card>
                <Card title="Branches" right={<button className="link" onClick={() => setBranch({ name: '', radius_m: 50, bays: 4, cars_per_hour: 6, open_hour: 9, close_hour: 18 })}>+ Branch</button>}>{q.data.branches.map((b) => <div key={b.id} style={{ display: 'flex', justifyContent: 'space-between', gap: 8, padding: '6px 0' }}><span><b>{b.name}</b><br /><span className="mut sm">{b.bays} bays · {b.lat ? `GPS set, ${b.radius_m} m` : <span className="red">GPS location set nahi hai</span>}</span></span><button className="link" onClick={() => setBranch(b)}>Edit</button></div>)}</Card>
                <Link className="support" to="/support"><Headphones size={26} /><span><b>24/7 Customer Support</b><small>Chat · call · ticket in app</small></span></Link>
                {q.data.demo && <Card title="Demo data"><p className="sm" style={{ marginBottom: 9 }}>Abhi CRM me sample customers, jobs, bills aur staff hain. Asli kaam shuru karne se pehle hata dein.</p><Btn kind="red" onClick={() => setClear(true)}>Demo data hatayein</Btn></Card>}
                <Card title="Support contact"><div className="stack" style={{ gap: 10 }}>{F('support_phone', 'Support phone / WhatsApp')}{F('support_email', 'Ticket email', { type: 'email' })}</div></Card>
            </div>
        </div>
        {clear && <FormModal title="Demo data hatayein" button="Sab hatayein" onClose={() => setClear(false)} fields={[['password', 'Aapka password', { type: 'password', required: true, autoComplete: 'current-password', full: true }]]} submit={async (x) => { q.set(await post('settings/clear-demo', x)); toast('Demo data hat gaya.'); }}><p className="tip" style={{ marginTop: 12 }}>Saare customers, jobs, bills, photos aur staff hat jayenge, aapke khud ke daale hue bhi. Services, packages aur templates rahenge. Yeh wapas nahi aayega.</p></FormModal>}
        {branch && <FormModal key={branch.lat ?? 'x'} title={branch.id ? branch.name : 'Nayi branch'} init={branch} onClose={() => setBranch(null)} fields={[['name', 'Naam', { required: true }], ['phone', 'Phone', {}], ['address', 'Address', { full: true }], ['lat', 'Latitude', { type: 'number', step: 'any' }], ['lng', 'Longitude', { type: 'number', step: 'any' }], ['radius_m', 'Attendance radius (m)', { type: 'number', min: 20, required: true }], ['bays', 'Bays', { type: 'number', min: 1, required: true }], ['cars_per_hour', 'Cars / hour', { type: 'number', min: 1, required: true }], ['open_hour', 'Khulne ka ghanta (0-23)', { ...NUM, step: 1, max: 23, required: true }], ['close_hour', 'Band ka ghanta (1-24)', { ...NUM, step: 1, max: 24, required: true }]]}
            submit={async (b) => { const r = branch.id ? await put('branches/' + branch.id, b) : await post('branches', b); q.set(r); me.set((m) => ({ ...m, branches: r.branches.map(({ id, name }) => ({ id, name })), branch: r.branches.find((x) => x.id === m.branch.id) })); toast('Branch save ho gayi.'); }}><div style={{ marginTop: 10 }}><Btn kind="s" busy={busy} onClick={place}>Main abhi shop par hoon, yahi location lein</Btn></div></FormModal>}
    </>;
}
