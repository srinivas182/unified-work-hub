import { useId } from 'react';

/**
 * The Unified Work Hub mark (Sprint 55E, docs/ux/brand.md): a U that joins three people.
 * The two white dots are your team and companies; the amber dot is the client they serve.
 * Only on Unified Work Hub's own pages: a company's workspace shows the company's brand.
 */
export function BrandMark({ className = 'h-8 w-8' }: { className?: string }) {
  const id = `uwh-mark-${useId().replace(/:/g, '')}`;
  return (
    <svg viewBox="0 0 64 64" aria-hidden className={`shrink-0 ${className}`}>
      <defs>
        <linearGradient id={id} x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stopColor="#34D399" />
          <stop offset="1" stopColor="#0D9488" />
        </linearGradient>
      </defs>
      <rect width="64" height="64" rx="16" fill={`url(#${id})`} />
      <path
        d="M19 18v14a13 13 0 0 0 26 0V18"
        fill="none"
        stroke="#071A2F"
        strokeWidth="6"
        strokeLinecap="round"
      />
      <circle cx="19" cy="17" r="5" fill="#fff" stroke="#071A2F" strokeWidth="3" />
      <circle cx="45" cy="17" r="5" fill="#fff" stroke="#071A2F" strokeWidth="3" />
      <circle cx="32" cy="45" r="5" fill="#FBBF24" stroke="#071A2F" strokeWidth="3" />
    </svg>
  );
}
