import { useEffect, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { Bell, Car, ChartColumn, Users } from 'lucide-react';
import { api, day, inr, lakh, post, put, relDay } from '../api';
import { Btn, Card, Chip, Field, FormModal, Head, Kpi, Load, MOBILE, Modal, Pager, Pill, Plate, toast, useApi, useBusy, useMe, VTYPES } from '../ui';

const SEG = [['', 'Sab'], ['vip', 'VIP'], ['b2b', 'Fleet / B2B'], ['package', 'Package wale'], ['lost', 'Lost (60+ din)']];
const FIELDS = [['name', 'Naam', { required: true }], ['mobile', 'Mobile (WhatsApp)', MOBILE], ['email', 'Email', { type: 'email' }], ['type', 'Type', { type: 'select', options: [['individual', 'Individual'], ['b2b', 'Fleet / B2B']], value: 'individual' }], ['tags', 'Tags (comma se)', { placeholder: 'VIP, fleet' }], ['notes', 'Notes', { full: true }]];
const clean = (v) => ({ ...v, tags: (v.tags || '').split(',').map((t) => t.trim()).filter(Boolean) });

function Broadcast({ onClose }) {
    const [seg, setSeg] = useState('lost');
    const [body, setBody] = useState('');
    const [n, setN] = useState(null);
    const [busy, run] = useBusy();
    useEffect(() => { setN(null); let live = true; post('customers/broadcast', { segment: seg || null, count_only: true }).then((r) => live && setN(r.count), () => {}); return () => { live = false; }; }, [seg]);
    return <Modal title="WhatsApp broadcast" onClose={onClose}><form onSubmit={(e) => { e.preventDefault(); if (window.confirm(`${n} customers ke liye message banega. Theek hai?`)) run(async () => { const r = await post('customers/broadcast', { segment: seg || null, body }); toast(`${r.count} message ready. WhatsApp page se dekhein.`); onClose(); }); }}>
        <Field label="Kisko"><select value={seg} onChange={(e) => setSeg(e.target.value)}>{SEG.map(([a, b]) => <option key={a} value={a}>{b}</option>)}</select></Field><p className="mut sm" style={{ margin: '6px 0 12px' }}>{n === null ? '…' : `${n} customers (jinhone message band kiye hain unhe chhod kar)`}</p>
        <Field label="Message" hint="Aage “Hi naam,” apne aap lagega."><textarea rows="4" required maxLength="900" value={body} onChange={(e) => setBody(e.target.value)} placeholder="Is hafte foam wash par 20% off!" /></Field>
        <footer><button className="btn green" disabled={busy || !n}>Message banayein</button></footer></form></Modal>;
}
function ImportCsv({ onDone, onClose }) {
    const [busy, run] = useBusy();
    const [res, setRes] = useState(null);
    return <Modal title="Customers import" onClose={onClose}>{res ? <><p>{res.customers} naye customers aur {res.vehicles} vehicles jud gaye.</p>{res.skipped_lines.length > 0 && <p className="red">In lines me naam ya mobile galat tha: {res.skipped_lines.join(', ')}</p>}<footer><Btn kind="dark" onClick={onClose}>Theek hai</Btn></footer></> : <form onSubmit={(e) => { e.preventDefault(); const form = new FormData(e.currentTarget); run(async () => { setRes(await api('customers/import', { method: 'POST', form })); onDone(); }); }}>
        <p className="mut" style={{ marginBottom: 10 }}>Excel ko CSV me save karke daaliye. Pehli line: <b>name, mobile, vehicle_number, vehicle_type, model, email</b>. Pehle se maujood mobile dobara nahi judega.</p><input type="file" name="file" accept=".csv,text/csv" required /><footer><button className="btn dark" disabled={busy}>Import karein</button></footer></form>}</Modal>;
}

export default function Customers() {
    const me = useMe();
    const [p, setP] = useSearchParams();
    const [text, setText] = useState('');
    const [q, setQ] = useState('');
    const [seg, setSeg] = useState('');
    const [page, setPage] = useState(1);
    const list = useApi('customers?' + new URLSearchParams({ page, ...(q && { q }), ...(seg && { segment: seg }) }));
    const id = p.get('id') || list.data?.rows[0]?.id;
    const one = useApi(id ? 'customers/' + id : null);
    const [box, setBox] = useState(null);
    useEffect(() => { const t = setTimeout(() => { setQ(text.trim()); setPage(1); }, 300); return () => clearTimeout(t); }, [text]);
    const done = (c) => { one.set(c); list.reload(); };
    const c = one.data;
    return <>
        <Head title="Customers & Vehicles" sub="Har customer ki saari gaadiyan, visit history, package balance, follow-up · tags (VIP, B2B, fleet)"><Btn onClick={() => setBox('import')}>Import</Btn>{me.can('staff') && <Btn kind="green" onClick={() => setBox('cast')}>WhatsApp broadcast</Btn>}<Btn kind="dark" onClick={() => setBox('add')}>Add customer</Btn></Head>
        <Load q={list}>{(d) => <>
            <div className="kpis"><Kpi icon={Users} label="Customers" value={d.stats.total.toLocaleString('en-IN')} note={`+${d.stats.new} this month`} tone="green" /><Kpi icon={ChartColumn} label="Repeat rate" value={d.stats.repeat + '%'} /><Kpi icon={Car} label="Fleet / B2B" value={d.stats.b2b} note={d.stats.b2b_vehicles > 0 && `${d.stats.b2b_vehicles} vehicles registered`} /><Kpi icon={Bell} label="Lost (60+ days)" value={d.stats.lost} note="win-back offer bhejein" tone="red" onClick={() => { setSeg('lost'); setPage(1); }} /></div>
            <div className="acts" style={{ marginBottom: 12 }}><input className="inp" style={{ width: 230, fontWeight: 400 }} value={text} onChange={(e) => setText(e.target.value)} placeholder="Naam, mobile, vehicle" aria-label="Customer dhoondhein" />{SEG.map(([a, b]) => <Chip key={a} on={seg === a} onClick={() => { setSeg(a); setPage(1); }}>{b}</Chip>)}</div>
            <div className="split"><div className="card tab"><div className="tw"><table><thead><tr><th>Customer</th><th>Vehicles</th><th>Visits</th><th>Last visit</th><th>Spent</th><th>Package</th><th>Next due</th></tr></thead><tbody>{d.rows.map((x) => <tr key={x.id} className={'pick' + (x.id === +id ? ' sel' : '')} onClick={() => setP({ id: x.id })}><td><button onClick={() => setP({ id: x.id })}>{x.name}</button>{x.type === 'b2b' && ' (B2B)'} {x.tags.includes('VIP') && <Pill c="gold">VIP</Pill>}<br /><span className="mut sm">{x.mobile}</span></td><td className="nowrap">{x.vehicles.length > 3 ? `${x.vehicles.length} cars` : x.vehicles.length ? <><Plate>{x.vehicles[0].plate}</Plate>{x.vehicles.length > 1 && ` +${x.vehicles.length - 1}`}</> : '—'}</td><td>{x.visits}</td><td className="nowrap">{relDay(x.last_visit)}</td><td className="nowrap">{lakh(x.spent)}</td><td>{x.package ? <Pill c={x.package.tier}>{x.package.tier[0].toUpperCase() + x.package.tier.slice(1)}</Pill> : '—'}</td><td className="nowrap">{day(x.next_due)}</td></tr>)}</tbody></table></div>{!d.rows.length && <p className="empty">Koi customer nahi mila.</p>}<Pager page={d.page} pages={d.pages} go={setPage} /></div>
                {c && <Card title={`${c.name} · history`} right={<button className="link" onClick={() => setBox('edit')}>Edit</button>}>
                    <p className="sm mut" style={{ marginBottom: 8 }}>{c.mobile} · {c.visits} visits · {inr(c.spent)}</p><div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', marginBottom: 8, alignItems: 'center' }}>{c.vehicles.map((v) => <span key={v.id} title={v.model}><Plate>{v.plate}</Plate></span>)}<button className="link sm" onClick={() => setBox('car')}>+ Vehicle</button></div>
                    {c.bought.slice(0, 2).map((b) => <p key={b.id} className="sm">{b.package}: {b.left === null ? 'unlimited' : `${b.left} left`} · {day(b.expires_on)} tak <Pill>{b.status}</Pill></p>)}
                    <div className="tw" style={{ maxHeight: 360, overflowY: 'auto', marginTop: 8 }}><table><thead><tr><th>Date</th><th>Service</th><th>Amt</th></tr></thead><tbody>{c.history.map((h) => <tr key={h.id}><td className="nowrap"><Link to={'/jobs/' + h.id}>{day(h.date)}</Link></td><td>{h.service}{h.photos > 0 && <span className="mut sm"> · {h.photos} photo</span>}</td><td className="nowrap">{h.package && !h.amount ? 'Pkg' : h.amount === null ? '—' : inr(h.amount)}</td></tr>)}</tbody></table></div>{!c.history.length && <p className="mut">Abhi tak koi visit nahi.</p>}{c.notes && <p className="mut sm" style={{ marginTop: 8 }}>Notes: {c.notes}</p>}</Card>}</div>
        </>}</Load>
        {box === 'add' && <FormModal title="Add customer" onClose={() => setBox(null)} fields={[...FIELDS, ['vehicle_number', 'Vehicle number', {}], ['vehicle_type', 'Vehicle type', { type: 'select', options: VTYPES, value: 'sedan' }], ['model', 'Model', {}]]} submit={async (v) => { const n = await post('customers', clean(v)); setP({ id: n.id }); list.reload(); toast('Customer jud gaya.'); }} />}
        {box === 'edit' && <FormModal title="Customer edit" init={{ ...c, tags: c.tags.join(', ') }} onClose={() => setBox(null)} fields={[...FIELDS, ['wa_opt_out', 'Reminder aur offer message mat bhejo', { type: 'checkbox', full: true }]]} submit={async (v) => done(await put('customers/' + c.id, clean(v)))} />}
        {box === 'car' && <FormModal title="Vehicle jodein" onClose={() => setBox(null)} fields={[['number', 'Vehicle number', { required: true }], ['type', 'Type', { type: 'select', options: VTYPES, value: 'sedan' }], ['model', 'Model', {}], ['color', 'Colour', {}]]} submit={async (v) => done(await post(`customers/${c.id}/vehicles`, v))} />}
        {box === 'cast' && <Broadcast onClose={() => setBox(null)} />}{box === 'import' && <ImportCsv onDone={list.reload} onClose={() => setBox(null)} />}
    </>;
}
