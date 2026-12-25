// Number-plate reader files, served from our own domain and loaded only when someone scans.
import { cpSync, mkdirSync } from 'node:fs';

mkdirSync('public/tess', { recursive: true });
cpSync('node_modules/tesseract.js/dist/worker.min.js', 'public/tess/worker.min.js');
for (const v of ['', '-simd', '-relaxedsimd']) cpSync(`node_modules/tesseract.js-core/tesseract-core${v}-lstm.wasm.js`, `public/tess/tesseract-core${v}-lstm.wasm.js`);
cpSync('node_modules/@tesseract.js-data/eng/4.0.0_best_int/eng.traineddata.gz', 'public/tess/eng.traineddata.gz');
