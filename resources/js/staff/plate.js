/** Reads an Indian number plate from a photo, on the phone itself. Returns '' when nothing looks like a plate. */
let worker;
const toDigit = { O: '0', Q: '0', D: '0', I: '1', L: '1', Z: '2', S: '5', G: '6', B: '8', A: '4', T: '7' };
const toLetter = { 0: 'O', 1: 'I', 2: 'Z', 4: 'A', 5: 'S', 6: 'G', 7: 'T', 8: 'B' };
const STATES = 'AN AP AR AS BR CH CG DD DL DN GA GJ HP HR JH JK KA KL LA LD MH ML MN MP MZ NL OD OR PB PY RJ SK TG TN TR TS UK UP WB'.split(' ');

/** Returns [plate, cost]; cost 0 means nothing had to be corrected. */
export function findPlate(text) {
    const s = text.toUpperCase().replace(/[^A-Z0-9]/g, '').replace(/^IND/, '');
    const L = (x) => [...x].map((c) => toLetter[c] || c).join('');
    const D = (x) => [...x].map((c) => toDigit[c] || c).join('');
    // Try every way to split the text and keep the one that needs the fewest corrected or left-over characters.
    let best = '', fewest = Infinity;
    for (let i = 0; i <= s.length - 8; i++) for (const rto of [2, 1]) for (const ser of [2, 3, 1]) {
        const raw = s.slice(i, i + 6 + rto + ser);
        if (raw.length < 6 + rto + ser) continue;
        const state = L(raw.slice(0, 2)), n = state + D(raw.slice(2, 2 + rto)) + L(raw.slice(2 + rto, 2 + rto + ser)) + D(raw.slice(2 + rto + ser));
        if (!STATES.includes(state) || !/^[A-Z]{2}\d{1,2}[A-Z]{1,3}\d{4}$/.test(n)) continue;
        const wrong = [...raw].filter((c, k) => c !== n[k]).length + (s.length - raw.length) * 1.5;
        if (wrong < fewest) [best, fewest] = [n, wrong];
    }
    const bh = s.match(/\d{2}BH\d{4}[A-Z]{1,2}/);
    return bh ? [bh[0], 0] : [best, fewest];
}
export async function readPlate(blob, crop) {
    const { createWorker } = await import('tesseract.js');
    worker ||= createWorker('eng', 1, { workerPath: '/tess/worker.min.js', corePath: '/tess', langPath: '/tess', workerBlobURL: false });
    const w = await worker.catch((e) => { worker = null; throw e; });
    const img = await createImageBitmap(blob, { imageOrientation: 'from-image' });
    const whole = crop ? [img.width * 0.07, img.height * 0.28, img.width * 0.86, img.height * 0.44] : [0, 0, img.width, img.height];
    const plate = brightBox(img, whole);
    // A slightly turned photo often loses a character, so try a few angles and keep the cleanest reading.
    const tries = [...(plate ? [0, 2.5, -2.5].map((deg) => [plate, deg, '6']) : []), [whole, 0, '11'], [whole, 0, '6']];
    let best = ['', Infinity];
    for (const [box, deg, mode] of tries) {
        await w.setParameters({ tessedit_char_whitelist: 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789 ', tessedit_pageseg_mode: mode });
        const hit = findPlate((await w.recognize(cut(img, box, 900, deg))).data.text);
        if (hit[0] && hit[1] < best[1]) best = hit;
        if (best[1] === 0) break;
    }
    return best[0];
}
/** Copies part of a picture to a grey canvas, turned by `deg`, with a white margin. */
function cut(img, [x, y, bw, bh], width, deg = 0) {
    const k = width / bw;
    const c = Object.assign(document.createElement('canvas'), { width, height: Math.round(bh * k) });
    const g = c.getContext('2d', { willReadFrequently: true });
    g.fillStyle = '#fff';
    g.fillRect(0, 0, c.width, c.height);
    g.filter = 'grayscale(1) contrast(1.4)';
    g.translate(c.width / 2, c.height / 2);
    g.rotate((deg * Math.PI) / 180);
    g.drawImage(img, x, y, bw, bh, -c.width / 2, -c.height / 2, c.width, c.height);
    return c;
}
/** The largest bright area with the shape of a number plate, just inside its border. */
function brightBox(img, area) {
    const c = cut(img, area, 320);
    const { width: W, height: H } = c;
    const px = c.getContext('2d').getImageData(0, 0, W, H).data;
    let sum = 0;
    for (let i = 0; i < W * H; i++) sum += px[i * 4];
    const limit = (sum / (W * H) + 255) / 2;
    const seen = new Uint8Array(W * H);
    let best = null, most = W * H * 0.02;
    for (let i = 0; i < W * H; i++) {
        if (seen[i] || px[i * 4] < limit) continue;
        const stack = [i];
        seen[i] = 1;
        let n = 0, x0 = W, x1 = 0, y0 = H, y1 = 0;
        while (stack.length) {
            const p = stack.pop(), x = p % W, y = (p / W) | 0;
            n++;
            x0 = Math.min(x0, x); x1 = Math.max(x1, x); y0 = Math.min(y0, y); y1 = Math.max(y1, y);
            for (const q of [x && p - 1, x < W - 1 && p + 1, y && p - W, y < H - 1 && p + W]) if (q && !seen[q] && px[q * 4] >= limit) { seen[q] = 1; stack.push(q); }
        }
        const bw = x1 - x0 + 1, bh = y1 - y0 + 1;
        if (n > most && bw / bh > 1.1 && bw / bh < 7) { most = n; best = [x0, y0, bw, bh]; }
    }
    if (!best) return null;
    const k = area[2] / W;
    return [area[0] + best[0] * k, area[1] + best[1] * k, best[2] * k, best[3] * k];
}
