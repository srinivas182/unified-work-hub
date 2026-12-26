import { memberCompanies } from '../../lib/permissions';
import { useState } from 'react';
import { ModuleKpis } from '../../components/ModuleKpis';
import { useQueryClient } from '@tanstack/react-query';
import { ListOrdered, Truck } from 'lucide-react';
import { Button, EmptyState } from '../../components/ui';
import { useMe } from '../../lib/api';
import { todayIso, useBoard, type Board, type Stop } from '../../lib/delivery';
import { moduleOn } from '../../lib/modules';
import { sendJson } from '../../lib/quotes';
import { StopCard } from './StopCard';

/**
 * The dispatch board (Sprint 28B): today's stops in a column per driver. Drag a
 * stop onto a driver (or use "Give to" on the card), drag to change the order,
 * and "Route order" puts a driver's day in a sensible order.
 */
export function DispatchPage() {
  const me = useMe();
  const queryClient = useQueryClient();
  const companies = memberCompanies(me.data).filter((c) => moduleOn(me.data, 'delivery', c.id));
  const [companyId, setCompanyId] = useState('');
  const company = companyId || companies[0]?.id || '';
  const [date, setDate] = useState(todayIso());
  const board = useBoard(company, date);
  const [dragging, setDragging] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  async function move(stopId: string, driverId: string | null, index: number) {
    setError(null);
    try {
      const r = await sendJson<{ data: Board }>('POST', `stops/${stopId}/move`, {
        driver_id: driverId,
        index,
      });
      queryClient.setQueryData(['delivery', 'board', company, date], r.data);
    } catch (e) {
      setError((e as { detail?: string }).detail ?? 'That didn’t move. Try again.');
    }
  }
  async function order(driverId: string) {
    const r = await sendJson<{ data: Board }>('POST', 'delivery/runs/order', {
      company_id: company,
      driver_id: driverId,
      date,
    });
    queryClient.setQueryData(['delivery', 'board', company, date], r.data);
  }
  const b = board.data;
  const drivers = b?.drivers ?? [];
  const total = (b?.unassigned.length ?? 0) + drivers.reduce((n, d) => n + d.stops.length, 0);
  const done = drivers.reduce((n, d) => n + d.done, 0);
  const column = (id: string | null, title: string, stops: Stop[], extra?: React.ReactNode) => (
    <section
      key={id ?? 'none'}
      aria-label={title}
      onDragOver={(e) => e.preventDefault()}
      onDrop={(e) => {
        e.preventDefault();
        if (dragging) void move(dragging, id, stops.length);
        setDragging(null);
      }}
      className={`flex w-72 shrink-0 flex-col gap-2 rounded-xl p-2 ${id ? 'bg-background' : 'bg-amber-50'}`}
    >
      <header className="flex items-center gap-2 px-1">
        <h2 className="flex-1 font-semibold">{title}</h2>
        {extra}
      </header>
      {stops.length === 0 ? (
        <p className="rounded-lg border border-dashed border-border p-4 text-center text-xs text-text-muted">
          {id ? 'Drag stops here' : 'Every stop has a driver'}
        </p>
      ) : null}
      <ol className="flex flex-col gap-2">
        {stops.map((s, i) => (
          <li
            key={s.id}
            draggable={s.status !== 'done'}
            onDragStart={() => setDragging(s.id)}
            onDragOver={(e) => e.preventDefault()}
            onDrop={(e) => {
              e.preventDefault();
              e.stopPropagation();
              if (dragging && dragging !== s.id) void move(dragging, id, i);
              setDragging(null);
            }}
            className={`flex flex-col gap-2 rounded-lg border border-border bg-surface p-3 shadow-sm ${s.status === 'done' ? 'opacity-80' : 'cursor-grab'} ${dragging === s.id ? 'ring-2 ring-brand' : ''}`}
          >
            <StopCard stop={s} index={id ? i + 1 : undefined} />
            {s.status !== 'done' ? (
              <label className="flex items-center gap-2 text-xs text-text-muted">
                Give to
                <select
                  aria-label={`Give ${s.kind === 'collect' ? 'collection' : 'delivery'} at ${s.address} to`}
                  value={s.driver_id ?? ''}
                  onChange={(e) => void move(s.id, e.target.value || null, 999)}
                  className="min-h-8 flex-1 rounded border border-border bg-surface px-1 text-xs text-text"
                >
                  <option value="">Nobody yet</option>
                  {drivers.map((d) => (
                    <option key={d.id} value={d.id}>
                      {d.name}
                    </option>
                  ))}
                </select>
              </label>
            ) : null}
          </li>
        ))}
      </ol>
    </section>
  );
  return (
    <div className="flex flex-col gap-4">
      <header className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-bold">
            <Truck aria-hidden className="h-6 w-6 text-brand" /> Dispatch
          </h1>
          <p className="text-sm text-text-muted">
            Drag stops to drivers. Drivers see their run on their phone, also without signal, and
            give proof at each stop.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          {companies.length > 1 ? (
            <select
              aria-label="Company"
              value={company}
              onChange={(e) => setCompanyId(e.target.value)}
              className="min-h-10 rounded-md border border-border bg-surface px-2 text-sm"
            >
              {companies.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.name}
                </option>
              ))}
            </select>
          ) : null}
          <div
            role="group"
            aria-label="Day"
            className="flex rounded-md border border-border bg-surface p-0.5"
          >
            {[
              ['Today', todayIso()],
              ['Tomorrow', todayIso(1)],
            ].map(([label, d]) => (
              <button
                key={label}
                type="button"
                aria-pressed={date === d}
                onClick={() => setDate(d!)}
                className={`min-h-9 rounded px-3 text-sm font-semibold ${date === d ? 'bg-brand text-white' : ''}`}
              >
                {label}
              </button>
            ))}
          </div>
          <input
            type="date"
            aria-label="Choose a day"
            value={date}
            onChange={(e) => setDate(e.target.value || todayIso())}
            className="min-h-10 rounded-md border border-border bg-surface px-2 text-sm"
          />
        </div>
      </header>
      {company ? <ModuleKpis module="delivery" companyId={company} /> : null}
      {total ? (
        <div className="flex flex-wrap gap-2 text-sm">
          <span className="rounded-full bg-surface px-3 py-1 shadow-sm">
            {done} of {total} stops done
          </span>
          {b?.unassigned.length ? (
            <span className="rounded-full bg-amber-100 px-3 py-1 font-semibold text-amber-900">
              {b.unassigned.length} without a driver
            </span>
          ) : null}
        </div>
      ) : null}
      {error ? (
        <p role="alert" className="text-sm font-semibold text-danger">
          {error}
        </p>
      ) : null}
      {board.isLoading ? (
        <p className="text-sm text-text-muted">Loading…</p>
      ) : total === 0 ? (
        <EmptyState
          icon={Truck}
          title="No stops this day"
          message="Add the collection and delivery on a load (open the job). They show up here to give to drivers."
        />
      ) : (
        <div className="-mx-1 flex gap-3 overflow-x-auto px-1 pb-2">
          {column(null, 'Not given to anyone', b?.unassigned ?? [])}
          {drivers.map((d) =>
            column(
              d.id,
              d.name,
              d.stops,
              d.stops.length > 1 ? (
                <Button
                  variant="ghost"
                  className="min-h-8 px-2 text-xs"
                  onClick={() => void order(d.id)}
                  title="Time windows first, same area together, collection before delivery"
                >
                  <ListOrdered aria-hidden className="h-4 w-4" /> Route order
                </Button>
              ) : d.stops.length ? (
                <span className="text-xs text-text-muted">
                  {d.done}/{d.stops.length}
                </span>
              ) : null,
            ),
          )}
        </div>
      )}
    </div>
  );
}
