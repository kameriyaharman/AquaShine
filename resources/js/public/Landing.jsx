import { Link } from 'react-router-dom';
import { Droplet } from 'lucide-react';

const DOES = [
    ['Jobs', 'Make a job sheet when a vehicle comes in, then move it from received to washing, detailing, check and ready on a live board. Appointments sit in the same place.'],
    ['Customers', 'Every customer, vehicle and past visit, along with wash packages, memberships and AMC contracts.'],
    ['WhatsApp updates', 'Customers get a link with live status, photos and the bill. No app to install.'],
    ['Billing', 'GST invoices, UPI, cash and part payments, plus stock and daily expenses.'],
    ['Team', 'Washers use a phone app for their jobs, photos and attendance. Salary and incentives are worked out from it.'],
    ['Reports', 'Revenue, services, staff and stock, ready to download in Excel or PDF.'],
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

/** What a visitor sees at "/": what this CRM is for. People who are logged in get the CRM there instead. */
export default function Landing() {
    return (
        <div className="land">
            <div className="hero">
                <header><div className="brand"><i><Droplet size={22} strokeWidth={2.4} /></i><div><b>BeuniqueS2</b><span>CAR WASH CRM</span></div></div><Link className="btn" to="/login">Login</Link></header>
                <div className="intro">
                    <h1>Run your whole car wash from one place</h1>
                    <p>BeuniqueS2 is a CRM for car wash and detailing shops. It keeps track of every vehicle, customer, bill and staff member, from check-in to delivery.</p>
                    <div className="acts"><Link className="btn blue" to="/login">Login to CRM</Link><Link className="btn" to="/staff">Open staff app</Link></div>
                </div>
                <div className="shot"><img src="/landing/dashboard.webp" width="2400" height="1100" alt="BeuniqueS2 dashboard with today's vehicles, revenue, appointments and live bay" /></div>
            </div>
            <main><h2>What it does</h2><dl>{DOES.map(([t, d]) => <div key={t}><dt>{t}</dt><dd>{d}</dd></div>)}</dl></main>
            <section className="shop">
                <div>
                    <h2>S2 Washing Service &amp; Emission Testing Center</h2>
                    <p>Car wash, interior cleaning and emission testing under one roof. The shop runs its daily work on BeuniqueS2.</p>
                    <Photo name="shop-front" widths={[800, 1600]} height={900} sizes="(max-width: 1160px) 94vw, 1112px" alt="Front of S2 Washing Service and S2 Emission Testing Center, with one bay for washing and one for testing" />
                    <div className="bays">{SHOP.map(([name, widths, height, title, alt]) => <figure key={name}><Photo name={name} widths={widths} height={height} alt={alt} sizes="(max-width: 700px) 94vw, 400px" /><figcaption>{title}</figcaption></figure>)}</div>
                </div>
            </section>
            <footer>Developed by Custom E Solution</footer>
        </div>
    );
}
