/**
 * Turns what people type into a workspace web address:
 * "ekasi-it-solutions" -> "ekasi-it-solutions.<platform domain>",
 * "https://work.ekasi.co.za/" -> "work.ekasi.co.za".
 */
export function normaliseWorkspace(input: string, platformDomain: string): string | null {
  const value = input
    .trim()
    .toLowerCase()
    .replace(/^https?:\/\//, '')
    .replace(/\/.*$/, '');
  if (value === '') return null;
  if (/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/.test(value)) return `${value}.${platformDomain}`;
  if (
    /^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/.test(value) ||
    value.endsWith('.localhost')
  ) {
    return value;
  }
  return null;
}
