import { useState } from 'react';
import { useParams } from 'react-router-dom';
import { Check, Star } from 'lucide-react';
import { inr, post, time } from '../api';
import { Card, Photo, Plate, STAGE, toast, useApi, useBusy } from '../ui';
import { BillView } from '../crm/Billing';

const FLOW = ['received', 'washing', 'detailing', 'qc', 'ready', 'delivered'];
export default function Bill() {
    const { token } = useParams();
    const q = useApi('public/bill/' + token, 30000);
    const [stars, setStars] = useState(0);
    const [text, setText] = useState('');
    const [busy, run] = useBusy();
    if (!q.data) return <div className="empty">{q.error ? 'Yeh link sahi nahi hai ya purana ho gaya.' : 'Loading…'}</div>;
    const { job: j, bill: b, shop } = q.data;
    const rated = j?.rating;
    const review = () => post(`public/bill/${token}/review-click`).catch(() => {});
    return <><header className="pubhead">{shop.images.logo && <img className="publogo" src={shop.images.logo} alt="" />}<h1>{shop.name}</h1>{j && <p style={{ marginTop: 6 }}>{j.car} <Plate>{j.plate}</Plate></p>}</header><main className="pub">
        {j && <Card title={{ ready: 'Your car is ready ✨', delivered: 'Thank you! 🙏' }[j.stage] || `Status: ${STAGE[j.stage]}`} right={`Job #${j.code}`}><p className="mut sm">{j.services}{j.promise_at && !['ready', 'delivered'].includes(j.stage) && ` · expected by ${time(j.promise_at)}`}</p><ul className="steps" style={{ marginTop: 8 }}>{FLOW.map((s) => { const l = j.stages.filter((x) => x.stage === s).pop(); return (l || FLOW.indexOf(s) > FLOW.indexOf(j.stage)) && <li key={s} className={l ? 'on' : ''}><i>{l && <Check size={12} strokeWidth={3} />}</i><span>{STAGE[s]} <span className="mut">{l ? time(l.at) : ''}</span></span></li>; })}</ul></Card>}
        {b && <>{b.upi && <a className="btn blue" href={b.upi}>Pay {inr(b.due)} via UPI</a>}<BillView b={b} onReview={review} /><a className="btn" href={`/api/public/bill/${token}/pdf`} target="_blank" rel="noreferrer">Invoice PDF</a></>}
        {j?.photos.length > 0 && <Card title="Photos"><div className="photos">{j.photos.map((p) => <Photo key={p.url} src={p.url} label={p.label} />)}</div></Card>}
        {j?.can_rate && <Card title={rated ? 'Thank you for your rating!' : 'How was the wash?'}><div className="stars">{[1, 2, 3, 4, 5].map((n) => <button key={n} disabled={!!rated} className={n <= (rated?.stars || stars) ? 'on' : ''} onClick={() => setStars(n)} aria-label={`${n} star`}><Star size={30} fill="currentColor" /></button>)}</div>
            {!rated && stars > 0 && <form style={{ marginTop: 10, display: 'grid', gap: 8 }} onSubmit={(e) => { e.preventDefault(); run(async () => { await post(`public/bill/${token}/rate`, { stars, comment: text || null }); toast('Thank you!'); q.reload(); }); }}><input className="inp" maxLength="500" value={text} onChange={(e) => setText(e.target.value)} placeholder="Anything to tell us? (optional)" aria-label="Comment" /><button className="btn dark" disabled={busy}>Submit</button></form>}</Card>}
        <a className="btn" href={'/book' + (j ? '?branch=' + j.branch_id : '')}>Book next wash</a>
    </main></>;
}
