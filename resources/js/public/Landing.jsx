import '@fontsource/poppins/800.css';
import './landing.css';
import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { Check, Droplet } from 'lucide-react';
import WashScene from './WashScene';

const STEPS = [
    ['Received', 'Plate, photos and old scratches are noted at check-in.'],
    ['Washing', 'Foam wash is on. The customer can follow it from a link.'],
    ['Detailing', 'Interior vacuum and tyre polish, ticked off on the phone.'],
    ['Check', 'Six points are checked before the car leaves the bay.'],
    ['Ready', 'Bill, photos and UPI payment go out on WhatsApp.'],
];

const SHOP = [
    ['shop-foam-wash', [720, 1448], 1086, 'Foam wash on the lift', 'A worker spraying foam on a car raised on the hydraulic lift'],
    ['shop-wash-bay', [640, 1220], 1220, 'Wash bay', 'Two workers washing a car in the S2 Washing Service bay'],
    ['shop-emission-test', [720, 1448], 1086, 'Emission testing', 'Two workers testing the exhaust of a car in the emission testing bay'],
];

function Photo({ name, widths, height, alt, sizes }) {
    const src = (w) => `/landing/${name}-${w}.webp`;
    return <img src={src(widths[1])} srcSet={widths.map((w) => `${src(w)} ${w}w`).join(', ')} sizes={sizes} width={widths[1]} height={height} alt={alt} loading="lazy" />;
}

const List = ({ items }) => <ul>{items.map((t) => <li key={t}><Check size={20} strokeWidth={3} aria-hidden="true" />{t}</li>)}</ul>;

/** One car going through the shop. It plays once up to "Ready", or stops where the visitor clicks. */
function Hero() {
    const [step, setStep] = useState(1);
    const [play, setPlay] = useState(() => !window.matchMedia('(prefers-reduced-motion: reduce)').matches);
    useEffect(() => {
        if (!play || step === STEPS.length - 1) return;
        const t = setTimeout(() => setStep(step + 1), 3200);
        return () => clearTimeout(t);
    }, [play, step]);
    return (
        <div className="l-hero">
            <header className="l-wrap"><div className="l-logo"><i><Droplet size={24} strokeWidth={2.6} /></i><b>BeuniqueS2</b></div><Link className="l-cta l-line" to="/login">Login</Link></header>
            <div className="l-wrap l-first">
                <div className="l-say">
                    <h1>Run your whole car wash from one screen</h1>
                    <p>BeuniqueS2 is a CRM for car wash and detailing shops. It follows every vehicle from check-in to the paid bill.</p>
                    <div className="l-acts"><Link className="l-cta" to="/login">Login to CRM</Link><Link className="l-cta l-line" to="/staff">Open staff app</Link></div>
                </div>
                <div className="l-bay">
                    <WashScene step={step} />
                    <div className="l-job"><b className="l-no">KA 01 MB 1234</b><span className={`l-tag l-t${step}`}>{STEPS[step][0]}</span><p>{STEPS[step][1]}</p></div>
                </div>
            </div>
            <div className="l-wrap l-steps" role="group" aria-label="Stages of a job">
                {STEPS.map(([name], i) => <button key={name} type="button" className={i <= step ? 'l-done' : ''} aria-pressed={i === step} onClick={() => { setPlay(false); setStep(i); }}><i />{name}</button>)}
            </div>
        </div>
    );
}

/** What a visitor sees at "/": what this CRM is for. People who are logged in get the CRM there instead. */
export default function Landing() {
    return (
        <div className="land">
            <Hero />
            <main>
                <section className="l-day">
                    <div className="l-wrap">
                        <div className="l-head"><h2>Open it in the morning and know where the day stands</h2><p>Vehicles in the bay, money collected, appointments, staff present and stock running low, all on the first page.</p></div>
                        <div className="l-screens">
                            <img className="l-dash" src="/landing/dashboard.webp" srcSet="/landing/dashboard-1000.webp 1000w, /landing/dashboard.webp 2200w" sizes="(max-width: 1240px) 94vw, 1100px" width="2200" height="1204" alt="BeuniqueS2 dashboard with vehicles, revenue, live bay, alerts and WhatsApp messages of the day" loading="lazy" />
                            <img className="l-phone" src="/landing/staff-app.webp" width="640" height="1313" alt="Staff app on a phone with the jobs of one washer" loading="lazy" />
                        </div>
                        <p className="l-note">Screens show sample data.</p>
                    </div>
                </section>
                <section className="l-who">
                    <div className="l-owner">
                        <h2>For the owner</h2>
                        <div className="l-mini l-bars" aria-hidden="true">{[34, 52, 44, 70, 60, 88, 100].map((h, i) => <i key={i} style={{ height: `${h}%` }} />)}</div>
                        <List items={['GST bills, UPI, cash and part payments', 'Stock and daily expenses', 'Packages, memberships and AMC', 'Reports in Excel and PDF']} />
                    </div>
                    <div className="l-team">
                        <h2>For your team</h2>
                        <div className="l-mini l-ticks" aria-hidden="true">{[['Pre-rinse', 1], ['Foam and contact wash', 1], ['Tyres and rims', 0]].map(([t, d]) => <span key={t} className={d ? 'l-d' : ''}><i>{d ? <Check size={16} strokeWidth={4} /> : null}</i>{t}</span>)}</div>
                        <List items={['Own jobs and checklist on the phone', 'Before and after photos', 'Attendance with selfie and location', 'Salary and incentives worked out']} />
                    </div>
                    <div className="l-cust">
                        <h2>For your customers</h2>
                        <div className="l-mini l-chat" aria-hidden="true"><p>Your Honda City is ready. Bill, photos and UPI payment are in this link.<small>6:42 PM</small></p></div>
                        <List items={['Updates on WhatsApp', 'Live status without any app', 'Photos and bill in one link', 'Online booking']} />
                    </div>
                </section>
                <section className="l-shop">
                    <div className="l-wrap">
                        <div className="l-head"><h2>S2 Washing Service &amp; Emission Testing Center</h2><p>Car wash, interior cleaning and emission testing under one roof. The shop runs its daily work on BeuniqueS2.</p></div>
                        <Photo name="shop-front" widths={[800, 1600]} height={900} sizes="(max-width: 1240px) 94vw, 1192px" alt="Front of S2 Washing Service and S2 Emission Testing Center, with one bay for washing and one for testing" />
                        <div className="l-bays">{SHOP.map(([name, widths, height, title, alt]) => <figure key={name}><Photo name={name} widths={widths} height={height} alt={alt} sizes="(max-width: 700px) 94vw, 430px" /><figcaption>{title}</figcaption></figure>)}</div>
                    </div>
                </section>
            </main>
            <footer><div className="l-wrap"><h2>The next car is waiting</h2><Link className="l-cta" to="/login">Login to CRM</Link><p>Developed by Custom E Solution</p></div></footer>
        </div>
    );
}
