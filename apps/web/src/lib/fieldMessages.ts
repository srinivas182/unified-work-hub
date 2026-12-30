/** Plain words for the browser's own field checks (used by FieldHints). */
export type Fillable = HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement;

export function plainMessage(el: Fillable): string {
  const v = el.validity;
  const label = el.labels?.[0]?.textContent?.trim().replace(/\s*\(optional\)$/i, '');
  const what = label ? label.charAt(0).toLowerCase() + label.slice(1) : 'this';
  if (v.valueMissing) {
    if (el instanceof HTMLSelectElement) return `Choose ${what}.`;
    if (el instanceof HTMLInputElement && (el.type === 'checkbox' || el.type === 'radio'))
      return 'Tick this to carry on.';
    return label ? `Fill in ${what}.` : 'Fill this in.';
  }
  if (v.badInput || (el instanceof HTMLInputElement && el.type === 'number' && v.typeMismatch))
    return 'Type a number.';
  if (v.typeMismatch && el instanceof HTMLInputElement && el.type === 'email')
    return 'Type an email address, like name@company.co.za.';
  if (v.typeMismatch && el instanceof HTMLInputElement && el.type === 'url')
    return 'Type a web address that starts with https://.';
  if (v.rangeUnderflow && el instanceof HTMLInputElement) return `Use ${el.min} or more.`;
  if (v.rangeOverflow && el instanceof HTMLInputElement) return `Use ${el.max} or less.`;
  if (v.stepMismatch) return 'Use a whole number.';
  if (v.tooShort && 'minLength' in el) return `Use at least ${el.minLength} characters.`;
  if (v.tooLong && 'maxLength' in el) return `Use at most ${el.maxLength} characters.`;
  if (v.patternMismatch) return el.title || 'Check the format.';
  return el.validationMessage || 'Check this field.';
}
