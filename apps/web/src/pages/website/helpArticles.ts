/**
 * The help centre for people using Unified Work Hub (Sprint 51, ADR-0144): short, task-first
 * articles in plain words. Kept in the code so they ship with the feature they describe and
 * are checked by the tests; each one says where in the app to go.
 */
export type HelpBlock = { p: string } | { steps: string[] } | { tip: string };

export interface HelpArticle {
  slug: string;
  title: string;
  category:
    | 'Getting started'
    | 'Everyday work'
    | 'Messages and clients'
    | 'Money'
    | 'People'
    | 'Your workspace'
    | 'Privacy and safety';
  summary: string;
  where?: string;
  body: HelpBlock[];
}

export const HELP_CATEGORIES: HelpArticle['category'][] = [
  'Getting started',
  'Everyday work',
  'Messages and clients',
  'Money',
  'People',
  'Your workspace',
  'Privacy and safety',
];

export const HELP_ARTICLES: HelpArticle[] = [
  {
    slug: 'set-up-from-a-description',
    title: 'Set up your company from a few sentences',
    category: 'Getting started',
    summary: 'Describe what you do and get job types, words, workflows and routing ready to check.',
    where: 'Home → Check my hub',
    body: [
      {
        p: 'Write two or three sentences about your business: what you do, for whom, and how clients reach you.',
      },
      {
        steps: [
          'Open Home and choose “Check my hub”.',
          'Read what we suggest: the words your team uses, job types, starter workflows and who handles what.',
          'Untick anything you don’t want, then choose “Set it up”.',
        ],
      },
      {
        tip: 'Nothing changes until you say yes, and workflows start switched off so you can check them first.',
      },
    ],
  },
  {
    slug: 'bring-your-data-in',
    title: 'Bring your staff, clients and open jobs in from spreadsheets',
    category: 'Getting started',
    summary: 'Save each list as CSV, check every row, then import the good ones.',
    where: 'Settings → Bring your data in',
    body: [
      {
        steps: [
          'Choose Staff, Clients or Open jobs.',
          'Download the template, or use your own file with the same headings.',
          'Choose “Check the file”: every row shows as ready or what to fix.',
          'Choose “Import”: only the ready rows go in.',
        ],
      },
      { p: 'Headings we didn’t use are listed, so you can rename them and try again.' },
      {
        tip: 'Real lists can come in once we’ve confirmed the hosting safeguards for your workspace. We’ll tell you when.',
      },
    ],
  },
  {
    slug: 'go-live',
    title: 'Go live',
    category: 'Getting started',
    summary: 'See what’s ready in each company, finish what isn’t, and say “We’re live”.',
    where: 'Settings → Go live',
    body: [
      {
        p: 'Each company shows five checks: set up, staff, open work, WhatsApp or email, and your starting point. Anything open has a “Do it” link.',
      },
      {
        steps: [
          'Finish what you can.',
          'Choose “We’re live”. If something is still open, you’ll see it listed and can go live anyway.',
        ],
      },
      {
        tip: 'On the day you go live we record each company’s numbers, so the pilot results start from there.',
      },
    ],
  },
  {
    slug: 'jobs-and-tasks',
    title: 'Add a job and keep it moving',
    category: 'Everyday work',
    summary: 'Create jobs, give them to someone, set a due date and tick off tasks.',
    where: 'Jobs',
    body: [
      {
        steps: [
          'Choose “New job”, type what needs doing and pick the client.',
          'Give it to a person and set when it’s due.',
          'Add tasks or a checklist; people tick them off as they go.',
          'Move the job through its statuses on the board, or from the phone.',
        ],
      },
      { tip: 'Time targets warn the right people before a job runs late.' },
    ],
  },
  {
    slug: 'approvals',
    title: 'Ask for and give approvals',
    category: 'Everyday work',
    summary: 'Quotes, purchases and leave go to the right person, who approves with one tap.',
    where: 'Approvals',
    body: [
      {
        p: 'Who approves what is set under Settings → Who approves what: amounts and rules read as a sentence.',
      },
      {
        steps: [
          'Approvals waiting for you show on Home and under Approvals.',
          'Open one to see the details, then approve or decline with a reason.',
          'On the phone you can approve several at once.',
        ],
      },
    ],
  },
  {
    slug: 'workflows',
    title: 'Let a workflow do the routine',
    category: 'Everyday work',
    summary: 'When something happens, the right next step happens by itself.',
    where: 'Automate → Workflows',
    body: [
      {
        p: 'Describe it in words (“when an urgent job comes in, tell the supervisor and ask the client for photos”) or by voice, and check the steps it drafts.',
      },
      {
        steps: [
          'Choose “New workflow” and describe it, or start from a ready one.',
          'Try it with a sample: nothing is sent.',
          'Switch it on.',
        ],
      },
    ],
  },
  {
    slug: 'my-buddy',
    title: 'Ask My Buddy in your own words',
    category: 'Everyday work',
    summary: 'Look things up and make changes by asking, in the app, on the phone or on WhatsApp.',
    where: 'The assistant button, bottom right',
    body: [
      {
        p: 'Ask “what’s due today?” or “move EKA-45 to waiting for parts”. It looks things up as you, so it only sees what you can see.',
      },
      { tip: 'It never changes anything until you say yes, and every yes is in the audit log.' },
    ],
  },
  {
    slug: 'inbox-and-whatsapp',
    title: 'Answer emails and WhatsApps in one inbox',
    category: 'Messages and clients',
    summary: 'Every message from clients in one place, turned into jobs with one click.',
    where: 'Inbox',
    body: [
      {
        steps: [
          'Connect the company’s WhatsApp number and email under Settings → Integrations.',
          'New messages go to the right company by your routing rules.',
          'Reply, use saved replies with “/”, or turn a message into a job.',
        ],
      },
    ],
  },
  {
    slug: 'clients',
    title: 'Keep clients and their history together',
    category: 'Messages and clients',
    summary: 'Contacts, jobs, messages, documents and invoices on one page per client.',
    where: 'People and clients → Clients',
    body: [
      { p: 'A client can be served by more than one of your companies; each sees what it needs.' },
    ],
  },
  {
    slug: 'quotes-and-invoices',
    title: 'Send quotes and invoices, and get paid',
    category: 'Money',
    summary: 'Quotes become invoices; clients pay by card or EFT from a link.',
    where: 'Money → Quotes and Invoices',
    body: [
      {
        steps: [
          'Create a quote from a job or a client.',
          'When it’s accepted, turn it into an invoice.',
          'Send it by email or WhatsApp with a payment link.',
        ],
      },
      {
        tip: 'Payment providers like Paystack, PayFast, Ozow and Peach are connected under Settings → Integrations.',
      },
    ],
  },
  {
    slug: 'leave',
    title: 'Ask for leave and see who’s away',
    category: 'People',
    summary: 'Balances by South African leave types, approvals, and a calendar of who’s off.',
    where: 'People → Leave',
    body: [
      {
        p: 'Staff ask in the app or by WhatsApp (“leave 12 to 14 May”); managers approve, and cover for open jobs can be arranged while someone is away.',
      },
    ],
  },
  {
    slug: 'invite-people-and-roles',
    title: 'Invite people and choose what they can do',
    category: 'People',
    summary: 'Invite by email or cell number; roles show as cards you can adjust.',
    where: 'Settings → People and Roles',
    body: [
      {
        p: 'Each area of the app is one choice: no access, can see, or full access. You can see the app as someone else before they’re affected.',
      },
      { tip: 'Clients and suppliers join as free guests and only see what you share with them.' },
    ],
  },
  {
    slug: 'copy-a-setup',
    title: 'Copy your set-up to another workspace',
    category: 'Your workspace',
    summary:
      'Move job types, workflows, routing and time targets from a practice workspace to your live one.',
    where: 'Settings → Copy set-up',
    body: [
      {
        steps: [
          'In the practice workspace, choose “Download set-up”.',
          'In the live one, choose the file and check what will be added.',
          'Choose “Copy into this workspace”.',
        ],
      },
      { tip: 'People, clients and messages are never in the file.' },
    ],
  },
  {
    slug: 'integrations',
    title: 'Connect payments, email and other systems',
    category: 'Your workspace',
    summary: 'Paste your keys, press Test, and it’s connected. No server work.',
    where: 'Settings → Integrations',
    body: [
      {
        p: 'Each card says what it’s for and where to find the keys. Test checks them straight away.',
      },
    ],
  },
  {
    slug: 'phone-app',
    title: 'Use Unified Work Hub on your phone',
    category: 'Your workspace',
    summary: 'Jobs, approvals, the inbox and My Buddy, with photos and offline notes.',
    body: [
      {
        p: 'Install the app, sign in with your work email or cell number, and choose your company.',
      },
    ],
  },
  {
    slug: 'privacy-and-popia',
    title: 'How your information is protected (POPIA)',
    category: 'Privacy and safety',
    summary: 'Where it’s kept, who can see it, and what you can ask for.',
    body: [
      {
        p: 'Your workspace is kept apart from every other one, in the database itself. Your information is never used to train AI.',
      },
      {
        p: 'Owners can download a person’s information or decide on a deletion request under Settings → Privacy. Our privacy page explains the rest.',
      },
    ],
  },
  {
    slug: 'sign-in-safely',
    title: 'Sign in safely: two-step, passkeys and Google or Microsoft',
    category: 'Privacy and safety',
    summary: 'Turn on two-step sign-in, or use a passkey on your phone or laptop.',
    where: 'Your profile → Security',
    body: [{ p: 'Owners can require two-step sign-in for everyone under Settings → Security.' }],
  },
  {
    slug: 'get-help',
    title: 'Get help from a person',
    category: 'Getting started',
    summary: 'WhatsApp us from the help button. Ideas and problems go straight to our team.',
    body: [
      {
        p: 'Use the WhatsApp button in the app. To report a problem or suggest an idea, use Ideas and issues: you’ll see our answer there.',
      },
    ],
  },
];
