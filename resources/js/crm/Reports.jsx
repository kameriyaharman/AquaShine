import { useState } from 'react';
import { Car, FileText, IndianRupee, Star, Users } from 'lucide-react';
import { inr, lakh, monthLabel, ymd } from '../api';
import { Bars, Card, Columns, Field, Head, Kpi, Load, Modal, useApi } from '../ui';
import { months } from './Stock';

export default function Reports() {
    const [month, setMonth] = useState(ymd().slice(0, 7));
    const q = useApi('reports?month=' + month);
    const [rep, setRep] = useState(null);
    const last = (m) => new Date(Date.UTC(+m.slice(0, 4), +m.slice(5), 0)).toISOString().slice(0, 10);
    const open = (key) => setRep({ key, from: month + '-01', to: last(month) });
    const url = (f) => `/api/reports/${rep.key}/${f}?from=${rep.from}&to=${rep.to}`;
    const m = monthLabel(month).split(' ')[0];
    return <>
        <Head title="Detailed Reports (Dashboard)" sub="Daily, weekly, monthly graphs · har report Excel me download"><select value={month} onChange={(e) => setMonth(e.target.value)} aria-label="Mahina">{months().map((x) => <option key={x} value={x}>{monthLabel(x)}</option>)}</select><a className="btn green" href={`/api/reports/daily-sales/xlsx?from=${month}-01&to=${last(month)}`}>Download Excel</a></Head>
        <Load q={q}>{(d) => <>
            <div className="kpis"><Kpi icon={IndianRupee} label={`Revenue (${m})`} value={lakh(d.revenue)} note={d.growth !== null ? `${d.growth >= 0 ? '▲' : '▼'} ${Math.abs(d.growth)}% pichle mahine se` : ''} tone={d.growth >= 0 ? 'green' : 'red'} /><Kpi icon={Car} label="Vehicles washed" value={d.vehicles.toLocaleString('en-IN')} /><Kpi icon={FileText} label="Avg bill" value={inr(d.avg_bill)} /><Kpi icon={Users} label="Repeat customers" value={d.repeat + '%'} /><Kpi icon={Star} label="Review link clicks" value={'+' + d.reviews} note={d.ratings ? `Customer rating ${d.rating} ★ (${d.ratings})` : ''} tone="amber" /></div>
            <div className="g3"><Card title={month === ymd().slice(0, 7) ? 'Vehicles — this week' : 'Vehicles — last week of month'}><Columns showValue rows={d.week.map((x) => [x.label, x.count])} /></Card><Card title="Monthly revenue"><Bars rows={d.months.map((x) => [x.label, x.amount, lakh(x.amount)])} /></Card><Card title="Ready reports (Excel / PDF)"><div className="chips">{Object.entries(d.reports).map(([k, t]) => <button key={k} className="chip" onClick={() => open(k)}>{t}</button>)}</div></Card></div>
            {rep && <Modal title={d.reports[rep.key]} onClose={() => setRep(null)}><div className="grid2"><Field label="Kab se"><input type="date" value={rep.from} max={rep.to} onChange={(e) => setRep({ ...rep, from: e.target.value })} /></Field><Field label="Kab tak"><input type="date" value={rep.to} min={rep.from} onChange={(e) => setRep({ ...rep, to: e.target.value })} /></Field></div><footer><a className="btn" href={url('pdf')}>PDF</a><a className="btn green" href={url('xlsx')}>Excel</a></footer></Modal>}
        </>}</Load>
    </>;
}
