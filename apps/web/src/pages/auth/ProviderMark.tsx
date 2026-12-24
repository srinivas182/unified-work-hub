import { providerNames, type Provider } from '../../lib/signInOptions';

/** Letter badge for each provider (their official buttons are added with their artwork at launch). */
export function ProviderMark({ provider }: { provider: Provider }) {
  return (
    <span
      aria-hidden
      className="grid h-6 w-6 place-items-center rounded-full border border-border bg-white text-xs font-bold text-slate-700"
    >
      {providerNames[provider].charAt(0)}
    </span>
  );
}
