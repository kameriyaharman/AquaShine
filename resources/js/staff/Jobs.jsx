import { useState } from 'react';
import { Chip, Load, useApi } from '../ui';
import { JobRow, Screen } from './Staff';

const TABS = [['Active', ['received', 'washing', 'detailing', 'qc']], ['Ready', ['ready']], ['Done', ['delivered']]];
export default function Jobs() {
    const q = useApi('staff-app/jobs', 20000);
    const [t, set] = useState(0);
    return <Screen title="My Jobs"><Load q={q}>{(all) => { const list = all.filter((j) => TABS[t][1].includes(j.stage)); return <><div className="chips">{TABS.map(([n, s], i) => <Chip key={n} on={i === t} onClick={() => set(i)}>{n} ({all.filter((j) => s.includes(j.stage)).length})</Chip>)}</div>{list.map((j) => <JobRow key={j.id} j={j} />)}{!list.length && <p className="empty">Yahan koi job nahi hai.</p>}</>; }}</Load></Screen>;
}
