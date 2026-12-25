import { inr, post } from '../api';
import { Btn, Card, Columns, Load, Rows, useApi, useMe } from '../ui';
import { Screen } from './Staff';

export default function Profile() {
    const me = useMe();
    const q = useApi('staff-app/earnings');
    return <Screen title="My earnings" sub={me.name}><Load q={q}>{(d) => <>
        <Card><p className="mut sm">Is mahine ka payout (ab tak)</p><b style={{ fontSize: 28 }}>{inr(d.net)}</b></Card>
        <Card><Rows rows={[['Base salary', inr(d.base)], ['Days present', `${d.present} / ${d.work_days}`], ['Earned base', inr(d.earned)], [`Incentive (${d.jobs} jobs)`, inr(d.incentive)], ['Advance', d.advance ? '−' + inr(d.advance) : '₹0']]} /></Card>
        <Card title="Jobs per week"><Columns showValue rows={d.weeks.map((n, i) => ['W' + (i + 1), n])} /></Card>
        {d.ratings > 0 && <Card title="Customer rating"><p><b>{d.rating} ★</b> <span className="mut">({d.ratings} ratings)</span></p></Card>}
        <Btn kind="red" onClick={async () => { await post('logout').catch(() => {}); location.href = '/staff'; }}>Logout</Btn>
    </>}</Load></Screen>;
}
