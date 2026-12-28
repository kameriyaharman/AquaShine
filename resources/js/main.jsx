import '@fontsource/poppins/400.css';
import '@fontsource/poppins/500.css';
import '@fontsource/poppins/600.css';
import '@fontsource/poppins/700.css';
import './style.css';
import { lazy, StrictMode, Suspense, useEffect, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter, Navigate, Route, Routes, useLocation } from 'react-router-dom';
import { api } from './api';
import { Me, Toasts } from './ui';
import { Login, StaffLogin } from './Login';

const Crm = lazy(() => import('./crm/Crm'));
const Tv = lazy(() => import('./crm/Tv'));
const Staff = lazy(() => import('./staff/Staff'));
const Bill = lazy(() => import('./public/Bill'));
const Book = lazy(() => import('./public/Book'));
const Landing = lazy(() => import('./public/Landing'));

/** Everything behind a login. Washers only have the staff app. */
function Inside() {
    const [me, setMe] = useState(undefined);
    const [expired, setExpired] = useState(false);
    const { pathname } = useLocation();
    const staff = /^\/staff(\/|$)/.test(pathname);
    useEffect(() => {
        api('me').then(setMe).catch(() => setMe(null));
        const out = () => { setExpired(true); setMe(null); };
        window.addEventListener('signed-out', out);
        return () => window.removeEventListener('signed-out', out);
    }, []);
    if (me === undefined) return <div className="empty">Loading…</div>;
    // Visitors see the page about the CRM at "/". Someone whose session ran out while working gets the login form.
    if (!me && pathname === '/' && !expired) return <Landing />;
    if (!me) return staff ? <StaffLogin done={setMe} /> : <Login done={setMe} />;
    if (!staff && !me.areas.length) return <Navigate to="/staff" replace />;
    return (
        <Me.Provider value={{ ...me, set: setMe, can: (a) => me.areas.includes(a) }}>
            {staff ? <Staff /> : pathname === '/tv' ? <Tv /> : pathname === '/login' ? <Navigate to="/" replace /> : <Crm />}
        </Me.Provider>
    );
}

createRoot(document.getElementById('root')).render(
    <StrictMode>
        <BrowserRouter>
            <Suspense fallback={<div className="empty">Loading…</div>}>
                <Routes>
                    <Route path="/b/:token" element={<Bill />} />
                    <Route path="/book" element={<Book />} />
                    <Route path="*" element={<Inside />} />
                </Routes>
            </Suspense>
            <Toasts />
        </BrowserRouter>
    </StrictMode>,
);
if ('serviceWorker' in navigator && import.meta.env.PROD) navigator.serviceWorker.register('/sw.js', { scope: '/staff' }).catch(() => {});
