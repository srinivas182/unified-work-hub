import { api, unwrap, type Me } from '../../lib/api';
import { companiesWhere } from '../../lib/permissions';

/**
 * What the built-in guide knows (ADR-0032). Each topic explains in plain
 * words; "Show me" points at the thing on screen (data-guide attributes);
 * "Do it for me" does it through the API, only after the person says yes.
 */
export interface GuideAction {
  /** Exactly what will happen, shown before the person says yes. */
  confirm: string;
  run: (me: Me | undefined) => Promise<{ text: string; go?: string }>;
}

export interface GuideTopic {
  id: string;
  title: string;
  /** Pages where it is offered first ('*' everywhere). */
  pages: string[];
  explain: string;
  showMe?: { target: string; page?: string };
  doIt?: GuideAction;
  go?: string;
  permission?: string;
}

function firstCompany(me: Me | undefined, permission: string): string {
  const id = companiesWhere(me, permission)[0];
  if (!id) throw new Error('You don’t have a company where you can do this.');
  return id;
}

export const topics: GuideTopic[] = [
  {
    id: 'setup',
    title: 'Set up my company from a description',
    pages: ['/', '*'],
    explain:
      'Describe your business in a few sentences. We suggest your words, job forms, starter workflows and who to invite. Nothing changes until you choose “Set it up”.',
    go: '/setup',
    permission: 'setup.company.run',
  },
  {
    id: 'new-job',
    title: 'Create a job',
    pages: ['/jobs', '/my-work'],
    explain:
      'A job is any piece of work: a repair, a quote, a project. Press “New job”, say what needs doing, pick the company and who owns it.',
    showMe: { target: 'new-job', page: '/jobs' },
    permission: 'work.job.create',
    doIt: {
      confirm:
        'I’ll create a practice job called “My first job” in your company, owned by you. You can delete or archive it any time.',
      run: async (me) => {
        const result = unwrap(
          await api.POST('/jobs', {
            body: {
              company_id: firstCompany(me, 'work.job.create'),
              title: 'My first job',
              priority: 'normal',
            } as never,
          }),
        ) as unknown as {
          data: { id: string; reference: string };
        };
        return {
          text: `Done: ${result.data.reference} is created.`,
          go: `/jobs/${result.data.id}`,
        };
      },
    },
  },
  {
    id: 'job-forms',
    title: 'Add details to my job forms',
    pages: ['/jobs', '/settings/job-forms'],
    explain:
      'Each kind of job can ask for its own details, like the site, a quote amount or the support contract. Workflows can use them too.',
    go: '/settings/job-forms',
    permission: 'work.type.manage',
  },
  {
    id: 'describe-workflow',
    title: 'Make a workflow by describing it',
    pages: ['/workflows'],
    explain:
      'Type or say what should happen, like “when an urgent job comes in, tell the client and give it to the least busy technician”. Claude drafts it; you check, test and switch it on.',
    showMe: { target: 'describe', page: '/workflows' },
    permission: 'workflows.workflow.manage',
  },
  {
    id: 'starter-workflow',
    title: 'Get urgent jobs moving automatically',
    pages: ['/workflows', '/'],
    explain:
      'The “Urgent jobs” starter gives the owner a task to call the client, tells the client you’re on it, and tells the supervisor if it’s still open after an hour.',
    permission: 'workflows.workflow.manage',
    doIt: {
      confirm:
        'I’ll add the “Urgent jobs” starter as a draft for your company. It stays off until you test it and press “Switch on”.',
      run: async (me) => {
        const result = unwrap(
          await api.POST('/workflows', {
            body: {
              company_id: firstCompany(me, 'workflows.workflow.manage'),
              name: 'Urgent jobs: get them moving',
              template: 'urgent-job',
            } as never,
          }),
        ) as unknown as { data: { id: string } };
        return { text: 'Done: the draft is ready to test.', go: `/workflows/${result.data.id}` };
      },
    },
  },
  {
    id: 'inbox',
    title: 'Connect my email or WhatsApp',
    pages: ['/inbox', '/settings/inbox'],
    explain:
      'Forward your company email to your own address, or connect Microsoft 365, Google or a WhatsApp number. Messages land in one inbox and become jobs in one tap.',
    go: '/settings/inbox',
    permission: 'inbox.mailbox.manage',
  },
  {
    id: 'triage',
    title: 'Sort requests nobody could place',
    pages: ['/triage', '/settings/routing'],
    explain:
      'Requests in the group’s inbox go to the right company by your rules. The rest wait in “Requests to sort” with a time limit. Tick the company (or two for linked jobs) and press Send.',
    showMe: { target: 'nav:/triage' },
    permission: 'routing.request.sort',
  },
  {
    id: 'work-order',
    title: 'Ask another company in the group to help',
    pages: ['/jobs'],
    explain:
      'On a job, use “Send a work order”. The other company gets its own job and you see its progress on yours. If the job belongs elsewhere, use “Move to another company”.',
  },
  {
    id: 'theme',
    title: 'Change to dark mode',
    pages: ['*'],
    explain: 'Choose light, dark or the same as your device in your preferences.',
    go: '/settings/preferences',
  },
];

/** Topics for this page first, then the rest the person may use. */
export function topicsFor(
  path: string,
  allowed: (permission: string) => boolean,
  query: string,
): GuideTopic[] {
  const q = query.trim().toLowerCase();
  const usable = topics.filter((t) => !t.permission || allowed(t.permission));
  const found = q
    ? usable.filter((t) => `${t.title} ${t.explain}`.toLowerCase().includes(q))
    : usable;
  const here = (t: GuideTopic) =>
    t.pages.some((p) => p !== '*' && (p === '/' ? path === '/' : path.startsWith(p)));
  return [...found.filter(here), ...found.filter((t) => !here(t))];
}

export type TourRole = 'owner' | 'lead' | 'staff';

export const tours: Record<TourRole, { target: string; title: string; text: string }[]> = {
  owner: [
    {
      target: 'nav:/',
      title: 'Home',
      text: 'Your dashboard: what’s late, what’s waiting for approval and how each company is doing.',
    },
    {
      target: 'nav:/jobs',
      title: 'Jobs',
      text: 'All the work across your companies, as a list or a board.',
    },
    {
      target: 'nav:/inbox',
      title: 'Inbox',
      text: 'Email and WhatsApp in one place. One tap turns a message into a job.',
    },
    {
      target: 'nav:/triage',
      title: 'Requests to sort',
      text: 'Requests your rules couldn’t place wait here with a time limit.',
    },
    {
      target: 'nav:/workflows',
      title: 'Workflows',
      text: 'Automations you can describe in your own words, test and switch on.',
    },
    {
      target: 'guide',
      title: 'The guide',
      text: 'Stuck anywhere? Open the guide: it explains, shows you, or does it for you once you say yes.',
    },
  ],
  lead: [
    {
      target: 'nav:/my-work',
      title: 'My work',
      text: 'What you and your team need to do today, most urgent first.',
    },
    {
      target: 'nav:/jobs',
      title: 'Jobs',
      text: 'Give work to people, move it along, and see what’s at risk.',
    },
    {
      target: 'nav:/approvals',
      title: 'Approvals',
      text: 'Quotes and purchases waiting for you. You can also approve from email or WhatsApp.',
    },
    {
      target: 'guide',
      title: 'The guide',
      text: 'Open the guide any time for help on the page you’re on.',
    },
  ],
  staff: [
    {
      target: 'nav:/my-work',
      title: 'My work',
      text: 'Everything given to you, most urgent first.',
    },
    {
      target: 'nav:/jobs',
      title: 'Jobs',
      text: 'Open a job to update it, add photos or message the team.',
    },
    { target: 'guide', title: 'The guide', text: 'Not sure how? Open the guide and ask.' },
  ],
};

export function tourRole(me: Me | undefined): TourRole {
  const roles = (me?.memberships ?? []).map((m) => m.role);
  if (
    me?.permissions?.owner ||
    roles.some((r) => ['group_owner', 'group_admin', 'company_owner', 'company_admin'].includes(r))
  )
    return 'owner';
  if (roles.some((r) => ['supervisor', 'job_lead', 'group_coordinator'].includes(r))) return 'lead';
  return 'staff';
}

/** Points at something on screen for a few seconds. Returns false if it isn't there. */
export function highlight(target: string): boolean {
  const el = document.querySelector<HTMLElement>(`[data-guide="${CSS.escape(target)}"]`);
  if (!el) return false;
  document
    .querySelectorAll('[data-guide-on]')
    .forEach((other) => other.removeAttribute('data-guide-on'));
  el.scrollIntoView?.({ behavior: 'smooth', block: 'center' });
  el.setAttribute('data-guide-on', 'true');
  window.setTimeout(() => el.removeAttribute('data-guide-on'), 3500);
  return true;
}
