import { useState } from 'react';
import { useParams } from 'react-router-dom';
import { fullDay, post, time, upload } from '../api';
import { AddPhoto, Card, Field, Load, Photo, Rows, getPlace, useApi, useBusy } from '../ui';
import { Screen } from './Staff';

export default function AmcVisit() {
    const { id } = useParams();
    const q = useApi('staff-app/amc/' + id);
    const [v, set] = useState({ cars_done: '', cars_absent: '0', note: '' });
    const [busy, run] = useBusy();
    return <Screen title={q.data?.client || 'AMC visit'} sub={q.data?.code} back="/staff"><Load q={q}>{(d) => <>
        <Card><Rows rows={[['Time', `${fullDay(d.visit_at)} ${time(d.visit_at)}`], ['Plan', d.plan], ['Cars', d.cars], ['Kit', d.kit || '—']]} /></Card>
        <Card title={`Photos (${d.photos.length})`}><div className="photos">{d.photos.map((p) => <Photo key={p.id} src={p.url} label={p.label} />)}{d.status !== 'done' && <AddPhoto label={busy ? 'Upload…' : 'Photo'} onPick={(f) => run(async () => { await upload(`staff-app/amc/${id}/photos`, f, { label: 'AMC visit' }); await q.reload(); })} />}</div></Card>
        {d.status === 'done' ? <Card><p className="green"><b>✓ Visit complete</b></p><p>{d.cars_done} cars done{d.cars_absent ? ` · ${d.cars_absent} absent` : ''}</p>{d.note && <p className="mut">{d.note}</p>}</Card> : <form className="card" onSubmit={(e) => { e.preventDefault(); run(async () => q.set(await post(`staff-app/amc/${id}/done`, { ...v, ...(await getPlace()) })), 'Visit complete.'); }}><div className="grid2"><Field label="Cars done"><input type="number" min="0" required value={v.cars_done} onChange={(e) => set({ ...v, cars_done: e.target.value })} /></Field><Field label="Cars absent"><input type="number" min="0" required value={v.cars_absent} onChange={(e) => set({ ...v, cars_absent: e.target.value })} /></Field><Field label="Note" className="full"><input value={v.note} onChange={(e) => set({ ...v, note: e.target.value })} /></Field></div><button className="btn green big" style={{ marginTop: 11 }} disabled={busy}>{busy ? 'GPS dekh raha hai…' : 'Visit complete karein'}</button></form>}
    </>}</Load></Screen>;
}
