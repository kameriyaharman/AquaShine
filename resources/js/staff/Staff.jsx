import { useEffect } from 'react';
import { Link, NavLink, Route, Routes, useLocation, useNavigate } from 'react-router-dom';
import { ArrowLeft, Calendar, Car, Droplet, House, ScanLine, User } from 'lucide-react';
import { time } from '../api';
import { Card, Load, Plate, Stage, useApi, useMe } from '../ui';
import CheckIn from './CheckIn';
import Jobs from './Jobs';
import StaffJob from './StaffJob';
import Attendance from './Attendance';
import Profile from './Profile';
import AmcVisit from './AmcVisit';

export function Screen({ title, sub, back, children, tabs = true }) {
    const go = useNavigate();
    return (
        <div className="app">
            <header>{back ? <button className="ico" onClick={() => go(back)} aria-label="Peeche"><ArrowLeft size={20} /></button> : <Droplet size={22} color="#3ec6f0" />}<div><h1>{title}</h1>{sub && <p>{sub}</p>}</div></header>
            <main>{children}</main>
            {tabs && <nav className="tabs" aria-label="Main">{[['', 'Home', House], ['jobs', 'Jobs', Car], ['check-in', 'Check-in', ScanLine], ['attendance', 'Attendance', Calendar], ['profile', 'Profile', User]].map(([to, l, I]) => <NavLink key={l} to={'/staff' + (to && '/' + to)} end={!to}><I size={20} />{l}</NavLink>)}</nav>}
        </div>
    );
}
export const JobRow = ({ j }) => <Link className="card jrow" to={'/staff/jobs/' + j.id}><div><Plate>{j.plate}</Plate><Stage s={j.stage} /></div><p>{[j.model, j.service].filter(Boolean).join(' · ')}</p><span className="mut sm">In {time(j.in)}{j.bay ? ` · Bay ${j.bay}` : ''}</span></Link>;

function Home() {
    const me = useMe();
    const q = useApi('staff-app/home', 30000);
    return <Screen title={`Hi, ${me.name.split(' ')[0]}`} sub={[me.job_title, me.branch.name].filter(Boolean).join(' · ')}><Load q={q}>{(d) => { const a = d.attendance; return <>
        <Card>{a?.in_at ? <><h2 className="green">✓ Checked in {time(a.in_at)}</h2><p className="mut sm">{a.out_at ? `Check-out ${time(a.out_at)}` : <>{a.in_lat ? 'Selfie + GPS saved · ' : ''}<Link className="link" to="/staff/attendance">Check-out</Link></>}</p></> : <><h2>Aaj ka check-in baaki hai</h2><Link className="btn blue big" style={{ marginTop: 9 }} to="/staff/attendance">Attendance lagayein</Link></>}</Card>
        <div className="trio"><div><b>{d.jobs_today}</b>Jobs today</div><div><b>{d.pending}</b>Pending</div><div><b>₹{d.incentive}</b>Incentive</div></div>
        <h2>My jobs now</h2>{d.jobs.map((j) => <JobRow key={j.id} j={j} />)}{!d.jobs.length && <Card><p className="mut">Abhi koi job pending nahi hai.</p></Card>}
        {d.next && <Card title="Next appointment"><p>{time(d.next.at)} · {[d.next.name, d.next.vehicle, d.next.service].filter(Boolean).join(' · ')}</p></Card>}
        {d.amc.length > 0 && <><h2>AMC visits</h2>{d.amc.map((v) => <Link key={v.id} className="card jrow" to={'/staff/amc/' + v.id}><div><b>{v.client}</b><span className="pill package">{v.cars} cars</span></div><p className="mut">{new Date(v.at).toLocaleDateString('en-IN', { weekday: 'short', timeZone: 'Asia/Kolkata' })} {time(v.at)} · {v.plan}</p></Link>)}</>}
        {me.areas.length > 0 && <a className="btn" href="/">CRM kholein</a>}
    </>; }}</Load></Screen>;
}
export default function Staff() {
    const { pathname } = useLocation();
    useEffect(() => { window.scrollTo(0, 0); }, [pathname]);
    return <Routes><Route path="/staff"><Route index element={<Home />} /><Route path="jobs" element={<Jobs />} /><Route path="jobs/:id" element={<StaffJob key={pathname} />} /><Route path="check-in" element={<CheckIn />} /><Route path="attendance" element={<Attendance />} /><Route path="profile" element={<Profile />} /><Route path="amc/:id" element={<AmcVisit />} /><Route path="*" element={<Home />} /></Route></Routes>;
}
