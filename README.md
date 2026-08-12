# Transactional email text editor — PrestaShop 9 module

Rewrite the wording of PrestaShop's transactional emails **as running text**, in every
language, and regenerate the mail files in one click.

PrestaShop already lets you translate emails — through a list of a few hundred isolated
strings, with nothing telling you which email a string belongs to. You cannot judge a
wording that way. This module groups the strings **per email**, shows them as one editable
document per language, and puts a live preview next to them.

![screen: languages stacked on the left, preview facing them on the right](docs/screenshot.png)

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

## Requirements

- PrestaShop **9.0+**
- PHP **8.1+**

No database table is created, no external dependency, no core override.

## Install

Download the [latest release](../../releases) zip, then *Modules → Upload a module*. Or clone
into `modules/`:

```bash
git clone https://github.com/<your-account>/mailtexteditor.git modules/mailtexteditor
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

## License

**Apache License 2.0 with the [Commons Clause](https://commonsclause.com/)** — see
[LICENSE.md](LICENSE.md).

In plain terms: use it, modify it, deploy it on your shop or your clients' shops, including
commercially. **You may not sell it** — no paid marketplace listing, no reselling it as a
product. Attribution must be preserved.

Note that this makes the project *source available*, not open source in the OSI sense.

Need a commercial licence to redistribute it? Open an issue.
