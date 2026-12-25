import { useState } from 'react';
import { day, inr, post, time, upload, ymd } from '../api';
import { Btn, Card, FormModal, Load, NUM, Pill, getPlace, toast, useApi, useBusy, useMe } from '../ui';
import { CameraBox, useCamera } from './camera';
import { Screen } from './Staff';

export default function Attendance() {
    const me = useMe();
    const q = useApi('staff-app/attendance');
    const cam = useCamera('user');
    const [file, setFile] = useState(null);
    const [busy, run] = useBusy();
    const [box, setBox] = useState(null);
    const mark = (dir) => run(async () => {
        const selfie = cam.on ? await cam.snap() : file;
        if (!selfie) throw new Error('Pehle selfie camera kholein.');
        await upload('staff-app/attendance', selfie, { dir, ...(await getPlace()) }, 'selfie');
        cam.stop();
        setFile(null);
        await q.reload();
    }, dir === 'in' ? 'Check-in ho gaya.' : 'Check-out ho gaya.');
    return <Screen title="Attendance"><Load q={q}>{(d) => {
        const t = d.today;
        const next = !t?.in_at ? 'in' : !t.out_at ? 'out' : null;
        const [y, m] = ymd().split('-').map(Number);
        const first = (new Date(Date.UTC(y, m - 1, 1)).getUTCDay() + 6) % 7;
        const by = Object.fromEntries(d.days.map((x) => [+x.date.slice(8, 10), x.status]));
        const count = (s) => d.days.filter((x) => s.includes(x.status)).length;
        return <>
            {next && <Card title={next === 'in' ? 'Check-in' : 'Check-out'} right={d.branch.name}><CameraBox cam={cam} shape="face" front hint="Selfie camera kholein" onFile={setFile} preview={file && URL.createObjectURL(file)} />
                <p className="mut sm" style={{ margin: '8px 0' }}>{d.branch.located ? `📍 GPS shop ke ${d.branch.radius} m ke andar hona chahiye.` : 'GPS location save hogi.'}</p>
                <Btn kind={next === 'in' ? 'blue big' : 'dark big'} busy={busy} disabled={!cam.on && !file} onClick={() => mark(next)}>{busy ? 'GPS dekh raha hai…' : next === 'in' ? 'Check-in' : 'Check-out'}</Btn></Card>}
            {t?.in_at && <Card><p><b className="green">✓ In {time(t.in_at)}</b>{t.out_at && <b> · Out {time(t.out_at)}</b>} {t.status === 'late' && <Pill>Late</Pill>}</p><p className="mut sm">Shift {me.shift || ''}{t.in_distance !== null && ` · shop se ${t.in_distance} m`}</p></Card>}
            <Card title="This month"><div className="month">{['M', 'T', 'W', 'T', 'F', 'S', 'S'].map((x, i) => <b key={i}>{x}</b>)}{Array.from({ length: first }, (_, i) => <i key={i} />)}{Array.from({ length: new Date(Date.UTC(y, m, 0)).getUTCDate() }, (_, i) => <span key={i} className={`${by[i + 1] || ''} ${i + 1 === +ymd().slice(8) ? 'today' : ''}`} title={by[i + 1]}>{i + 1}</span>)}</div><p className="sm mut" style={{ marginTop: 9 }}>Present {count(['present', 'late'])} · Late {count(['late'])} · Leave {count(['leave'])}</p></Card>
            <div className="grid2"><Btn onClick={() => setBox('leave')}>Leave maangein</Btn><Btn onClick={() => setBox('advance')}>Advance maangein</Btn></div>
            {d.requests.length > 0 && <Card title="Meri requests">{d.requests.map((r) => <p key={r.id} style={{ display: 'flex', justifyContent: 'space-between', padding: '4px 0' }}><span>{r.type === 'leave' ? `Leave ${day(r.from_date)}${r.to_date && r.to_date !== r.from_date ? ' – ' + day(r.to_date) : ''}` : `Advance ${inr(r.amount)}`}</span><Pill c={{ approved: 'ready', rejected: 'failed' }[r.status] || 'qc'}>{r.status}</Pill></p>)}</Card>}
            {box === 'leave' && <FormModal title="Leave request" button="Bhejein" onClose={() => setBox(null)} fields={[['from_date', 'Kab se', { type: 'date', required: true, min: ymd(), value: ymd() }], ['to_date', 'Kab tak', { type: 'date', min: ymd() }], ['reason', 'Reason', { full: true }]]} submit={async (v) => { await post('staff-app/requests', { ...v, type: 'leave' }); toast('Request chali gayi.'); q.reload(); }} />}
            {box === 'advance' && <FormModal title="Advance request" button="Bhejein" onClose={() => setBox(null)} fields={[['amount', 'Amount ₹', { ...NUM, min: 1, required: true, full: true }], ['reason', 'Reason', { full: true }]]} submit={async (v) => { await post('staff-app/requests', { ...v, type: 'advance' }); toast('Request chali gayi.'); q.reload(); }} />}
        </>;
    }}</Load></Screen>;
}
