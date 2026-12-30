/** The owner's own words, shortened, without a full stop of their own (the sentence adds one after the quote). */
export function quoted(description: string): string {
  const short = description.length > 110 ? `${description.slice(0, 110)}…` : description;
  return short.trim().replace(/[.!]+$/, '');
}
