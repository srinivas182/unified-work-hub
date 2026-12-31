/** Descriptions come from the module files, which cite design records: customers don't need those. */
export function plain(text: string): string {
  return text
    .replace(/\s*\((?:[^()]*\b(?:ADR|Sprint)[- ]?\d[^()]*)\)/g, '')
    .replace(/\s*(?:ADR|Sprint)[- ]\d+[A-Za-z0-9-]*/g, '')
    .replace(/\s+([.,;])/g, '$1')
    .trim();
}

const thingWords: Record<string, string> = {
  cell: 'Server',
  launch_check: 'Launch check',
  launch_scope: 'Launch list',
  security_compromise: 'Data incident',
  security_report: 'Security report',
  security_alert: 'Security alert',
  platform: 'Integration keys',
  sign_ups: 'Sign-up settings',
  abuse_report: 'Abuse report',
  site: 'Website',
  changelog: 'What’s new note',
};

/** "hq.package.published" → "Package published", in words anyone can read. */
export function auditWords(action: string): string {
  if (action === 'hq.sign_in.succeeded') return 'Signed in';
  if (action === 'hq.sign_in.failed') return 'Sign-in failed';
  const [, thing = '', ...rest] = action.split('.');
  const noun = thingWords[thing] ?? thing.replaceAll('_', ' ');
  const verb = rest.join(' ').replaceAll('_', ' ');
  const text = `${noun} ${verb}`.trim();
  return text.charAt(0).toUpperCase() + text.slice(1);
}
