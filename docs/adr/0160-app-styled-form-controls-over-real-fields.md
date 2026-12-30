# ADR-0160: App-styled form controls over real browser fields

- Status: Accepted
- Date: 2026-12-30
- Sprint: 56D (tester observations, part 2)

## Context

The tester found that dropdowns, date and time pickers, checkboxes, radio buttons and "are you sure?" questions used the browser's own versions. They ignore the dark theme, look different in every browser and don't match the rest of the app. The web app has about 270 dropdowns, 85 date or time fields, 100 checkboxes and 22 confirm questions across 130 screens.

Replacing every field with a new component would touch every form and every test that uses them. It would also put at risk things the real fields already do well: typing a date, autofill, keyboard use, screen readers, form submission and the phone's own pickers.

## Decision

1. **The field stays a real browser field.** Every `<select>` and every date, date-and-time and time `<input>` keeps its value, name, required check and keyboard behaviour. Pages and tests don't change.
2. **What opens from it is the app's own.** `components/NativeControls` (mounted once) opens an app-styled list or calendar instead of the browser's pop-up. Lists can be filtered by typing when they're long, and work with arrows, Enter and Escape. Calendars start on Monday like the app's calendar, with 24-hour times in five-minute steps or the field's step. Choosing sets the value the way typing would (input and change events), so React and plain forms both see it.
3. **Touch screens keep the phone's pickers**, which are better there. A field can opt out with `data-native`.
4. **Checkboxes and radio buttons are styled in CSS** (`appearance: none`) with the brand colour, focus ring and disabled state. No markup changes.
5. **Confirm questions use `confirmAction()`** (`lib/confirm`), which shows the app's dialog (`ConfirmHost`). The buttons are worded from the question ("Remove", "Yes, cancel it", "Keep it"), focus starts on the safe button, and Escape backs out. When no dialog host is mounted (unit tests), it falls back to `window.confirm`.
6. **Pop-ups attach inside the themed wrapper** (`lib/portalRoot`), so they get the theme's colours in light and dark mode.

## Consequences

- Each control looks the same in every browser and in both themes, and new screens get it with no extra work.
- Accessibility stays with the real field. The pop-ups add listbox, grid and alertdialog roles for mouse and keyboard users.
- The text shown inside a date field still follows the browser's language setting (for example 12/31/2026 in a US-English browser, 31/12/2026 in a South African one). The calendar that opens is the same everywhere.
- Unit tests that use `userEvent.selectOptions` or `window.confirm` keep working unchanged.
