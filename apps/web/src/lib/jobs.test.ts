import { describe, expect, it } from 'vitest';
import { sayJobs } from './jobs';

describe('our words in a sentence (53G)', () => {
  it('says tickets or job cards for jobs, once, keeping capitals', () => {
    const words = { 'job.singular': 'ticket', 'job.plural': 'tickets' };
    expect(sayJobs('Open jobs', words)).toBe('Open tickets');
    expect(sayJobs('Jobs by person', words)).toBe('Tickets by person');
    expect(sayJobs('one job left', words)).toBe('one ticket left');
    expect(sayJobs('Open jobs', { 'job.plural': 'job cards' })).toBe('Open job cards');
    expect(sayJobs('Open jobs', undefined)).toBe('Open jobs');
  });
});
