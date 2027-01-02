# ADR-0168: AI credits, and My Buddy can do everything people ask

- Status: accepted (owner's decision, 2 January 2027: "My Buddy should answer all, do anything we say: type or text, create task, create appointment, apply leave…"; "every tenant should see how many AI credits they get; if it's over they can buy")

## Context

With HQ's AI key connected, My Buddy works, but every workspace could use AI without limit apart from a daily abuse cap (ADR-0152), nobody could see their use, and there was no way to pay for more. My Buddy also lacked actions people ask for every day: booking an appointment, chatting, replying to a customer, building a workflow, payslips. Four existing actions (add a client, add a contact, ask to buy, use parts) showed no inputs because their validation sat where the API description can't see it.

## Decision

AI credits:

- One credit is one request to the AI (a question to My Buddy, a drafted workflow). `MeteredLanguageModel` keeps the daily cap and then asks `AiAllowance` (in `app/Support/Ai`, implemented by the Organisation module in the cell) for a credit.
- Each package has **AI credits a person a month** (HQ → Packages; empty means 50). HQ sends the workspace's monthly total (credits a person × people) with its package (`limits.ai_credits`).
- The cell keeps one row per workspace: this month's credits used (starting again on the 1st) and bought credits left (they don't expire). With none left, requests are refused with 402 and a plain message saying how to get more; everything else keeps working. Own hosting (no package sent) has no allowance.
- Owners buy packs (config `uwh.ai.packs`: 500, 2 000, 5 000) from Settings → Your package → AI credits. HQ invoices them like WhatsApp credit (kind `ai-credit`), charges the saved card with the R1 protections (ADR-0167), and `PushAiCredits` adds them in the workspace in the background; each invoice adds once.
- Everyone sees credits left in the My Buddy panel; staff are told to ask their owner.
- Every use is noted (company, department from the staff record, person, and what it was for, taken from the route; never the words asked). **Settings → AI credits** shows the group every company, then its departments, people and what each used credits for; a company owner or admin sees their company, a department lead (the manager of people in it) their department, and everyone their own. The menu shows credits left at the bottom.
- `hq:refresh-entitlements` (server job `refresh-entitlements`) resends every workspace's package after a change to what packages carry.

My Buddy:

- 26 new actions: calendar (show, book, change, cancel), chat (list, people, read, start, send), inbox (list, open, reply, assign), workflows (list, build from words, test, switch on, runs), payroll (my payslips, my tax certificates, runs, start a run, EMP201), documents (list, send to sign) and approval rules.
- Calendar, clients, contacts and parts validation moved into form requests; the action exporter now reads combined schemas (`allOf`) and lists what each item of a list holds, so the assistant can fill in lines, guests and attendees.
- Its instructions now give the time in South Africa and the date format, and say to look records up before changing them and never to make up ids.
- Nothing changes without the person's yes (ADR-0011), unchanged.

## Consequences

- AI cost is bounded per workspace and paid for when used beyond the package.
- HQ sets credits per package; pack prices live in config until HQ needs to change them in the console.
