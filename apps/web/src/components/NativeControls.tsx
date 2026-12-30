import { Check, ChevronLeft, ChevronRight, Search } from 'lucide-react';
import { useCallback, useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { portalRoot } from '../lib/portalRoot';
import { setFieldValue } from '../lib/setFieldValue';

/**
 * App-styled pop-ups for the browser's own dropdowns and date pickers (ADR-0160).
 *
 * Every <select> and date or time <input> in the app stays a real form field: it keeps its
 * value, name, required check, keyboard typing, autofill and screen-reader support, and the
 * pages and tests that use it don't change. What changes is the list or calendar that opens
 * from it: instead of the browser's grey pop-up, which ignores the theme and looks different
 * in every browser, this opens one in the app's own style. Choosing sets the field's value the
 * way typing would, so React and plain forms both see the change.
 *
 * On touch screens the phone's own pickers are better (big wheels, the system keyboard), so
 * nothing is replaced there. A field can opt out with data-native.
 */

type DateKind = 'date' | 'datetime-local' | 'time';
type Target =
  | { kind: 'select'; el: HTMLSelectElement }
  | { kind: 'date'; el: HTMLInputElement; type: DateKind; keyboard?: boolean };

const DATE_TYPES: readonly string[] = ['date', 'datetime-local', 'time'];

function finePointer(): boolean {
  return typeof window.matchMedia !== 'function' || window.matchMedia('(pointer: fine)').matches;
}

function selectTarget(node: EventTarget | null): HTMLSelectElement | null {
  const el = node instanceof Element ? node.closest('select') : null;
  if (!el || el.multiple || el.size > 1 || el.disabled || el.hasAttribute('data-native'))
    return null;
  return el;
}

function dateTarget(node: EventTarget | null): HTMLInputElement | null {
  if (!(node instanceof HTMLInputElement)) return null;
  if (!DATE_TYPES.includes(node.type) || node.disabled || node.readOnly) return null;
  if (node.hasAttribute('data-native')) return null;
  return node;
}

export function NativeControls() {
  const [target, setTarget] = useState<Target | null>(null);
  const targetRef = useRef<Target | null>(null);
  useLayoutEffect(() => {
    targetRef.current = target;
  }, [target]);

  const close = useCallback((refocus: boolean) => {
    const t = targetRef.current;
    setTarget(null);
    if (refocus) t?.el.focus({ preventScroll: true });
  }, []);

  useEffect(() => {
    function open(t: Target) {
      if (targetRef.current?.el === t.el) return;
      setTarget(t);
    }
    function onMouseDown(e: MouseEvent) {
      if (e.button !== 0 || !finePointer()) return;
      const select = selectTarget(e.target);
      if (select) {
        e.preventDefault(); // no browser list
        select.focus({ preventScroll: true });
        if (targetRef.current?.el === select) close(false);
        else open({ kind: 'select', el: select });
        return;
      }
      const input = dateTarget(e.target);
      if (input) open({ kind: 'date', el: input, type: input.type as DateKind });
    }
    function onClick(e: MouseEvent) {
      // Firefox opens its own picker on click; the app's is already open.
      if (finePointer() && dateTarget(e.target)) e.preventDefault();
    }
    function onKeyDown(e: KeyboardEvent) {
      if (!finePointer() || e.ctrlKey || e.metaKey) return;
      const select = selectTarget(e.target);
      if (select && [' ', 'Enter', 'ArrowDown', 'ArrowUp', 'F4'].includes(e.key)) {
        if (targetRef.current?.el === select) return;
        e.preventDefault();
        open({ kind: 'select', el: select });
        return;
      }
      const input = dateTarget(e.target);
      if (input && (e.key === 'F4' || (e.altKey && e.key === 'ArrowDown'))) {
        e.preventDefault();
        open({ kind: 'date', el: input, type: input.type as DateKind, keyboard: true });
      }
    }
    document.addEventListener('mousedown', onMouseDown, true);
    document.addEventListener('click', onClick, true);
    document.addEventListener('keydown', onKeyDown, true);
    return () => {
      document.removeEventListener('mousedown', onMouseDown, true);
      document.removeEventListener('click', onClick, true);
      document.removeEventListener('keydown', onKeyDown, true);
    };
  }, [close]);

  if (!target) return null;
  return createPortal(
    <Popover target={target} onClose={close}>
      {target.kind === 'select' ? (
        <SelectList el={target.el} onClose={close} />
      ) : (
        <DatePicker
          el={target.el}
          type={target.type}
          keyboard={target.keyboard === true}
          onClose={close}
        />
      )}
    </Popover>,
    portalRoot(),
  );
}

/** Sits under the field (or above it when there's no room), follows it on scroll, closes on a click elsewhere. */
function Popover({
  target,
  onClose,
  children,
}: {
  target: Target;
  onClose: (refocus: boolean) => void;
  children: React.ReactNode;
}) {
  const ref = useRef<HTMLDivElement>(null);
  const [pos, setPos] = useState<{ top: number; left: number; minWidth: number } | null>(null);

  const place = useCallback(() => {
    const el = target.el;
    if (!el.isConnected) {
      onClose(false);
      return;
    }
    const r = el.getBoundingClientRect();
    const box = ref.current;
    const h = box?.offsetHeight ?? 300;
    const w = box?.offsetWidth ?? r.width;
    const below = window.innerHeight - r.bottom;
    const top = below < h + 8 && r.top > below ? Math.max(8, r.top - h - 4) : r.bottom + 4;
    const left = Math.max(8, Math.min(r.left, window.innerWidth - w - 8));
    setPos({ top, left, minWidth: r.width });
  }, [target, onClose]);

  useLayoutEffect(() => {
    place();
  }, [place]);

  useEffect(() => {
    function onDown(e: MouseEvent) {
      const n = e.target as Node;
      if (ref.current?.contains(n) || target.el.contains(n)) return;
      onClose(false);
    }
    function onScroll(e: Event) {
      if (ref.current?.contains(e.target as Node)) return;
      place();
    }
    document.addEventListener('mousedown', onDown, true);
    window.addEventListener('scroll', onScroll, true);
    window.addEventListener('resize', place);
    return () => {
      document.removeEventListener('mousedown', onDown, true);
      window.removeEventListener('scroll', onScroll, true);
      window.removeEventListener('resize', place);
    };
  }, [target, onClose, place]);

  return (
    <div
      ref={ref}
      data-uwh-popover=""
      style={{
        position: 'fixed',
        top: pos?.top ?? -9999,
        left: pos?.left ?? -9999,
        minWidth: target.kind === 'select' ? pos?.minWidth : undefined,
      }}
      className="uwh-pop z-[60] rounded-lg border border-border bg-surface text-text shadow-xl"
    >
      {children}
    </div>
  );
}

interface Opt {
  value: string;
  label: string;
  disabled: boolean;
  group?: string;
}

function readOptions(el: HTMLSelectElement): Opt[] {
  return Array.from(el.options).map((o) => {
    const group =
      o.parentElement instanceof HTMLOptGroupElement ? o.parentElement.label : undefined;
    return {
      value: o.value,
      label: o.label || o.text,
      disabled: o.disabled || (o.parentElement as HTMLOptGroupElement | null)?.disabled === true,
      ...(group ? { group } : {}),
    };
  });
}

/** The list that opens from a dropdown: type to filter when it's long, arrows and Enter to choose. */
function SelectList({
  el,
  onClose,
}: {
  el: HTMLSelectElement;
  onClose: (refocus: boolean) => void;
}) {
  const options = useMemo(() => readOptions(el), [el]);
  const [query, setQuery] = useState('');
  const searchable = options.length > 8;
  const shown = useMemo(() => {
    const q = query.trim().toLowerCase();
    return q ? options.filter((o) => o.label.toLowerCase().includes(q)) : options;
  }, [options, query]);
  const [active, setActive] = useState(() =>
    Math.max(
      0,
      options.findIndex((o) => o.value === el.value),
    ),
  );
  const listRef = useRef<HTMLUListElement>(null);
  const searchRef = useRef<HTMLInputElement>(null);
  const typed = useRef({ text: '', at: 0 });

  useEffect(() => {
    (searchable ? searchRef.current : listRef.current)?.focus({ preventScroll: true });
  }, [searchable]);
  useEffect(() => {
    listRef.current
      ?.querySelector<HTMLElement>(`[data-index="${active}"]`)
      ?.scrollIntoView?.({ block: 'nearest' });
  }, [active, shown]);

  function choose(o: Opt | undefined) {
    if (!o || o.disabled) return;
    if (o.value !== el.value) setFieldValue(el, o.value);
    onClose(true);
  }
  function step(from: number, by: number): number {
    for (let i = from + by; i >= 0 && i < shown.length; i += by) if (!shown[i]?.disabled) return i;
    return from;
  }
  function onKeyDown(e: React.KeyboardEvent) {
    if (e.key === 'ArrowDown') setActive((a) => step(Math.min(a, shown.length - 1), 1));
    else if (e.key === 'ArrowUp') setActive((a) => step(Math.min(a, shown.length), -1));
    else if (e.key === 'Home') setActive(step(-1, 1));
    else if (e.key === 'End') setActive(step(shown.length, -1));
    else if (e.key === 'Enter') choose(shown[active]);
    else if (e.key === 'Escape') onClose(true);
    else if (e.key === 'Tab') {
      onClose(false);
      return;
    } else if (!searchable && e.key.length === 1 && !e.altKey) {
      const now = Date.now();
      typed.current = {
        text: (now - typed.current.at < 700 ? typed.current.text : '') + e.key.toLowerCase(),
        at: now,
      };
      const i = shown.findIndex(
        (o) => !o.disabled && o.label.toLowerCase().startsWith(typed.current.text),
      );
      if (i > -1) setActive(i);
    } else return;
    e.preventDefault();
  }

  const listId = `uwh-list-${el.name || 'field'}`;
  return (
    <div className="flex max-w-md flex-col" onKeyDown={onKeyDown}>
      {searchable ? (
        <div className="flex items-center gap-2 border-b border-border px-2.5 py-2">
          <Search aria-hidden className="h-4 w-4 shrink-0 text-text-muted" />
          <input
            ref={searchRef}
            value={query}
            onChange={(e) => {
              setQuery(e.target.value);
              setActive(0);
            }}
            placeholder="Type to find"
            aria-label="Find in the list"
            aria-controls={listId}
            aria-activedescendant={shown[active] ? `${listId}-${active}` : undefined}
            className="min-w-0 flex-1 bg-transparent text-sm outline-none placeholder:text-text-muted"
            data-native=""
          />
        </div>
      ) : null}
      <ul
        ref={listRef}
        id={listId}
        role="listbox"
        tabIndex={-1}
        // The highlighted row shows where you are; no ring around the whole list.
        style={{ outline: 'none' }}
        aria-label={el.labels?.[0]?.textContent?.trim() || 'Choose'}
        aria-activedescendant={shown[active] ? `${listId}-${active}` : undefined}
        className="max-h-72 overflow-y-auto overscroll-contain p-1 outline-none"
      >
        {shown.length === 0 ? (
          <li className="px-3 py-2 text-sm text-text-muted">Nothing matches “{query}”.</li>
        ) : null}
        {shown.map((o, i) => {
          const heading = o.group && o.group !== shown[i - 1]?.group ? o.group : null;
          const selected = o.value === el.value;
          return (
            <li key={`${o.group ?? ''}:${o.value}:${i}`} role="presentation">
              {heading ? (
                <div className="px-2.5 pt-2 pb-1 text-[11px] font-semibold tracking-wide text-text-muted uppercase">
                  {heading}
                </div>
              ) : null}
              <div
                id={`${listId}-${i}`}
                role="option"
                data-index={i}
                aria-selected={selected}
                aria-disabled={o.disabled || undefined}
                onMouseEnter={() => !o.disabled && setActive(i)}
                onMouseDown={(e) => e.preventDefault()}
                onClick={() => choose(o)}
                className={`flex cursor-pointer items-center gap-2 rounded-md px-2.5 py-2 text-sm ${
                  o.disabled ? 'cursor-not-allowed opacity-45' : ''
                } ${i === active && !o.disabled ? 'bg-brand/10' : ''} ${selected ? 'font-semibold' : ''} ${
                  o.value === '' ? 'text-text-muted' : ''
                }`}
              >
                <span className="min-w-0 flex-1 truncate">{o.label || ' '}</span>
                {selected ? <Check aria-hidden className="h-4 w-4 shrink-0 text-brand" /> : null}
              </div>
            </li>
          );
        })}
      </ul>
    </div>
  );
}

// --- dates ---

const MONTHS = [
  'January',
  'February',
  'March',
  'April',
  'May',
  'June',
  'July',
  'August',
  'September',
  'October',
  'November',
  'December',
];
const DAYS = ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'];

const pad = (n: number) => String(n).padStart(2, '0');
const ymd = (d: Date) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;

function parse(value: string, type: DateKind): { date: string | null; time: string | null } {
  if (type === 'time')
    return { date: null, time: /^\d{2}:\d{2}/.test(value) ? value.slice(0, 5) : null };
  const date = /^\d{4}-\d{2}-\d{2}/.test(value) ? value.slice(0, 10) : null;
  const time = type === 'datetime-local' && /T\d{2}:\d{2}/.test(value) ? value.slice(11, 16) : null;
  return { date, time };
}

/** A calendar, with hours and minutes beside it for date-and-time fields. */
function DatePicker({
  el,
  type,
  keyboard,
  onClose,
}: {
  el: HTMLInputElement;
  type: DateKind;
  /** Opened from the keyboard: move into the calendar. From a click, stay in the field so typing works. */
  keyboard: boolean;
  onClose: (refocus: boolean) => void;
}) {
  const [value, setValue] = useState(() => parse(el.value, type));
  const [today] = useState(() => ymd(new Date()));
  const start = value.date ?? (el.min && el.min.slice(0, 10) > today ? el.min.slice(0, 10) : today);
  const [view, setView] = useState(() => ({
    y: Number(start.slice(0, 4)),
    m: Number(start.slice(5, 7)) - 1,
  }));
  const [focusDay, setFocusDay] = useState(start);
  const gridRef = useRef<HTMLDivElement>(null);
  const hasDate = type !== 'time';
  const hasTime = type !== 'date';
  const min = el.min ? el.min.slice(0, 10) : '';
  const max = el.max ? el.max.slice(0, 10) : '';

  // Keep in step when someone types into the field while the calendar is open.
  useEffect(() => {
    const sync = () => setValue(parse(el.value, type));
    el.addEventListener('input', sync);
    return () => el.removeEventListener('input', sync);
  }, [el, type]);

  useEffect(() => {
    if (keyboard && hasDate)
      gridRef.current
        ?.querySelector<HTMLElement>('[data-focus="true"]')
        ?.focus({ preventScroll: true });
    // Focus only on open; afterwards arrows move it.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  function commit(next: { date: string | null; time: string | null }) {
    setValue(next);
    let out = '';
    if (type === 'date') out = next.date ?? '';
    else if (type === 'time') out = next.time ?? '';
    else if (next.date) out = `${next.date}T${next.time ?? '09:00'}`;
    if (out !== el.value) setFieldValue(el, out);
  }

  function pickDay(d: string) {
    if ((min && d < min) || (max && d > max)) return;
    commit({ date: d, time: value.time ?? (hasTime ? '09:00' : null) });
    if (type === 'date') onClose(true);
  }

  // The six weeks shown, Monday first like the rest of the app's calendars.
  const days = useMemo(() => {
    const first = new Date(view.y, view.m, 1);
    const back = (first.getDay() + 6) % 7;
    return Array.from({ length: 42 }, (_, i) => new Date(view.y, view.m, 1 - back + i));
  }, [view]);

  function moveFocus(byDays: number) {
    const d = new Date(`${focusDay}T12:00:00`);
    d.setDate(d.getDate() + byDays);
    const next = ymd(d);
    setFocusDay(next);
    setView({ y: d.getFullYear(), m: d.getMonth() });
    requestAnimationFrame(() =>
      gridRef.current
        ?.querySelector<HTMLElement>(`[data-day="${next}"]`)
        ?.focus({ preventScroll: true }),
    );
  }
  function onGridKey(e: React.KeyboardEvent) {
    const moves: Record<string, number> = {
      ArrowLeft: -1,
      ArrowRight: 1,
      ArrowUp: -7,
      ArrowDown: 7,
      PageUp: -30,
      PageDown: 30,
    };
    if (e.key in moves) {
      e.preventDefault();
      moveFocus(moves[e.key] ?? 0);
    }
  }
  function onKeyDown(e: React.KeyboardEvent) {
    if (e.key === 'Escape') {
      e.preventDefault();
      onClose(true);
    }
  }
  function shiftMonth(by: number) {
    setView((v) => {
      const d = new Date(v.y, v.m + by, 1);
      return { y: d.getFullYear(), m: d.getMonth() };
    });
  }

  return (
    <div
      role="dialog"
      aria-label={hasDate ? 'Choose a date' : 'Choose a time'}
      className="flex flex-col"
      onKeyDown={onKeyDown}
    >
      <div className="flex">
        {hasDate ? (
          <div className="w-72 p-3">
            <div className="mb-2 flex items-center justify-between">
              <button
                type="button"
                aria-label="Previous month"
                onClick={() => shiftMonth(-1)}
                className="grid h-8 w-8 place-items-center rounded-md hover:bg-background"
              >
                <ChevronLeft aria-hidden className="h-4 w-4" />
              </button>
              <div className="flex items-center gap-1 text-sm font-semibold" aria-live="polite">
                <span>{MONTHS[view.m]}</span>
                <input
                  type="number"
                  aria-label="Year"
                  value={view.y}
                  onChange={(e) => {
                    const y = Number(e.target.value);
                    if (y > 1900 && y < 2200) setView((v) => ({ ...v, y }));
                  }}
                  className="w-16 rounded-md border border-transparent bg-transparent px-1 text-sm font-semibold hover:border-border focus:border-border focus:outline-none"
                  data-native=""
                />
              </div>
              <button
                type="button"
                aria-label="Next month"
                onClick={() => shiftMonth(1)}
                className="grid h-8 w-8 place-items-center rounded-md hover:bg-background"
              >
                <ChevronRight aria-hidden className="h-4 w-4" />
              </button>
            </div>
            <div className="grid grid-cols-7 text-center text-[11px] font-semibold text-text-muted">
              {DAYS.map((d) => (
                <span key={d} className="py-1">
                  {d}
                </span>
              ))}
            </div>
            <div
              ref={gridRef}
              role="grid"
              className="grid grid-cols-7 gap-0.5"
              onKeyDown={onGridKey}
            >
              {days.map((d) => {
                const key = ymd(d);
                const inMonth = d.getMonth() === view.m;
                const selected = key === value.date;
                const off = (min !== '' && key < min) || (max !== '' && key > max);
                return (
                  <button
                    key={key}
                    type="button"
                    role="gridcell"
                    data-day={key}
                    data-focus={key === focusDay}
                    tabIndex={key === focusDay ? 0 : -1}
                    disabled={off}
                    aria-selected={selected}
                    aria-label={d.toLocaleDateString('en-ZA', {
                      weekday: 'long',
                      day: 'numeric',
                      month: 'long',
                      year: 'numeric',
                    })}
                    onClick={() => {
                      setFocusDay(key);
                      pickDay(key);
                    }}
                    className={`h-8 rounded-md text-sm tabular-nums transition-colors focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-30 ${
                      selected
                        ? 'bg-brand font-semibold text-brand-contrast'
                        : key === today
                          ? 'font-semibold text-brand ring-1 ring-brand/40 ring-inset hover:bg-brand/10'
                          : inMonth
                            ? 'hover:bg-background'
                            : 'opacity-40 hover:bg-background'
                    }`}
                  >
                    {d.getDate()}
                  </button>
                );
              })}
            </div>
          </div>
        ) : null}
        {hasTime ? (
          <TimeColumns
            el={el}
            time={value.time}
            onPick={(time) =>
              commit({ date: value.date ?? (hasDate ? focusDay || today : null), time })
            }
            bordered={hasDate}
          />
        ) : null}
      </div>
      <div className="flex items-center justify-between gap-2 border-t border-border px-3 py-2">
        <div className="flex gap-1">
          {!el.required ? (
            <button
              type="button"
              onClick={() => {
                commit({ date: null, time: null });
                onClose(true);
              }}
              className="rounded-md px-2 py-1 text-xs font-semibold text-text-muted hover:bg-background"
            >
              Clear
            </button>
          ) : null}
          <button
            type="button"
            onClick={() => {
              const now = new Date();
              const time = hasTime
                ? `${pad(now.getHours())}:${pad((Math.ceil(now.getMinutes() / 5) * 5) % 60)}`
                : null;
              if (hasDate) setView({ y: now.getFullYear(), m: now.getMonth() });
              setFocusDay(today);
              commit({
                date: hasDate ? today : null,
                time: type === 'datetime-local' ? (value.time ?? time) : time,
              });
              if (type === 'date') onClose(true);
            }}
            className="rounded-md px-2 py-1 text-xs font-semibold text-brand hover:bg-brand/10"
          >
            {type === 'time' ? 'Now' : 'Today'}
          </button>
        </div>
        {hasTime ? (
          <button
            type="button"
            onClick={() => onClose(true)}
            className="min-h-8 rounded-md bg-brand px-3 text-xs font-semibold text-brand-contrast hover:brightness-110"
          >
            Done
          </button>
        ) : null}
      </div>
    </div>
  );
}

/** Hours (24-hour, as South Africa writes them) and minutes in the field's step, 5 by default. */
function TimeColumns({
  el,
  time,
  onPick,
  bordered,
}: {
  el: HTMLInputElement;
  time: string | null;
  onPick: (time: string) => void;
  bordered: boolean;
}) {
  const stepSeconds = Number(el.step);
  const every =
    stepSeconds >= 60 && stepSeconds % 60 === 0 ? Math.max(1, Math.round(stepSeconds / 60)) : 5;
  const [h, m] = time ? time.split(':').map(Number) : [null, null];
  const minutes = Array.from({ length: Math.ceil(60 / every) }, (_, i) => i * every).filter(
    (x) => x < 60,
  );
  if (m !== null && m !== undefined && !minutes.includes(m)) minutes.push(m);
  minutes.sort((a, b) => a - b);
  const hoursRef = useRef<HTMLDivElement>(null);
  const minsRef = useRef<HTMLDivElement>(null);
  useEffect(() => {
    for (const r of [hoursRef, minsRef])
      r.current
        ?.querySelector<HTMLElement>('[aria-selected="true"]')
        ?.scrollIntoView?.({ block: 'center' });
  }, []);
  const hh = h ?? 9;
  const mm = m ?? 0;
  const col = 'flex h-64 w-14 flex-col gap-0.5 overflow-y-auto overscroll-contain p-1';
  const cell = (on: boolean) =>
    `shrink-0 rounded-md py-1.5 text-center text-sm tabular-nums focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none ${
      on ? 'bg-brand font-semibold text-brand-contrast' : 'hover:bg-background'
    }`;
  return (
    <div className={`flex flex-col ${bordered ? 'border-l border-border' : ''}`}>
      <div className="grid grid-cols-2 border-b border-border text-center text-[11px] font-semibold text-text-muted">
        <span className="py-2">Hour</span>
        <span className="py-2">Min</span>
      </div>
      <div className="flex">
        <div ref={hoursRef} role="listbox" aria-label="Hour" className={col}>
          {Array.from({ length: 24 }, (_, x) => (
            <button
              key={x}
              type="button"
              role="option"
              aria-selected={h === x}
              onClick={() => onPick(`${pad(x)}:${pad(mm)}`)}
              className={cell(h === x)}
            >
              {pad(x)}
            </button>
          ))}
        </div>
        <div
          ref={minsRef}
          role="listbox"
          aria-label="Minute"
          className={`${col} border-l border-border`}
        >
          {minutes.map((x) => (
            <button
              key={x}
              type="button"
              role="option"
              aria-selected={m === x}
              onClick={() => onPick(`${pad(hh)}:${pad(x)}`)}
              className={cell(m === x)}
            >
              {pad(x)}
            </button>
          ))}
        </div>
      </div>
    </div>
  );
}
