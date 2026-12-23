// Speed budget for the web app (Sprint 26D): fails the build when the code a
// person downloads before seeing their first screen grows past the budget, or
// when any one page's code gets heavy. Sizes are gzip, as sent over the wire.
import { readFileSync, readdirSync } from 'node:fs';
import { join } from 'node:path';
import { gzipSync } from 'node:zlib';

const BUDGET = { initialJs: 200_000, pageJs: 60_000, css: 20_000 };
const dist = new URL('../dist/', import.meta.url).pathname;
const gz = (file) => gzipSync(readFileSync(join(dist, 'assets', file))).length;
const html = readFileSync(join(dist, 'index.html'), 'utf8');
const initial = [...html.matchAll(/(?:src|href)="\/assets\/([^"]+\.js)"/g)].map((m) => m[1]);
const files = readdirSync(join(dist, 'assets'));
const problems = [];

const initialSize = initial.reduce((n, f) => n + gz(f), 0);
if (initialSize > BUDGET.initialJs)
  problems.push(`First screen: ${kb(initialSize)} of code (budget ${kb(BUDGET.initialJs)}).`);
for (const f of files.filter((f) => f.endsWith('.js') && !initial.includes(f))) {
  const size = gz(f);
  if (size > BUDGET.pageJs)
    problems.push(`${f}: ${kb(size)} (budget per page ${kb(BUDGET.pageJs)}).`);
}
for (const f of files.filter((f) => f.endsWith('.css'))) {
  const size = gz(f);
  if (size > BUDGET.css) problems.push(`${f}: ${kb(size)} of styles (budget ${kb(BUDGET.css)}).`);
}

function kb(n) {
  return `${Math.round(n / 100) / 10} KB`;
}

console.log(
  `First screen downloads ${kb(initialSize)} of code; ${files.filter((f) => f.endsWith('.js')).length - initial.length} pages load on demand.`,
);
if (problems.length) {
  console.error(`Over the speed budget:\n- ${problems.join('\n- ')}`);
  process.exit(1);
}
