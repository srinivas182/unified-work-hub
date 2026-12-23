import { useEffect, useState } from 'react';
import { Check } from 'lucide-react';
import { searchSuppliers } from '../../lib/purchasing';

type Found = { id: string; name: string; email: string | null; phone: string | null };

/**
 * "Which supplier?": type a name and pick from the group's suppliers, or
 * keep typing a new one (it's added to the list when the order goes out).
 */
export function SupplierPicker({
  label,
  name,
  supplierId,
  onChange,
  placeholder,
}: {
  label: string;
  name: string;
  supplierId: string | null;
  onChange: (name: string, supplier: Found | null) => void;
  placeholder?: string;
}) {
  const [found, setFound] = useState<Found[]>([]);
  const [open, setOpen] = useState(false);

  useEffect(() => {
    if (supplierId || name.trim().length < 2) return;
    let live = true;
    const t = setTimeout(() => {
      void searchSuppliers(name)
        .then((r) => live && setFound(r))
        .catch(() => undefined);
    }, 200);
    return () => {
      live = false;
      clearTimeout(t);
    };
  }, [name, supplierId]);

  const shown = open && !supplierId && name.trim().length >= 2 ? found : [];
  return (
    <div className="relative flex flex-col gap-1 text-sm font-medium">
      <label htmlFor="supplier-picker">{label}</label>
      <div className="relative">
        <input
          id="supplier-picker"
          role="combobox"
          aria-expanded={shown.length > 0}
          aria-controls="supplier-options"
          aria-autocomplete="list"
          value={name}
          onFocus={() => setOpen(true)}
          onBlur={() => setTimeout(() => setOpen(false), 150)}
          onChange={(e) => onChange(e.target.value, null)}
          placeholder={placeholder}
          maxLength={160}
          className="min-h-11 w-full rounded-md border border-border bg-background px-3 pr-24 font-normal"
        />
        {supplierId ? (
          <span className="absolute top-1/2 right-2 inline-flex -translate-y-1/2 items-center gap-1 rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">
            <Check aria-hidden className="h-3 w-3" /> On file
          </span>
        ) : null}
      </div>
      {shown.length > 0 ? (
        <ul
          id="supplier-options"
          role="listbox"
          className="absolute top-full right-0 left-0 z-20 mt-1 overflow-hidden rounded-md border border-border bg-surface shadow-lg"
        >
          {shown.map((s) => (
            <li key={s.id} role="option" aria-selected={false}>
              <button
                type="button"
                onMouseDown={(e) => e.preventDefault()}
                onClick={() => {
                  onChange(s.name, s);
                  setOpen(false);
                }}
                className="flex w-full flex-col items-start px-3 py-2 text-left hover:bg-background"
              >
                <span className="font-semibold">{s.name}</span>
                {s.email ? (
                  <span className="text-xs font-normal text-text-muted">{s.email}</span>
                ) : null}
              </button>
            </li>
          ))}
        </ul>
      ) : null}
    </div>
  );
}
