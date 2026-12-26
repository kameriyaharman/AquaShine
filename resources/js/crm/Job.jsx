import { useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { Camera, Check } from 'lucide-react';
import { api, fromLocal, inr, localInput, post, put, time, upload } from '../api';
import { AddPhoto, Btn, Card, WaPreview, Head, Load, Modal, MODES, Photo, Pill, Rows, STAGE, sendWa, toast, useApi, useBusy, useMe, waWindow } from '../ui';
import { JobFields } from './NewJob';

const LABELS = ['Before · front', 'Before · rear', 'Before · left', 'Before · right', 'Foam stage', 'Interior done', 'After · shine', 'Damage'];
const FLOW = ['received', 'washing', 'detailing', 'qc', 'ready', 'delivered'];

export function Pay({ invoice, onDone, onClose }) {
    const [mode, setMode] = useState('upi');
    const [amount, setAmount] = useState(invoice.due);
    const [busy, run] = useBusy();
    return <Modal title={`${invoice.code} · payment`} onClose={onClose}><form onSubmit={(e) => { e.preventDefault(); run(async () => { await post(`invoices/${invoice.id}/pay`, { amount: +amount, mode }); toast('Payment save ho gaya.'); onDone(); onClose(); }); }}>
        <div className="grid2"><label className="field"><span>Amount</span><input type="number" step="0.01" min="0.01" max={invoice.due} required value={amount} onChange={(e) => setAmount(e.target.value)} /></label><label className="field"><span>Mode</span><select value={mode} onChange={(e) => setMode(e.target.value)}>{MODES.map(([a, b]) => <option key={a} value={a}>{b}</option>)}</select></label></div>
        <footer><button className="btn green" disabled={busy}>Payment received</button></footer></form></Modal>;
}
/** Hand-typed prices: what the customer really pays for each service, GST included. */
export function Amount({ id, onClose, onSaved, onLater, wa }) {
    const me = useMe();
    const q = useApi('jobs/' + id);
    const [v, set] = useState({});
    const [busy, run] = useBusy();
    return <Modal title="Bill ka amount" onClose={onClose}><Load q={q}>{(j) => {
        const rows = j.services.filter((s) => !s.covered);
        const val = (s) => v[s.service_id] ?? s.price ?? '';
        const total = rows.reduce((a, s) => a + (+val(s) || 0), 0);
        const save = (e) => {
            e.preventDefault();
            if (rows.every((s) => val(s) === '')) return toast('Amount bharein.', true);
            const win = wa ? waWindow(me) : null;
            run(async () => { try { await onSaved(await put(`jobs/${id}/prices`, { prices: rows.map((s) => ({ service_id: s.service_id, price: +val(s) || 0 })) }), win); onClose(); } catch (x) { win?.close(); throw x; } });
        };
        return <form onSubmit={save}>
            <p className="mut sm" style={{ marginBottom: 10 }}>Customer jitna de raha hai utna likhein, GST isi me shaamil hai.{rows.length > 1 && ' Ek hi total lena ho to kisi ek service me poora amount likhein.'}</p>
            {rows.map((s, i) => <label key={s.service_id} className="field" style={{ marginBottom: 9 }}><span>{s.name}</span><input type="number" step="0.01" min="0" inputMode="decimal" autoFocus={i === 0} placeholder={s.hint ? `Price list: ${s.hint}` : '₹'} value={val(s)} onChange={(e) => set({ ...v, [s.service_id]: e.target.value })} /></label>)}
            {j.services.filter((s) => s.covered).map((s) => <p key={s.service_id} className="mut sm">{s.name}: package se</p>)}
            <div style={{ display: 'flex', justifyContent: 'space-between', fontWeight: 700, marginTop: 12 }}><span>Total</span><span>{inr(Math.round(total))}</span></div>
            <footer>{onLater && <Btn busy={busy} onClick={() => { onClose(); onLater(); }}>Amount baad me</Btn>}<button className="btn green" disabled={busy}>{wa ? 'Save & send bill' : 'Save'}</button></footer></form>;
    }}</Load></Modal>;
}
export function Products({ job, onSave }) {
    const [rows, set] = useState(job.products.map(({ stock_item_id, qty }) => ({ stock_item_id, qty })));
    const [busy, run] = useBusy();
    const item = (id) => job.stock_items.find((s) => s.id === +id);
    const left = job.stock_items.filter((s) => !rows.some((r) => +r.stock_item_id === s.id));
    return <form onSubmit={(e) => { e.preventDefault(); run(async () => onSave(await put(`jobs/${job.id}/products`, { products: rows.map((r) => ({ ...r, qty: +r.qty })) })), 'Products save ho gaye.'); }}>
        {rows.map((r, i) => <div key={r.stock_item_id} style={{ display: 'flex', gap: 8, alignItems: 'center', marginBottom: 7 }}><span style={{ flex: 1 }}>{item(r.stock_item_id)?.name}</span><input className="inp" style={{ width: 84 }} type="number" step="any" min="0" required aria-label={item(r.stock_item_id)?.name} value={r.qty} onChange={(e) => set(rows.map((x, k) => (k === i ? { ...x, qty: e.target.value } : x)))} /><span className="mut" style={{ width: 26 }}>{item(r.stock_item_id)?.use_unit}</span><button type="button" className="link red" onClick={() => set(rows.filter((_, k) => k !== i))} aria-label="Hatayein">✕</button></div>)}
        {left.length > 0 && <select className="inp" value="" onChange={(e) => set([...rows, { stock_item_id: +e.target.value, qty: item(e.target.value).use_per_job }])}><option value="">+ Product jodein</option>{left.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</select>}
        <button className="btn dark s" style={{ marginTop: 10 }} disabled={busy}>Save</button></form>;
}
function Edit({ job, onSave, onClose }) {
    const meta = useApi('services');
    const staff = useApi('staff-options');
    const known = useApi('lookup/vehicle?number=' + job.vehicle.plate.replace(/ /g, ''));
    const [v, set] = useState({ services: job.services.map((s) => s.service_id), bay: job.bay, washer_id: job.washer?.id, promise: localInput(job.promise_at), use_package: job.use_package, notes: job.notes });
    const [busy, run] = useBusy();
    return <Modal wide title={`#${job.code} edit`} onClose={onClose}><Load q={meta}>{(m) => <form onSubmit={(e) => { e.preventDefault(); run(async () => { onSave(await put('jobs/' + job.id, { ...v, bay: v.bay || null, washer_id: v.washer_id || null, promise_at: fromLocal(v.promise) })); onClose(); }, 'Job update ho gaya.'); }}>
        <JobFields v={v} set={set} type={job.vehicle.type} meta={m} staff={staff.data || []} packages={known.data?.packages} manual={job.manual_price} /><footer><Btn onClick={onClose}>Cancel</Btn><button className="btn dark" disabled={busy}>Save</button></footer></form>}</Load></Modal>;
}

export default function Job() {
    const { id } = useParams();
    const me = useMe();
    const go = useNavigate();
    const q = useApi('jobs/' + id);
    const [busy, run] = useBusy();
    const [box, setBox] = useState(null);
    const [label, setLabel] = useState(LABELS[0]);
    const stage = (s, wa, opened) => {
        const win = opened || (wa ? waWindow(me) : null);
        return run(async () => {
            try { const j = await post(`jobs/${id}/stage`, { stage: s }); q.set(j); await sendWa(wa && j.messages.filter((m) => m.template === wa).pop(), win); toast(`Stage: ${STAGE[s]}`); } catch (e) { win?.close(); throw e; }
        });
    };
    const sendPhotos = () => { const win = waWindow(me); run(async () => { try { const m = await post(`jobs/${id}/send-photos`); await sendWa(m, win); toast(me.wa_mode === 'cloud' ? 'Photos bhej di.' : 'WhatsApp khul gaya.'); q.reload(); } catch (e) { win?.close(); throw e; } }); };
    const tick = async (list, item, done) => { q.set({ ...q.data, [list]: { ...q.data[list], [item]: done } }); try { await post(`jobs/${id}/checklist`, { list, item, done }); } catch (e) { toast(e.message, true); q.reload(); } };
    return <Load q={q}>{(j) => {
        const at = FLOW.indexOf(j.stage);
        const next = at >= 0 && at < 3 ? FLOW[at + 1] : null;
        const live = !['delivered', 'cancelled'].includes(j.stage);
        const cost = j.products.reduce((a, p) => a + p.cost, 0);
        const pend = j.messages.filter((m) => m.status !== 'sent' && m.status !== 'skipped');
        const readyMsg = j.messages.filter((m) => m.template === 'ready').pop();
        return <>
            <Head title={<>Job #{j.code} · {j.vehicle.plate}</>} sub={`${j.vehicle.model || j.vehicle.type} · ${j.customer.name} · ${j.customer.mobile} · stage-wise photos, QC checklist, product used, bill`}>
                {live && <Btn onClick={() => setBox('edit')}>Edit</Btn>}
                {j.photos.length > 0 && <Btn busy={busy} onClick={sendPhotos}>Send photos</Btn>}
                {j.stage === 'draft' && <Btn kind="green" busy={busy} onClick={() => stage('received', 'received')}>Receive & send WhatsApp</Btn>}
                {next && <Btn kind="blue" busy={busy} onClick={() => stage(next)}>Move to {STAGE[next]} →</Btn>}
                {at >= 0 && at < 4 && <Btn kind="green" busy={busy} onClick={() => { const left = Object.values(j.qc_checklist).filter((x) => !x).length; if (!left || window.confirm(`QC ke ${left} point baaki hain. Phir bhi ready karein?`)) (j.priced ? stage('ready', 'ready') : setBox('ready')); }}>Mark Ready & send bill</Btn>}
                {j.stage === 'ready' && <Btn kind="green" busy={busy} onClick={() => (!j.priced ? setBox('amount') : !j.invoice?.due || window.confirm(`${inr(j.invoice.due)} baaki hai. Phir bhi delivered karein?`)) && stage('delivered')}>Mark Delivered</Btn>}
            </Head>
            <div className="g3 jobg" style={{ gridTemplateColumns: '220px minmax(0,1fr) 285px', alignItems: 'start' }}>
                <Card title="Status"><ul className="steps">{FLOW.map((s) => { const l = j.stages.filter((x) => x.stage === s).pop(); return <li key={s} className={l ? 'on' : ''}><i>{l && <Check size={12} strokeWidth={3} />}</i><span><b>{STAGE[s]}</b> <span className="mut">{l ? time(l.at) : '—'}</span></span></li>; })}</ul>
                    <p className="mut sm" style={{ marginTop: 10 }}>Washer: {j.washer?.name || '—'}{j.bay && ` · Bay ${j.bay}`}<br />QC: {j.qc_by || '—'}<br />Time in bay: {j.minutes} min{j.promise_at && <><br />Promise: {time(j.promise_at)}</>}</p>
                    {(j.damages.length > 0 || j.belongings || j.notes || j.km) && <p className="sm" style={{ marginTop: 10 }}>{j.damages.length > 0 && <><b>Damage:</b> {j.damages.join(', ')}<br /></>}{j.belongings && <><b>Belongings:</b> {j.belongings}<br /></>}{j.km && <><b>KM:</b> {j.km.toLocaleString('en-IN')} · {j.fuel}<br /></>}{j.notes && <><b>Notes:</b> {j.notes}</>}</p>}
                    {live && !j.invoice && <button className="link red sm" style={{ marginTop: 12 }} onClick={() => window.confirm('Job cancel karein? Package wash wapas ho jayega.') && stage('cancelled')}>Job cancel karein</button>}</Card>
                <div className="stack">
                    <Card title={<><Camera size={16} color="#0a6cff" style={{ verticalAlign: -3, marginRight: 8 }} />Vehicle photos ({j.photos.length})</>} right={j.photos.length > 0 && (j.photos.every((p) => p.shared_at) ? 'shared on WhatsApp ✓' : `${j.photos.filter((p) => !p.shared_at).length} abhi share nahi hui`)}>
                        <div className="photos">{j.photos.map((p) => <Photo key={p.id} src={p.url} label={p.label} onDelete={() => window.confirm('Photo hatayein?') && run(async () => { await api('photos/' + p.id, { method: 'DELETE' }); q.reload(); })} />)}<AddPhoto label={busy ? 'Upload…' : 'Add'} onPick={(f) => run(async () => { await upload(`jobs/${id}/photos`, f, { label }); await q.reload(); }, 'Photo save ho gayi.')} /></div>
                        <select className="inp" style={{ width: 'auto', marginTop: 9 }} value={label} onChange={(e) => setLabel(e.target.value)} aria-label="Photo ka stage">{LABELS.map((l) => <option key={l}>{l}</option>)}</select></Card>
                    <div className="grid2" style={{ alignItems: 'start' }}>
                        <Card title="QC checklist">{Object.entries(j.qc_checklist).map(([k, on]) => <label key={k} className="tick"><input type="checkbox" checked={on} disabled={!live} onChange={(e) => tick('qc_checklist', k, e.target.checked)} />{k}</label>)}</Card>
                        <Card title="Product used" right={`${inr(cost)} cost`}>{j.products_locked || !live ? <div className="tw"><table><thead><tr><th>Product</th><th>Qty</th><th>Cost</th></tr></thead><tbody>{j.products.map((p) => <tr key={p.stock_item_id}><td>{p.name}</td><td>{p.qty} {p.unit}</td><td>{inr(p.cost)}</td></tr>)}</tbody></table></div> : j.stock_items.length ? <Products key={JSON.stringify(j.products)} job={j} onSave={q.set} /> : <p className="mut">Stock me abhi koi item nahi hai.</p>}</Card>
                    </div>
                </div>
                <div className="stack">
                    <Card title="Bill" right={j.invoice && <Pill>{j.bill.status}</Pill>}>
                        <Rows rows={[...j.services.map((s) => [s.name, s.price === null ? <span key="p" className="red">amount bharna hai</span> : j.manual_price && !s.covered && !s.price && j.bill.total > 0 ? 'Included' : inr(s.price)]), ...(j.bill.package_discount ? [['Package used', '−' + inr(j.bill.package_discount)]] : []), ...(j.bill.discount ? [['Discount', '−' + inr(j.bill.discount)]] : []), ...(j.bill.gst ? [[`GST ${j.bill.gst_rate}%${j.manual_price ? ' (included)' : ''}`, inr(j.bill.gst)]] : []), ...(j.bill.round_off ? [['Round off', inr(j.bill.round_off)]] : []), ['Payable', <b key="t">{j.priced ? inr(j.bill.total) : '—'}</b>]]} />
                        {j.manual_price && j.stage !== 'cancelled' && !(j.invoice && j.bill.paid > 0) && j.services.some((s) => !s.covered) && <div className="acts" style={{ marginTop: 10 }}><Btn kind={j.priced ? 's' : 'dark s'} onClick={() => setBox('amount')}>{j.priced ? 'Amount badlein' : 'Amount bharein'}</Btn></div>}
                        {j.invoice && <div className="acts" style={{ marginTop: 10 }}>{j.priced && j.invoice.due > 0 && <Btn kind="green s" onClick={() => setBox('pay')}>Payment lein ({inr(j.invoice.due)})</Btn>}<Btn kind="s" onClick={() => go('/billing?id=' + j.invoice.id)}>{j.invoice.code}</Btn></div>}</Card>
                    <WaPreview title={'"Vehicle Ready" WhatsApp'} image={j.shop_image} shop={me.business}>{readyMsg?.body || j.ready_preview}</WaPreview>
                    {pend.length > 0 && <Card title="Bhejne baaki">{pend.map((m) => <div key={m.id} style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', padding: '4px 0' }}><span>{m.template} {m.status === 'failed' && <Pill>failed</Pill>}</span><Btn kind="green s" onClick={async () => { await sendWa(m); q.reload(); }}>WhatsApp</Btn></div>)}</Card>}
                    {j.rating && <Card title="Customer rating"><p>{'★'.repeat(j.rating.stars)} {j.rating.comment}</p></Card>}
                    {j.stage !== 'draft' && <a className="link sm" href={j.link} target="_blank" rel="noreferrer">Customer ka page dekhein</a>}
                </div>
            </div>
            {box === 'edit' && <Edit job={j} onSave={q.set} onClose={() => setBox(null)} />}{box === 'amount' && <Amount id={id} onClose={() => setBox(null)} onSaved={(x) => { q.set(x); toast('Amount save ho gaya.'); }} />}{box === 'ready' && <Amount id={id} wa onClose={() => setBox(null)} onSaved={(_, win) => stage('ready', 'ready', win)} onLater={() => stage('ready', 'ready')} />}{box === 'pay' && <Pay invoice={j.invoice} onDone={q.reload} onClose={() => setBox(null)} />}
        </>;
    }}</Load>;
}
