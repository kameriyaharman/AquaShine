/** Reads an Indian number plate from a photo, on the phone itself. Returns '' when nothing looks like a plate. */
let worker;
const toDigit = { O: '0', Q: '0', D: '0', I: '1', L: '1', Z: '2', S: '5', G: '6', B: '8', A: '4', T: '7' };
const toLetter = { 0: 'O', 1: 'I', 2: 'Z', 4: 'A', 5: 'S', 6: 'G', 7: 'T', 8: 'B' };
const STATES = 'AN AP AR AS BR CH CG DD DL DN GA GJ HP HR JH JK KA KL LA LD MH ML MN MP MZ NL OD OR PB PY RJ SK TG TN TR TS UK UP WB'.split(' ');

export function findPlate(text) {
    const s = text.toUpperCase().replace(/[^A-Z0-9]/g, '').replace(/^IND/, '');
    const L = (x) => [...x].map((c) => toLetter[c] || c).join('');
    const D = (x) => [...x].map((c) => toDigit[c] || c).join('');
    for (let i = 0; i < s.length - 6; i++) {
        const state = L(s.slice(i, i + 2));
        if (!STATES.includes(state)) continue;
        for (const rto of [2, 1]) for (const ser of [2, 3, 1]) {
            const a = D(s.slice(i + 2, i + 2 + rto)), b = L(s.slice(i + 2 + rto, i + 2 + rto + ser)), n = D(s.slice(i + 2 + rto + ser, i + 6 + rto + ser));
            if (/^\d+$/.test(a) && a.length === rto && /^[A-Z]+$/.test(b) && /^\d{4}$/.test(n)) return state + a + b + n;
        }
    }
    const bh = s.match(/\d{2}BH\d{4}[A-Z]{1,2}/);
    return bh ? bh[0] : '';
}
export async function readPlate(blob, crop) {
    const { createWorker } = await import('tesseract.js');
    worker ||= createWorker('eng', 1, { workerPath: '/tess/worker.min.js', corePath: '/tess', langPath: '/tess', workerBlobURL: false })
        .then(async (w) => { await w.setParameters({ tessedit_char_whitelist: 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789 ', tessedit_pageseg_mode: '6' }); return w; });
    const w = await worker.catch((e) => { worker = null; throw e; });
    const img = await createImageBitmap(blob, { imageOrientation: 'from-image' });
    // Only the area inside the frame, large and grey, reads best.
    const [x, y, cw, ch] = crop ? [img.width * 0.07, img.height * 0.28, img.width * 0.86, img.height * 0.44] : [0, 0, img.width, img.height];
    const k = Math.min(3, 1200 / cw);
    const c = Object.assign(document.createElement('canvas'), { width: cw * k, height: ch * k });
    const g = c.getContext('2d');
    g.filter = 'grayscale(1) contrast(1.4)';
    g.drawImage(img, x, y, cw, ch, 0, 0, c.width, c.height);
    return findPlate((await w.recognize(c)).data.text);
}
