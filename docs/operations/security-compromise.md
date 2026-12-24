# Runbook: security compromise (data breach)

> POPIA calls a data breach a **security compromise**: reasonable grounds to believe personal information was accessed or acquired by someone not allowed to. This runbook is engineering practice, not legal advice. The external POPIA review (before launch) will check it.

## Who does what

| Role                | Who                                                                  |
| ------------------- | -------------------------------------------------------------------- |
| Incident lead       | The HQ person who found it, until the Information Officer takes over |
| Information Officer | Set in HQ → Platform → Information Officer; decides on the Regulator |
| Second person       | Any HQ admin; checks the facts before customers are told             |

## Our role decides who reports

- **Customer data** (their staff, clients, messages): we are the **operator**. POPIA s21(2) says we tell the customer **at once**. The customer is the responsible party and reports to the Regulator and their people (s22). We give them everything they need.
- **Our own customers' account and billing data**: we are the **responsible party**. We report to the Regulator on its **eServices portal** (email is no longer accepted) and tell the people affected.

## Steps (HQ → Security compromises)

1. **Write it down** as soon as there are reasonable grounds; don't wait for certainty. Include when we found it, what happened in plain words, what information may be affected, which workspaces, and whether our own customers' data is involved.
2. **Contain** what you can straight away: rotate keys, close the bucket, revoke the token, quarantine the workspace (two people, [quarantine runbook](quarantine.md)).
3. **Tell the owners** of each affected workspace: press _Tell the owners now_. Their owners and admins get an email with what happened, what may be affected, what we suggest, and their duty under s22. If a cell can't be reached, the page says which; press again or phone them.
4. **Regulator step:**
   - Our own data: report on [eServices](https://eservices.inforegulator.org.za/), then enter the reference.
   - Customer data only: enter why we don't report it ourselves (for example, "the customer is the responsible party; we gave them the details on …").
5. **Tell the people affected** when the data is ours: email, or as the Regulator directs. The notice must let them protect themselves: what happened, what to do, who to contact, and who did it if known.
6. **Mark it contained**, then **close it** with what we changed so it can't happen again. Closing is refused until customers are told and the Regulator step is done.

## Delay

Notice may be delayed only if a public body involved in preventing, detecting or investigating offences, or the Regulator, decides it would impede a criminal investigation. Record that decision in the Regulator step.

## Afterwards

- Add a line to the post-incident review in `docs/operations/` and to the threat model if it reveals a new threat.
- If a customer asks, give them the log entry's facts for their own report.
