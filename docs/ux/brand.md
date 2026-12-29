# Unified Work Hub brand

How Unified Work Hub looks and sounds on its own pages: the public website, sign-up and platform sign-in, HQ, and the share images. A company's workspace never shows this brand to its clients; it shows the company's own logo, colour and name (see [UX principles](principles.md)).

## Name and tagline

- **Name:** Unified Work Hub. Written in full in headings and the first mention; "the hub" is fine after that. Never "UWH" in anything a customer reads.
- **Tagline:** _Every request. Every company. One hub._
- **Short line for share cards and the app store:** WhatsApp, jobs, approvals, invoices and payroll for South African businesses.

## The mark

A rounded green square holding a **U** that joins three dots. The two white dots are your team and your companies; the amber dot at the bottom is the client the work is for. It reads as "unified" and as people connected, and it stays clear at 16 pixels.

- Source: [`apps/web/public/favicon.svg`](../../apps/web/public/favicon.svg). In the web app use `BrandMark` (`apps/web/src/components/brand/BrandMark.tsx`); server-rendered pages use `SiteRenderer::MARK`.
- App icon: `icon-512.png`. Share image: `og-default.png`.
- Keep clear space of a quarter of the mark's width around it. Don't recolour, stretch, outline, rotate or put it on a busy photo. On light backgrounds it sits as is; on dark navy it sits as is too.
- The name sits to the right of the mark, in bold, at about half the mark's height.

## Colours

| Role                                            | Colour                   | Hex                   |
| ----------------------------------------------- | ------------------------ | --------------------- |
| Brand green (mark, main buttons on the website) | Emerald to teal gradient | `#34D399` → `#0D9488` |
| Ink and dark sections                           | Navy                     | `#071A2F`             |
| The client dot, highlights                      | Amber                    | `#FBBF24`             |
| Supporting                                      | Indigo, sky, rose        | Tailwind 500 steps    |
| Text on light                                   | Slate 900 / 600          | `#0F172A` / `#475569` |

Status colours (good, warning, serious, critical) are reserved for status and always come with an icon and words.

## Type

Inter, falling back to the system font. Headings bold and tight (`tracking-tight`), body regular at 16 pixels or more, numbers in tabular figures.

## Voice

Plain South African English for busy owners: short sentences, "you", everyday words, rand amounts with VAT stated. Say "time target", never "SLA". Claim only what the product does; no invented numbers, customers or quotes.
