import { useState } from 'react';
import { Droplet } from 'lucide-react';
import { post } from './api';
import { Field, toast, useBusy } from './ui';

const Logo = ({ title, sub }) => <div className="logo"><i><Droplet size={30} strokeWidth={2.4} /></i><h1>{title}</h1><p className="mut">{sub}</p></div>;

export function Login({ done }) {
    const [v, set] = useState({ login: '', password: '' });
    const [busy, run] = useBusy();
    return (
        <div className="gate"><form onSubmit={(e) => { e.preventDefault(); run(async () => done(await post('login', v))); }}>
            <Logo title="AquaShine" sub="Car wash CRM" />
            <Field label="Mobile ya email"><input name="login" autoComplete="username" required value={v.login} onChange={(e) => set({ ...v, login: e.target.value.trim() })} /></Field>
            <Field label="Password"><input name="password" type="password" autoComplete="current-password" required value={v.password} onChange={(e) => set({ ...v, password: e.target.value })} /></Field>
            <button className="btn blue" disabled={busy}>{busy ? 'Ruko…' : 'Login'}</button>
            <a className="link" href="/staff" style={{ textAlign: 'center' }}>OTP se login (staff app)</a>
        </form></div>
    );
}

export function StaffLogin({ done }) {
    const [mobile, setMobile] = useState('');
    const [code, setCode] = useState('');
    const [via, setVia] = useState(null);
    const [busy, run] = useBusy();
    const ask = () => run(async () => setVia((await post('otp', { mobile })).via));
    return (
        <div className="gate"><form onSubmit={(e) => { e.preventDefault(); via ? run(async () => done(await post('otp/verify', { mobile, code }))) : ask(); }}>
            <Logo title="AquaShine Staff" sub="Car wash team app" />
            <Field label="Mobile number"><input name="mobile" inputMode="numeric" autoComplete="tel-national" pattern="\d{10}" maxLength="10" required title="10 digit mobile number" value={mobile} onChange={(e) => { setMobile(e.target.value.replace(/\D/g, '')); setVia(null); }} /></Field>
            {via && <Field label="OTP" hint={via === 'whatsapp' ? 'OTP aapke WhatsApp par bheja hai.' : 'OTP apne manager se poochein. Unhe CRM ke Staff page par dikh raha hai.'}><input name="code" inputMode="numeric" autoComplete="one-time-code" maxLength="6" required autoFocus value={code} onChange={(e) => setCode(e.target.value.replace(/\D/g, ''))} /></Field>}
            <button className="btn blue" disabled={busy}>{busy ? 'Ruko…' : via ? 'Login' : 'OTP bhejein'}</button>
            {via && <button type="button" className="link" style={{ textAlign: 'center' }} onClick={ask} disabled={busy}>Naya OTP</button>}
            <p className="mut sm" style={{ textAlign: 'center' }}>Only for staff added by owner</p>
        </form></div>
    );
}
