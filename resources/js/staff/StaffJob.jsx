import { useState } from 'react';
import { useParams } from 'react-router-dom';
import { post, time, upload } from '../api';
import { AddPhoto, Btn, Card, Load, Photo, Plate, Rows, STAGE, Stage, sendWa, toast, useApi, useBusy, useMe, waWindow } from '../ui';
import { Products } from '../crm/Job';
import { Screen } from './Staff';

const FLOW = ['received', 'washing', 'detailing', 'qc', 'ready'];
const PHOTO = { received: 'Before', washing: 'Foam stage', detailing: 'Interior done', qc: 'After · shine', ready: 'After · shine' };

export default function StaffJob() {
    const { id } = useParams();
    const me = useMe();
    const q = useApi('jobs/' + id);
    const [busy, run] = useBusy();
    const [up, runUp] = useBusy();
    const tick = async (list, item, done) => { q.set({ ...q.data, [list]: { ...q.data[list], [item]: done } }); try { await post(`jobs/${id}/checklist`, { list, item, done }); } catch (e) { toast(e.message, true); q.reload(); } };
    const move = (stage) => { const win = stage === 'ready' ? waWindow(me) : null; run(async () => { try { const j = await post(`jobs/${id}/stage`, { stage }); q.set(j); if (stage === 'ready') await sendWa(j.messages.filter((m) => m.template === 'ready').pop(), win); toast(`${STAGE[stage]} ✓`); } catch (e) { win?.close(); throw e; } }); };
    const photos = (j) => <><div className="photos">{j.photos.map((p) => <Photo key={p.id} src={p.url} label={p.label} />)}<AddPhoto label={up ? 'Upload…' : PHOTO[j.stage] || 'Photo'} onPick={(f) => runUp(async () => { await upload(`jobs/${id}/photos`, f, { label: PHOTO[j.stage] || 'Photo' }); await q.reload(); }, 'Photo save ho gayi.')} /></div></>;
    const list = (j, key) => Object.entries(j[key]).map(([k, on]) => <label key={k} className="tick"><input type="checkbox" checked={on} disabled={['ready', 'delivered'].includes(j.stage)} onChange={(e) => tick(key, k, e.target.checked)} />{k}</label>);
    if (!q.data) return <Screen title="Job" back="/staff/jobs"><Load q={q}>{() => null}</Load></Screen>;
    const j = q.data;
    const at = FLOW.indexOf(j.stage);
    const next = FLOW[at + 1];
    const left = Object.values(j.qc_checklist).filter((x) => !x).length;
    const pending = j.messages.filter((m) => m.template === 'ready' && m.status !== 'sent').pop();
    return <Screen title={j.stage === 'qc' ? 'Mark Ready' : j.vehicle.plate} sub={`Job #${j.code}${j.bay ? ` · Bay ${j.bay}` : ''}`} back="/staff/jobs" tabs={!(at >= 0 && at < 4)}>
        <div className="prog">{FLOW.map((s, i) => <span key={s} className={(i <= at || j.stage === 'delivered' ? 'on ' : '') + (s === j.stage ? 'now' : '')}><i />{STAGE[s]}</span>)}</div>
        <Card><div style={{ display: 'flex', justifyContent: 'space-between', gap: 8 }}><Plate>{j.vehicle.plate}</Plate><Stage s={j.stage} /></div><p style={{ marginTop: 6 }}>{[j.vehicle.model, j.customer.name].filter(Boolean).join(' · ')}</p><p className="mut sm">{j.services.map((s) => s.name).join(' + ')}{j.promise_at && ` · Promise ${time(j.promise_at)}`}</p>{(j.notes || j.damages.length > 0 || j.belongings) && <p className="sm" style={{ marginTop: 5 }}>{j.notes && <>Note: {j.notes}<br /></>}{j.damages.length > 0 && <span className="red">Damage: {j.damages.join(', ')}<br /></span>}{j.belongings && <>Saaman: {j.belongings}</>}</p>}</Card>
        {j.stage === 'qc' && <Card title="After photo">{photos(j)}</Card>}
        {at >= 0 && at < 3 && <Card title="Checklist">{list(j, 'checklist')}</Card>}
        {j.stage === 'qc' && <Card title={`QC checklist (${Object.keys(j.qc_checklist).length - left}/${Object.keys(j.qc_checklist).length})`}>{list(j, 'qc_checklist')}</Card>}
        {j.stage !== 'qc' && <Card title={`Stage photos (${j.photos.length})`}>{photos(j)}</Card>}
        {j.products_locked || at < 0 || at > 3 ? j.products.length > 0 && <Card title="Products used"><Rows rows={j.products.map((p) => [p.name, `${p.qty} ${p.unit}`])} /></Card> : j.stock_items.length > 0 && <Card title="Products used"><Products key={JSON.stringify(j.products)} job={j} onSave={q.set} /></Card>}
        {j.stage === 'qc' && <div className="wabox"><b className="t">Customer ko jayega</b>{j.ready_preview}</div>}
        {pending && j.stage === 'ready' && <Btn kind="green big" onClick={async () => { await sendWa(pending); q.reload(); }}>"Ready" WhatsApp bhejein</Btn>}
        {at >= 0 && at < 4 && <div className="bottom">{j.stage === 'qc' ? <Btn kind="green big" busy={busy} disabled={left > 0} onClick={() => move('ready')}>{left > 0 ? `QC ke ${left} point baaki` : 'Ready & send to customer'}</Btn> : <Btn kind="blue big" busy={busy} onClick={() => move(next)}>Move to {STAGE[next]} →</Btn>}</div>}
    </Screen>;
}
