import { useState } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { Bell, Calendar, IndianRupee, ShieldCheck } from 'lucide-react';
import { day, fullDay, inr, lakh, post, put, ymd } from '../api';
import { Btn, Card, Chip, FormModal, Head, Kpi, Load, MOBILE, NUM, Pill, Rows, toast, useApi, useBusy } from '../ui';

const BILL = [['monthly', 'Monthly'], ['quarterly', 'Quarterly'], ['yearly', 'Yearly']];
const Team = ({ v, set, staff }) => <div style={{ marginTop: 12 }}><p className="sec">Team</p><div className="chips">{staff.map((s) => { const t = v.team || []; return <Chip key={s.id} on={t.includes(s.id)} onClick={() => set({ ...v, team: t.includes(s.id) ? t.filter((x) => x !== s.id) : [...t, s.id] })}>{s.name}</Chip>; })}</div></div>;
const COMMON = [['plan', 'Plan', { required: true, placeholder: 'Weekly wash + monthly interior', full: true }], ['vehicles', 'Vehicles', { type: 'number', min: 1, required: true, value: 1 }], ['value', 'Contract value ₹ (bina GST)', { ...NUM, required: true, min: 1 }], ['billing', 'Billing', { type: 'select', options: BILL, value: 'quarterly' }], ['sla', 'SLA', { value: 'Same day' }], ['kit', 'Kit', { placeholder: 'Waterless + foam' }]];

export default function Amc() {
    const go = useNavigate();
    const [p, setP] = useSearchParams();
    const q = useApi('amc');
    const staff = useApi('staff-options');
    const id = p.get('id') || q.data?.contracts[0]?.id;
    const one = useApi(id ? 'amc/' + id : null);
    const [box, setBox] = useState(null);
    const [busy, run] = useBusy();
    const c = one.data;
    const save = (r) => { one.set(r); q.reload(); };
    return <>
        <Head title="AMC Management" sub="Fleet / corporate / premium customers ke yearly contracts: visit schedule auto calendar me, staff ko task, renewal alert"><Btn kind="dark" onClick={() => setBox('new')}>New AMC</Btn></Head>
        <Load q={q}>{(d) => <>
            <div className="kpis"><Kpi icon={ShieldCheck} label="Active AMC" value={d.stats.active} note={`${d.stats.vehicles} vehicles`} tone="green" /><Kpi icon={IndianRupee} label="AMC value" value={lakh(d.stats.value)} /><Kpi icon={Calendar} label="Visits this week" value={d.stats.visits_week} note="auto scheduled" /><Kpi icon={Bell} label="Renewals (30 days)" value={d.stats.renewals} note={d.stats.renewal_value ? lakh(d.stats.renewal_value) : ''} tone="red" /></div>
            <div className="card tab" style={{ marginBottom: 14 }}><div className="tw"><table><thead><tr><th>Contract</th><th>Client</th><th>Vehicles</th><th>Plan</th><th>Visits</th><th>Next visit</th><th>Value</th><th>Status</th></tr></thead><tbody>{d.contracts.map((a) => <tr key={a.id} className={'pick' + (a.id === +id ? ' sel' : '')} onClick={() => setP({ id: a.id })}><td><button onClick={() => setP({ id: a.id })}>{a.code}</button></td><td>{a.client}</td><td>{a.vehicles}</td><td>{a.plan}</td><td className="nowrap">{a.done} / {a.total}</td><td className="nowrap">{a.next_visit ? fullDay(a.next_visit).replace(/,? \d{4}$/, '') : '—'}</td><td className="nowrap">{lakh(a.value)}</td><td><Pill>{a.status}</Pill></td></tr>)}</tbody></table></div>{!d.contracts.length && <p className="empty">Abhi koi AMC nahi hai.</p>}</div>
        </>}</Load>
        {c && <div className="g3" style={{ alignItems: 'start' }}>
            <Card title={`${c.code} · visit log`}><div style={{ maxHeight: 330, overflowY: 'auto' }}><Rows rows={[...c.visits.filter((v) => v.status !== 'scheduled'), ...c.visits.filter((v) => v.status === 'scheduled').reverse().slice(0, 4)].slice(0, 60).map((v) => [day(v.visit_at), v.status === 'scheduled' ? <button key={v.id} className="link" onClick={() => setBox(v)}>scheduled · update</button> : <button key={v.id} onClick={() => setBox(v)}>{v.status === 'missed' ? <Pill>Missed</Pill> : `${v.cars_done} cars · ${v.cars_absent ? v.cars_absent + ' absent' : 'done'}${v.photos_count ? ` · ${v.photos_count} photos` : ''}${v.gps ? ' · GPS ✓' : ''}`}</button>])} /></div></Card>
            <Card title="Contract terms" right={<button className="link" onClick={() => setBox('edit')}>Edit</button>}><Rows rows={[['Period', `${fullDay(c.starts_on).slice(5)} – ${fullDay(c.ends_on).slice(5)}`], ['Billing', c.billing[0].toUpperCase() + c.billing.slice(1) + ' invoice'], ['SLA', c.sla], ['Contact', c.mobile]]} /><div className="acts" style={{ marginTop: 10 }}><Btn kind="s" busy={busy} onClick={() => window.confirm(`${c.billing} bill banayein? (${inr(c.value / { monthly: 12, quarterly: 4, yearly: 1 }[c.billing])} + GST)`) && run(async () => go('/billing?id=' + (await post(`amc/${c.id}/invoice`)).id))}>Bill banayein</Btn><a className="btn s" href={`/api/amc/${c.id}/report?month=${ymd().slice(0, 7)}`} target="_blank" rel="noreferrer">Monthly PDF</a></div></Card>
            <Card title="At site / doorstep"><Rows rows={[['Team', c.team_names.join(' + ') || '—'], ['Kit', c.kit || '—'], ['Check-in', 'GPS + photo (staff app)']]} /></Card></div>}
        {box === 'new' && <FormModal wide title="New AMC" onClose={() => setBox(null)} fields={[['client', 'Client', { required: true }], ['mobile', 'Mobile', MOBILE], ...COMMON, ['frequency', 'Visit kab kab', { type: 'select', options: [['weekly', 'Har hafte'], ['fortnightly', 'Har 14 din'], ['monthly', 'Har mahine']], value: 'weekly' }], ['starts_on', 'Pehli visit', { type: 'date', required: true, value: ymd() }], ['visit_hour', 'Visit ka ghanta (0-23)', { type: 'number', min: 0, max: 23, value: 9 }], ['months', 'Kitne mahine', { type: 'number', min: 1, max: 60, value: 12 }]]} submit={async (v) => { const r = await post('amc', v); q.reload(); setP({ id: r.id }); toast(`${r.code} ban gaya, ${r.total} visits calendar me hain.`); }}>{(v, set) => <Team v={v} set={set} staff={staff.data || []} />}</FormModal>}
        {box === 'edit' && <FormModal wide title={c.code} init={c} onClose={() => setBox(null)} fields={COMMON} submit={async (v) => save(await put('amc/' + c.id, { ...v, team: v.team || c.team }))}>{(v, set) => <Team v={{ ...v, team: v.team || c.team }} set={set} staff={staff.data || []} />}</FormModal>}
        {box?.visit_at && <FormModal title={`Visit · ${fullDay(box.visit_at)}`} init={{ ...box, date: ymd(box.visit_at), cars_done: box.cars_done ?? c.vehicles, cars_absent: box.cars_absent ?? 0 }} onClose={() => setBox(null)} fields={[['status', 'Status', { type: 'select', options: [['scheduled', 'Scheduled'], ['done', 'Done'], ['missed', 'Missed']] }], ['date', 'Date', { type: 'date', required: true }], ['cars_done', 'Cars done', { type: 'number', min: 0 }], ['cars_absent', 'Cars absent', { type: 'number', min: 0 }], ['note', 'Note', { full: true }]]} submit={async ({ date, ...v }) => save(await put('amc-visits/' + box.id, { ...v, ...(v.status === 'scheduled' && { cars_done: null, cars_absent: null }), ...(date !== ymd(box.visit_at) && { visit_at: `${date}T09:00:00+05:30` }) }))} />}
    </>;
}
