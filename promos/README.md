# Plugin Store promo images

Marketing images for the Kody listing on the Craft Plugin Store, rendered in the same theme as the
plugin's marketing page at
[justinholt.com/plugins/craft-kody](https://justinholt.com/plugins/craft-kody).

## Building

```bash
./build.sh          # all slides
./build.sh "2 5"    # just slides 2 and 5
```

Output lands in `out/` as `kody-promo-N.jpg`, 1920×1080. Chrome renders each slide at 2×, then
`sips` downsamples and converts to JPEG in one pass. **Promos are JPEG, never PNG**, so `out/`
should only ever hold `.jpg` files.

`build.sh` adds `|| true` after the Chrome call. Headless Chrome sometimes exits non-zero after it
has already written the screenshot ("Teardown watchdog expired"), and `set -e` used to kill the
build on that. If Chrome fails for real, no PNG is written and the `sips` step stops the build.

## Slides

| # | Slide | Shows |
|---|-------|-------|
| 1 | Cover: name, tagline, app icon, `Free · Monaco · 49 languages` | — |
| 2 | The field: Monaco in an entry, with the language select | `shots/kody-entry.png` |
| 3 | Highlighted on the server: dark theme, line numbers, lines 6–8 highlighted | `shots/kody-front-dark.png` |
| 4 | The snippet library index, with the per-language sources | `shots/kody-snippets.png` |
| 5 | `{kody:install-kody:render}` → template calls → output on the page | the reference tag |
| 6 | Grammar rule order: `"#fff"` stays a string, `#16181d` is a colour | `shots/kody-front-light.png` |
| 7 | Closing grid: queryable language, exact copy, `.eval()` trust, no outbound HTTP | — |

**These slides quote the code. If any of the following changes, update the slide:**

- Slide 5 uses `kodySnippet()`, `craft.kody.snippet()` and the `{kody:handle:render}` tag.
- Slide 6 depends on `Grammars::cssRules()` matching `quotedStrings()` before the `num` rule that
  colours hex values.
- Slide 7 describes the `.eval()` trust model from `CHANGELOG.md`.
- The cover's language count (49) comes from `services/Languages.php`.

## Screenshots

The control-panel shots come from the shared plugin-testing site, captured with
`~/Sites/plugin-shots`:

```bash
cd ~/Sites/plugin-shots
node capture.mjs ~/Sites/craft-kody/promos/shots specs/kody.json
```

To get the site into the right state:

1. Run `tests/seed.php` from the plugin repo. It creates the `kodyCode` and `kodySnippets` fields,
   the "Kody demo" entry and three snippets.
2. Six more snippets (SQL, HTML, JavaScript, nginx, JSON, plain text) were added on 2026-10-03 by a
   scratch script, so the index shows a full language sidebar. The demo entry's code was swapped
   for a 14-line Twig loop.
3. The front-end shots render `assets/kody-promo.twig`. Copy it to
   `/var/www/html/templates/kody-promo.twig` inside the container and visit `/kody-promo`.

**`kody-entry.png` is used uncropped.** An earlier capture had to be cropped because the editor's
auto-height came up one line short. That was a field bug (a `border-box` wrapper losing its padding
from the library's computed height), fixed in `kody-editor.css`. If a half-visible last line ever
comes back, fix the field rather than the shot.

Shots captured while other sessions are using plugin-testing can time out
(`Navigation timeout`, `setDeviceMetricsOverride timed out`). Re-run just the failed specs.

## Notes

`assets/icon.svg` is a straight copy of `../src/icon.svg`. The icon is already a filled glyph on a
100-unit tile, so the frame-stripping and viewBox cropping other decks need don't apply here.

`assets/watermark.svg` is `../src/icon-mask.svg` filled white. **Three files share one geometry**,
so if the icon changes, change all three. The watermark is the bare mark, never the tile: at 1400px
the tile edge would read as a grey box across every slide. Its opacity is 0.025, a little under the
family's usual 0.03, because the chevron strokes are long and solid.

The deck was copied from `craft-digits/promos/` (itself derived from `craft-abacus`) and recoloured
to `#DB2777`. `build.sh` comes from `craft-chunky`.
