import { useEffect, useRef, useState } from 'react';
import { Link, Navigate, NavLink, Route, Routes, useLocation, useNavigate } from 'react-router-dom';
import { Bell, Calendar, Car, ChartColumn, Droplet, FileText, FlaskConical, LayoutGrid, Menu, Package, Plus, Search, Settings as Gear, ShieldCheck, User, Users } from 'lucide-react';
import { api, post } from '../api';
import { FormModal, toast, useApi, useMe } from '../ui';
import Dashboard from './Dashboard';
import Board from './Board';
import NewJob from './NewJob';
import Job from './Job';
import Appointments from './Appointments';
import Customers from './Customers';
import Packages from './Packages';
import Amc from './Amc';
import Billing from './Billing';
import Stock from './Stock';
import StaffPage from './StaffPage';
import Reports from './Reports';
import Settings from './Settings';
import Support from './Support';
import Messages from './Messages';

const NAV = [
    ['MAIN', [['/', 'Dashboard', LayoutGrid, 'dashboard'], ['/board', 'Live Job Board', Car, 'jobs'], ['/new', 'New Job Sheet', Plus, 'jobs'], ['/appointments', 'Appointments', Calendar, 'appointments']]],
    ['CUSTOMERS', [['/customers', 'Customers & Vehicles', Users, 'customers'], ['/packages', 'Packages & Memberships', Package, 'packages'], ['/amc', 'AMC Contracts', ShieldCheck, 'amc']]],
    ['MONEY', [['/billing', 'Billing & Invoices', FileText, 'billing'], ['/stock', 'In-house Stock & Expense', FlaskConical, 'stock']]],
    ['TEAM', [['/staff-attendance', 'Staff & Attendance', User, 'staff']]],
    ['REPORTS', [['/reports', 'Reports', ChartColumn, 'reports'], ['/settings', 'Settings & Support', Gear, 'settings']]],
];
const ROLE = { owner: 'Owner', manager: 'Manager', front_desk: 'Front desk' };

function useOutside(ref, close) {
    useEffect(() => {
        const f = (e) => !ref.current?.contains(e.target) && close();
        document.addEventListener('mousedown', f);
        return () => document.removeEventListener('mousedown', f);
    }, []);
}
function SearchBox() {
    const [q, setQ] = useState('');
    const [hits, setHits] = useState(null);
    const box = useRef(null);
    const go = useNavigate();
    useOutside(box, () => setHits(null));
    useEffect(() => {
        if (q.trim().length < 2) return setHits(null);
        let live = true;
        const t = setTimeout(() => api('search?q=' + encodeURIComponent(q)).then((h) => live && setHits(h)).catch(() => {}), 250);
        return () => { live = false; clearTimeout(t); };
    }, [q]);
    const pick = (to) => { setQ(''); setHits(null); go(to); };
    return (
        <form className="search" ref={box} role="search" onSubmit={(e) => { e.preventDefault(); hits?.[0] && pick(hits[0].to); }}>
            <Search size={16} /><input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Search vehicle no. / mobile / job / invoice…" aria-label="Search" />
            {hits && <div className="drop">{hits.length ? hits.map((h, i) => <button type="button" key={i} onClick={() => pick(h.to)}><b>{h.title}</b><span className="mut">{h.type} · {h.sub}</span></button>) : <p className="mut" style={{ padding: 10 }}>Kuch nahi mila.</p>}</div>}
        </form>
    );
}
function BellMenu() {
    const { data, reload } = useApi('alerts', 60000);
    const { pathname } = useLocation();
    const [open, set] = useState(false);
    const box = useRef(null);
    useOutside(box, () => set(false));
    useEffect(() => { reload(); set(false); }, [pathname]);
    return (
        <div ref={box}><button className="bell" onClick={() => set(!open)} aria-label={`Alerts: ${data?.length || 0}`} aria-expanded={open}><Bell size={19} />{data?.length || ''}</button>
            {open && <div className="drop">{data?.length ? data.map((a) => <Link key={a.to + a.text} to={a.to}><b>{a.count} {a.text}</b></Link>) : <p className="mut" style={{ padding: 10 }}>Sab clear hai.</p>}</div>}</div>
    );
}
function Person() {
    const me = useMe();
    const [open, set] = useState(false);
    const [pw, setPw] = useState(false);
    const box = useRef(null);
    const go = useNavigate();
    useOutside(box, () => set(false));
    const logout = async () => { await post('logout').catch(() => {}); location.href = '/login'; };
    const branch = async (id) => { try { me.set(await post('branch', { id })); set(false); go('/'); } catch (e) { toast(e.message, true); } };
    return (
        <div ref={box}><button className="person" onClick={() => set(!open)} aria-expanded={open} aria-label="Account menu"><i className="ava" style={{ fontStyle: 'normal' }}>{me.name[0]}</i><span><b>{me.name} ({ROLE[me.role]})</b><small>{me.branch.name}</small></span></button>
            {open && <div className="drop">
                {me.branches.length > 1 && me.branches.map((b) => <button key={b.id} onClick={() => branch(b.id)}>{b.id === me.branch.id ? '✓ ' : ''}{b.name}</button>)}
                <Link to="/staff">Staff app kholein</Link><Link to="/support" onClick={() => set(false)}>24/7 Support</Link><button onClick={() => { setPw(true); set(false); }}>Password badlein</button><button onClick={logout}>Logout</button></div>}
            {pw && <FormModal title="Password badlein" onClose={() => setPw(false)} fields={[...(me.has_password ? [['current', 'Purana password', { type: 'password', required: true, autoComplete: 'current-password', full: true }]] : []), ['password', 'Naya password', { type: 'password', required: true, minLength: 8, autoComplete: 'new-password', full: true, hint: 'Kam se kam 8 characters' }]]}
                submit={async (v) => { await post('password', v); me.set({ ...me, has_password: true }); toast('Password badal gaya.'); }} />}</div>
    );
}

export default function Crm() {
    const me = useMe();
    const [menu, setMenu] = useState(false);
    const { pathname, key } = useLocation();
    useEffect(() => { setMenu(false); window.scrollTo(0, 0); }, [pathname]);
    const home = me.can('dashboard') ? <Dashboard /> : <Navigate to="/board" replace />;
    const page = (area, el) => (me.can(area) ? el : <div className="empty">Aapke role ko iski permission nahi hai.</div>);
    return (
        <div className="crm">
            <nav className={'side' + (menu ? ' open' : '')} aria-label="Main">
                <div className="brand"><i><Droplet size={22} strokeWidth={2.4} /></i><div><b>BeuniqueS2</b><span>CAR WASH CRM</span></div></div>
                {NAV.map(([h, items]) => { const ok = items.filter((i) => me.can(i[3])); return ok.length > 0 && <div key={h}><h6>{h}</h6>{ok.map(([to, l, I]) => <NavLink key={to} to={to} end={to === '/'} className={({ isActive }) => (isActive || (to === '/board' && pathname.startsWith('/jobs/')) ? 'active' : '')}><I size={16} />{l}</NavLink>)}</div>; })}
            </nav>
            <div className="main" onClick={() => menu && setMenu(false)}>
                <div className="top"><button className="ico burger" onClick={(e) => { e.stopPropagation(); setMenu(!menu); }} aria-label="Menu"><Menu size={20} /></button><SearchBox /><Link className="btn blue" to="/new"><Plus size={16} /><span>New Job</span></Link><div className="who"><BellMenu /><Person /></div></div>
                <main className="page"><Routes>
                    <Route index element={home} />
                    <Route path="board" element={<Board />} />
                    <Route path="new" element={<NewJob key={key} />} />
                    <Route path="jobs/:id" element={<Job key={pathname} />} />
                    <Route path="appointments" element={page('appointments', <Appointments />)} />
                    <Route path="customers" element={page('customers', <Customers />)} />
                    <Route path="packages" element={page('packages', <Packages />)} />
                    <Route path="amc" element={page('amc', <Amc />)} />
                    <Route path="billing" element={page('billing', <Billing />)} />
                    <Route path="stock" element={page('stock', <Stock />)} />
                    <Route path="staff-attendance" element={page('staff', <StaffPage />)} />
                    <Route path="reports" element={page('reports', <Reports />)} />
                    <Route path="settings" element={page('settings', <Settings />)} />
                    <Route path="support" element={<Support />} />
                    <Route path="whatsapp" element={<Messages />} />
                    <Route path="*" element={<div className="empty">Page nahi mila. <Link className="link" to="/">Home</Link></div>} />
                </Routes></main>
            </div>
        </div>
    );
}
