/** A quiet placeholder while a page's code arrives (usually a few hundred milliseconds). */
export function PageLoading() {
  return (
    <div role="status" aria-label="Loading" className="flex flex-col gap-3 p-1">
      <div className="h-7 w-48 animate-pulse rounded-md bg-border/60" />
      <div className="h-4 w-80 max-w-full animate-pulse rounded-md bg-border/50" />
      <div className="mt-2 h-40 animate-pulse rounded-xl bg-border/40" />
    </div>
  );
}
