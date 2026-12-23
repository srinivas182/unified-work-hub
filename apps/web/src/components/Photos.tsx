import { useEffect, useMemo, useRef } from 'react';
import { Camera, X } from 'lucide-react';

export interface PhotoLink {
  id: string;
  name: string;
  url: string;
  image: boolean;
}

import { MAX_PHOTOS as MAX } from '../lib/photos';

/** A local preview of a picked photo (empty where the browser can't make one). */
function previewUrl(f: File): string {
  try {
    return URL.createObjectURL(f);
  } catch {
    return '';
  }
}

/** Pick up to 5 photos (camera on a phone), see them, remove one. */
export function PhotoPicker({
  files,
  onChange,
  tone = 'public',
}: {
  files: File[];
  onChange: (files: File[]) => void;
  tone?: 'public' | 'app';
}) {
  const input = useRef<HTMLInputElement>(null);
  const previews = useMemo(
    () =>
      files.map((f) => ({
        f,
        url: previewUrl(f),
      })),
    [files],
  );
  useEffect(() => () => previews.forEach((p) => p.url && URL.revokeObjectURL(p.url)), [previews]);
  const border = tone === 'public' ? 'border-slate-300 text-slate-700' : 'border-border text-text';
  return (
    <div className="flex flex-col gap-2">
      <div className="flex flex-wrap items-center gap-2">
        {previews.map(({ f, url }, i) => (
          <span key={`${f.name}-${i}`} className="relative">
            {url ? (
              <img
                src={url}
                alt={f.name}
                className="h-16 w-16 rounded-md border border-slate-200 object-cover"
              />
            ) : (
              <span className="block h-16 w-16 rounded-md bg-slate-100" />
            )}
            <button
              type="button"
              aria-label={`Remove ${f.name}`}
              onClick={() => onChange(files.filter((_, j) => j !== i))}
              className="absolute -top-2 -right-2 flex h-6 w-6 items-center justify-center rounded-full bg-slate-900 text-white"
            >
              <X aria-hidden className="h-3.5 w-3.5" />
            </button>
          </span>
        ))}
        {files.length < MAX ? (
          <button
            type="button"
            onClick={() => input.current?.click()}
            className={`inline-flex min-h-11 items-center gap-2 rounded-md border border-dashed px-3 text-sm font-medium ${border}`}
          >
            <Camera aria-hidden className="h-4 w-4" />{' '}
            {files.length ? 'Add another photo' : 'Add photos'}
          </button>
        ) : null}
      </div>
      <input
        ref={input}
        type="file"
        accept="image/jpeg,image/png,image/webp,image/heic,image/heif"
        multiple
        aria-label="Photos"
        className="sr-only"
        onChange={(e) => {
          onChange([...files, ...Array.from(e.target.files ?? [])].slice(0, MAX));
          e.target.value = '';
        }}
      />
    </div>
  );
}

/** Photos on a message: thumbnails that open the full photo. */
export function MessagePhotos({ photos }: { photos?: PhotoLink[] }) {
  if (!photos?.length) return null;
  return (
    <div className="mt-1.5 flex flex-wrap gap-1.5">
      {photos.map((p) => (
        <a
          key={p.id}
          href={p.url}
          target="_blank"
          rel="noreferrer"
          aria-label={`Open ${p.name}`}
          className="block"
        >
          {p.image ? (
            <img src={p.url} alt={p.name} className="h-20 w-20 rounded-md object-cover" />
          ) : (
            <span className="text-xs underline">{p.name}</span>
          )}
        </a>
      ))}
    </div>
  );
}
