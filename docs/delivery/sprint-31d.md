# Sprint 31D: POPIA review

- **Goal:** People can use their POPIA rights themselves, breaches are handled step by step, and our own paperwork is in order before the independent review.
- **Status:** Done (self-review). The independent review by a privacy lawyer is still to come. Decision: [ADR-0085](../adr/0085-popia-self-service-rights-and-breach-log.md). Findings: [POPIA requirements](../security/popia.md#sprint-31d-popia-review). Runbook: [security-compromise.md](../operations/security-compromise.md). Previews: [previews/sprint-31d](previews/sprint-31d/).

## Leader review

| Leader          | What they do                                                                                           | Their gap                                                | What we built                                                                                                         |
| --------------- | ------------------------------------------------------------------------------------------------------ | -------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------- |
| HubSpot         | A privacy request page where contacts ask for a copy or deletion; admins action each request.          | Someone still has to export or delete by hand.           | _Make my copy_ builds the file at once from every module. Deletion is one form; owners answer in two taps.            |
| Zoho CRM        | Requests added on the contact's record or from a portal; the admin emails the export.                  | Exports travel by email; no clock in front of the admin. | A 10-minute signed link, file gone after 7 days. Owners see "5 days left"; a decline needs a reason the person reads. |
| Slack           | Members go to the workspace's Primary Owner; owners may delete profile information after deactivation. | No in-app way to ask; messages are a separate decision.  | Asking is a button. Approval blanks their chat messages too, even in chats the owner isn't in.                        |
| Microsoft Priva | Automated search and workflow for subject rights requests across Microsoft 365.                        | A separate licence and a privacy team.                   | The same automation built in for a five-person business; each module declares its own data.                           |

Sources: HubSpot Knowledge Base (manage data privacy requests); Zoho CRM help (data subject requests); Slack Trust Center (data management); Microsoft Learn (Priva subject rights requests); Information Regulator (eServices portal for security compromises).

## Built

- **Your data** (Preferences): make a copy of everything this workspace holds about you, at once. You can see what it covers, and the file is kept 7 days. Ask to delete, after a short plain list of what that means and a tick box. You see the answer-by date, and the owners' reason if they say not yet.
- **Requests to delete data** (top of People, owners and admins): each request shows the person, their note and the days left. _Delete their data…_ says exactly what happens. _Not yet…_ needs a reason.
- **What approval does:** every module erases what it may, the person leaves the workspace, and the account is blanked if no other workspace has them. They get a last email listing what was kept and why (staff and leave records, 3 years; audit log, its retention period).
- **Security compromises** (HQ): write it down; _Tell the owners now_ emails every affected workspace's owners with what happened and their duty; _Open eServices_ plus the reference, or why we don't report it. Contain, then close. Each card shows the steps left and the hours since it was found.
- **Information Officer** (HQ → Platform) shows on the new website page `/privacy`, with each right in plain words and how to use it.
- **Paperwork:** [record of processing](../security/record-of-processing.md), [PAIA manual (draft)](../legal/paia-manual.md), retention table checked against the code.

## Verified

- **Cell:**
  - the copy holds the person's own account, chats and ideas, and none of the owner's details;
  - a tampered or expired link fails;
  - copies are deleted after 7 days;
  - deletion needs the tick box, and asking twice doesn't restart the clock;
  - owners are emailed; people without the permission can't see or answer requests;
  - approval blanks the account, removes the membership, blanks chats (including one the owner isn't in) and idea notes;
  - the person is emailed at their old address with what was kept, and can't sign in afterwards;
  - another workspace keeps its member and the account;
  - a decline needs a reason and names the Regulator;
  - the only owner can't be deleted;
  - another workspace can't list, approve, decline or download.
- **Cell, HQ calls:** the security notice is accepted only when signed, goes only to the affected workspace's owners, and is audited.
- **HQ:**
  - an unknown workspace is refused;
  - closing is refused before customers are told and before the Regulator step;
  - the Regulator step needs a reference or a reason;
  - all five steps are audited, and finance can only look;
  - the Information Officer is checked, fed to cells and tested.
- **Web:** copy link and days kept; deletion explanation, tick-box error and waiting state; owners' days left, approve wording, decline with reason; hidden without the permission; the privacy page; HQ steps and _Tell the owners now_.

## Rating

**Ease of use 10/10 · against the leaders 10/10.** A person gets their data in one tap and asks for deletion in one form. Owners answer in two taps and are told what the law keeps. A breach becomes a checklist that can't be closed early.

## Still to come

- The independent POPIA review by a privacy lawyer (before launch).
- Deleting a group's data automatically 90 days after it cancels: found in the retention check, now on the plan.
- A request page for clients (people without an account), with the compliance module in Sprint 44.
