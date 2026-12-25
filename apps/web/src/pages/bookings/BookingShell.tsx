import type { ReactNode } from 'react';

/** The public booking pages' frame (Sprint 43A): the company's colour and name, a phone-first column. */
export function Shell({
  color,
  title,
  logo,
  children,
}: {
  color: string;
  title?: string;
  logo?: string | null;
  children: ReactNode;
}) {
  return (
    <div style={{ ['--brand' as string]: color }} className="min-h-screen bg-background">
      <header className="h-1.5" style={{ background: color }} />
      <main className="mx-auto flex max-w-lg flex-col gap-4 p-5">
        {title ? (
          <p className="flex items-center gap-2 font-semibold">
            {logo ? <img src={logo} alt="" className="h-8 w-8 rounded" /> : null}
            {title}
          </p>
        ) : null}
        {children}
      </main>
    </div>
  );
}
