const BODY = 'M62 338L60 272C60 242 72 226 98 217L150 132C161 113 177 105 202 104L398 104C432 104 453 112 474 132L556 212C620 218 664 230 684 252C698 268 702 300 700 338C700 350 694 356 682 356L622 356A62 62 0 0 0 498 356L267 356A62 62 0 0 0 143 356L80 356C68 356 62 350 62 338Z';
const FOAM = [[92, 236, 30], [128, 196, 30], [158, 150, 32], [196, 116, 34], [244, 100, 36], [296, 96, 34], [346, 98, 38], [398, 104, 34], [442, 126, 32], [480, 158, 30], [516, 192, 30], [560, 214, 34], [610, 226, 32], [656, 246, 28], [110, 280, 24], [330, 236, 28], [372, 252, 22], [288, 254, 20], [450, 252, 26], [600, 276, 22], [218, 246, 22]];
const DRIPS = [[120, 262, 46], [246, 124, 40], [346, 262, 58], [452, 268, 44], [566, 236, 52], [650, 262, 40]];
const SMALL = [[150, 132, 13], [300, 92, 12], [470, 146, 12], [585, 222, 13], [345, 250, 10]];
const MUD = [[110, 322, 34, 20], [168, 280, 14, 9], [300, 338, 60, 18], [360, 304, 15, 9], [450, 330, 44, 20], [650, 326, 42, 24], [610, 284, 13, 8], [250, 300, 10, 7]];
const BUBBLES = [[40, 180, 13], [86, 92, 9], [530, 96, 12], [640, 160, 16], [706, 196, 9], [590, 130, 7], [20, 250, 8], [735, 270, 12]];
const STARS = [[128, 150, 26], [500, 116, 34], [690, 206, 24], [330, 66, 20]];
const TICKS = [[240, 172], [404, 250], [204, 350]];

const Wheel = ({ x }) => (
    <g transform={`translate(${x} 352)`}>
        <circle r="52" fill="#0b1b2a" /><circle r="35" fill="#dfe9f1" />
        {[0, 72, 144, 216, 288].map((a) => <path key={a} d="M-6 -8L-4 -31H4L6 -8Z" fill="#8fa5b6" transform={`rotate(${a})`} />)}
        <circle r="9" fill="#0b1b2a" />
    </g>
);

/** The car in the wash bay. `step` is its stage on the job board, 0 (received, muddy) to 4 (ready). */
export default function WashScene({ step }) {
    const on = (...s) => `l-fx${s.includes(step) ? ' l-on' : ''}`;
    return (
        <svg className="l-scene" viewBox="0 0 760 470" role="img" aria-label="A yellow car going through the car wash">
            <defs>
                <clipPath id="car"><path d={BODY} /></clipPath>
                <linearGradient id="bay" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stopColor="#8be3ff" /><stop offset="1" stopColor="#3ec6f0" /></linearGradient>
                <linearGradient id="glass" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stopColor="#24506f" /><stop offset="1" stopColor="#0f2336" /></linearGradient>
            </defs>
            {/* bay */}
            <path d="M20 404V120C20 54 74 0 140 0H620C686 0 740 54 740 120V404Z" fill="#0650c8" />
            <path d="M44 404V126C44 68 90 24 146 24H614C670 24 716 68 716 126V404Z" fill="url(#bay)" />
            {[150, 380, 610].map((x) => <path key={x} d={`M${x - 46} 24H${x + 46}L${x + 38} 36H${x - 38}Z`} fill="#fff" />)}
            <path d="M44 318H716V404H44Z" fill="#27aedb" />
            <path d="M0 404H760V424C760 436 752 442 740 442H20C8 442 0 436 0 424Z" fill="#0f2336" />
            {/* spray, behind the car */}
            <g className={on(1)} stroke="#fff" strokeWidth="5" strokeLinecap="round">
                {[150, 380, 610].map((x) => <g key={x} className="l-spray">{[-52, -26, 0, 26, 52].map((d) => <path key={d} d={`M${x + d / 3} 48L${x + d} 160`} strokeDasharray="16 20" />)}</g>)}
            </g>
            <ellipse cx="380" cy="405" rx="336" ry="11" fill="#071522" />
            {/* car */}
            <path d="M130 288H280V350H130ZM485 288H635V350H485Z" fill="#0b1b2a" />
            <path d={BODY} fill="#ffd21f" />
            <g clipPath="url(#car)">
                <path d="M40 296C240 286 520 286 720 300V370H40Z" fill="#eeb200" />
                <path d="M96 226C260 216 500 216 690 256" fill="none" stroke="#fff3b0" strokeWidth="6" />
                <path d="M168 112L190 104H398C432 104 453 112 474 132L484 142C452 118 430 116 398 116H200C184 116 176 118 160 130Z" fill="#fff3b0" />
                <path d="M660 246L710 262V288L668 280C658 276 654 254 660 246Z" fill="#fff" />
                <path d="M50 244H84C90 258 88 274 82 282H50Z" fill="#e0342b" />
                <path d="M640 330H710V360H636Z" fill="#0f2336" /><path d="M50 334H112V360H50Z" fill="#0f2336" />
            </g>
            <path d="M134 212L177 143C182 134 191 130 202 130H298V212Z" fill="url(#glass)" />
            <path d="M316 130H398C420 130 434 136 448 150L510 212H316Z" fill="url(#glass)" />
            <path d="M214 130H252L206 212H168Z" fill="#fff" opacity=".22" /><path d="M362 130H392L350 212H320Z" fill="#fff" opacity=".22" />
            <path d="M307 124V340M150 226C142 250 142 274 146 290M516 222C524 250 516 288 500 304" fill="none" stroke="#c98f00" strokeWidth="3" />
            <path d="M262 244H292M462 244H492" stroke="#0f2336" strokeWidth="7" strokeLinecap="round" />
            <path d="M484 196C484 184 494 180 508 182L522 186V208H492C487 208 484 204 484 196Z" fill="#ffd21f" stroke="#c98f00" strokeWidth="3" />
            <Wheel x={205} /><Wheel x={560} />
            {/* 0 received */}
            <g className={on(0)} clipPath="url(#car)" fill="#8a5a2b">{MUD.map(([x, y, a, b]) => <g key={x}><ellipse cx={x} cy={y} rx={a} ry={b} /><circle cx={x + a * .9} cy={y - b} r={b / 3} /><circle cx={x - a * .8} cy={y - b * 1.1} r={b / 4} /></g>)}</g>
            {/* 1 washing, 2 detailing */}
            <g className={on(1)}>
                <g fill="#bfe9fb">{FOAM.map(([x, y, r]) => <circle key={x} cx={x + 3} cy={y + 7} r={r} />)}</g>
                <g stroke="#fff" strokeWidth="15" strokeLinecap="round">{DRIPS.map(([x, y, h]) => <path key={x} d={`M${x} ${y}v${h}`} />)}</g>
                <g fill="#fff">{FOAM.map(([x, y, r]) => <circle key={x} cx={x} cy={y} r={r} />)}</g>
                <g fill="none" stroke="#9fdcf5" strokeWidth="3">{SMALL.map(([x, y, r]) => <circle key={x} cx={x} cy={y} r={r} />)}</g>
            </g>
            <g className={on(1, 2)} fill="#ffffff55" stroke="#fff" strokeWidth="3">{BUBBLES.map(([x, y, r]) => <circle key={x} className="l-bub" cx={x} cy={y} r={r} />)}</g>
            <g className={on(2)}><g className="l-wipe">
                <path d="M330 236C370 214 450 216 486 244" stroke="#fff" strokeWidth="16" strokeLinecap="round" fill="none" opacity=".75" />
                <rect x="392" y="222" width="112" height="62" rx="18" fill="#c93d7c" /><rect x="392" y="222" width="112" height="44" rx="18" fill="#ff6fa8" />
                <g fill="#e04f8d"><circle cx="418" cy="240" r="5" /><circle cx="446" cy="250" r="4" /><circle cx="474" cy="238" r="6" /></g>
                <g fill="#fff"><circle cx="400" cy="284" r="13" /><circle cx="424" cy="290" r="17" /><circle cx="456" cy="288" r="14" /><circle cx="484" cy="290" r="17" /></g>
            </g></g>
            {/* 3 check */}
            <g className={on(3)}>{TICKS.map(([x, y]) => <g key={x} transform={`translate(${x} ${y})`}><circle r="27" fill="#fff" /><circle r="22" fill="#1f9d55" /><path d="M-10 0L-3 8L11 -8" fill="none" stroke="#fff" strokeWidth="6" strokeLinecap="round" strokeLinejoin="round" /></g>)}</g>
            {/* 4 ready */}
            <g className={on(4)}>
                <g clipPath="url(#car)"><path className="l-glint" d="M-120 90H-60L-130 370H-190Z" fill="#fff" opacity=".7" /></g>
                <g fill="#fff">{STARS.map(([x, y, r]) => <path key={x} className="l-star" d={`M${x} ${y - r}Q${x + r / 8} ${y - r / 8} ${x + r} ${y}Q${x + r / 8} ${y + r / 8} ${x} ${y + r}Q${x - r / 8} ${y + r / 8} ${x - r} ${y}Q${x - r / 8} ${y - r / 8} ${x} ${y - r}Z`} />)}</g>
            </g>
        </svg>
    );
}
