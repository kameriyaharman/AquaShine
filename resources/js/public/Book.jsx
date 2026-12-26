import { useEffect, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { addDays, fullDay, inr, post, time, ymd } from '../api';
import { Card, Chip, Field, MOBILE, VTYPES, toast, useApi, useBusy } from '../ui';

export default function Book() {
    const [p] = useSearchParams();
    const r = p.get('r');
    const [branch, setBranch] = useState(p.get('branch') || '');
    const [date, setDate] = useState(ymd());
    const [at, setAt] = useState('');
    const [v, set] = useState({ name: '', mobile: '', vehicle_number: '', vehicle_model: '', vehicle_type: 'sedan', service_id: '' });
    const [done, setDone] = useState(null);
    const [busy, run] = useBusy();
    const q = useApi('public/booking?' + new URLSearchParams({ date, ...(branch && { branch }), ...(r && { r }) }));
    const d = q.data;
    // After closing time, start from tomorrow.
    useEffect(() => { if (d && !d.slots.length && date === ymd()) setDate(addDays(date, 1)); }, [d]);
    if (!d) return <div className="empty">{q.error || 'Loading…'}</div>;
    const up = (k) => (e) => set({ ...v, [k]: e.target.value });
    if (done) return <><header className="pubhead"><h1>{d.shop}</h1></header><main className="pub"><Card title="Booking confirmed ✓"><p>{fullDay(done.at)}, {time(done.at)}<br />{done.branch.name}{done.branch.address && <><br />{done.branch.address}</>}{done.branch.phone && <><br />{done.branch.phone}</>}</p></Card></main></>;
    const submit = (e) => { e.preventDefault(); if (!at) return toast('Please pick a time slot.', true); run(async () => { try { setDone(await post('public/booking', r ? { r, starts_at: at } : { ...v, vehicle_number: v.vehicle_number || null, vehicle_model: v.vehicle_model || null, service_id: v.service_id || null, branch: d.branch.id, starts_at: at })); } catch (x) { q.reload(); throw x; } }); };
    return <><header className="pubhead">{d.images.logo && <img className="publogo" src={d.images.logo} alt="" />}<h1>{d.shop}</h1><p>{r ? 'Pick a new slot' : 'Book your wash'} · {d.branch.name}</p></header><form className="pub" onSubmit={submit}>
        {r && d.old && <p className="info">Hi {d.old.name}, choose a new time for your {d.old.vehicle || 'vehicle'}.</p>}{r && !d.old && <p className="info">This link has expired. <a href="/book">Make a new booking</a></p>}
        {!r && d.branches.length > 1 && <Card title="Branch"><div className="chips">{d.branches.map((b) => <Chip key={b.id} on={b.id === d.branch.id} onClick={() => { setBranch(String(b.id)); setAt(''); }}>{b.name}</Chip>)}</div></Card>}
        <Card title="Date & time"><Field label="Date"><input type="date" min={ymd()} max={addDays(ymd(), 60)} value={date} onChange={(e) => { if (e.target.value) { setDate(e.target.value); setAt(''); } }} /></Field><div className="slots" style={{ marginTop: 10 }}>{d.slots.map((s) => <button type="button" key={s.at} disabled={!s.free} aria-pressed={at === s.at} className={at === s.at ? 'on' : ''} onClick={() => setAt(s.at)}>{s.label}<small>{s.free ? `${s.free} free` : 'Full'}</small></button>)}</div>{!d.slots.length && <p className="mut">No slots left on this day.</p>}</Card>
        {!r && <Card title="Your details"><div className="grid2"><Field label="Name"><input required autoComplete="name" value={v.name} onChange={up('name')} /></Field><Field label="Mobile"><input {...MOBILE} autoComplete="tel-national" value={v.mobile} onChange={(e) => set({ ...v, mobile: e.target.value.replace(/\D/g, '') })} /></Field><Field label="Vehicle"><input placeholder="Honda City" value={v.vehicle_model} onChange={up('vehicle_model')} /></Field><Field label="Vehicle number"><input placeholder="DL 3C AB 4521" value={v.vehicle_number} onChange={up('vehicle_number')} /></Field><Field label="Type"><select value={v.vehicle_type} onChange={up('vehicle_type')}>{VTYPES.map(([a, b]) => <option key={a} value={a}>{b}</option>)}</select></Field><Field label="Service"><select value={v.service_id} onChange={up('service_id')}><option value="">Decide later</option>{d.services.filter((s) => !d.show_prices || s['price_' + v.vehicle_type] !== null).map((s) => <option key={s.id} value={s.id}>{s.name}{d.show_prices && ` · ${inr(s['price_' + v.vehicle_type])}`}</option>)}</select></Field></div></Card>}
        <button className="btn blue" disabled={busy || (r && !d.old)}>{busy ? 'Please wait…' : 'Confirm booking'}</button></form></>;
}
