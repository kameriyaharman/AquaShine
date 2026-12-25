import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { day, inr, post, put } from '../api';
import { Btn, FormModal, Head, Load, MOBILE, MODES, NUM, Pill, toast, useApi, useMe } from '../ui';

const TIERS = [['silver', 'Silver'], ['gold', 'Gold'], ['platinum', 'Platinum'], ['bike', 'Bike']];
const tier = (t) => <Pill c={t}>{t[0].toUpperCase() + t.slice(1)}</Pill>;
export const contents = (p) => p.items.map((i) => `${i.qty === null ? 'Unlimited' : i.qty} ${i.name.toLowerCase()}`).join(' + ');

function Items({ v, set, services }) {
    const up = (i, d) => set({ ...v, items: v.items.map((x, k) => (k === i ? { ...x, ...d } : x)) });
    return <div style={{ marginTop: 12 }}><p className="sec">Isme kya hai</p>{v.items.map((it, i) => <div key={i} style={{ display: 'flex', gap: 8, marginBottom: 8, alignItems: 'center' }}><select className="inp" value={it.service_id} onChange={(e) => up(i, { service_id: +e.target.value })} aria-label="Service">{services.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</select><input className="inp" style={{ width: 120 }} type="number" min="1" placeholder="Unlimited" value={it.qty ?? ''} onChange={(e) => up(i, { qty: e.target.value ? +e.target.value : null })} aria-label="Kitni baar" /><button type="button" className="red" onClick={() => set({ ...v, items: v.items.filter((_, k) => k !== i) })} aria-label="Hatayein">✕</button></div>)}
        <Btn kind="s" onClick={() => set({ ...v, items: [...v.items, { service_id: services.find((s) => !v.items.some((x) => x.service_id === s.id))?.id || services[0].id, qty: 1 }] })}>+ Service</Btn><p className="mut sm">Khaali chhodne par unlimited.</p></div>;
}
export default function Packages() {
    const me = useMe();
    const go = useNavigate();
    const q = useApi('packages');
    const svc = useApi('services');
    const [box, setBox] = useState(null);
    const services = svc.data?.services || [];
    return <>
        <Head title="Package Management" sub="Prepaid wash packs & monthly memberships: har job par auto deduct, balance bill par, renewal reminder"><Btn onClick={() => setBox({ sell: {} })}>Sell package</Btn>{me.can('staff') && <Btn kind="dark" onClick={() => setBox({ edit: { items: [{ service_id: services[0]?.id, qty: 5 }], active: true } })} disabled={!services.length}>Create package</Btn>}</Head>
        <Load q={q}>{(d) => <>
            <div className="kpis" style={{ gridTemplateColumns: 'repeat(auto-fit,minmax(215px,1fr))' }}>{d.packages.filter((p) => p.active || me.can('staff')).map((p) => <div key={p.id} className={'card pack ' + p.tier} style={{ opacity: p.active ? 1 : 0.55 }}><div style={{ display: 'flex', justifyContent: 'space-between', gap: 8 }}><h3>{p.name}</h3>{tier(p.tier)}</div><b className="p">{inr(p.price)}{p.monthly && '/mo'}</b><p className="mut sm">{contents(p)} · {p.validity_days} days</p><p className="sm" style={{ marginTop: 4, display: 'flex', justifyContent: 'space-between' }}><span><b>{p.active_count}</b> active{!p.active && ' · band hai'}</span>{me.can('staff') && <button className="link" onClick={() => setBox({ edit: p })}>Edit</button>}</p></div>)}</div>
            <div className="card tab"><div className="tw"><table><thead><tr><th>Customer</th><th>Package</th><th>Bought</th><th>Used</th><th>Left</th><th>Expiry</th><th>Status</th><th /></tr></thead><tbody>{d.sold.map((s) => <tr key={s.id}><td>{s.customer}</td><td>{tier(s.tier)}</td><td>{day(s.bought_on)}</td><td>{s.used}{s.total !== null && ` / ${s.total}`}</td><td>{s.left ?? '∞'}</td><td>{day(s.expires_on)}</td><td><Pill>{s.status}</Pill></td><td>{s.status !== 'Active' && <Btn kind="s" onClick={() => setBox({ sell: { name: s.customer, customer_id: s.customer_id, package_id: s.package_id } })}>Renew</Btn>}</td></tr>)}</tbody></table></div>{!d.sold.length && <p className="empty">Abhi koi package nahi bika.</p>}</div>
            {box?.sell && <Sell init={box.sell} packages={d.packages.filter((p) => p.active)} onClose={() => setBox(null)} onDone={(r) => { q.set(r); toast('Package bik gaya.'); go('/billing?id=' + r.invoice_id); }} />}
            {box?.edit && <FormModal title={box.edit.id ? box.edit.name : 'Create package'} init={box.edit} onClose={() => setBox(null)} fields={[['name', 'Naam', { required: true }], ['tier', 'Tier', { type: 'select', options: TIERS, value: 'silver' }], ['price', 'Price ₹', { ...NUM, required: true, min: 1 }], ['validity_days', 'Validity (din)', { type: 'number', min: 1, required: true, value: 60 }], ['vehicle_class', 'Kiske liye', { type: 'select', options: [['car', 'Car'], ['bike', 'Bike']], value: 'car' }], ['monthly', 'Monthly membership', { type: 'checkbox' }], ['active', 'Bikri chalu', { type: 'checkbox' }], ['items', '', { hidden: true }]].filter((f) => f[0] !== 'items')}
                submit={async (v) => { const body = { ...v, items: (v.items || box.edit.items).map(({ service_id, qty }) => ({ service_id, qty })) }; q.set(box.edit.id ? await put('packages/' + box.edit.id, body) : await post('packages', body)); toast('Package save ho gaya.'); }}>{(v, set) => <Items v={{ ...v, items: v.items || box.edit.items }} set={set} services={services} />}</FormModal>}
        </>}</Load>
    </>;
}
function Sell({ init, packages, onClose, onDone }) {
    const c = useApi(init.customer_id ? 'customers/' + init.customer_id : null);
    if (init.customer_id && !c.data) return null;
    return <FormModal title="Sell package" init={{ ...init, mobile: c.data?.mobile }} onClose={onClose} button="Bill banayein" fields={[['name', 'Customer', { required: true }], ['mobile', 'Mobile', MOBILE], ['package_id', 'Package', { type: 'select', options: packages.map((p) => [p.id, `${p.name} · ${inr(p.price)}`]), value: packages[0]?.id }], ['mode', 'Payment', { type: 'select', options: [['', 'Baad me'], ...MODES], value: 'upi' }]]} submit={async (v) => onDone(await post('packages/sell', v))} />;
}
