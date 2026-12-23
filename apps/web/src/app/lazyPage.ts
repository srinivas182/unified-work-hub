import { createElement, lazy, Suspense, type ComponentType } from 'react';
import { PageLoading } from './PageLoading';

const RELOADED = 'uwh-chunk-reload';

/**
 * Loads a page's code only when someone opens it (Sprint 26D), so the first
 * screen downloads a fraction of the app. If a deploy replaced the page's
 * file while the tab was open, the page reloads once to fetch the new one.
 */
export function lazyPage<K extends string>(
  load: () => Promise<Record<K, ComponentType<object>>>,
  name: K,
): ComponentType<object> & { preload: () => void } {
  let loading: Promise<Record<K, ComponentType<object>>> | null = null;
  const once = () => (loading ??= load());
  const Lazy = lazy<ComponentType<object>>(async () => {
    try {
      const m = await once();
      try {
        sessionStorage.removeItem(RELOADED);
      } catch {
        /* private mode */
      }
      return { default: m[name] };
    } catch (e) {
      let reloaded = true;
      try {
        reloaded = sessionStorage.getItem(RELOADED) === '1';
        sessionStorage.setItem(RELOADED, '1');
      } catch {
        /* private mode */
      }
      loading = null;
      if (!reloaded) window.location.reload();
      throw e;
    }
  });
  function Page(props: object) {
    return createElement(
      Suspense,
      { fallback: createElement(PageLoading) },
      createElement(Lazy, props),
    );
  }
  Page.displayName = `Lazy(${name})`;
  // Start fetching the page's code early (e.g. while sign-in is checked); errors surface on render.
  Page.preload = () => void once().catch(() => undefined);
  return Page;
}
