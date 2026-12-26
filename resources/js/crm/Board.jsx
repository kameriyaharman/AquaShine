import { useState } from 'react';
import { Link } from 'react-router-dom';
import { Camera } from 'lucide-react';
import { inr, post, time } from '../api';
import { Amount } from './Job';
import { Head, Load, Plate, Stage, STAGE, WaIcon, sendWa, toast, useApi, useMe, waWindow } from '../ui';

export const LANES = ['received', 'washing', 'detailing', 'qc', 'ready', 'delivered'];
const mins = (at) => Math.max(0, Math.round((Date.now() - new Date(at)) / 6e4));
const ago = (m) => (m < 100 ? `${m} min` : `${Math.floor(m / 60)} h ${m % 60} m`);
export const cardInfo = (j) => (j.stage === 'qc' ? `check ${j.qc_done}/${j.qc_total} pts` : ['received', 'delivered'].includes(j.stage) ? time(j.at) : j.stage === 'ready' ? (j.wa_sent ? 'WA sent ✓' : 'WA baaki') : ago(mins(j.at)));

export default function Board() {
    const me = useMe();
    const q = useApi('board', 15000);
    const [bay, setBay] = useState('');
    const [over, setOver] = useState(null);
    const [ask, setAsk] = useState(null);
    const move = async (id, stage, opened, later) => {
        const j = q.data.jobs.find((x) => x.id === id);
        if (!j || j.stage === stage) return;
        if (!opened && !later && !j.priced && ['ready', 'delivered'].includes(stage)) return setAsk({ id, stage });
        if (stage === 'delivered' && j.paid !== 'paid' && !window.confirm(`${j.plate} ka payment baaki hai. Phir bhi delivered karein?`)) return;
        const win = opened || (stage === 'ready' && !j.total ? waWindow(me) : null);
        q.set({ ...q.data, jobs: q.data.jobs.map((x) => (x.id === id ? { ...x, stage, at: new Date().toISOString() } : x)) });
        try {
            const r = await post(`jobs/${id}/stage`, { stage });
            if (win) await sendWa(r.messages.find((m) => m.template === 'ready' && m.status === 'pending'), win);
            toast(`${j.plate} → ${STAGE[stage]}`);
        } catch (e) { win?.close(); toast(e.message, true); }
        q.reload();
    };
    return <>
        <Head title="Live Job Board" sub="Har vehicle ka stage. Drag karke status badlo · har stage par photo + WhatsApp">
            <select value={bay} onChange={(e) => setBay(e.target.value)} aria-label="Bay"><option value="">All bays</option>{Array.from({ length: me.branch.bays }, (_, i) => <option key={i} value={i + 1}>Bay {i + 1}</option>)}</select>
            <a className="btn" href="/tv" target="_blank" rel="noreferrer">TV display</a>
        </Head>
        {ask && <Amount id={ask.id} wa={ask.stage === 'ready'} onClose={() => setAsk(null)} onSaved={(_, win) => move(ask.id, ask.stage, win, true)} onLater={ask.stage === 'ready' ? () => move(ask.id, 'ready', null, true) : undefined} />}
        <Load q={q}>{(d) => { const jobs = d.jobs.filter((j) => !bay || j.bay === +bay); const drafts = jobs.filter((j) => j.stage === 'draft'); return <>
            {drafts.length > 0 && <div className="card note" style={{ marginBottom: 12 }}><b>Drafts:</b>{drafts.map((j) => <Link key={j.id} to={'/jobs/' + j.id}><Plate>{j.plate}</Plate></Link>)}</div>}
            <div className="board">{LANES.map((s) => { const list = jobs.filter((j) => j.stage === s); return (
                <section key={s} className={'lane' + (over === s ? ' over' : '')} aria-label={STAGE[s]} onDragOver={(e) => { e.preventDefault(); setOver(s); }} onDragLeave={(e) => !e.currentTarget.contains(e.relatedTarget) && setOver(null)} onDrop={(e) => { e.preventDefault(); setOver(null); move(+e.dataTransfer.getData('text/plain'), s); }}>
                    <header><Stage s={s} /><b>{list.length}</b></header>
                    {list.map((j) => (
                        <Link key={j.id} to={'/jobs/' + j.id} className="job" draggable={s !== 'delivered'} onDragStart={(e) => e.dataTransfer.setData('text/plain', String(j.id))}>
                            <Plate>{j.plate}</Plate><strong>{j.service}</strong><span className="mut">{['ready', 'delivered'].includes(s) && !j.priced ? <span className="red">amount bharna hai</span> : ['ready', 'delivered'].includes(s) && j.total !== null ? `${inr(j.total)} · ${j.paid === 'paid' ? (s === 'delivered' && j.mode ? j.mode.toUpperCase() : 'paid') : j.paid}` : j.staff || '—'}</span>
                            <footer><Camera size={14} color={j.photos ? '#0a6cff' : '#aaa'} aria-label={`${j.photos} photos`} /><span style={{ color: j.wa_sent ? '#1f9d55' : '#aaa', display: 'flex' }}><WaIcon size={14} /></span><span>{cardInfo(j)}</span></footer>
                        </Link>
                    ))}
                </section>); })}</div>
            <div className="card note" style={{ marginTop: 12 }}><span className="wa"><WaIcon /></span><span><b>{me.wa_mode === 'cloud' ? 'Auto WhatsApp:' : 'WhatsApp:'}</b> Received par "Vehicle Received", Ready par "Vehicle Ready + bill + photos"{me.wa_mode !== 'cloud' && ' (ek tap me khulta hai)'}</span><span className="mut" style={{ marginLeft: 'auto' }}>{d.avg_minutes !== null ? `Avg time in bay: ${d.avg_minutes} min` : ''}</span></div>
        </>; }}</Load>
    </>;
}
