/** Shared content for the website home page (Sprint 55A). */

export function bookDemo(): void {
  window.dispatchEvent(new CustomEvent('uwh:book-demo'));
}

export const faqs: [string, string][] = [
  [
    'What is Unified Work Hub?',
    'One online hub where a business, or a group of businesses, runs its daily work: WhatsApp and email from clients, jobs, approvals, quotes and invoices, staff, the books and payroll, on the web, a phone app and WhatsApp.',
  ],
  [
    'How long does it take to set up?',
    'About a minute for a working hub: describe your business and it proposes your words, job forms, workflows and roles. Most businesses are working in it the same day, and can bring in staff, clients and open jobs from spreadsheets.',
  ],
  [
    'Does it work with WhatsApp?',
    'Yes. Client WhatsApps land in a shared inbox, become jobs in one tap, and people approve quotes, purchases and leave straight from WhatsApp. You see what each message costs before you send it.',
  ],
  [
    'Can I run several companies in it?',
    'Yes, that is what it is built for. Each company keeps its own brand, web address, inbox and invoices; the group shares clients, sets rules and sees everything in one place.',
  ],
  [
    'Is my data safe and POPIA compliant?',
    'Your data is hosted in South Africa, kept apart from every other customer, encrypted, and protected with two-step sign-in. People can see, export or ask to delete their information in the app. Nothing is used to train AI.',
  ],
  [
    'Do clients and suppliers pay?',
    'No. Clients, suppliers and contractors join free and see only what you share with them.',
  ],
  [
    'Can I keep Xero, Sage or QuickBooks?',
    'Yes. Keep your accounting system and sync both ways, or use the books built into the hub.',
  ],
];

/** FAQ structured data, so search engines and answer engines can quote the answers. */
export function faqJsonLd(): string {
  return JSON.stringify({
    '@context': 'https://schema.org',
    '@type': 'FAQPage',
    mainEntity: faqs.map(([q, a]) => ({
      '@type': 'Question',
      name: q,
      acceptedAnswer: { '@type': 'Answer', text: a },
    })),
  });
}
