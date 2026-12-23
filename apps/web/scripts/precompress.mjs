// Writes Brotli and gzip copies of the built files (Sprint 26D) so the server
// sends them as they are (Caddy `precompressed`), smaller than compressing on
// the fly. Brotli at its best setting is about a fifth smaller than gzip.
import { readdirSync, readFileSync, statSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { brotliCompressSync, constants, gzipSync } from 'node:zlib';

const dist = new URL('../dist/', import.meta.url).pathname;
const worth = /\.(js|css|html|svg|json|webmanifest)$/;
let saved = 0;
function walk(dir) {
  for (const name of readdirSync(dir)) {
    const file = join(dir, name);
    if (statSync(file).isDirectory()) walk(file);
    else if (worth.test(name)) {
      const body = readFileSync(file);
      const br = brotliCompressSync(body, {
        params: {
          [constants.BROTLI_PARAM_QUALITY]: 11,
          [constants.BROTLI_PARAM_SIZE_HINT]: body.length,
        },
      });
      const gz = gzipSync(body, { level: 9 });
      writeFileSync(`${file}.br`, br);
      writeFileSync(`${file}.gz`, gz);
      saved += gz.length - br.length;
    }
  }
}
walk(dist);
console.log(`Compressed copies written; Brotli saves ${Math.round(saved / 1024)} KB over gzip.`);
