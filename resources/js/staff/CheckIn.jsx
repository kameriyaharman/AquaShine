import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { api, fromLocal, inr, localInput, post, upload } from '../api';
import { AddPhoto, Btn, Card, Chip, Field, Load, MOBILE, Photo, VTYPES, sendWa, toast, useApi, useBusy, useDraftPhotos, useMe, waWindow } from '../ui';
import { DAMAGES } from '../crm/NewJob';
import { CameraBox, useCamera } from './camera';
import { readPlate } from './plate';
import { Screen } from './Staff';

export default function CheckIn() {
    const me = useMe();
    const go = useNavigate();
    const meta = useApi('services');
    const cam = useCamera('environment');
    const photos = useDraftPhotos(['Front', 'Rear', 'Left', 'Right']);
    const [reading, setReading] = useState(false);
    const [busy, run] = useBusy();
    const [known, setKnown] = useState(null);
    const [v, set] = useState({ vehicle_number: '', vehicle_type: 'sedan', model: '', customer_name: '', mobile: '', services: [], damages: [], use_package: false, notes: '' });
    const plate = v.vehicle_number.replace(/[^a-z0-9]/gi, '').toUpperCase();
    useEffect(() => {
        if (plate.length < 6) return setKnown(null);
        let live = true;
        const t = setTimeout(async () => {
            const r = await api('lookup/vehicle?number=' + plate).catch(() => null);
            if (!live || !r) return;
            setKnown(r.found ? r : false);
            if (r.found) set((x) => ({ ...x, vehicle_type: r.vehicle.type, model: r.vehicle.model || '', customer_name: r.customer.name, mobile: '', use_package: r.packages.some((p) => (p.vehicle_class === 'bike') === (r.vehicle.type === 'bike')) }));
        }, 350);
        return () => { live = false; clearTimeout(t); };
    }, [plate]);
    const scan = async (file) => {
        setReading(true);
        try {
            const live = !file;
            const n = await readPlate(file || (await cam.snap()), live);
            if (n) { set((x) => ({ ...x, vehicle_number: n })); cam.stop(); toast(`${n} padha. Check kar lein.`); } else toast('Number saaf nahi dikha. Paas se dobara lein ya haath se likhein.', true);
        } catch { toast('Scan nahi ho paya. Number haath se likhein.', true); }
        setReading(false);
    };
    const flip = (k, x) => set({ ...v, [k]: v[k].includes(x) ? v[k].filter((y) => y !== x) : [...v[k], x] });
    const submit = (e) => {
        e.preventDefault();
        if (!v.services.length) return toast('Service chuniye.', true);
        const win = waWindow(me);
        run(async () => {
            try {
                const j = await post('jobs', { ...v, mobile: v.mobile || null, promise_at: fromLocal(localInput(new Date(Date.now() + 36e5))) });
                await sendWa(j.messages.find((m) => m.template === 'received'), win);
                let failed = 0;
                for (const p of photos.list) await upload(`jobs/${j.id}/photos`, p.blob, { label: 'Before · ' + p.label.toLowerCase() }).catch(() => failed++);
                if (failed) toast(`${failed} photo upload nahi hui. Job me dobara lein.`, true);
                go('/staff/jobs/' + j.id);
            } catch (x) { win?.close(); throw x; }
        });
    };
    return <Screen title="New Check-in"><Load q={meta}>{(m) => <form style={{ display: 'grid', gap: 10 }} onSubmit={submit}>
        <CameraBox cam={cam} shape="frame" hint="Point camera at number plate" onFile={scan} />
        {cam.on && <div className="grid2"><Btn kind="blue" busy={reading} onClick={() => scan()}>{reading ? 'Padh raha hai…' : 'Plate scan karein'}</Btn><Btn onClick={cam.stop}>Camera band</Btn></div>}{cam.blocked && reading && <p className="mut sm">Number padh raha hai…</p>}
        <Card><Field label="Vehicle number"><input required className="auto" minLength="4" autoCapitalize="characters" autoComplete="off" value={v.vehicle_number} onChange={(e) => set({ ...v, vehicle_number: e.target.value.toUpperCase() })} placeholder="DL 3C AB 4521" style={{ fontWeight: 700, fontSize: 17 }} /></Field>
            {known && <p className="info" style={{ marginTop: 9 }}>✓ {known.customer.name} · {known.vehicle.model || known.vehicle.type} · {known.visits} visits{known.packages.map((p) => ` · ${p.package}: ${p.left === null ? 'unlimited' : p.left + ' washes left'}`)}</p>}
            {known === false && <div className="grid2" style={{ marginTop: 10 }}><Field label="Customer"><input required value={v.customer_name} onChange={(e) => set({ ...v, customer_name: e.target.value })} /></Field><Field label="Mobile"><input {...MOBILE} value={v.mobile} onChange={(e) => set({ ...v, mobile: e.target.value.replace(/\D/g, '') })} /></Field><Field label="Type"><select value={v.vehicle_type} onChange={(e) => set({ ...v, vehicle_type: e.target.value })}>{VTYPES.map(([a, b]) => <option key={a} value={a}>{b}</option>)}</select></Field><Field label="Model"><input value={v.model} onChange={(e) => set({ ...v, model: e.target.value })} /></Field></div>}</Card>
        <Card title="Services"><div className="chips">{m.services.filter((s) => m.price_mode === 'manual' || s['price_' + v.vehicle_type] !== null).map((s) => <Chip key={s.id} on={v.services.includes(s.id)} onClick={() => flip('services', s.id)}>{s.name}{m.price_mode !== 'manual' && ` ${inr(s['price_' + v.vehicle_type])}`}</Chip>)}</div>{known && known.packages.length > 0 && <label className="check" style={{ marginTop: 10 }}><input type="checkbox" checked={v.use_package} onChange={(e) => set({ ...v, use_package: e.target.checked })} />Package se wash kaatein</label>}</Card>
        <Card title="Damage mark"><div className="chips">{DAMAGES.map((x) => <Chip key={x} tone="warn" on={v.damages.includes(x)} onClick={() => flip('damages', x)}>{x}</Chip>)}</div></Card>
        <Card title={`Before photos (${photos.list.length}/4)`}><div className="photos">{photos.list.map((p) => <Photo key={p.url} src={p.url} label={p.label} onDelete={() => photos.remove(p)} />)}{photos.list.length < 4 && <AddPhoto label={photos.next} onPick={photos.add} />}</div></Card>
        <button className="btn green big" disabled={busy}>{busy ? 'Ruko…' : 'Create & send "Received"'}</button>
    </form>}</Load></Screen>;
}
