import '@fontsource/poppins/800.css';
import './landing.css';
import { useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { ArrowRight, Check, Droplet, Monitor, Pause, Play, Smartphone } from 'lucide-react';

// name, what happens, and the second of the film where it starts
const STEPS = [
    ['Received', 'Plate, photos and old scratches are noted at check-in.', 0],
    ['Washing', 'Foam first, then a full rinse. The customer can follow it from a link.', 4.7],
    ['Detailing', 'Wiped dry by hand and ticked off on the phone.', 17.9],
    ['Check', 'Six points are checked before the car leaves the bay.', 22.1],
    ['Ready', 'Bill, photos and UPI payment go out on WhatsApp.', 26.1],
];
const LENGTH = 30.1;

const SHOP = [
    ['foam', 'Foam wash', 'The car goes up on the lift, so the foam reaches the wheels and the underbody too.', 'A worker spraying foam on a car raised on the hydraulic lift'],
    ['bay', 'Hand wash', 'Two people on one car: one on the pressure washer, one on the wheels.', 'Two workers washing a car covered in foam'],
    ['emission', 'Emission testing', 'The exhaust is measured and the result comes up on the screen.', 'Two workers testing the exhaust of a car on the lift'],
    ['front', 'The shop', 'Washing on one side, emission testing on the other.', 'Front of the shop with one bay for washing and one for testing'],
];

const List = ({ items }) => <ul>{items.map((t) => <li key={t}><Check size={20} strokeWidth={3} aria-hidden="true" />{t}</li>)}</ul>;

/** A film of a wash at the S2 shop, joined by scripts/make-wash-film.sh. The stages below it follow the film, and jump to their part when clicked. */
function Hero() {
    const film = useRef(null);
    const [still] = useState(() => window.matchMedia('(prefers-reduced-motion: reduce)').matches);
    const [playing, setPlaying] = useState(false);
    const [time, setTime] = useState(0);
    const step = STEPS.findLastIndex(([, , from]) => time >= from);
    const part = (i) => { const [from, to] = [STEPS[i][2], STEPS[i + 1]?.[2] ?? LENGTH]; return Math.min(1, Math.max(0, (time - from) / (to - from))); };
    const jump = (i) => { const at = STEPS[i][2] + .2; film.current.currentTime = at; setTime(at); }; // just past the cross-fade
    const toggle = () => (film.current.paused ? film.current.play().catch(() => {}) : film.current.pause());
    return (
        <div className="l-hero">
            <video ref={film} className="l-film" poster="/landing/s2-wash.webp" width="1280" height="720" autoPlay={!still} loop muted playsInline preload="auto" aria-label="A white car stands in the bay of the S2 shop, is washed with foam and water by two workers, wiped dry and stands clean"
                onPlay={() => setPlaying(true)} onPause={() => setPlaying(false)} onTimeUpdate={(e) => setTime(e.target.currentTime)}>
                <source src="/landing/s2-wash.webm" type="video/webm" /><source src="/landing/s2-wash.mp4" type="video/mp4" />
            </video>
            <header className="l-wrap"><div className="l-logo"><i><Droplet size={24} strokeWidth={2.6} /></i><b>BeuniqueS2</b></div><Link className="l-cta l-line" to="/login">Login</Link></header>
            <div className="l-wrap l-say">
                <h1>Run your whole car wash from one screen</h1>
                <p>BeuniqueS2 is a CRM for car wash and detailing shops. It follows every vehicle from check-in to the paid bill.</p>
                <div className="l-acts"><Link className="l-cta" to="/login">Login to CRM</Link><Link className="l-cta l-line" to="/staff">Open staff app</Link></div>
            </div>
            <div className="l-wrap l-track">
                <div className="l-job"><b className="l-no">KA 01 MB 1234</b><span className={`l-tag l-t${step}`}>{STEPS[step][0]}</span><p>{STEPS[step][1]}</p>
                    <button type="button" className="l-play" onClick={toggle} aria-label={playing ? 'Pause the film' : 'Play the film'}>{playing ? <Pause size={20} fill="currentColor" /> : <Play size={20} fill="currentColor" />}</button></div>
                <div className="l-steps" role="group" aria-label="Stages of a job">
                    {STEPS.map(([name], i) => <button key={name} type="button" aria-pressed={i === step} onClick={() => jump(i)}><i><s style={{ transform: `scaleX(${part(i)})` }} /></i>{name}</button>)}
                </div>
            </div>
        </div>
    );
}

/** The shop's photos, one at a time. */
function Shop() {
    const [at, setAt] = useState(0);
    return (
        <section className="l-shop">
            <div className="l-wrap l-tour">
                <div className="l-name"><h2>S2 Washing Service &amp; Emission Testing Center</h2><p>This shop runs its daily work on BeuniqueS2.</p></div>
                <div className="l-pics">{SHOP.map(([id, , , alt], i) => <img key={id} className={i === at ? 'l-on' : ''} src={`/landing/shop-${id}.webp`} width="1240" height="775" alt={alt} aria-hidden={i !== at} loading="lazy" />)}</div>
                <ul className="l-picks">{SHOP.map(([id, title, text], i) => <li key={id}><button type="button" aria-pressed={i === at} onClick={() => setAt(i)}><b>{title}</b><span>{text}</span></button></li>)}</ul>
            </div>
        </section>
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
                <Shop />
            </main>
            <footer>
                <div className="l-wrap l-end">
                    <h2>The next car is waiting</h2>
                    <nav aria-label="Open BeuniqueS2">
                        <Link className="l-go l-main" to="/login"><Monitor size={30} aria-hidden="true" /><span><b>Login to CRM</b>For the owner and front desk</span><ArrowRight size={26} aria-hidden="true" /></Link>
                        <Link className="l-go" to="/staff"><Smartphone size={30} aria-hidden="true" /><span><b>Open staff app</b>For washers, on their phone</span><ArrowRight size={26} aria-hidden="true" /></Link>
                    </nav>
                </div>
                <div className="l-word" aria-hidden="true">BeuniqueS2</div>
                <div className="l-base"><div className="l-wrap"><span>BeuniqueS2, CRM for car wash and detailing shops</span><span>Developed by <b>Custom E Solution</b></span></div></div>
            </footer>
        </div>
    );
}
