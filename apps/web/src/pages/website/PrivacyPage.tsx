import { useQuery } from '@tanstack/react-query';
import { Download, Mail, ShieldCheck, Trash2, type LucideIcon } from 'lucide-react';
import { getJson } from '../../lib/jobs';

interface Officer {
  officer: string | null;
  email: string | null;
  deputy: string | null;
  registration: string | null;
  address: string | null;
}

const rights: { icon: LucideIcon; title: string; body: string }[] = [
  {
    icon: Download,
    title: 'Get a copy',
    body: 'Sign in, open Preferences, then Your data, and press Make my copy. The file is ready at once.',
  },
  {
    icon: Trash2,
    title: 'Have it deleted',
    body: 'In the same place, ask to delete your data. The business you work with answers within 30 days and tells you what the law makes it keep.',
  },
  {
    icon: Mail,
    title: 'Have it corrected, or object',
    body: 'Change your name and number yourself, or ask the business. Write to our Information Officer if they don’t help.',
  },
  {
    icon: ShieldCheck,
    title: 'Complain',
    body: 'You can complain to the Information Regulator at inforegulator.org.za at any time.',
  },
];

/** The website's privacy page (Sprint 31D, ADR-0085): POPIA in plain words, and who to ask. */
export function PrivacyPage() {
  const officer = useQuery({
    queryKey: ['website-privacy'],
    queryFn: () => getJson<{ data: Officer }>('website/privacy'),
  });
  const o = officer.data?.data;
  return (
    <div className="mx-auto flex max-w-3xl flex-col gap-8 px-4 py-10 text-sm leading-relaxed">
      <header className="flex flex-col gap-2">
        <h1 className="text-3xl font-bold">Your privacy</h1>
        <p className="text-base text-text-muted">
          How we look after personal information, under South Africa’s Protection of Personal
          Information Act (POPIA).
        </p>
      </header>

      <section aria-labelledby="who" className="flex flex-col gap-2">
        <h2 id="who" className="text-lg font-semibold">
          Who decides what
        </h2>
        <p>
          The business that uses Unified Work Hub decides what is kept about its people and
          customers. We store and process it for them, only as they ask, and keep it safe. For the
          people who sign up and pay us, we decide, and this page is our promise to you.
        </p>
      </section>

      <section aria-labelledby="promises" className="flex flex-col gap-2">
        <h2 id="promises" className="text-lg font-semibold">
          What we promise
        </h2>
        <ul className="list-disc space-y-1 pl-5">
          <li>We collect only what the work needs.</li>
          <li>
            Each business’s data is kept apart from every other business’s, checked on every
            request.
          </li>
          <li>Personal information is never used to train AI, ours or anyone’s.</li>
          <li>Data is stored in South Africa unless the business chooses otherwise.</li>
          <li>
            If someone gets to data they shouldn’t, we tell the business at once and help it tell
            the Regulator and you.
          </li>
        </ul>
      </section>

      <section aria-labelledby="rights" className="flex flex-col gap-3">
        <h2 id="rights" className="text-lg font-semibold">
          Your rights, and how to use them
        </h2>
        <ul className="grid gap-3 sm:grid-cols-2">
          {rights.map((r) => (
            <li key={r.title} className="flex gap-3 rounded-lg border border-border bg-surface p-4">
              <r.icon aria-hidden className="mt-0.5 h-5 w-5 shrink-0 text-brand" />
              <div>
                <p className="font-semibold">{r.title}</p>
                <p className="text-text-muted">{r.body}</p>
              </div>
            </li>
          ))}
        </ul>
      </section>

      <section
        aria-labelledby="officer"
        className="flex flex-col gap-2 rounded-lg border border-border bg-surface p-4"
      >
        <h2 id="officer" className="text-lg font-semibold">
          Our Information Officer
        </h2>
        {o?.officer ? (
          <dl className="grid grid-cols-[max-content_1fr] gap-x-4 gap-y-1">
            <dt className="text-text-muted">Name</dt>
            <dd>{o.officer}</dd>
            {o.deputy ? (
              <>
                <dt className="text-text-muted">Deputy</dt>
                <dd>{o.deputy}</dd>
              </>
            ) : null}
            {o.email ? (
              <>
                <dt className="text-text-muted">Email</dt>
                <dd>
                  <a className="underline" href={`mailto:${o.email}`}>
                    {o.email}
                  </a>
                </dd>
              </>
            ) : null}
            {o.address ? (
              <>
                <dt className="text-text-muted">Address</dt>
                <dd>{o.address}</dd>
              </>
            ) : null}
            {o.registration ? (
              <>
                <dt className="text-text-muted">Registered with the Regulator</dt>
                <dd>{o.registration}</dd>
              </>
            ) : null}
          </dl>
        ) : (
          <p className="text-text-muted">
            Write to us through the chat on this page and we’ll put you in touch.
          </p>
        )}
        <p className="text-text-muted">
          Our PAIA manual lists the records we keep and how to ask for them; ask the Information
          Officer for a copy.
        </p>
      </section>
    </div>
  );
}
