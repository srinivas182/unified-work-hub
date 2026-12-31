/**
 * Where pop-ups attach: inside the element that carries the theme's colours (ThemeProvider's
 * data-theme wrapper), so lists, calendars and dialogs get the same colours as the page.
 * Attaching to <body> would sit outside it and show through.
 */
export function portalRoot(): HTMLElement {
  return document.querySelector<HTMLElement>('div[data-theme]') ?? document.body;
}
