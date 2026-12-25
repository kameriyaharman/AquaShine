import { useState } from 'react';
import { day, post, time } from '../api';
import { Btn, Card, FormModal, Head, Load, Pill, WaIcon, toast, useApi, useBusy } from '../ui';

function Ticket({ t, set }) {
    const [text, setText] = useState('');
    const [busy, run] = useBusy();
    const send = (d) => run(async () => { set(await post('tickets/' + t.id, d)); setText(''); });
    return <Card title={`#${t.id} ${t.subject}`} right={<Pill c={t.status === 'open' ? 'qc' : 'delivered'}>{t.status === 'open' ? 'Open' : 'Closed'}</Pill>}>{t.messages.map((m) => <p key={m.id} style={{ marginBottom: 8 }}><b>{m.user?.name}</b> <span className="mut sm">{day(m.created_at)} {time(m.created_at)}</span><br /><span style={{ whiteSpace: 'pre-line' }}>{m.body}</span></p>)}
        <form style={{ display: 'flex', gap: 8 }} onSubmit={(e) => { e.preventDefault(); send({ body: text }); }}><input className="inp" required value={text} onChange={(e) => setText(e.target.value)} placeholder="Jawab likhein" aria-label="Jawab" /><button className="btn dark" disabled={busy}>Bhejein</button>{t.status === 'open' && <Btn busy={busy} onClick={() => send({ status: 'closed' })}>Close</Btn>}</form></Card>;
}
export default function Support() {
    const q = useApi('tickets', 30000);
    const [add, setAdd] = useState(false);
    const phone = q.data?.phone?.replace(/\D/g, '');
    return <>
        <Head title="24/7 Support" sub="Chat, call ya ticket"><Btn kind="dark" onClick={() => setAdd(true)}>New ticket</Btn>{phone && <><a className="btn" href={'tel:' + q.data.phone}>Call</a><a className="btn green" href={`https://wa.me/${phone.length === 10 ? '91' + phone : phone}`} target="_blank" rel="noreferrer"><WaIcon /> Chat</a></>}</Head>
        <Load q={q}>{(d) => <div className="stack">{!phone && <p className="info">Call aur chat button ke liye owner Settings me support phone daal sakte hain.</p>}{d.tickets.map((t) => <Ticket key={t.id} t={t} set={q.set} />)}{!d.tickets.length && <p className="empty">Koi ticket nahi hai.</p>}</div>}</Load>
        {add && <FormModal title="New ticket" button="Ticket banayein" onClose={() => setAdd(false)} fields={[['subject', 'Kya dikkat hai', { required: true, maxLength: 150, full: true }], ['body', 'Detail', { type: 'textarea', required: true, full: true }]]} submit={async (v) => { q.set(await post('tickets', v)); toast('Ticket ban gaya.'); }} />}
    </>;
}
