import { useRef, useState, type ReactNode } from 'react';
import { Link } from 'react-router';
import {
  ArrowDown,
  ArrowUp,
  BookmarkPlus,
  Check,
  Heading,
  Plus,
  Sparkles,
  Trash2,
  X,
} from 'lucide-react';
import { Button } from '../../components/ui';
import { toMinor } from '../../lib/approvals';
import { getJson } from '../../lib/jobs';
import {
  blankLine,
  formatQuantity,
  money,
  newKey,
  parseQuantity,
  searchItems,
  sendJson,
  vatLabels,
  workOut,
  type CompanyBilling,
  type QuoteLine,
  type SavedItem,
  type VatCode,
} from '../../lib/quotes';
import { paperInput } from './paperUtils';

/*
 * The paper a quote, invoice or credit note is written on (Sprints 22A–22C):
 * fields that look like the printed page, the lines table, totals, saved
 * items, the AI line writer and the client picker.
 */

export type SaveState = 'saved' | 'saving' | 'waiting' | 'failed' | 'conflict';

export function SaveBadge({ state, onRetry }: { state: SaveState; onRetry: () => void }) {
  if (state === 'failed') {
    return (
      <span role="status" className="flex items-center gap-1 text-sm text-danger">
        Not saved.{' '}
        <button type="button" onClick={onRetry} className="font-semibold underline">
          Try again
        </button>
      </span>
    );
  }
  const text = { saved: 'Saved', saving: 'Saving…', waiting: 'Saving…', conflict: 'Not saved' }[
    state
  ];
  return (
    <span role="status" className="flex items-center gap-1 text-sm text-text-muted">
      {state === 'saved' ? <Check aria-hidden className="h-4 w-4 text-success" /> : null}
      {text}
    </span>
  );
}

export function TotalRow({
  label,
  value,
  muted,
}: {
  label: string;
  value: number;
  muted?: boolean;
}) {
  return (
    <div className={`flex w-72 items-center justify-between ${muted ? 'text-slate-500' : ''}`}>
      <span>{label}</span>
      <span className="tabular-nums">{money(value)}</span>
    </div>
  );
}

export function PaperField({
  label,
  value,
  onChange,
  disabled,
  multiline,
  bold,
}: {
  label: string;
  value: string | null;
  onChange: (v: string | null) => void;
  disabled: boolean;
  multiline?: boolean;
  bold?: boolean;
}) {
  const cls = `${paperInput} ${bold ? 'font-semibold' : ''}`;
  if (disabled && !value) return null;
  return (
    <label className="flex flex-col">
      <span className="sr-only">{label}</span>
      {multiline ? (
        <>
          <span className="text-xs font-semibold uppercase tracking-wide text-slate-500 empty:hidden">
            {label.startsWith('Notes') || label === 'Terms' ? label : ''}
          </span>
          <textarea
            value={value ?? ''}
            disabled={disabled}
            rows={label === 'Address' ? 2 : 3}
            placeholder={label}
            onChange={(e) => onChange(e.target.value || null)}
            className={`${cls} resize-y py-1 disabled:resize-none print:resize-none`}
          />
        </>
      ) : (
        <input
          value={value ?? ''}
          disabled={disabled}
          placeholder={label}
          onChange={(e) => onChange(e.target.value || null)}
          className={cls}
        />
      )}
    </label>
  );
}

/** "Is this company registered for VAT?" once, on the first quote, for people who may answer. */
export function VatQuestion({
  company,
  onAnswered,
}: {
  company: CompanyBilling;
  onAnswered: (c: CompanyBilling) => void;
}) {
  const [asking, setAsking] = useState(false);
  const [number, setNumber] = useState('');
  const [error, setError] = useState<string>();
  async function answer(registered: boolean) {
    setError(undefined);
    try {
      const res = await sendJson<{ data: CompanyBilling }>('PUT', 'billing/settings', {
        company_id: company.company_id,
        vat_registered: registered,
        ...(registered ? { vat_number: number.trim() } : {}),
      });
      onAnswered(res.data);
    } catch (e) {
      const p = e as { errors?: Record<string, string[]>; detail?: string };
      setError(p.errors?.vat_number?.[0] ?? p.detail ?? 'That didn’t save. Try again.');
    }
  }
  return (
    <section className="flex flex-wrap items-center gap-3 rounded-lg border border-brand/30 bg-brand/5 p-3 text-sm print:hidden">
      <span className="font-semibold">Is {company.company_name} registered for VAT?</span>
      {asking ? (
        <>
          <label className="flex items-center gap-2">
            <span>VAT number</span>
            <input
              value={number}
              onChange={(e) => setNumber(e.target.value)}
              inputMode="numeric"
              placeholder="4xxxxxxxxx"
              className="min-h-9 w-36 rounded-md border border-border px-2"
            />
          </label>
          <Button type="button" onClick={() => void answer(true)}>
            Save and add VAT
          </Button>
        </>
      ) : (
        <>
          <Button type="button" onClick={() => setAsking(true)}>
            Yes
          </Button>
          <Button type="button" variant="secondary" onClick={() => void answer(false)}>
            No, no VAT
          </Button>
        </>
      )}
      {error ? <span className="w-full text-danger">{error}</span> : null}
    </section>
  );
}

interface Suggested {
  description: string;
  quantity_milli: number;
  unit: string | null;
  unit_price_minor: number;
  vat_code: VatCode;
  item_id: string | null;
  needs_price: boolean;
}

/** "Write the lines for me": describe the work; the AI suggests priced lines; you tick the ones to add. */
export function LineWriterBox({
  companyId,
  onAdd,
}: {
  companyId: string;
  onAdd: (lines: QuoteLine[]) => void;
}) {
  const [open, setOpen] = useState(false);
  const [text, setText] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string>();
  const [result, setResult] = useState<{ lines: Suggested[]; from_ai: boolean }>();
  const [picked, setPicked] = useState<boolean[]>([]);

  async function suggest() {
    setBusy(true);
    setError(undefined);
    try {
      const res = await sendJson<{ data: { lines: Suggested[]; from_ai: boolean } }>(
        'POST',
        'billing/quotes/write-lines',
        {
          company_id: companyId,
          text,
        },
      );
      setResult(res.data);
      setPicked(res.data.lines.map(() => true));
    } catch (e) {
      setError((e as { detail?: string }).detail ?? 'That didn’t work. Try again.');
    } finally {
      setBusy(false);
    }
  }
  function add() {
    if (!result) return;
    onAdd(
      result.lines
        .filter((_, i) => picked[i])
        .map((l) => ({ ...l, key: newKey(), kind: 'item' as const, discount_bp: 0 })),
    );
    setResult(undefined);
    setText('');
    setOpen(false);
  }

  if (!open) {
    return (
      <button
        type="button"
        onClick={() => setOpen(true)}
        className="mx-auto inline-flex min-h-10 items-center gap-2 rounded-full border border-brand/40 bg-brand/5 px-4 text-sm font-semibold text-brand hover:bg-brand/10 print:hidden"
      >
        <Sparkles aria-hidden className="h-4 w-4" /> Write the lines for me
      </button>
    );
  }
  return (
    <section
      aria-label="Write the lines for me"
      className="mx-auto flex w-full max-w-[860px] flex-col gap-3 rounded-lg border border-brand/30 bg-surface p-4 shadow-sm print:hidden"
    >
      <div className="flex items-center gap-2">
        <Sparkles aria-hidden className="h-4 w-4 text-brand" />
        <h2 className="flex-1 font-semibold">Write the lines for me</h2>
        <button
          type="button"
          onClick={() => setOpen(false)}
          aria-label="Close"
          className="rounded p-1 hover:bg-background"
        >
          <X aria-hidden className="h-4 w-4" />
        </button>
      </div>
      <label className="flex flex-col gap-1 text-sm">
        <span className="text-text-muted">
          Describe the work. Prices come from your saved items, or from amounts you write here.
        </span>
        <textarea
          value={text}
          onChange={(e) => setText(e.target.value)}
          rows={3}
          placeholder="Install 24 access points at Soweto Primary, 3 days of cabling, and a site survey"
          className="rounded-md border border-border bg-background p-2"
        />
      </label>
      <div>
        <Button
          type="button"
          onClick={() => void suggest()}
          loading={busy}
          disabled={text.trim().length < 3}
        >
          Suggest lines
        </Button>
      </div>
      {error ? <p className="text-sm text-danger">{error}</p> : null}
      {result ? (
        <div className="flex flex-col gap-2">
          <p className="text-xs text-text-muted">
            {result.from_ai
              ? 'Suggested by AI. Tick the lines to add, then check them on the quote.'
              : 'Tick the lines to add, then check them on the quote.'}
          </p>
          <ul className="divide-y divide-border rounded-md border border-border">
            {result.lines.map((l, i) => (
              <li key={i} className="flex items-center gap-3 px-3 py-2 text-sm">
                <input
                  type="checkbox"
                  aria-label={`Add “${l.description}”`}
                  checked={picked[i] ?? false}
                  onChange={(e) =>
                    setPicked((p) => p.map((v, j) => (j === i ? e.target.checked : v)))
                  }
                  className="h-4 w-4"
                />
                <span className="flex-1">
                  {formatQuantity(l.quantity_milli)} × {l.description}
                  {l.item_id ? (
                    <span className="ml-2 rounded bg-emerald-50 px-1.5 text-xs text-emerald-700">
                      saved item
                    </span>
                  ) : null}
                </span>
                {l.needs_price ? (
                  <span className="rounded bg-amber-50 px-1.5 text-xs font-semibold text-warning">
                    Needs a price
                  </span>
                ) : (
                  <span className="tabular-nums">{money(l.unit_price_minor)}</span>
                )}
              </li>
            ))}
          </ul>
          <div>
            <Button type="button" onClick={add} disabled={!picked.some(Boolean)}>
              <Plus aria-hidden className="h-4 w-4" /> Add {picked.filter(Boolean).length} lines
            </Button>
          </div>
        </div>
      ) : null}
    </section>
  );
}

export function LinesTable({
  companyId,
  lines,
  editable,
  registered,
  inclusive,
  rateBp,
  onPatch,
  onSet,
  allowOptional = true,
}: {
  allowOptional?: boolean;
  companyId: string;
  lines: QuoteLine[];
  editable: boolean;
  registered: boolean;
  inclusive: boolean;
  rateBp: number;
  onPatch: (key: string, p: Partial<QuoteLine>) => void;
  onSet: (next: QuoteLine[]) => void;
}) {
  function move(i: number, by: number) {
    const j = i + by;
    if (j < 0 || j >= lines.length) return;
    const next = [...lines];
    [next[i], next[j]] = [next[j]!, next[i]!];
    onSet(next);
  }
  const showDiscount = editable || lines.some((l) => l.discount_bp > 0);

  return (
    <div className="flex flex-col gap-2">
      <table className="w-full table-fixed border-collapse text-sm">
        <thead>
          <tr className="border-b border-slate-300 text-left text-xs uppercase tracking-wide text-slate-500">
            <th className="py-2 font-semibold">Description</th>
            <th className="w-20 py-2 text-right font-semibold">Qty</th>
            <th className="w-28 py-2 text-right font-semibold">Price</th>
            {showDiscount ? <th className="w-16 py-2 text-right font-semibold">Disc.</th> : null}
            {registered ? <th className="w-20 py-2 text-right font-semibold">VAT</th> : null}
            <th className="w-28 py-2 text-right font-semibold">Amount</th>
            {editable ? (
              <th className="w-20 print:hidden">
                <span className="sr-only">Arrange</span>
              </th>
            ) : null}
          </tr>
        </thead>
        <tbody>
          {lines.map((l, i) => {
            const w = workOut(l, registered, inclusive, rateBp);
            const actions = editable ? (
              <td className="py-1 text-right align-top print:hidden">
                <span className="inline-flex opacity-0 transition-opacity group-hover:opacity-100 group-focus-within:opacity-100">
                  <IconButton label="Move up" onClick={() => move(i, -1)} disabled={i === 0}>
                    <ArrowUp className="h-3.5 w-3.5" />
                  </IconButton>
                  <IconButton
                    label="Move down"
                    onClick={() => move(i, 1)}
                    disabled={i === lines.length - 1}
                  >
                    <ArrowDown className="h-3.5 w-3.5" />
                  </IconButton>
                  <IconButton
                    label="Remove line"
                    onClick={() => onSet(lines.filter((x) => x.key !== l.key))}
                  >
                    <Trash2 className="h-3.5 w-3.5" />
                  </IconButton>
                </span>
              </td>
            ) : null;
            if (l.kind === 'heading') {
              return (
                <tr key={l.key} className="group border-b border-slate-100">
                  <td
                    colSpan={2 + 1 + (showDiscount ? 1 : 0) + (registered ? 1 : 0) + 1}
                    className="pt-4 pb-1"
                  >
                    <input
                      aria-label="Heading"
                      value={l.description}
                      disabled={!editable}
                      placeholder="Heading, for example Equipment"
                      onChange={(e) => onPatch(l.key, { description: e.target.value })}
                      className={paperInput + ' font-bold uppercase tracking-wide'}
                    />
                  </td>
                  {actions}
                </tr>
              );
            }
            return (
              <tr
                key={l.key}
                className={`group border-b border-slate-100 align-top ${l.optional && !l.selected ? 'text-slate-400' : ''}`}
              >
                <td className="py-1 pr-2">
                  <DescriptionCell
                    companyId={companyId}
                    line={l}
                    editable={editable}
                    onPatch={(p) => onPatch(l.key, p)}
                  />
                  {l.optional ? (
                    <span className="ml-1 inline-flex items-center gap-1 rounded bg-sky-50 px-1.5 text-xs font-semibold text-sky-700">
                      Optional{l.selected ? ', chosen' : ': the client can add it'}
                    </span>
                  ) : null}
                  {editable && allowOptional ? (
                    <label className="ml-2 inline-flex items-center gap-1 text-xs text-text-muted print:hidden">
                      <input
                        type="checkbox"
                        checked={l.optional === true}
                        onChange={(e) =>
                          onPatch(l.key, { optional: e.target.checked, selected: false })
                        }
                        className="h-3 w-3"
                      />
                      Optional
                    </label>
                  ) : null}
                </td>
                <td className="py-1">
                  <NumberCell
                    label="Quantity"
                    value={formatQuantity(l.quantity_milli)}
                    disabled={!editable}
                    onCommit={(t) => {
                      const q = parseQuantity(t);
                      if (q !== null) onPatch(l.key, { quantity_milli: q });
                    }}
                  />
                </td>
                <td className="py-1">
                  <NumberCell
                    label="Price"
                    value={(l.unit_price_minor / 100).toFixed(2)}
                    disabled={!editable}
                    warn={l.needs_price === true && l.unit_price_minor === 0}
                    onCommit={(t) => {
                      const m = toMinor(t);
                      if (m !== null) onPatch(l.key, { unit_price_minor: m, needs_price: false });
                    }}
                  />
                </td>
                {showDiscount ? (
                  <td className="py-1">
                    <NumberCell
                      label="Discount percent"
                      value={l.discount_bp ? String(l.discount_bp / 100) : ''}
                      disabled={!editable}
                      placeholder="–"
                      onCommit={(t) => {
                        const n = Number(t.replace(/,/g, '.').replace(/%/g, '') || '0');
                        if (Number.isFinite(n) && n >= 0 && n <= 100)
                          onPatch(l.key, { discount_bp: Math.round(n * 100) });
                      }}
                    />
                  </td>
                ) : null}
                {registered ? (
                  <td className="py-1 text-right">
                    <select
                      aria-label="VAT"
                      value={l.vat_code === 'none' ? 'standard' : l.vat_code}
                      disabled={!editable}
                      onChange={(e) => onPatch(l.key, { vat_code: e.target.value as VatCode })}
                      className={paperInput + ' appearance-none text-right'}
                    >
                      {(['standard', 'zero', 'exempt'] as const).map((c) => (
                        <option key={c} value={c}>
                          {vatLabels[c]}
                        </option>
                      ))}
                    </select>
                  </td>
                ) : null}
                <td className="py-2 text-right font-medium tabular-nums">
                  {money(inclusive || !registered ? w.total_minor : w.net_minor)}
                </td>
                {actions}
              </tr>
            );
          })}
        </tbody>
      </table>
      {editable ? (
        <div className="flex gap-2 print:hidden">
          <button
            type="button"
            onClick={() => onSet([...lines, blankLine()])}
            className="inline-flex min-h-9 items-center gap-1 rounded-md px-2 text-sm font-semibold text-brand hover:bg-brand/5"
          >
            <Plus aria-hidden className="h-4 w-4" /> Add a line
          </button>
          <button
            type="button"
            onClick={() => onSet([...lines, { ...blankLine(), kind: 'heading' }])}
            className="inline-flex min-h-9 items-center gap-1 rounded-md px-2 text-sm text-text-muted hover:bg-background"
          >
            <Heading aria-hidden className="h-4 w-4" /> Add a heading
          </button>
        </div>
      ) : null}
    </div>
  );
}

function IconButton({
  label,
  onClick,
  disabled,
  children,
}: {
  label: string;
  onClick: () => void;
  disabled?: boolean;
  children: ReactNode;
}) {
  return (
    <button
      type="button"
      aria-label={label}
      title={label}
      onClick={onClick}
      disabled={disabled}
      className="rounded p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 disabled:opacity-30"
    >
      {children}
    </button>
  );
}

/** A number you type freely; it's read when you leave the box or press Enter. */
function NumberCell({
  label,
  value,
  onCommit,
  disabled,
  warn,
  placeholder,
}: {
  label: string;
  value: string;
  onCommit: (typed: string) => void;
  disabled: boolean;
  warn?: boolean;
  placeholder?: string;
}) {
  const [typed, setTyped] = useState<string>();
  return (
    <input
      aria-label={label}
      inputMode="decimal"
      value={typed ?? value}
      placeholder={placeholder}
      disabled={disabled}
      onChange={(e) => {
        setTyped(e.target.value);
        onCommit(e.target.value);
      }}
      onBlur={() => setTyped(undefined)}
      onKeyDown={(e) => {
        if (e.key === 'Enter') e.currentTarget.blur();
      }}
      className={`${paperInput} text-right tabular-nums ${warn ? 'border-amber-400 bg-amber-50' : ''}`}
    />
  );
}

/** Description with saved items offered as you type, and "save as an item". */
function DescriptionCell({
  companyId,
  line,
  editable,
  onPatch,
}: {
  companyId: string;
  line: QuoteLine;
  editable: boolean;
  onPatch: (p: Partial<QuoteLine>) => void;
}) {
  const [options, setOptions] = useState<SavedItem[]>([]);
  const [open, setOpen] = useState(false);
  const [saved, setSaved] = useState(false);
  const timer = useRef<number>(undefined);

  function lookUp(q: string) {
    window.clearTimeout(timer.current);
    if (q.trim().length < 2) {
      setOptions([]);
      return;
    }
    timer.current = window.setTimeout(() => {
      void searchItems(companyId, q)
        .then((found) => {
          setOptions(found.slice(0, 6));
          setOpen(found.length > 0);
        })
        .catch(() => setOptions([]));
    }, 200);
  }
  async function saveAsItem() {
    const res = await sendJson<{ data: SavedItem }>('POST', 'billing/items', {
      company_id: companyId,
      name: line.description.trim(),
      unit: line.unit,
      unit_price_minor: line.unit_price_minor,
      vat_code: line.vat_code === 'none' ? 'standard' : line.vat_code,
    }).catch(() => undefined);
    if (res) {
      onPatch({ item_id: res.data.id });
      setSaved(true);
    }
  }

  return (
    <div className="relative">
      <textarea
        aria-label="Description"
        value={line.description}
        disabled={!editable}
        rows={1}
        placeholder="What you’re supplying"
        onChange={(e) => {
          onPatch({ description: e.target.value, item_id: null });
          lookUp(e.target.value);
        }}
        onBlur={() => window.setTimeout(() => setOpen(false), 150)}
        className={`${paperInput} field-sizing-content resize-none py-1.5`}
      />
      {open && options.length > 0 ? (
        <ul
          role="listbox"
          aria-label="Saved items"
          className="absolute top-full left-0 z-20 mt-1 w-full overflow-hidden rounded-md border border-border bg-white shadow-lg"
        >
          {options.map((o) => (
            <li key={o.id}>
              <button
                type="button"
                role="option"
                aria-selected={false}
                onMouseDown={(e) => e.preventDefault()}
                onClick={() => {
                  onPatch({
                    description: o.name,
                    item_id: o.id,
                    unit: o.unit,
                    unit_price_minor: o.unit_price_minor,
                    vat_code: o.vat_code,
                    needs_price: false,
                  });
                  setOpen(false);
                }}
                className="flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-sm hover:bg-brand/5"
              >
                <span>{o.name}</span>
                <span className="text-slate-500 tabular-nums">
                  {money(o.unit_price_minor)}
                  {o.unit ? ` / ${o.unit}` : ''}
                </span>
              </button>
            </li>
          ))}
        </ul>
      ) : null}
      {editable &&
      !line.item_id &&
      line.description.trim().length >= 2 &&
      line.unit_price_minor > 0 &&
      !saved ? (
        <button
          type="button"
          onClick={() => void saveAsItem()}
          className="mt-0.5 inline-flex items-center gap-1 text-xs text-text-muted hover:text-brand print:hidden"
        >
          <BookmarkPlus aria-hidden className="h-3 w-3" /> Save as an item
        </button>
      ) : null}
    </div>
  );
}

export function ClientPicker({
  companyId,
  value,
  onPick,
}: {
  companyId: string;
  value: { id: string; name: string } | null;
  onPick: (c: { id: string; name: string } | null) => void | Promise<void>;
}) {
  const [q, setQ] = useState('');
  const [found, setFound] = useState<{ id: string; name: string }[]>([]);
  if (value) {
    return (
      <p className="flex items-center gap-2 print:hidden">
        <Link to={`/clients/${value.id}`} className="text-brand underline">
          {value.name}
        </Link>
        <button
          type="button"
          onClick={() => void onPick(null)}
          className="text-xs text-text-muted underline"
        >
          change
        </button>
      </p>
    );
  }
  return (
    <div className="relative print:hidden">
      <input
        aria-label="Find a client"
        value={q}
        placeholder="Find a client…"
        onChange={async (e) => {
          setQ(e.target.value);
          if (e.target.value.trim().length < 2) {
            setFound([]);
            return;
          }
          const res = await getJson<{ data: { id: string; name: string }[] }>(
            `clients?company_id=${companyId}&q=${encodeURIComponent(e.target.value.trim())}`,
          ).catch(() => ({ data: [] }));
          setFound(res.data.slice(0, 6));
        }}
        className="min-h-9 w-full rounded-md border border-dashed border-slate-300 px-2"
      />
      {found.length > 0 ? (
        <ul className="absolute top-full left-0 z-20 mt-1 w-full overflow-hidden rounded-md border border-border bg-white shadow-lg">
          {found.map((c) => (
            <li key={c.id}>
              <button
                type="button"
                onClick={() => {
                  setFound([]);
                  setQ('');
                  void onPick(c);
                }}
                className="w-full px-3 py-2 text-left text-sm hover:bg-brand/5"
              >
                {c.name}
              </button>
            </li>
          ))}
        </ul>
      ) : null}
    </div>
  );
}
