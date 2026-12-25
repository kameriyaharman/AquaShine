import { useEffect, useState } from 'react';
import { time } from '../api';
import { Load, Plate, Stage, useApi, useMe } from '../ui';
import { cardInfo, LANES } from './Board';

export default function Tv() {
    const me = useMe();
    const q = useApi('board', 10000);
    const [now, set] = useState(new Date());
    useEffect(() => { const t = setInterval(() => set(new Date()), 10000); return () => clearInterval(t); }, []);
    return <div className="tv"><div className="head"><h1>{me.business}</h1><h1>{time(now)}</h1></div><Load q={q}>{(d) => <div className="board">{LANES.slice(0, 5).map((s) => { const list = d.jobs.filter((j) => j.stage === s); return <section className="lane" key={s}><header><Stage s={s} /><b style={{ color: '#0f2336' }}>{list.length}</b></header>{list.map((j) => <div className="job" key={j.id}><Plate>{j.plate}</Plate><strong>{j.service}</strong><span className="mut">{j.bay ? `Bay ${j.bay} · ` : ''}{s === 'ready' ? 'Pickup ke liye ready' : cardInfo(j)}</span></div>)}</section>; })}</div>}</Load></div>;
}
