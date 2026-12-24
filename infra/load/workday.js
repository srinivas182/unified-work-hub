// Load test for staging (Sprint 26D, ADR-0066): people signing in and opening
// the screens of a working day. Run with k6 against staging only:
//   k6 run -e BASE=https://<workspace>.staging.<domain> -e PREFIX=loadtest-<tag>- -e PEOPLE=200 -e PASSWORD=... infra/load/workday.js
// (accounts from `php artisan uwh:load-test-workspace`), or -e EMAIL=... for one account.
// The thresholds are the release gate: p95 under 500 ms, under 1% errors.
// Sprint 31B: the first real run found the CSRF path wrong (it 404'd) and one shared
// account tripping the per-account sign-in limit; each virtual person now has its own
// account and signs in once, as people do, then works through the day.
import http from 'k6/http';
import { check, group, sleep } from 'k6';

export const options = {
  // People stay signed in through the day: keep each virtual person's cookies between iterations.
  noCookiesReset: true,
  scenarios: {
    workday: {
      executor: 'ramping-vus',
      stages: [
        { duration: '2m', target: 50 },
        { duration: '5m', target: 200 },
        { duration: '2m', target: 0 },
      ],
    },
  },
  thresholds: {
    http_req_duration: ['p(95)<500', 'p(99)<1500'],
    http_req_failed: ['rate<0.01'],
    checks: ['rate>0.99'],
  },
};

const BASE = __ENV.BASE;
const headers = { Origin: BASE, Accept: 'application/json', 'Content-Type': 'application/json' };
const screens = [
  '/api/v1/me',
  '/api/v1/dashboard?view=me',
  '/api/v1/me/tasks',
  '/api/v1/jobs/board',
  '/api/v1/approvals?show=all',
  '/api/v1/inbox/conversations',
  '/api/v1/leave/me',
  '/api/v1/search?q=EKA',
];

let signedIn = false;

function account() {
  if (!__ENV.PREFIX) return __ENV.EMAIL;
  const people = Number(__ENV.PEOPLE || 200);
  return `${__ENV.PREFIX}${1 + ((__VU - 1) % people)}@example.invalid`;
}

export default function () {
  const jar = http.cookieJar();
  if (!signedIn) {
    group('sign in', () => {
      http.get(`${BASE}/sanctum/csrf-cookie`, { headers });
      const xsrf = decodeURIComponent((jar.cookiesForURL(BASE)['XSRF-TOKEN'] || [''])[0]);
      const r = http.post(
        `${BASE}/api/v1/auth/sign-in`,
        JSON.stringify({ identifier: account(), password: __ENV.PASSWORD }),
        { headers: { ...headers, 'X-XSRF-TOKEN': xsrf } },
      );
      signedIn = check(r, { 'signed in': (res) => res.status === 200 });
    });
  }
  for (let i = 0; i < 5; i++) {
    group('open a screen', () => {
      const r = http.get(`${BASE}${screens[Math.floor(Math.random() * screens.length)]}`, {
        headers,
      });
      check(r, { answered: (res) => res.status === 200 });
    });
    sleep(1 + Math.random() * 3);
  }
}
