// Baseline load test (Sprint 6): people signed in to a workspace, opening the
// screens they use most. Run against staging with synthetic data only:
//
//   php artisan uwh:load-test-workspace --people=200      (on staging)
//   k6 run -e BASE_URL=https://loadtest-….staging.example -e PREFIX=loadtest-2026…- \
//          -e PASSWORD=… -e PEOPLE=200 tests/load/workspace.js
//
// Targets come from the architecture overview: p95 under 500 ms for reads,
// under 1% errors. Results go in docs/operations/load-test-baseline.md.
import http from 'k6/http';
import { check, fail, group, sleep } from 'k6';

const BASE = __ENV.BASE_URL;
const PREFIX = __ENV.PREFIX;
const PASSWORD = __ENV.PASSWORD;
const PEOPLE = Number(__ENV.PEOPLE || 200);
const API = `${BASE}/api/v1`;

export const options = {
  scenarios: {
    office_hours: {
      executor: 'ramping-vus',
      startVUs: 0,
      stages: [
        { duration: '2m', target: Number(__ENV.VUS || 50) },
        { duration: __ENV.DURATION || '10m', target: Number(__ENV.VUS || 50) },
        { duration: '1m', target: 0 },
      ],
      gracefulRampDown: '30s',
    },
  },
  // Sprint 51: the launch targets, with p99 in the summary for HQ.
  summaryTrendStats: ['avg', 'p(95)', 'p(99)', 'max'],
  thresholds: {
    http_req_failed: ['rate<0.01'],
    'http_req_duration{kind:read}': ['p(95)<500', 'p(99)<1500'],
    'http_req_duration{kind:sign_in}': ['p(95)<1500'],
  },
};

function xsrf(jar) {
  const cookie = jar.cookiesForURL(BASE)['XSRF-TOKEN'];
  return cookie ? decodeURIComponent(cookie[0]) : '';
}

function signIn() {
  const jar = http.cookieJar();
  http.get(`${BASE}/sanctum/csrf-cookie`, { tags: { kind: 'sign_in' } });
  // Spread people over the synthetic accounts (0 is the owner).
  const n = 1 + ((__VU - 1) % PEOPLE);
  const res = http.post(
    `${API}/auth/sign-in`,
    JSON.stringify({ identifier: `${PREFIX}${n}@example.invalid`, password: PASSWORD }),
    {
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        Origin: BASE,
        'X-XSRF-TOKEN': xsrf(jar),
      },
      tags: { kind: 'sign_in' },
    },
  );
  if (!check(res, { 'signed in': (r) => r.status === 200 })) fail(`sign-in failed: ${res.status}`);
}

const read = (path) =>
  http.get(`${API}/${path}`, {
    headers: { Accept: 'application/json', Origin: BASE },
    tags: { kind: 'read', name: path },
  });

export default function () {
  if (__ITER === 0) signIn();

  group('open the app', () => {
    check(read('me'), { 'me 200': (r) => r.status === 200 });
    check(read('companies'), { 'companies 200': (r) => r.status === 200 });
  });
  group('look around', () => {
    check(read('people'), { 'people 200': (r) => r.status === 200 });
    check(read('roles'), { 'roles 200': (r) => r.status === 200 });
  });
  sleep(1 + Math.random() * 3); // people read before they click
}
