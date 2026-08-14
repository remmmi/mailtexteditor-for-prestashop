# Changelog

All notable changes to this project are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and the project adheres to [Semantic Versioning](https://semver.org/).

## [1.4.1] — 2026-08-14

### Changed

- Scope stated on the controls themselves: the shop-wide area reads *Sending — all emails*,
  "Lift the suspensions" became **Lift every suspension**, and the per-email checkbox reads
  **Suspend this email only**, followed by the template name. Nothing about reach is left to
  a tooltip.

## [1.4.0] — 2026-08-14

### Changed

- Actions renamed after what they do and to which scope: **Suspend every email** / **Lift the
  suspensions** / **Restore install settings**.
- Two verbs for two mechanisms — this module *suspends*, PrestaShop *disables*. "Unblock all"
  implied every email would go out again, which is untrue for one disabled in PrestaShop
  itself: the module never touches those settings.
- The area is labelled *Sending* and states its scope in place: the first two act on this
  module only, the third also writes into PrestaShop.
- Badge reads "no suspension" or "3 suspended here, out of 41" instead of "all sending", a
  claim the module cannot make.

## [1.3.0] — 2026-08-12

### Added

- A tooltip on every control, and a short line of intent under each area, in English with a
  full French translation — 84 strings, none untranslated.

### Changed

- One **Rebuild the files** button instead of one per language. Saving already rebuilds every
  language (PrestaShop generates per theme and language, never per template), and a full pass
  takes about ten seconds — not enough to make anyone choose. The per-language readout stays:
  it is the diagnosis that matters, not the button.
- The footer now says what saving really does: it rebuilds every language, not just the email
  on screen.

## [1.2.0] — 2026-08-12

### Added

- Mail files bar: one entry per language, with how many files exist, when they were written,
  and a **Rebuild** button.
- Detection of a language that was never generated. PrestaShop ships the catalogues
  translated but writes the files only for languages someone generated, so an untouched
  Italian shop sends English — and nothing in the catalogue reveals it. The bar compares the
  files across languages and flags any set identical to another's.

## [1.1.0] — 2026-08-12

### Added

- Switch to stop an email from being sent, through the `actionEmailSendBefore` hook — it
  covers every template, including those with no native on/off setting.
- Mirror of PrestaShop's own settings for that email (order status `send_email` flags,
  configuration keys), with an explicit warning when they disagree and an opt-in checkbox to
  align them rather than doing it silently.
- Interface rebuilt on PrestaShop 9's own design tokens (`--cdk-*`): IBM Plex Sans, the
  back office greys, and its semantic green/amber/red, with literal fallbacks.
- Status dot on every entry of the email picker: sent, partly sent, never sent.
- Shop-wide actions: block all, unblock all, and restore the sending state recorded at
  install time — native settings included.
- The native sending state is snapshotted on install, before anything is touched, and is
  never overwritten afterwards.

## [1.0.0] — 2026-08-12

### Added

- Back-office screen listing every mail template of the active mail theme,
  customer-facing first, ordered by how many were actually sent.
- Document editing: the body of an email is shown as running text, one segment
  per line, anchored by a `§N` marker — instead of one form field per string.
- Side-by-side layout: languages stacked on the left, live preview facing them.
- Click-to-locate: clicking a sentence in the preview selects the matching
  segment in the editor.
- Subject editing, including the second themed row a subject needs to be
  visible in a real email.
- Shared-segment warning: a string used by several templates is flagged before
  it gets edited.
- Placeholder guard: a save that drops `{variable}`, `[1]…[/1]` or `%s` is
  refused, naming what went missing.
- French translation of the interface.
- Released under GPL-3.0-or-later.
