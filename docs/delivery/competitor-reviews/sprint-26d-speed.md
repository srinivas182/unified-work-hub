# Competitor review: regression and speed (Sprint 26D)

| Product    | What users say                                                                                           | Gap for our customers                             |
| ---------- | -------------------------------------------------------------------------------------------------------- | ------------------------------------------------- |
| ClickUp    | G2 lists slow loading and slow performance as top complaints (1,000+ reviews each); 2–5 s lags reported. | Heavy on mid-range phones and prepaid data.       |
| monday.com | Fast boards, but large boards and many automations slow down.                                            | Limits pushed onto the customer (split boards).   |
| Zoho One   | Each app loads separately; switching apps reloads.                                                       | Feels like many products, each with its own wait. |

## What we built instead

- The first screen downloads 154 KB (was 406 KB), pages load on demand, and every main screen shows content in under 2 s on a slow-4G phone.
- Budgets in every pull request: code size, flat query counts as data grows, and a timed working day across modules.
- A staging load test for 200 people at once, with p95 under 500 ms as the release gate.
