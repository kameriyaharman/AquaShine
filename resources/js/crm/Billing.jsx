import { useEffect, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { Droplet, FileText, IndianRupee, Star } from 'lucide-react';
import QRCode from 'qrcode';
import { day, fullDay, inr, post, ymd } from '../api';
import { Btn, Chip, Field, FormModal, Head, Kpi, Load, MOBILE, Pager, Pill, Plate, Rows, WaIcon, sendWa, toast, useApi, useBusy, useMe, waWindow } from '../ui';
import { Pay } from './Job';

export function Qr({ text, size = 92 }) {
    const [src, set] = useState('');
    useEffect(() => { QRCode.toDataURL(text, { margin: 1, width: size * 3 }).then(set, () => {}); }, [text]);
    return src ? <img src={src} width={size} height={size} alt="UPI QR code" /> : null;
}
export function BillView({ b, onReview }) {
    const s = b.shop;
    const link = (href, t, click) => href && <a href={href} target="_blank" rel="noreferrer" onClick={click}>{t}</a>;
    return <div className="bill">
        <div className="brand" style={{ border: 0, padding: 0, margin: 0 }}>{s.images.logo ? <img className="billlogo" src={s.images.logo} alt="" /> : <i style={{ width: 34, height: 34 }}><Droplet size={18} /></i>}<div><b style={{ color: 'inherit' }}>{s.name}</b><span className="mut" style={{ letterSpacing: 0, fontWeight: 400, fontSize: 11.5 }}>{[s.gstin && `GSTIN ${s.gstin}`, s.phone].filter(Boolean).join(' · ')}</span></div></div><hr />
        <p className="sm">Invoice {b.code} · {fullDay(b.date).replace(/^\w+, /, '')}<br />{b.plate && <><Plate>{b.plate}</Plate> </>}{[b.car, b.customer].filter(Boolean).join(' · ')}</p><hr />
        <Rows rows={[...b.lines.map((l) => [l.name, !l.amount && b.total > 0 ? 'Included' : inr(l.amount)]), ...(b.package_discount ? [['Package used', '−' + inr(b.package_discount)]] : []), ...(b.discount ? [['Discount', '−' + inr(b.discount)]] : []), ...(b.gst ? [[`GST ${b.gst_rate}%${b.gst_included ? ' (included)' : ''}`, inr(b.gst)]] : []), ...(b.round_off ? [['Round off', inr(b.round_off)]] : [])]} />
        <div className="tot"><span>Total</span><span>{inr(b.total)}</span></div>
        {b.payments.map((p, i) => <p key={i} className="sm mut">Paid {inr(p.amount)} · {p.mode.toUpperCase()} · {day(p.paid_at)}</p>)}
        <div style={{ display: 'flex', gap: 12, alignItems: 'center', margin: '8px 0' }}>{b.upi && <Qr text={b.upi} />}<p className="sm">{b.upi && <><b>Scan to pay UPI</b><br />Due {inr(b.due)}<br /></>}{b.package_left && <>{b.package_left}<br /></>}{b.next_due && <>Next wash due: {day(b.next_due)}</>}</p></div>
        {(s.google_review || s.instagram || s.facebook) && <div className="soc">{link(s.google_review, '⭐ Review us on Google', onReview)}{link(s.instagram, 'Instagram')}{link(s.facebook, 'Facebook')}</div>}
    </div>;
}

export default function Billing() {
    const me = useMe();
    const [p, setP] = useSearchParams();
    const status = p.get('status') || '';
    const [page, setPage] = useState(1);
    const q = useApi('invoices?' + new URLSearchParams({ page, ...(status && { status }) }));
    const id = p.get('id') || q.data?.rows[0]?.id;
    const one = useApi(id ? 'invoices/' + id : null);
    const [box, setBox] = useState(null);
    const [busy, run] = useBusy();
    const b = one.data;
    const fresh = () => { q.reload(); one.reload(); };
    const pick = (x) => setP({ ...(status && { status }), id: x });
    const via = (v) => {
        if (v === 'email') return setBox('email');
        if (v === 'print') { window.open(`/api/invoices/${b.id}/pdf?size=${window.confirm('Thermal (80 mm) print chahiye? Cancel = A4') ? 'thermal' : 'a4'}`, '_blank'); return run(async () => { await post(`invoices/${b.id}/send`, { via: v }); fresh(); }); }
        if (v === 'sms') { run(async () => { await post(`invoices/${b.id}/send`, { via: v }); fresh(); }); location.href = `sms:+91${b.mobile}?body=${encodeURIComponent(`${b.shop.name}: bill ${b.code} ${inr(b.total)} ${b.link}`)}`; return; }
        const win = waWindow(me);
        run(async () => { try { const r = await post(`invoices/${b.id}/send`, { via: v }); await sendWa(r.message, win); toast(me.wa_mode === 'cloud' ? 'Bill bhej diya.' : 'WhatsApp khul gaya.'); fresh(); } catch (e) { win?.close(); throw e; } });
    };
    return <>
        <Head title="Paperless Bills" sub="Job se ek click me bill: WhatsApp / email / print · UPI QR · Google Review, Instagram & Facebook links">{me.can('reports') && <a className="btn" href={`/api/reports/daily-sales/xlsx?from=${ymd().slice(0, 8)}01&to=${ymd()}`}>Export</a>}<Btn kind="dark" onClick={() => setBox('new')}>New bill</Btn></Head>
        <Load q={q}>{(d) => <div className="split"><div className="stack">
            <div className="kpis" style={{ margin: 0 }}><Kpi icon={FileText} label="Billed today" value={inr(d.stats.billed)} note={`${d.stats.bills} bills`} tone="green" /><Kpi icon={IndianRupee} label="Unpaid" value={inr(d.stats.unpaid)} note={`${d.stats.unpaid_bills} bills`} tone="red" onClick={() => { setPage(1); setP({ status: 'unpaid' }); }} /><Kpi icon={WaIcon} label="Paperless today" value={d.stats.paperless === null ? '—' : d.stats.paperless + '%'} note="WhatsApp / email" tone="green" /><Kpi icon={Star} label="Review link clicks" value={d.stats.reviews} note="today" tone="amber" /></div>
            <div className="chips">{[['', 'Sab'], ['unpaid', 'Unpaid'], ['paid', 'Paid']].map(([a, t]) => <Chip key={a} on={status === a} onClick={() => { setPage(1); setP(a ? { status: a } : {}); }}>{t}</Chip>)}</div>
            <div className="card tab"><div className="tw"><table><thead><tr><th>Invoice</th><th>Vehicle</th><th>Customer</th><th>Amount</th><th>Mode</th><th>Sent via</th><th>Status</th></tr></thead><tbody>{d.rows.map((i) => <tr key={i.id} className={'pick' + (i.id === +id ? ' sel' : '')} onClick={() => pick(i.id)}><td className="nowrap"><button onClick={() => pick(i.id)}>{i.code}</button></td><td>{i.plate ? <Plate>{i.plate}</Plate> : <span className="mut">{{ package: 'Package', amc: 'AMC' }[i.kind] || '—'}</span>}</td><td>{i.customer}</td><td className="nowrap">{inr(i.total)}</td><td>{i.mode ? <Pill c={i.mode}>{i.mode === 'upi' ? 'UPI' : i.mode[0].toUpperCase() + i.mode.slice(1)}</Pill> : '—'}</td><td>{i.sent_via.length ? i.sent_via.map((x) => ({ whatsapp: 'WhatsApp', email: 'Email', print: 'Print', sms: 'SMS' }[x])).join(' + ') + ' ✓' : '—'}</td><td><Pill c={i.status}>{i.status[0].toUpperCase() + i.status.slice(1)}</Pill></td></tr>)}</tbody></table></div>{!d.rows.length && <p className="empty">Koi bill nahi.</p>}<Pager page={d.page} pages={d.pages} go={setPage} /></div>
            {b && <div className="card note"><span>Send {b.code} via:</span>{[['whatsapp', 'WhatsApp'], ['email', 'Email'], ['print', 'Print (A4 / thermal)'], ['sms', 'SMS link']].map(([v, t]) => <button key={v} className={'chip' + (v === 'whatsapp' ? ' on' : '')} disabled={busy} onClick={() => via(v)}>{t}</button>)}</div>}
        </div>
            {b && <div className="stack"><b className="sm">Bill preview (customer's phone)</b><BillView b={b} /><div className="acts">{b.due > 0 && <Btn kind="green" onClick={() => setBox('pay')}>Payment lein</Btn>}{b.paid === 0 && me.can('staff') && b.subtotal > b.package_discount && <Btn onClick={() => setBox('disc')}>Discount</Btn>}{b.job_id && <Link className="btn" to={'/jobs/' + b.job_id}>Job #{b.job_code}</Link>}</div></div>}</div>}</Load>
        {box === 'pay' && <Pay invoice={b} onDone={fresh} onClose={() => setBox(null)} />}
        {box === 'disc' && <FormModal title="Discount" init={{ discount: b.discount }} onClose={() => setBox(null)} fields={[['discount', b.gst_included ? 'Discount ₹' : 'Discount ₹ (GST se pehle)', { type: 'number', step: '0.01', min: 0, max: b.subtotal - b.package_discount, required: true }]]} submit={async (v) => { await post(`invoices/${b.id}/discount`, v); fresh(); }} />}
        {box === 'email' && <FormModal title="Bill email karein" init={{ email: b.email }} onClose={() => setBox(null)} button="Bhejein" fields={[['email', 'Email', { type: 'email', required: true, full: true }]]} submit={async (v) => { await post(`invoices/${b.id}/send`, { via: 'email', ...v }); toast('Email chala gaya.'); fresh(); }} />}
        {box === 'new' && <FormModal title="New bill" onClose={() => setBox(null)} button="Bill banayein" init={{ lines: [{ name: '', amount: '' }] }} fields={[['name', 'Customer', { required: true }], ['mobile', 'Mobile', MOBILE], ['discount', 'Discount ₹', { type: 'number', min: 0 }]]} submit={async (v) => { const r = await post('invoices', { ...v, lines: v.lines || [] }); q.reload(); setP({ id: r.id }); }}>{(v, set) => { const lines = v.lines || [{ name: '', amount: '' }]; const up = (i, d) => set({ ...v, lines: lines.map((l, k) => (k === i ? { ...l, ...d } : l)) }); return <div style={{ marginTop: 12 }}>{lines.map((l, i) => <div key={i} style={{ display: 'flex', gap: 8, marginBottom: 8, alignItems: 'end' }}><Field label={i ? '' : 'Item'}><input required value={l.name} onChange={(e) => up(i, { name: e.target.value })} aria-label="Item" /></Field><Field label={i ? '' : 'Amount'}><input required type="number" step="0.01" min="0.01" value={l.amount} onChange={(e) => up(i, { amount: e.target.value })} aria-label="Amount" /></Field></div>)}<Btn kind="s" onClick={() => set({ ...v, lines: [...lines, { name: '', amount: '' }] })}>+ Item</Btn><p className="mut sm">Vehicle job ka bill apne aap banta hai jab job Ready hota hai.</p></div>; }}</FormModal>}
    </>;
}
