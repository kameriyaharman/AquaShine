import { useSearchParams } from 'react-router-dom';
import { day, post, time } from '../api';
import { Btn, Chip, Head, Load, Pill, sendWa, toast, useApi, useBusy, useMe } from '../ui';

export default function Messages() {
    const me = useMe();
    const [p, setP] = useSearchParams();
    const status = p.get('status') || 'pending';
    const q = useApi('messages?status=' + status);
    const [busy, run] = useBusy();
    return <>
        <Head title="WhatsApp messages" sub={me.wa_mode === 'cloud' ? 'WhatsApp API connected: message apne aap jaate hain' : 'Send dabate hi WhatsApp me likha hua message khulega. Auto-send ke liye Settings me WhatsApp API jodein.'}>{['pending', 'sent', 'failed'].map((s) => <Chip key={s} on={s === status} onClick={() => setP({ status: s })}>{{ pending: 'Baaki', sent: 'Bheje gaye', failed: 'Failed' }[s]}</Chip>)}</Head>
        <Load q={q}>{(rows) => <div className="card tab"><div className="tw"><table><thead><tr><th>Customer</th><th>Message</th><th>Kab</th><th /></tr></thead><tbody>{rows.map((m) => <tr key={m.id}><td className="nowrap"><b>{m.name}</b><br /><span className="mut">{m.mobile}</span></td><td style={{ overflowWrap: 'anywhere' }}><Pill>{m.template.replace('_', ' ')}</Pill> {m.body}{m.error && <p className="red sm">{m.error}</p>}</td><td className="nowrap">{day(m.sent_at || m.created_at)} {time(m.sent_at || m.created_at)}</td>
            <td className="nowrap">{m.status !== 'sent' && <div className="acts" style={{ flexWrap: 'nowrap' }}>{me.wa_mode === 'cloud' && <Btn kind="s" busy={busy} onClick={() => run(async () => { const r = await post(`messages/${m.id}/retry`); toast(r.status === 'sent' ? 'Chala gaya.' : r.error, r.status !== 'sent'); q.reload(); })}>API se bhejein</Btn>}<Btn kind="green s" onClick={async () => { await sendWa(m); q.reload(); }}>Send</Btn><Btn kind="s" onClick={() => run(async () => { await post(`messages/${m.id}/skip`); q.reload(); })}>Skip</Btn></div>}</td></tr>)}</tbody></table></div>{!rows.length && <p className="empty">Koi message nahi.</p>}</div>}</Load>
    </>;
}
