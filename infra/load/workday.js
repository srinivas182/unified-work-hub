// Load test for staging (Sprint 26D, ADR-0066): people signing in and opening
// the screens of a working day. Run with k6 against staging only:
//   k6 run -e BASE=https://<workspace>.staging.<domain> -e EMAIL=... -e PASSWORD=... infra/load/workday.js
// The thresholds are the release gate: p95 under 500 ms, under 1% errors.
import http from 'k6/http';
import { check, group, sleep } from 'k6';

export const options = {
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

export default function () {
  const jar = http.cookieJar();
  group('sign in', () => {
    http.get(`${BASE}/api/v1/sanctum/csrf-cookie`, { headers });
    const xsrf = decodeURIComponent((jar.cookiesForURL(BASE)['XSRF-TOKEN'] || [''])[0]);
    const r = http.post(
      `${BASE}/api/v1/auth/sign-in`,
      JSON.stringify({ identifier: __ENV.EMAIL, password: __ENV.PASSWORD }),
      { headers: { ...headers, 'X-XSRF-TOKEN': xsrf } },
    );
    check(r, { 'signed in': (res) => res.status === 200 });
  });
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
