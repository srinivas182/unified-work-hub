# Competitor review: reorder alerts and purchasing (Sprint 40B)

Checked 25 December 2026.

| Leader         | What they do                                                                                                              | Their gap                                               | What we do                                                                                        |
| -------------- | ------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------- | ------------------------------------------------------------------------------------------------- |
| Zoho Books     | An in-app notification and an email when stock reaches the reorder point.                                                 | You still create the purchase order yourself.           | One tap asks to buy, grouped by supplier, through the usual approvals.                            |
| Zoho Inventory | Replenishment lists by reorder level and preferred vendor; the Automated Item Reorder extension drafts POs on a schedule. | Needs an extension and a scheduler; vans aren't places. | Checked on every change, no scheduler; vans get "fill from the store" with what the store holds.  |
| Sortly         | Low-stock alerts; purchase orders from inventory details.                                                                 | No approvals, and no supplier grouping on a reorder.    | Grouped by usual supplier, approved under the company's limit, and delivered straight into stock. |
| ServiceTitan   | Truck replenishment from materials used, generating POs.                                                                  | Built for large trade businesses; heavy.                | The same van top-up for a five-person company.                                                    |

## Gaps we closed

- **No double orders:** a reorder shows its request number until the stock arrives.
- **The delivery updates stock and the average cost**, with nobody re-typing anything.
- **"Not now"** for seasonal items, without turning the level off.

## Sources

- Zoho Books: reorder point notification.
- Zoho Inventory: item reorder and replenishments help pages; the Automated Item Reorder extension.
- Sortly: alerts page.
- ServiceTitan: truck inventory replenishment workflows.
