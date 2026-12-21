import { describe, expect, it } from 'vitest';
import { createCompanySchema, domainName, inviteMemberSchema, zaMobileNumber } from './index';

describe('zaMobileNumber', () => {
  it('normalises local format to E.164', () => {
    expect(zaMobileNumber.parse('082 555 0142')).toBe('+27825550142');
  });

  it('accepts E.164', () => {
    expect(zaMobileNumber.parse('+27715550142')).toBe('+27715550142');
  });

  it('rejects landlines and short numbers', () => {
    expect(zaMobileNumber.safeParse('011 555 0142').success).toBe(false);
    expect(zaMobileNumber.safeParse('0825').success).toBe(false);
  });
});

describe('domainName', () => {
  it('accepts and lowercases valid domains', () => {
    expect(domainName.parse('Ekasi.co.za')).toBe('ekasi.co.za');
  });

  it('rejects invalid domains', () => {
    expect(domainName.safeParse('not a domain').success).toBe(false);
  });
});

describe('createCompanySchema', () => {
  it('requires a name', () => {
    const result = createCompanySchema.safeParse({ name: 'J' });
    expect(result.success).toBe(false);
  });

  it('accepts a minimal company', () => {
    expect(createCompanySchema.parse({ name: 'Julocode' })).toEqual({ name: 'Julocode' });
  });
});

describe('inviteMemberSchema', () => {
  it('needs an email or a cell number', () => {
    const result = inviteMemberSchema.safeParse({ name: 'Sipho', role: 'staff' });
    expect(result.success).toBe(false);
  });

  it('accepts a cell number only', () => {
    const result = inviteMemberSchema.safeParse({
      name: 'Sipho',
      role: 'staff',
      mobile: '0825550142',
    });
    expect(result.success).toBe(true);
  });
});
