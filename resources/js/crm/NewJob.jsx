import { useEffect, useState } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { api, day, fromLocal, inr, localInput, post, time, upload } from '../api';
import { AddPhoto, Btn, WaPreview, Card, Chip, Field, Head, Load, MOBILE, Photo, VTYPES, sendWa, toast, useApi, useBusy, useDraftPhotos, useMe, waWindow } from '../ui';

export const DAMAGES = ['Scratch – front bumper', 'Scratch – rear bumper', 'Dent – left door', 'Dent – right door', 'Cracked glass', 'Missing mat', 'Valuables in car'];
const FUEL = ['Reserve', '¼ tank', '½ tank', '¾ tank', 'Full'];
export const span = (m) => (!m ? '' : m >= 1440 ? `${Math.round(m / 1440)} day` : m >= 120 ? `${Math.round(m / 60)} hr` : `${m} min`);

/** Services + bay, washer, promise time, payment, notes. Used for check-in and for editing a job. */
export function JobFields({ v, set, type, packages, meta, staff, manual }) {
    const usable = (packages || []).filter((p) => (p.vehicle_class === 'bike') === (type === 'bike'));
    const toggle = (id) => set({ ...v, services: v.services.includes(id) ? v.services.filter((x) => x !== id) : [...v.services, id] });
    return <>
        <p className="sec">{manual ? 'Service type' : 'Services (price by vehicle type)'}</p>
        <div className="svc">{meta.services.map((s) => { const p = manual ? undefined : s['price_' + type]; const on = v.services.includes(s.id); return <button type="button" key={s.id} aria-pressed={on} className={on ? 'on' : ''} disabled={p === null && !on} onClick={() => toggle(s.id)}><b>{s.name}</b><span className="mut">{manual ? span(s.minutes) || ' ' : p === null ? 'is type me nahi' : `${inr(p)}${s.minutes ? ' · ' + span(s.minutes) : ''}`}</span></button>; })}</div>
        <p className="sec">Assign</p>
        <div className="grid3">
            <Field label="Bay"><select value={v.bay ?? ''} onChange={(e) => set({ ...v, bay: e.target.value })}><option value="">—</option>{Array.from({ length: meta.bays }, (_, i) => <option key={i} value={i + 1}>Bay {i + 1}</option>)}</select></Field>
            <Field label="Washer"><select value={v.washer_id ?? ''} onChange={(e) => { const w = staff.find((s) => s.id === +e.target.value); set({ ...v, washer_id: e.target.value, bay: v.bay || w?.bay || '' }); }}><option value="">—</option>{staff.filter((s) => s.role === 'washer' || s.id === +v.washer_id).map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</select></Field>
            <Field label="Promise time"><input type="datetime-local" value={v.promise} onChange={(e) => set({ ...v, promise: e.target.value })} /></Field>
        </div>
        <div className="grid2" style={{ marginTop: 10 }}>
            <Field label="Payment"><select value={v.use_package ? '1' : ''} onChange={(e) => set({ ...v, use_package: !!e.target.value })}><option value="">Bill par payment</option>{(usable.length > 0 || v.use_package) && <option value="1">Use package{usable[0] ? ` (${usable.map((p) => `${p.package}: ${p.left ?? '∞'} left`).join(', ')})` : ''}</option>}</select></Field>
            <Field label="Notes"><input value={v.notes ?? ''} maxLength="1000" onChange={(e) => set({ ...v, notes: e.target.value })} placeholder="Seat covers dhyan se" /></Field>
        </div>
    </>;
}
/** The same sums the server makes, for showing before saving. */
export function estimate(meta, type, v, packages) {
    let sub = 0, pack = 0;
    const cover = (packages || []).filter((p) => (p.vehicle_class === 'bike') === (type === 'bike')).flatMap((p) => p.service_ids);
    meta.services.filter((s) => v.services.includes(s.id)).forEach((s) => { const p = s['price_' + type] || 0; sub += p; if (v.use_package && cover.includes(s.id)) pack += p; });
    const net = sub - pack;
    return { sub, pack, total: Math.round(meta.gst_mode === 'inclusive' ? net : net * (1 + meta.gst_rate / 100)) };
}

export default function NewJob() {
    const me = useMe();
    const go = useNavigate();
    const [params] = useSearchParams();
    const meta = useApi('services');
    const staff = useApi('staff-options');
    const photos = useDraftPhotos(['Front', 'Rear', 'Left', 'Right', 'Interior', 'Odometer', 'Damage 1', 'Damage 2']);
    const [busy, run] = useBusy();
    const [known, setKnown] = useState(null);
    const [v, set] = useState(() => ({ vehicle_number: params.get('number') || '', vehicle_type: params.get('type') || 'sedan', model: params.get('model') || '', km: '', customer_name: params.get('name') || '', mobile: params.get('mobile') || '', damages: [], fuel: '½ tank', belongings: '',
        services: params.get('service') ? [+params.get('service')] : [], bay: '', washer_id: '', promise: localInput(new Date(Date.now() + 36e5)), use_package: false, notes: '' }));
    const up = (k) => (e) => set({ ...v, [k]: e.target.value });
    const plate = v.vehicle_number.replace(/[^a-z0-9]/gi, '').toUpperCase();
    useEffect(() => {
        if (plate.length < 6) return setKnown(null);
        let live = true;
        const t = setTimeout(async () => {
            const r = await api('lookup/vehicle?number=' + plate).catch(() => null);
            if (!live || !r) return;
            setKnown(r.found ? r : false);
            if (r.found) set((x) => ({ ...x, vehicle_type: r.vehicle.type, model: [r.vehicle.model, r.vehicle.color].filter(Boolean).join(' · '), customer_name: r.customer.name, mobile: r.customer.mobile, use_package: r.packages.some((p) => (p.vehicle_class === 'bike') === (r.vehicle.type === 'bike')) }));
        }, 350);
        return () => { live = false; clearTimeout(t); };
    }, [plate]);

    const save = (draft) => {
        if (plate.length < 4) return toast('Vehicle number daaliye.', true);
        if (!v.services.length) return toast('Kam se kam ek service chuniye.', true);
        const form = document.getElementById('jobform');
        if (!form.reportValidity()) return;
        const win = draft ? null : waWindow(me);
        run(async () => {
            try {
                const [model, color] = v.model.split('·').map((s) => s.trim());
                const j = await post('jobs', { ...v, model: model || null, color: color || null, km: v.km || null, bay: v.bay || null, washer_id: v.washer_id || null, promise_at: fromLocal(v.promise), draft: !!draft, appointment_id: params.get('appointment') || null });
                await sendWa(j.messages.find((m) => m.template === 'received'), win);
                let failed = 0;
                for (const p of photos.list) await upload(`jobs/${j.id}/photos`, p.blob, { label: 'Before · ' + p.label.toLowerCase() }).catch(() => failed++);
                if (failed) toast(`${failed} photo upload nahi hui. Job me dobara daaliye.`, true);
                toast(draft ? 'Draft save ho gaya.' : `Job #${j.code} ban gaya.`);
                go('/jobs/' + j.id);
            } catch (e) { win?.close(); throw e; }
        });
    };
    return <Load q={meta}>{(m) => { const manual = m.price_mode === 'manual'; const t = !manual && estimate(m, v.vehicle_type, v, known?.packages); const names = m.services.filter((s) => v.services.includes(s.id)).map((s) => s.name).join(' + '); return <>
        <Head title="Detailed Job Sheet — Vehicle Check-in" sub="Number plate se customer auto · service select · damage mark · before photos · staff assign · 'Vehicle Received' WhatsApp">
            <Btn busy={busy} onClick={() => save(true)}>Save draft</Btn><Btn kind="green" busy={busy} onClick={() => save(false)}>{busy ? 'Ban raha hai…' : 'Create job & send WhatsApp'}</Btn>
        </Head>
        <form id="jobform" className="g3 jobg" style={{ gridTemplateColumns: '1.15fr 1.15fr 1fr', alignItems: 'start' }} onSubmit={(e) => e.preventDefault()}>
            <Card>
                <p className="sec">Vehicle & customer</p>
                <div className="grid2">
                    <Field label="Vehicle number"><input className="auto" required autoFocus autoCapitalize="characters" value={v.vehicle_number} onChange={(e) => set({ ...v, vehicle_number: e.target.value.toUpperCase() })} placeholder="DL 3C AB 4521" /></Field>
                    <Field label="Vehicle type"><select value={v.vehicle_type} onChange={up('vehicle_type')}>{VTYPES.map(([a, b]) => <option key={a} value={a}>{b}</option>)}</select></Field>
                    <Field label="Make / model · colour"><input value={v.model} onChange={up('model')} placeholder="Honda City · White" /></Field>
                    <Field label="KM reading"><input inputMode="numeric" value={v.km} onChange={(e) => set({ ...v, km: e.target.value.replace(/\D/g, '') })} /></Field>
                    <Field label="Customer"><input required value={v.customer_name} onChange={up('customer_name')} /></Field>
                    <Field label="Mobile (WhatsApp)"><input {...MOBILE} value={v.mobile} onChange={(e) => set({ ...v, mobile: e.target.value.replace(/\D/g, '') })} /></Field>
                </div>
                {known && <p className="info" style={{ marginTop: 11 }}>✓ Old customer · {known.visits} visits{known.packages.map((p) => ` · ${p.package} (${p.left === null ? 'unlimited' : p.left + ' washes left'})`)}{known.last_visit && ` · last visit ${day(known.last_visit)}`}{known.customer.notes && <><br />Note: {known.customer.notes}</>}</p>}
                {known === false && <p className="info" style={{ marginTop: 11 }}>Naya vehicle hai. Customer ka naam aur mobile daaliye.</p>}
                <p className="sec">Check-in inspection</p>
                <div className="chips">{DAMAGES.map((x) => <Chip key={x} tone="warn" on={v.damages.includes(x)} onClick={() => set({ ...v, damages: v.damages.includes(x) ? v.damages.filter((y) => y !== x) : [...v.damages, x] })}>{x}</Chip>)}</div>
                <div className="grid2" style={{ marginTop: 12 }}><Field label="Fuel level"><select value={v.fuel} onChange={up('fuel')}>{FUEL.map((f) => <option key={f}>{f}</option>)}</select></Field><Field label="Belongings"><input value={v.belongings} onChange={up('belongings')} placeholder="Umbrella, charger" /></Field></div>
            </Card>
            <Card><JobFields v={v} set={set} type={v.vehicle_type} packages={known?.packages} meta={m} staff={staff.data || []} manual={manual} />
                {manual ? <p className="info" style={{ marginTop: 12 }}>Amount abhi nahi bharna. Gaadi ready hone par ya payment ke time bharein.</p> : v.services.length > 0 && <p className="info" style={{ marginTop: 12 }}>Services {inr(t.sub)}{t.pack > 0 && ` − package ${inr(t.pack)}`} · GST {m.gst_rate}% {m.gst_mode === 'inclusive' ? 'included' : ''} · <b>Payable {inr(t.total)}</b></p>}</Card>
            <Card><p className="sec">Before photos ({photos.list.length}/8)</p>
                <div className="photos">{photos.list.map((p) => <Photo key={p.url} src={p.url} label={p.label} onDelete={() => photos.remove(p)} />)}{photos.list.length < 8 && <AddPhoto label={photos.next} onPick={photos.add} />}</div>
                <div style={{ marginTop: 12 }}><WaPreview title="WhatsApp preview" image={m.shop_image} shop={m.shop}>{(m.received_template || '').replace(/\{(\w+)\}/g, (_, k) => ({ name: v.customer_name.split(' ')[0] || '…', car: v.model.split('·')[0].trim() || 'vehicle', plate: v.vehicle_number || '…', shop: m.shop, id: '#J-…', services: names || '…', time: v.promise ? time(fromLocal(v.promise)) : 'jaldi', link: '(link)' }[k] ?? ''))}</WaPreview></div>
            </Card>
        </form></>; }}</Load>;
}
