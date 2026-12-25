import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { Bell, Calendar, Car, Droplet, IndianRupee, Package, User } from 'lucide-react';
import { addDays, fullDay, hour12, inr, lakh, ymd } from '../api';
import { Bars, Card, Columns, Head, Kpi, Load, Plate, Rows, Stage, useApi, useMe } from '../ui';

const k = (n) => (n >= 1000 ? '₹' + (n / 1000).toFixed(n % 1000 ? 1 : 0) + 'k' : inr(n));

export default function Dashboard() {
    const me = useMe();
    const go = useNavigate();
    const [date, setDate] = useState(ymd());
    const q = useApi('dashboard?date=' + date, 30000);
    const today = date === ymd();
    return <>
        <Head title="Dashboard" sub={`${fullDay(date)} · aaj ke vehicles, bay status, revenue, appointments, renewals`}>
            <select value={date} onChange={(e) => setDate(e.target.value)} aria-label="Din">{[0, 1, 2, 3, 4, 5, 6].map((n) => { const d = addDays(ymd(), -n); return <option key={d} value={d}>{n === 0 ? 'Today' : n === 1 ? 'Yesterday' : fullDay(d)}</option>; })}</select>
            {me.can('reports') && <a className="btn" href={`/api/reports/daily-sales/xlsx?from=${date}&to=${date}`}>Download Excel</a>}
        </Head>
        <Load q={q}>{(d) => { const diff = d.vehicles - d.vehicles_yesterday; return <>
            <div className="kpis">
                <Kpi icon={Car} label={today ? 'Vehicles today' : 'Vehicles'} value={d.vehicles} note={`${diff >= 0 ? '▲' : '▼'} ${Math.abs(diff)} vs pichla din`} tone={diff >= 0 ? 'green' : 'red'} />
                <Kpi icon={Droplet} label="In bay now" value={d.in_bay} note={`${d.ready} ready for pickup`} />
                <Kpi icon={IndianRupee} label={today ? 'Revenue today' : 'Revenue'} value={inr(d.revenue)} note={Object.entries(d.modes).map(([m, a]) => `${m} ${k(a)}`).join(' · ') || 'Abhi koi payment nahi'} tone="green" />
                <Kpi icon={Calendar} label="Appointments" value={d.appointments} note={`${d.slots_free} slots free`} />
                <Kpi icon={Package} label="Package / AMC due" value={d.renewals} note="renewal due" tone="red" />
                <Kpi icon={User} label="Staff present" value={`${d.staff.present} / ${d.staff.total}`} note={`${d.staff.late} late · ${d.staff.leave} leave`} tone="amber" />
            </div>
            <div className="g3">
                <Card title="Vehicles by hour"><Columns rows={d.hours.map((h) => [hour12(h.hour), h.count])} /></Card>
                <Card title={today ? 'Services today' : 'Services'}>{d.services.length ? <Bars rows={d.services.map((s) => [s.name, s.count])} /> : <p className="mut">Abhi koi job nahi.</p>}</Card>
                <Card title="Live bay" right={<Link to="/board">see board →</Link>}><div className="tw"><table className="tight"><thead><tr><th>Vehicle</th><th>Service</th><th>Staff</th><th>Status</th></tr></thead><tbody>
                    {d.live.map((j) => <tr key={j.id} className="pick" onClick={() => go('/jobs/' + j.id)}><td><Link to={'/jobs/' + j.id} style={{ textDecoration: 'none' }}><Plate>{j.plate}</Plate></Link></td><td>{j.service}</td><td>{j.staff || '—'}</td><td><Stage s={j.stage} /></td></tr>)}
                </tbody></table></div>{!d.live.length && <p className="mut">Bay khaali hai.</p>}</Card>
            </div>
            <div className="g3">
                <Card title={<><Bell size={15} color="#d92d20" style={{ verticalAlign: -2, marginRight: 8 }} />Alerts</>}><Rows rows={[['Next visit due', `${d.alerts.next_visit} customers this week`], ['Package ending', d.alerts.package || '—'], ['AMC visit', d.alerts.amc || '—'], ['Low stock', d.alerts.stock || '—']]} /></Card>
                <Card title={today ? 'WhatsApp today' : 'WhatsApp'} right={<Link to="/whatsapp">{d.whatsapp.pending} pending →</Link>}><Rows rows={[['Vehicle received', `${d.whatsapp.received} sent`], ['Vehicle ready', `${d.whatsapp.ready} sent`], ['Photos shared', `${d.whatsapp.photos} photos`], ['Bills + review link', `${d.whatsapp.bills} sent · ${d.whatsapp.reviews} review clicks`]]} /></Card>
                <Card title="This month"><Rows rows={[['Revenue', lakh(d.month.revenue)], ['Product cost (in-house)', `${inr(Math.round(d.month.product_cost))} · ${d.month.product_pct}%`], ['New customers', d.month.new_customers], ['Customer rating', d.month.ratings ? `${d.month.rating} ★ (${d.month.ratings})` : '—']]} /></Card>
            </div>
        </>; }}</Load>
    </>;
}
