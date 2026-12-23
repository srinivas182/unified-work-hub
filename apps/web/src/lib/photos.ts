export const MAX_PHOTOS = 5;
const MAX_BYTES = 8 * 1024 * 1024;
const TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif'];

/** Checks picked photos the way the server does, so people hear about a problem before sending. */
export function checkPhotos(files: File[]): string | null {
  if (files.length > MAX_PHOTOS) return `Add up to ${MAX_PHOTOS} photos.`;
  const bad = files.find((f) => !TYPES.includes(f.type) || f.size > MAX_BYTES);
  return bad
    ? `“${bad.name}” can’t be added. Add photos (JPEG, PNG, WebP or HEIC), up to 8 MB each.`
    : null;
}

/** A form body with text fields and photos, for sendForm. */
export function formWith(
  fields: Record<string, string | null | undefined>,
  photos: File[],
): FormData {
  const body = new FormData();
  for (const [k, v] of Object.entries(fields))
    if (v !== null && v !== undefined && v !== '') body.append(k, v);
  photos.forEach((p) => body.append('photos[]', p));
  return body;
}
