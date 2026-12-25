import { useCallback, useEffect, useRef, useState } from 'react';
import { Camera } from 'lucide-react';
import { AddPhoto } from '../ui';

/** Live camera preview. `frame` is the overlay class; children go under the picture. Falls back to the phone's own camera. */
export function useCamera(facing) {
    const video = useRef(null);
    const stream = useRef(null);
    const alive = useRef(true);
    const [on, setOn] = useState(false);
    const [blocked, setBlocked] = useState(false);
    const stop = useCallback(() => { stream.current?.getTracks().forEach((t) => t.stop()); stream.current = null; setOn(false); }, []);
    useEffect(() => { alive.current = true; return () => { alive.current = false; stream.current?.getTracks().forEach((t) => t.stop()); }; }, []);
    const start = async () => {
        try {
            const s = await navigator.mediaDevices.getUserMedia({ video: { facingMode: facing, width: { ideal: 1280 } }, audio: false });
            if (!alive.current) return s.getTracks().forEach((t) => t.stop());
            stream.current = s;
            setOn(true);
        } catch { setBlocked(true); }
    };
    useEffect(() => { if (on && video.current) video.current.srcObject = stream.current; }, [on]);
    const snap = () => new Promise((ok) => { const v = video.current; const c = Object.assign(document.createElement('canvas'), { width: v.videoWidth, height: v.videoHeight }); c.getContext('2d').drawImage(v, 0, 0); c.toBlob(ok, 'image/jpeg', 0.9); });
    return { video, on, blocked, start, stop, snap };
}
export function CameraBox({ cam, shape, hint, front, onFile, preview }) {
    if (preview) return <div className="cam"><img src={preview} alt="" /></div>;
    if (cam.blocked) return <><p className="mut sm">Live camera nahi khula. Phone ke camera se photo lein.</p><AddPhoto label="Photo lein" front={front} onPick={onFile} /></>;
    return <div className="cam">{cam.on ? <><video ref={cam.video} autoPlay playsInline muted style={front ? { transform: 'scaleX(-1)' } : undefined} /><div className={shape} /></> : <button className="go" onClick={cam.start}><Camera size={28} /><span>{hint}</span></button>}</div>;
}
