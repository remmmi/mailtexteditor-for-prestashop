# Transactional email text editor — PrestaShop 9 module

Rewrite the wording of PrestaShop's transactional emails **as running text**, in every
language, and regenerate the mail files in one click.

PrestaShop already lets you translate emails — through a list of a few hundred isolated
strings, with nothing telling you which email a string belongs to. You cannot judge a
wording that way. This module groups the strings **per email**, shows them as one editable
document per language, and puts a live preview next to them.

## What it does

- **One document per language, not one field per string.** The body of an email is shown as
  running text, one segment per line, each anchored by a `§N` marker.
- **Live preview facing the editor**, rendered with sample data (`Hi Camille Durand,` rather
  than `Hi {firstname} {lastname},`), with a tab per language.
- **Click a sentence in the preview** to select the matching segment in the editor.
- **Subject and body** in the same screen.
- **Shared-segment warning**: `Hi {firstname} {lastname},` is used by more than thirty
  templates — the screen says so before you edit it.
- **Placeholder guard**: a save that drops a `{variable}`, a `[1]…[/1]` pair or a `%s` is
  refused, naming what went missing.
- **Switch an email off**, whatever triggers it, and see what PrestaShop's own settings say
  about it.

## The document format

```
§1 Order confirmation
§2 Hi {firstname} {lastname},
§3 Thank you for shopping on [1]{shop_name}[/1]!
```

The marker is what makes the round trip safe: parsing keys on the **number**, never on the
line position. Blank lines, wrapped sentences and reordering are all harmless. A missing,
duplicated or out-of-range marker aborts the whole save and names the offender, instead of
silently shifting every following segment into the wrong string.

`§` was picked after checking it appears in none of the shipped mail strings, unlike `[1]`,
`{var}` or `%s`, which are all meaningful tokens.

## Languages that were never generated

PrestaShop ships its email catalogues translated, but writes `mails/<iso>/*.html` only for the
languages someone actually generated. An untouched Italian shop therefore sends **English**
wording under an Italian subject — and nothing in the translation catalogue reveals it, since
the translations are there.

The **Mail files** bar shows, per language, how many files exist and when they were written,
and flags any language whose files are byte-identical to another's. A **Rebuild the files** button fixes it — one pass over every
language, about ten seconds.

## Switching an email off

A checkbox stops an email from being sent at all. It works through the
`actionEmailSendBefore` hook, which aborts `Mail::Send` when a module returns false — the only
lever that covers *every* template, since most of them (`order_conf`, `password`,
`in_transit`…) have no native on/off setting.

Next to it, the screen mirrors what PrestaShop's own settings say, because the mapping is
rarely one to one:

- `shipped` is typically sent by **three** order statuses, each with its own `send_email` flag;
- `account` maps to a single key, `PS_CUSTOMER_CREATION_EMAIL`;
- `order_conf` maps to nothing at all.

The picker itself carries a dot per email, answering *will this go out?* — 🟢 sent,
🟠 partly sent (some of its order statuses do, others do not), 🔴 never sent. Red covers both
causes: blocked here, or every native setting that governs it turned off.

A bar at the top carries the shop-wide actions: **Block all**, **Unblock all**, and **Restore
original state**. The last one hands the shop back the sending state recorded **at install
time**, before the module touched anything — native settings included. All three ask for
confirmation, and the bar shows how many emails are currently blocked, plus the date of the
recorded state.

When those settings disagree — one status sending, another not — the screen says so and does
**not** decide for you. Ticking *"Also apply to these native settings"* aligns them all, which
is offered explicitly rather than done silently: flattening three statuses into one checkbox
would erase a distinction the merchant may have made on purpose.

## Requirements

- PrestaShop **9.0+**
- PHP **8.1+**

No database table is created, no external dependency, no core override.

## Install

Download `mailtexteditor-x.y.z.zip` from the [latest release](../../releases), then
*Modules → Upload a module*.

> ⚠️ Use the attached `mailtexteditor-x.y.z.zip`, **not** GitHub's automatic
> "Source code (zip)": the latter unpacks to a folder named after the repository, and
> PrestaShop derives the module class from the folder name — so it would not load.

Or clone it — **note the target folder**: PrestaShop derives the module class from its folder
name, so it must be `mailtexteditor`, not the repository name.

```bash
git clone https://github.com/remmmi/mailtexteditor-for-prestashop.git modules/mailtexteditor
```

Then install it from *Modules*, and open **Design → Email texts**.

## How saving works

1. Texts are written to the translation catalogue (`ps_translation`), which **overrides** the
   shipped XLIFF files — so nothing you edit is lost when PrestaShop is updated.
2. The compiled catalogues are cleared. This is not an optimisation: nothing invalidates them
   when the database changes, since their freshness metadata only tracks XLIFF files.
3. After a redirect, the mail files are regenerated through the
   `GenerateThemeMailTemplatesCommand` CQRS command.

Regeneration happens **after** the redirect on purpose: the translator keeps its catalogue in
memory for the whole request, so regenerating right after writing would rebuild the files from
the wording you just replaced.

## Notes and limits

- **Subjects are not regenerated** — they are resolved when the mail is sent. Two rows are
  written (themed and unthemed), because a subject resolved with the shop theme would never
  see an unthemed row.
- **Order-status emails** (shipped, payment accepted, cancelled…) take the **status name** as
  their subject. The screen says so and points to *Orders → Statuses* instead of offering a
  field that would have no effect.
- The preview renders **saved** texts, not what you are currently typing.
- The preview runs in its own request, by design: PrestaShop's mail renderer is a shared
  service whose transformations are never reset, so rendering and generating within one PHP
  process would write template files polluted with the preview's sample data.

## Releasing (maintainers)

Actions tab → **Release** → *Run workflow* → type the new version (e.g. `1.1.0`).

The workflow bumps `mailtexteditor.php` and `config.xml`, commits, tags, lints the PHP,
builds the installable zip — with `mailtexteditor/` as its root folder — and publishes the
release with the zip attached. Pushing a `v*` tag by hand builds and publishes too, but then
the version in the files must already match the tag: the workflow fails on a mismatch rather
than shipping an inconsistent package.

## License

**GPL-3.0-or-later** — see [LICENSE](LICENSE).

You may use, modify and redistribute this module freely, including in a commercial shop or on
behalf of clients. If you redistribute it, modified or not, you must do so under the same
licence and make the source available — which is what keeps it from being turned into someone
else's paid product.

Copyright © 2024–2026 LCM (Le Coin Montagne). Attribution notices must be preserved.
