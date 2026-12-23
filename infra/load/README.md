# Load tests

`workday.js` (k6) signs people in and opens the screens of a working day, ramping to 200 at once. Run it against **staging only**, before each release and after any infrastructure change. It fails when p95 goes over 500 ms, p99 over 1.5 s, or more than 1% of requests fail. Use a staging test account; never production, never real customer data.

The pull-request checks guard the same thing earlier: query counts that stay flat as data grows (`tests/Feature/Platform/QueryBudgetTest.php`), a timed working-day journey (`tests/Feature/Journey/WorkdaySpeedTest.php`) and the web speed budget (`apps/web/scripts/bundle-budget.mjs`).
