import { Fragment, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Calendar } from 'lucide-react';
import { addDays, day, fromLocal, hour12, hourOf, post, put, time, ymd } from '../api';
import { Btn, Card, FormModal, Head, Load, MOBILE, Modal, Pill, Rows, VTYPES, sendWa, toast, useApi, useBusy, useMe, waWindow } from '../ui';

export default function Appointments() {
    const me = useMe();
    const go = useNavigate();
    const [from, setFrom] = useState(ymd());
    const [days, setDays] = useState(4);
    const q = useApi(`appointments?from=${from}&days=${days}`, 60000);
    const svc = useApi('services');
    const [add, setAdd] = useState(null);
    const [view, setView] = useState(null);
    const [busy, run] = useBusy();
    const act = (d, ok) => run(async () => { await put('appointments/' + view.id, d); setView(null); q.reload(); }, ok);
    const remind = (v) => { const win = waWindow(me); run(async () => { try { const { message } = v.message ? v : await post(`vehicles/${v.id}/remind`); if (!message) throw new Error('Customer ne reminder band kiye hue hain.'); await sendWa(message, win); q.reload(); } catch (e) { win?.close(); throw e; } }); };
    return <>
        <Head title="Appointments & Scheduler" sub="Customer slot booking (WhatsApp link se bhi), bay capacity, next-visit scheduler + reminder">
            <input type="date" value={from} onChange={(e) => e.target.value && setFrom(e.target.value)} aria-label="Kis din se" />
            <select value={days} onChange={(e) => setDays(+e.target.value)} aria-label="Kitne din"><option value="1">Day</option><option value="4">4 days</option><option value="7">Week</option></select>
            <Btn onClick={() => navigator.clipboard.writeText(q.data.booking_link).then(() => toast('Booking link copy ho gaya.'), () => window.prompt('Booking link', q.data.booking_link))} disabled={!q.data}>Booking link</Btn>
            <Btn kind="dark" onClick={() => setAdd({})}>New appointment</Btn>
        </Head>
        <Load q={q}>{(d) => {
            const dates = Array.from({ length: days }, (_, i) => addDays(from, i));
            const hours = Array.from({ length: d.branch.close_hour - d.branch.open_hour }, (_, i) => d.branch.open_hour + i);
            return <div className="split" style={{ gridTemplateColumns: 'minmax(0,1.6fr) minmax(320px,1fr)' }}>
                <Card><div className="tw"><div className="cal" style={{ gridTemplateColumns: `52px repeat(${days},minmax(${days > 4 ? 100 : 130}px,1fr))` }}><b />{dates.map((x) => <b key={x}>{new Date(x + 'T12:00:00+05:30').toLocaleDateString('en-IN', { weekday: 'short', day: 'numeric', timeZone: 'Asia/Kolkata' })}</b>)}
                    {hours.map((h) => <Fragment key={h}><span>{h % 12 || 12}:00</span>{dates.map((x) => {
                        const here = d.appointments.filter((a) => ymd(a.starts_at) === x && hourOf(a.starts_at) === h);
                        const amc = d.amc.filter((a) => ymd(a.at) === x && hourOf(a.at) === h);
                        const used = here.filter((a) => a.status !== 'missed').reduce((s, a) => s + a.cars, 0);
                        const past = new Date(`${x}T${String(h).padStart(2, '0')}:59:00+05:30`) < new Date();
                        return <div className="cell" key={x}>{amc.map((a) => <button key={'m' + a.id} className="amc" onClick={() => go('/amc?id=' + a.contract_id)}>{a.name} AMC ×{a.cars}</button>)}{here.map((a) => <button key={a.id} className={a.status} onClick={() => setView(a)} title={`${a.name} · ${a.status}`}>{a.name.split(' ')[0]} · {a.vehicle_model || a.plate || a.vehicle_type}{a.cars > 1 && ` ×${a.cars}`}</button>)}
                            {!past && used < d.branch.cars_per_hour && !here.length && !amc.length && <button className="free" onClick={() => setAdd({ at: `${x}T${String(h).padStart(2, '0')}:00` })} aria-label={`${x} ${hour12(h)} par appointment`}>+ Add</button>}</div>;
                    })}</Fragment>)}</div></div>
                    <p className="leg sm" style={{ marginTop: 10, display: 'flex', gap: 14, flexWrap: 'wrap' }}><span><i style={{ background: '#0a6cff' }} />Appointment</span><span><i style={{ background: '#6b35c9' }} />AMC visit</span><span><i style={{ background: '#b42318' }} />Missed</span><span className="mut">Capacity: {d.branch.bays} bays · {d.branch.cars_per_hour} cars / hour</span></p></Card>
                <div className="stack">
                    <Card title={<><Calendar size={16} color="#0a6cff" style={{ verticalAlign: -3, marginRight: 8 }} />Next-visit scheduler</>}><div className="tw" style={{ maxHeight: 380, overflowY: 'auto' }}><table><thead><tr><th>Customer</th><th>Last</th><th>Due</th><th>Status</th><th /></tr></thead><tbody>{d.next_visits.map((v) => <tr key={v.id}><td>{v.customer}<br /><span className="mut sm">{v.vehicle}</span></td><td className="nowrap">{day(v.last)}</td><td className="nowrap">{day(v.due)}</td><td><Pill>{v.status}</Pill></td><td>{['Visit due', 'Upcoming'].includes(v.status) && <Btn kind="green s" busy={busy} onClick={() => remind(v)}>Remind</Btn>}</td></tr>)}</tbody></table></div>{!d.next_visits.length && <p className="mut">Abhi koi visit due nahi.</p>}</Card>
                    <Card title="Reminder rules" right={me.can('settings') && <a href="/settings">badlein</a>}><Rows rows={[...d.rules.map((r) => [`After ${r.name.toLowerCase()}`, `Remind in ${r.remind_days} days`]), ['Package wash left', 'Weekly nudge'], ['Missed appointment', 'Reschedule link']]} /></Card>
                </div></div>;
        }}</Load>
        {add && <FormModal title="New appointment" init={{ starts: add.at || `${ymd() > from ? ymd() : from}T10:00` }} onClose={() => setAdd(null)} button="Book karein" fields={[['name', 'Customer', { required: true }], ['mobile', 'Mobile', MOBILE], ['vehicle_model', 'Gaadi', { placeholder: 'Creta' }], ['vehicle_number', 'Vehicle number', {}], ['vehicle_type', 'Type', { type: 'select', options: VTYPES, value: 'sedan' }], ['service_id', 'Service', { type: 'select', options: [['', '—'], ...(svc.data?.services || []).map((s) => [s.id, s.name])] }], ['starts', 'Date & time', { type: 'datetime-local', required: true }], ['cars', 'Kitni gaadi', { type: 'number', min: 1, value: 1 }]]}
            submit={async ({ starts, ...v }) => { await post('appointments', { ...v, starts_at: fromLocal(starts) }); toast('Appointment book ho gaya.'); q.reload(); }} />}
        {view && <Modal title={view.name} onClose={() => setView(null)}><Rows rows={[['Time', `${day(view.starts_at)} ${time(view.starts_at)}`], ['Mobile', view.mobile], ['Vehicle', [view.vehicle_model, view.plate].filter(Boolean).join(' · ') || '—'], ['Service', view.service?.name || '—'], ['Status', <Pill key="s">{view.status}</Pill>], ['Kahan se', view.source === 'link' ? 'Booking link' : 'CRM']]} />
            <footer>{view.status === 'arrived' ? view.job_sheet_id && <Btn onClick={() => go('/jobs/' + view.job_sheet_id)}>Job kholein</Btn> : <>
                <Btn kind="red" busy={busy} onClick={() => window.confirm('Appointment cancel karein?') && act({ status: 'cancelled' }, 'Cancel ho gaya.')}>Cancel</Btn>{view.status === 'booked' && <Btn busy={busy} onClick={() => act({ status: 'missed' })}>Nahi aaye</Btn>}
                <Btn onClick={() => { const s = window.prompt('Naya time (YYYY-MM-DD HH:MM)', `${addDays(view.starts_at, 1)} ${String(hourOf(view.starts_at)).padStart(2, '0')}:00`); if (s) act({ starts_at: s.trim().replace(' ', 'T') + ':00+05:30' }, 'Time badal gaya.'); }}>Reschedule</Btn>
                <Btn kind="green" onClick={() => go('/new?' + new URLSearchParams({ appointment: view.id, number: view.vehicle_number || '', name: view.name, mobile: view.mobile, model: view.vehicle_model || '', type: view.vehicle_type, service: view.service_id || '' }))}>Check-in</Btn></>}</footer></Modal>}
    </>;
}
