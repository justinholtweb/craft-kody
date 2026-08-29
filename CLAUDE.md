# Kody — Craft CMS 5 Plugin

## Project Overview

Kody is the code editor field Craft 5 does not have. `luwes/craft3-codemirror` was the last one and
stopped in August 2022; an ecosystem search for a Craft 5 replacement returns nothing.

Distributed as `justinholtweb/craft-kody`. **Free — no editions, no licensing code.**

Three parts, and they are inseparable in practice:

1. **The field** — Monaco in the control panel.
2. **The snippet library** — code that belongs to the site rather than to an entry.
3. **Server-side highlighting** — code on a page without a highlighter in the browser.

## Tech Stack

- **PHP 8.2+**, **Craft CMS 5.3+**, Yii2, Twig
- One runtime dependency: `nystudio107/craft-code-editor`, a yii2-extension (not a plugin) that
  bundles Monaco and provides Twig/Craft API autocomplete. It ships an **input**, not a field type
  — that gap is the whole reason Kody exists.
- No build step. The front-end CSS and the one JavaScript file are hand-written and shipped as-is.
- No outbound HTTP anywhere.

## Architecture

### Namespace & package

- Namespace: `justinholtweb\kody`
- Package: `justinholtweb/craft-kody`
- Handle: `kody`

### What we build on, and what we add

The CodeEditor library gives us `makeMonacoEditor(elementId, fieldType, monacoOptions,
codeEditorOptions, endpointUrl)` and a Twig macro that calls it. Kody's `_field/input.twig` renders
a textarea, calls that macro, and adds a language `<select>` wired to
`window.setMonacoEditorLanguage`.

The `fieldType` string is load-bearing. The library caches autocompletes per field type *and* fires
its registration event with it, so Kody passes `Kody:<languageId>` and
`Plugin::registerAutocompleteScoping()` empties `$event->types` for anything that is not
`Kody:twig`. Without that, every CSS field would fetch and render the whole Craft API completion
list.

**Known limit:** the library only wires up autocomplete when the editor's *initial* language is
Twig. Switching a field to Twig after load gets Monaco's colours but no Craft completions until the
page is reloaded. Fixing it would mean reaching into the library's bundle.

### The highlighter

`highlight/Tokenizer.php` is an ordered-rule matcher, close to Prism's model. The one property that
makes grammars readable: **a rule only ever sees the parts of the stream that are still plain
text.** Put comments and strings first and everything after them can be written as if the source
contained neither — the `#` in `url("#fff")` is not a comment because the string rule already took
it.

`highlight/Grammars.php` holds the hand-written grammars. `highlight/GenericGrammar.php` builds one
from a keyword list, which is what the other ~20 languages get: honestly worse than a real grammar,
enormously better than a wall of one colour, and one line per language.

`services/Highlighter.php` caches by content hash. `CACHE_VERSION` **must** be bumped whenever a
grammar or the emitted markup changes, or existing installs keep serving the old HTML.

### Why line markup is the shape it is

`.k-l` is **inline**, and the newlines between lines are real text nodes. That keeps `textContent`
byte-identical to the source — which is what the copy button reads and what a screen reader walks.
Line numbers are `::before` counters, so they are never part of the selection.

The cost: a highlighted line is a band around its text rather than the full width of the block,
because a full-width band needs `display: block`, and block-level lines with no literal newlines
give `textContent` back as `abc` with the line breaks gone. Copy fidelity won. The left border and
the tinted gutter number are what make the band read as a whole line anyway.

### Storage

`CodeField::dbType()` returns `['code' => TEXT, 'language' => STRING]`. Craft gives each key of an
associative field value its own functional index, so the language can be queried and sorted without
a `LIKE` over JSON-escaped text.

Snippets are elements with one table, `kody_snippets`, cascading off `elements`. They are **not
localised** on purpose — see the README.

## Traps found while building this

- **`*/` inside a docblock ends the docblock.** A regex example in `Tokenizer`'s class comment
  closed the comment early and turned the rest of the file into a parse error. Any docblock that
  shows a pattern has to avoid the sequence.
- **`~` inside a character class ends a `~`-delimited pattern.** Six grammars had operator classes
  like `[+\-*/%=<>!&|^~?:]`, and PCRE reported it as `Unknown modifier '?'`, which points at the
  wrong end of the pattern entirely. Markdown's `~~~` fence had the same problem. Escape it as
  `\~`, and be suspicious of any "unknown modifier" error naming a character that is obviously part
  of the pattern.
- **`htmlspecialchars(..., double_encode: false)` corrupts source.** Code that literally reads
  `&amp;` has to *display* as `&amp;`; decoding it once on the way out shows the reader `&` and
  quietly changes the code being shown. Double-encoding stays on.
- **Selecting a column into a read-only property throws on every load.** `SnippetQuery` selected
  `kody_snippets.code`, `Snippet::getCode()` exists with no setter, and Yii's `__set` raises
  "Setting read-only property" — so *every* snippet load through the query failed. It hid for a
  while because `Snippets::save()` memoises by handle, so the paths under test never hit the query.
  The column is aliased to `codeText` now.
- **Craft strips `field:` in `Element::addError()`.** Adding to `"field:$handle"` is the right
  convention and matches Craft's own, but the error reads back under the bare handle. A test
  asserting `hasErrors('field:x')` fails against working validation.
- **A reference tag with no property falls back to the element's URL.** Craft's
  `_getRefTokenReplacement()` uses `$element->getUrl()` when the tag names no property, and a
  URI-less element has none — so `{kody:handle}` resolved to an empty string. The tag that works is
  `{kody:handle:render}`, matching `[[project_craft_legs]]`, and `Snippet::getRender()` is the
  property it reaches.
- **`a ? b : c ?: d` is a fatal in PHP 8**, not a warning. `preg_split(...) ?: []` inside a ternary
  arm needs its own parentheses.
- **A `<form>` in the CP details pane is nested inside the page form.** Illegal HTML, and it breaks
  the outer form's submission. The snippet delete button posts through
  `Craft.sendActionRequest` instead.
- **A toggled settings block cannot reuse an `id` or `name`.** Two `language` selects — one per
  branch of a `toggle` — post twice and the second wins regardless of which branch is visible.
- **Monaco is created against the *namespaced* input id.** `|namespaceInputId` inside `inputHtml`
  and Craft's post-render namespacing of the HTML agree, so both resolve to the same
  `fields-<handle>-source`. Anything computing the id another way silently gets no editor.

See also `[[craft-plugin-gotchas]]` in the shared memory for family-wide traps.

## Testing

`tests/integration/checks.php` — 133 checks, run inside the plugin-testing container:

```bash
docker exec -w /var/www/html ddev-plugin-testing-web php /var/www/craft-kody/tests/integration/checks.php
```

Self-cleaning: it creates a field, puts it on the `testEntries` layout, saves an entry, and removes
all of it, then calls `ProjectConfig::flush()` because a bare script has no request end to trigger
the buffered write.

`tests/seed.php` wires Kody into the shared site persistently (a `kodyCode` field, a
`kodySnippets` field, three snippets, a demo entry) so the control-panel screens can be looked at.
`tests/manual/kody-preview.twig` goes in the harness's `templates/` and renders every grammar and
every render option on one page — copy it to `/var/www/html/templates/kody-preview.twig` and visit
`/kody-preview`.

## The icon

`src/icon.svg` is a pair of chevrons with a text caret between them — accent `#0F8A5F`, mark in
`#FEFEFE`, on the family's rounded tile (`rx="22.44"`).

The chevrons alone would be the generic "code" glyph every icon set already has; the caret is what
makes it an *editor*, and it is the part that survives at 32px because it is the only vertical mass
in the middle of the tile. The chevrons are round-joined **strokes**, not filled paths: a filled
chevron carries its thickness in the geometry and needs different inner and outer radii to look
even, where a stroke gets both for free and stays exactly as heavy as the caret beside it.

`src/icon-mask.svg` is the same geometry without the tile, for Craft's control-panel nav.
