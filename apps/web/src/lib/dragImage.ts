import { portalRoot } from './portalRoot';

/**
 * Makes the browser picture a clean, full copy of a card while it's dragged.
 *
 * Left alone, the browser pictures the card where it sits: cut off by its column's edges,
 * and already faded if the card fades on drag. The copy is placed off-screen inside the themed
 * wrapper (so it keeps the theme's colours), pictured, then removed.
 */
export function dragCleanCopy(e: React.DragEvent<HTMLElement>): void {
  const card = e.currentTarget;
  if (typeof e.dataTransfer?.setDragImage !== 'function') return;
  const box = card.getBoundingClientRect();
  const ghost = card.cloneNode(true) as HTMLElement;
  Object.assign(ghost.style, {
    position: 'fixed',
    top: '-10000px',
    left: '0',
    width: `${box.width}px`,
    height: `${box.height}px`,
    margin: '0',
    opacity: '1',
    transform: 'none',
    pointerEvents: 'none',
    boxShadow: '0 12px 28px rgba(0, 0, 0, 0.35)',
  });
  portalRoot().appendChild(ghost);
  e.dataTransfer.setDragImage(ghost, e.clientX - box.left, e.clientY - box.top);
  window.setTimeout(() => ghost.remove(), 0);
}
