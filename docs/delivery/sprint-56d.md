# Sprint 56D: tester observations, part 2 (30 December 2026)

Dushyanth's second list of 12 points. Each one was reproduced in dark mode, fixed, and checked again in a browser on the local stack (light and dark), then covered by a test.

| #   | Observation                                   | What was wrong                                                                             | Fix                                                                                                   |
| --- | --------------------------------------------- | ------------------------------------------------------------------------------------------ | ----------------------------------------------------------------------------------------------------- |
| 1   | Date and time picker                          | The browser's own picker                                                                   | App-styled calendar with hour and minute columns (ADR-0160)                                           |
| 2   | Gap on the Inbox page                         | The full-height grid shared spare height between rows                                      | The numbers row takes only its own height                                                             |
| 3   | "Fix: on time" badge didn't change            | A ticket moved back from Fixed kept its stopped fix clock; the board waited for the server | The fix clock carries on from the time used; the board updates the badge the moment a card is dropped |
| 4   | Radio buttons, checkboxes, validation bubbles | Browser defaults                                                                           | Styled controls; the app's own messages under fields (ADR-0160, FieldHints)                           |
| 5   | Blank event on 31 December                    | Light tint with light text in dark mode (fixed in #181, before this list was tested)       | Checked again: title readable                                                                         |
| 6   | Client-side checks                            | Email and cell numbers were only checked by the server                                     | Checked before sending, message under each field, cleared as soon as it's fixed                       |
| 7   | No message for the 422 on New client          | The server named "phones.0", which matched no field; the message was Laravel's default     | "phones.0" shows on the Cell numbers field; plain messages naming the wrong entry                     |
| 8   | Timer stuck on 0:00                           | Counted whole minutes, refreshed every 15 seconds                                          | A stopwatch that ticks every second (0:42, 12:05, 1:02:05)                                            |
| 9   | Native dropdowns                              | The browser's own list                                                                     | App-styled list, filterable when long (ADR-0160)                                                      |
| 10  | Browser confirm box                           | `window.confirm`                                                                           | The app's dialog with plain buttons (ADR-0160)                                                        |
| 11  | Stock set-up card wasted space                | A two-step card stayed big with one step left; pale box in dark mode                       | One line with the last step once places exist                                                         |
| 12  | Unreadable maintenance card                   | Light tint in dark mode (fixed in #181)                                                    | Checked again: dark tint, readable text                                                               |

Also fixed: a mistyped company id on the service desk board gave a server error; it now gets a 422 (the module switch check only looks up real ids). Client email addresses must have a domain with a dot, the same rule as the web app's check.

Retest of part 1:

- Point 8 (HQ partners): the empty form says what to fill in under each field, in plain words, before anything is sent.
- Point 10 (weekly check-ins): the Notes box was outlined but no words appeared, because the form helper took any outlined field as already showing its message. It now looks for the message text with the field (label, description or the element after it) and otherwise says it by the button.
- Point 11 (packages): key and name are checked before sending, with plain messages under the fields and the same key rule as the server.
