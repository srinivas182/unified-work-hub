/**
 * Checks forms run before anything is sent, so people see what to fix straight away.
 * The server checks again with the same rules; these only save a round trip.
 */

/** A list typed into one box: "a@x.co.za, b@y.co.za" or one per line. */
export function splitList(value: string): string[] {
  return value
    .split(/[,;\n]/)
    .map((x) => x.trim())
    .filter(Boolean);
}

const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

export function isEmail(value: string): boolean {
  return EMAIL.test(value.trim());
}

/** South African and international cell numbers: 082 123 4567, +27 82 123 4567. */
export function isPhone(value: string): boolean {
  const v = value.trim();
  if (!/^[+\d\s()-]+$/.test(v)) return false;
  const digits = v.replace(/\D/g, '');
  return digits.length >= 9 && digits.length <= 15;
}

/** The message for the first entry that isn't an email address, or undefined when all are fine. */
export function emailListProblem(value: string): string | undefined {
  const bad = splitList(value).find((x) => !isEmail(x));
  return bad ? `“${bad}” isn’t an email address. Use one like name@company.co.za.` : undefined;
}

/** The message for the first entry that isn't a cell number, or undefined when all are fine. */
export function phoneListProblem(value: string): string | undefined {
  const bad = splitList(value).find((x) => !isPhone(x));
  return bad ? `“${bad}” isn’t a cell number. Use one like 082 123 4567.` : undefined;
}
