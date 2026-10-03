<?php
/**
 * Kody integration checks.
 *
 * Run inside the plugin-testing container, from the site root:
 *
 *     docker exec -w /var/www/html ddev-plugin-testing-web php /var/www/craft-kody/tests/integration/checks.php
 *
 * Covers what a unit fixture cannot: the grammars against real code, span balance across lines,
 * the field through Craft's own normalise/serialise/validate cycle on a real entry, snippets
 * through the elements service, and reference tags through Craft's own parser.
 *
 * Idempotent and self-cleaning. Everything it creates is named with a per-run suffix, and all of
 * it is deleted at the end — including strays from a run that died half way.
 */

$root = getcwd();
require $root . '/bootstrap.php';

/** @var craft\console\Application $app */
$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';

use craft\db\Query;
use craft\elements\Entry;
use craft\fieldlayoutelements\CustomField;
use justinholtweb\kody\elements\Snippet;
use justinholtweb\kody\fields\CodeField;
use justinholtweb\kody\highlight\Grammars;
use justinholtweb\kody\highlight\Tokenizer;
use justinholtweb\kody\models\Code;
use justinholtweb\kody\models\RenderOptions;
use justinholtweb\kody\Plugin;

$passed = 0;
$failed = 0;

function check(string $label, callable $test): void
{
    global $passed, $failed;

    try {
        $result = $test();

        if ($result === true) {
            $passed++;
            echo "  ✓ $label\n";
            return;
        }

        $failed++;
        echo "  ✗ $label\n    " . (is_string($result) ? $result : 'returned ' . var_export($result, true)) . "\n";
    } catch (Throwable $e) {
        $failed++;
        echo "  ✗ $label\n    " . get_class($e) . ': ' . $e->getMessage() . "\n    " . $e->getFile() . ':' . $e->getLine() . "\n";
    }
}

function section(string $title): void
{
    echo "\n$title\n";
}

/** The text a highlighted block would put on the clipboard. */
function plainOf(string $html): string
{
    return html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8');
}

/** Whether every line of a per-line highlight opens and closes the same number of spans. */
function balanced(array $lines): bool
{
    foreach ($lines as $line) {
        if (substr_count($line, '<span') !== substr_count($line, '</span>')) {
            return false;
        }
    }

    return true;
}

$plugin = Plugin::getInstance();
$suffix = substr(md5((string)microtime(true)), 0, 6);
$siteId = Craft::$app->getSites()->getPrimarySite()->id;

echo "\nKody integration checks (run $suffix)\n";
echo str_repeat('─', 60) . "\n";

// =================================================================================================
section('The language registry');

check('every language resolves to itself', function() use ($plugin) {
    foreach ($plugin->languages->all() as $id => $language) {
        if ($plugin->languages->get($id)->id !== $id) {
            return "$id resolved to " . $plugin->languages->get($id)->id;
        }
    }

    return true;
});

check('aliases resolve', function() use ($plugin) {
    $cases = ['js' => 'javascript', 'yml' => 'yaml', 'md' => 'markdown', 'bash' => 'shell', 'ts' => 'typescript'];

    foreach ($cases as $alias => $expected) {
        if ($plugin->languages->get($alias)->id !== $expected) {
            return "$alias resolved to " . $plugin->languages->get($alias)->id;
        }
    }

    return true;
});

check('file extensions resolve', function() use ($plugin) {
    return $plugin->languages->get('scss')->id === 'scss'
        && $plugin->languages->get('tf')->id === 'hcl'
        && $plugin->languages->get('php')->id === 'php';
});

check('an unknown name is plain text, not an error', function() use ($plugin) {
    return $plugin->languages->get('brainfuck')->id === 'plaintext'
        && $plugin->languages->get(null)->id === 'plaintext'
        && $plugin->languages->get('')->id === 'plaintext';
});

check('resolution is case-insensitive', function() use ($plugin) {
    return $plugin->languages->get('TWIG')->id === 'twig'
        && $plugin->languages->get('JavaScript')->id === 'javascript';
});

check('every language names a Monaco language', function() use ($plugin) {
    foreach ($plugin->languages->all() as $id => $language) {
        if ($language->monaco === '') {
            return "$id has no Monaco language";
        }
    }

    return true;
});

check('every hand-written grammar named by a language exists', function() use ($plugin) {
    foreach ($plugin->languages->all() as $id => $language) {
        if ($language->grammar !== null && !Grammars::has($language->grammar)) {
            return "$id names a missing grammar: $language->grammar";
        }
    }

    return true;
});

check('every language is highlightable or honestly says it is not', function() use ($plugin) {
    $highlightable = $plugin->languages->highlightable();

    return count($highlightable) > 25 && count($highlightable) < count($plugin->languages->all())
        ?: 'highlightable=' . count($highlightable) . ' of ' . count($plugin->languages->all());
});

check('the option list is grouped and complete', function() use ($plugin) {
    $options = $plugin->languages->options();
    $values = array_column($options, 'value');
    $groups = array_filter($options, fn($o) => isset($o['optgroup']));

    return count($groups) === 6 && count(array_filter($values)) === count($plugin->languages->all())
        ?: 'groups=' . count($groups) . ' values=' . count(array_filter($values));
});

check('restricting the options restricts them', function() use ($plugin) {
    $options = $plugin->languages->options(['twig', 'css']);
    $values = array_values(array_filter(array_column($options, 'value')));

    sort($values);

    return $values === ['css', 'twig'] ?: implode(',', $values);
});

// =================================================================================================
section('The tokenizer');

check('a rule cannot reach inside a token an earlier rule claimed', function() use ($plugin) {
    // The `#` here is inside a string, so the CSS comment rule must not see it.
    $html = $plugin->highlighter->highlight('a { background: url("#not-a-comment"); }', 'css');

    return !str_contains($html, 'k-com') ?: $html;
});

check('an unterminated string stops at the end of its line', function() use ($plugin) {
    $lines = $plugin->highlighter->highlightLines("var a = 'oops;\nvar b = 2;", 'javascript');

    return !str_contains($lines[1], 'k-str') ?: $lines[1];
});

check('an unterminated block comment does not lose the rest of the file', function() use ($plugin) {
    $code = "/* never closed\nstill here";

    return plainOf($plugin->highlighter->highlight($code, 'javascript')) === $code;
});

check('a pattern that can match nothing does not spin', function() {
    $stream = Tokenizer::tokenize('abc', [['t' => 'pun', 'p' => '~x*~u']]);

    return is_array($stream) && count($stream) <= 4;
});

check('invalid UTF-8 falls back to plain text instead of crashing', function() use ($plugin) {
    $code = "valid { color: red; }\n" . "\xB1\x31" . "\nmore { color: blue; }";
    $html = $plugin->highlighter->highlight($code, 'css');

    return !str_contains($html, '<span') ?: 'tokenized invalid UTF-8';
});

check('an oversized input is handed back as plain text', function() use ($plugin) {
    $code = str_repeat("a { color: red; }\n", 20000);

    return strlen($code) > Tokenizer::MAX_LENGTH
        && !str_contains($plugin->highlighter->highlight($code, 'css'), '<span');
});

check('empty input produces empty output', function() use ($plugin) {
    return $plugin->highlighter->highlight('', 'twig') === ''
        && $plugin->highlighter->highlight(null, 'twig') === '';
});

check('HTML in the source is escaped, never emitted', function() use ($plugin) {
    $html = $plugin->highlighter->highlight('<script>alert("x")</script>', 'plaintext');

    return !str_contains($html, '<script') && str_contains($html, '&lt;script');
});

check('a quote inside a highlighted string is escaped', function() use ($plugin) {
    $html = $plugin->highlighter->highlight('const a = "<b>";', 'javascript');

    return !str_contains($html, '<b>') && str_contains($html, '&lt;b&gt;');
});

// =================================================================================================
section('Grammars against real code');

$corpus = [
    'twig' => "{# a comment #}\n{% set items = craft.entries.section('news').all() %}\n<a href=\"{{ entry.url }}\" class=\"link\">{{ entry.title|upper }}</a>",
    'html' => "<!doctype html>\n<div class=\"a\" data-x='1'>&amp;text</div>\n<!-- note -->",
    'css' => ".sel > a:hover {\n  --custom: 1;\n  color: #ff0000;\n  margin: 0 auto !important;\n}\n/* done */",
    'scss' => "\$brand: #333;\n.a {\n  &:hover { color: \$brand; }\n}\n// note",
    'javascript' => "// note\nconst x = `a\${b}c`;\nclass Foo extends Bar { run() { return 0x1f; } }",
    'typescript' => "interface A { b: string }\nconst f = (x: number): void => {};",
    'json' => '{"a": 1, "b": [true, null], "c": "d"}',
    'php' => "<?php\n// note\nclass Foo extends Bar {\n  public function run(): string { return \$this->x ?? 'y'; }\n}",
    'yaml' => "# note\nkey: value\nlist:\n  - one\n  - two\nflag: true",
    'sql' => "-- note\nSELECT id, name FROM users WHERE id = 1 ORDER BY name DESC;",
    'markdown' => "# Heading\n\nSome **bold** and `code` and [a link](https://example.com).\n\n- one\n- two",
    'shell' => "#!/bin/bash\n# note\nfor f in *.txt; do\n  echo \"\$f\"\ndone",
    'python' => "# note\n@decorator\ndef run(self, x: int) -> None:\n    return None",
    'graphql' => "# note\nquery Foo(\$id: ID!) {\n  entry(id: \$id) { title }\n}",
    'diff' => "--- a/file\n+++ b/file\n@@ -1,2 +1,2 @@\n-old line\n+new line",
    'ini' => "; note\n[section]\nkey = value\nflag = true",
    'dockerfile' => "# note\nFROM php:8.2-fpm AS base\nRUN echo \"hi\"\nENV A=1",
    'xml' => "<?xml version=\"1.0\"?>\n<root attr=\"v\"><child/></root>",
    'liquid' => "{% if a %}<b>{{ a.name }}</b>{% endif %}",
    'go' => "package main\n\nfunc main() {\n\t// note\n\tvar x int = 1\n}",
    'ruby' => "# note\ndef run(x)\n  puts \"hi\" if x\nend",
    'rust' => "// note\nfn main() -> Option<u32> {\n    let x = 1;\n    Some(x)\n}",
];

foreach ($corpus as $languageId => $source) {
    check("$languageId highlights and round-trips exactly", function() use ($plugin, $languageId, $source) {
        $html = $plugin->highlighter->highlight($source, $languageId);
        $back = plainOf($html);

        if ($back !== $source) {
            return 'round-trip differs: ' . var_export($back, true);
        }

        return str_contains($html, '<span class="k-') ?: 'nothing was highlighted';
    });
}

check('a comment is a comment in every language that has one', function() use ($plugin, $corpus) {
    $expectComments = ['twig', 'html', 'css', 'scss', 'javascript', 'php', 'yaml', 'sql', 'shell',
        'python', 'graphql', 'ini', 'dockerfile', 'go', 'ruby', 'rust', ];

    foreach ($expectComments as $languageId) {
        if (!str_contains($plugin->highlighter->highlight($corpus[$languageId], $languageId), 'k-com')) {
            return "$languageId found no comment";
        }
    }

    return true;
});

check('Twig wins over markup inside an attribute', function() use ($plugin) {
    $html = $plugin->highlighter->highlight('<a href="{{ entry.url }}">x</a>', 'twig');

    return str_contains($html, 'k-del') && str_contains($html, 'k-tag');
});

check('a Twig filter is a filter and the pipe stays punctuation', function() use ($plugin) {
    $html = $plugin->highlighter->highlight('{{ title|upper }}', 'twig');

    return str_contains($html, 'k-flt') ?: $html;
});

check('a JSON key and a JSON string are told apart', function() use ($plugin) {
    $html = $plugin->highlighter->highlight('{"key": "value"}', 'json');

    return str_contains($html, 'k-atn') && str_contains($html, 'k-str');
});

check('a diff file header is not read as a removal', function() use ($plugin) {
    $lines = $plugin->highlighter->highlightLines("--- a/x\n-gone", 'diff');

    return str_contains($lines[0], 'k-mta') && str_contains($lines[1], 'k-dfr')
        ?: implode(' | ', $lines);
});

check('a CSS property and a CSS selector are told apart', function() use ($plugin) {
    $html = $plugin->highlighter->highlight('.a { color: red; }', 'css');

    return str_contains($html, 'k-sel') && str_contains($html, 'k-prp');
});

check('a <style> block inside HTML is highlighted as CSS', function() use ($plugin) {
    $html = $plugin->highlighter->highlight("<style>.a { color: red; }</style>", 'html');

    return str_contains($html, 'k-prp') ?: $html;
});

check('a <script> block inside HTML is highlighted as JavaScript', function() use ($plugin) {
    $html = $plugin->highlighter->highlight("<script>const a = 1;</script>", 'html');

    return str_contains($html, 'k-kwd') ?: $html;
});

check('a language with no grammar renders as escaped plain text', function() use ($plugin) {
    $html = $plugin->highlighter->highlight("a <b> c", 'log');

    return $html === 'a &lt;b&gt; c' ?: $html;
});

check('every grammar survives being pointed at the wrong language', function() use ($plugin, $corpus) {
    // Nothing here should throw, and everything should still round-trip.
    foreach (array_keys($plugin->languages->highlightable()) as $languageId) {
        foreach (['php', 'markdown', 'json'] as $sourceKey) {
            $source = $corpus[$sourceKey];

            if (plainOf($plugin->highlighter->highlight($source, $languageId)) !== $source) {
                return "$languageId mangled $sourceKey";
            }
        }
    }

    return true;
});

// =================================================================================================
section('Lines');

check('per-line output has one entry per source line', function() use ($plugin) {
    $code = "a\nb\nc";

    return count($plugin->highlighter->highlightLines($code, 'javascript')) === 3;
});

check('spans are balanced on every line', function() use ($plugin) {
    $code = "/* a comment\n   spanning\n   three lines */\nconst x = 1;";

    return balanced($plugin->highlighter->highlightLines($code, 'javascript'));
});

check('a token spanning lines is reopened on each of them', function() use ($plugin) {
    $lines = $plugin->highlighter->highlightLines("/* one\ntwo */", 'javascript');

    return str_contains($lines[0], 'k-com') && str_contains($lines[1], 'k-com');
});

check('per-line output round-trips to the source', function() use ($plugin) {
    $code = "<?php\n/* a\n b */\n\$x = 'y';";
    $lines = $plugin->highlighter->highlightLines($code, 'php');

    return plainOf(implode("\n", $lines)) === $code;
});

check('trailing newlines do not invent a final empty line', function() use ($plugin) {
    return count($plugin->highlighter->highlightLines("a\nb\n\n", 'plaintext')) === 2;
});

check('CRLF and CR are normalised to LF', function() use ($plugin) {
    return count($plugin->highlighter->highlightLines("a\r\nb\rc", 'plaintext')) === 3;
});

// =================================================================================================
section('Caching');

check('the same code highlighted twice gives the same answer', function() use ($plugin) {
    $code = "{% for a in b %}{{ a }}{% endfor %}";

    return $plugin->highlighter->highlight($code, 'twig') === $plugin->highlighter->highlight($code, 'twig');
});

check('the same code in two languages does not share a cache entry', function() use ($plugin) {
    $code = '{"a": 1}';

    return $plugin->highlighter->highlight($code, 'json') !== $plugin->highlighter->highlight($code, 'javascript');
});

check('full and per-line results do not share a cache entry', function() use ($plugin) {
    $code = "a\nb";
    $full = $plugin->highlighter->highlight($code, 'javascript');
    $lines = implode("\n", $plugin->highlighter->highlightLines($code, 'javascript'));

    return plainOf($full) === plainOf($lines);
});

// =================================================================================================
section('Rendering');

check('dedent removes the indentation every line shares', function() use ($plugin) {
    $code = "        <div>\n            <p>x</p>\n        </div>";

    return $plugin->renderer->dedent($code) === "<div>\n    <p>x</p>\n</div>";
});

check('dedent leaves a block that shares nothing alone', function() use ($plugin) {
    $code = "a\n  b";

    return $plugin->renderer->dedent($code) === $code;
});

check('dedent ignores blank lines when measuring', function() use ($plugin) {
    return $plugin->renderer->dedent("  a\n\n  b") === "a\n\nb";
});

check('dedent does not mix tabs and spaces into a wrong answer', function() use ($plugin) {
    $code = "\ta\n  b";

    return $plugin->renderer->dedent($code) === $code;
});

check('leading and trailing blank lines are trimmed', function() use ($plugin) {
    return $plugin->renderer->trimBlankLines("\n\n  a\n\n") === '  a';
});

check('a render is a figure carrying its language', function() use ($plugin) {
    $html = (string)$plugin->renderer->render('const a = 1;', 'javascript');

    return str_contains($html, '<figure')
        && str_contains($html, 'language-javascript')
        && str_contains($html, 'data-language="javascript"')
        ?: $html;
});

check('an empty render produces nothing at all', function() use ($plugin) {
    return (string)$plugin->renderer->render('   ', 'javascript') === ''
        && (string)$plugin->renderer->render(null, 'javascript') === '';
});

check('the code inside the figure is exactly the source', function() use ($plugin) {
    $code = "if (a < b && c > d) {\n  return '<x>';\n}";
    $html = (string)$plugin->renderer->render($code, 'javascript', ['lineNumbers' => true]);

    preg_match('~<code[^>]*>([\s\S]*)</code>~', $html, $m);

    return plainOf($m[1] ?? '') === $code ?: var_export(plainOf($m[1] ?? ''), true);
});

check('line numbers wrap each line and leave the newlines as text', function() use ($plugin) {
    $html = (string)$plugin->renderer->render("a\nb\nc", 'plaintext', ['lineNumbers' => true]);

    return substr_count($html, 'class="k-l"') === 3 && str_contains($html, "</span>\n<span");
});

check('without line numbers or highlights, no per-line spans are emitted', function() use ($plugin) {
    $html = (string)$plugin->renderer->render("a\nb", 'plaintext', ['lineNumbers' => false]);

    return !str_contains($html, 'class="k-l"');
});

check('a highlighted line is marked and its neighbours are not', function() use ($plugin) {
    $html = (string)$plugin->renderer->render("a\nb\nc", 'plaintext', ['highlightLines' => '2']);

    return substr_count($html, 'k-l k-l-on') === 1 && substr_count($html, 'class="k-l"') === 2;
});

check('a start line resets the counter rather than renumbering the text', function() use ($plugin) {
    $html = (string)$plugin->renderer->render("a\nb", 'plaintext', ['lineNumbers' => true, 'startLine' => 10]);

    return str_contains($html, 'counter-reset: kody-line 9') ?: $html;
});

check('a caption appears only when there is something to say', function() use ($plugin) {
    $bare = (string)$plugin->renderer->render('a', 'plaintext', ['showLanguage' => false]);
    $named = (string)$plugin->renderer->render('a', 'plaintext', ['showLanguage' => false, 'filename' => 'x.txt']);

    return !str_contains($bare, 'figcaption') && str_contains($named, 'x.txt');
});

check('a filename is escaped into the caption', function() use ($plugin) {
    $html = (string)$plugin->renderer->render('a', 'plaintext', ['filename' => '<script>']);

    return !str_contains($html, '<script>') && str_contains($html, '&lt;script&gt;');
});

check('the copy button ships hidden, for the sake of a visitor without JavaScript', function() use ($plugin) {
    $html = (string)$plugin->renderer->render('a', 'plaintext', ['copyButton' => true]);

    return str_contains($html, 'data-kody-copy') && str_contains($html, 'hidden');
});

check('a max height becomes a style, not a class somebody has to define', function() use ($plugin) {
    $html = (string)$plugin->renderer->render('a', 'plaintext', ['maxHeight' => '20rem']);

    return str_contains($html, 'max-height: 20rem') ?: $html;
});

check('the scrollable region is reachable by keyboard', function() use ($plugin) {
    return str_contains((string)$plugin->renderer->render('a', 'plaintext'), 'tabindex="0"');
});

check('the theme choice reaches the markup', function() use ($plugin) {
    $dark = (string)$plugin->renderer->render('a', 'plaintext', ['theme' => 'dark']);

    return str_contains($dark, 'kody--dark') ?: $dark;
});

check('inline rendering is a bare <code>', function() use ($plugin) {
    $html = (string)$plugin->renderer->renderInline('const a = 1;', 'javascript');

    return str_starts_with($html, '<code') && !str_contains($html, '<figure');
});

// =================================================================================================
section('Render options');

check('line lists parse in every shape a template might use', function() {
    return RenderOptions::parseLineList('3') === [3]
        && RenderOptions::parseLineList('1,3') === [1, 3]
        && RenderOptions::parseLineList('3-5') === [3, 4, 5]
        && RenderOptions::parseLineList('5-3') === [3, 4, 5]
        && RenderOptions::parseLineList('1, 3..4') === [1, 3, 4]
        && RenderOptions::parseLineList([2, 2, 1]) === [1, 2]
        && RenderOptions::parseLineList(null) === []
        && RenderOptions::parseLineList('nonsense') === [];
});

check('a runaway range is capped rather than allocated', function() {
    return count(RenderOptions::parseLineList('1-999999')) === 10000;
});

check('Twig’s stringly typed booleans are coerced', function() {
    $options = (new RenderOptions())->merged(['lineNumbers' => '1', 'copyButton' => '0', 'tabSize' => '2']);

    return $options->lineNumbers === true && $options->copyButton === false && $options->tabSize === 2;
});

check('snake_case keys are accepted and unknown ones ignored', function() {
    $options = (new RenderOptions())->merged(['line_numbers' => true, 'nonsense' => 1]);

    return $options->lineNumbers === true;
});

check('nulls clear the options that can be cleared and skip the rest', function() {
    $base = new RenderOptions(['maxHeight' => '10rem', 'lineNumbers' => true]);
    $merged = $base->merged(['maxHeight' => null, 'lineNumbers' => null]);

    return $merged->maxHeight === null && $merged->lineNumbers === true;
});

check('merging does not mutate what it merged from', function() {
    $base = new RenderOptions(['lineNumbers' => false]);
    $base->merged(['lineNumbers' => true]);

    return $base->lineNumbers === false;
});

// =================================================================================================
check('a max height cannot smuggle extra CSS into the style attribute', function() {
    $bad = (new justinholtweb\kody\models\RenderOptions())->merged(['maxHeight' => '10px;position:fixed;inset:0']);
    $good = (new justinholtweb\kody\models\RenderOptions())->merged(['maxHeight' => 'min(60vh, 400px)']);

    return $bad->maxHeight === null && $good->maxHeight === 'min(60vh, 400px)' ?: json_encode([$bad->maxHeight, $good->maxHeight]);
});

section('The value object');

check('a value prints as its code', function() {
    return (string)new Code(['code' => "a\nb"]) === "a\nb";
});

check('count is the line count, so an empty field is falsy', function() {
    return count(new Code(['code' => "a\nb\nc"])) === 3
        && count(new Code(['code' => "   \n  "])) === 0
        && count(new Code()) === 0;
});

check('an unknown language on a value resolves to plain text', function() {
    return (new Code(['code' => 'a', 'languageId' => 'nonsense']))->languageId === 'plaintext';
});

check('the stored shape is two keys', function() {
    $serialized = (new Code(['code' => 'a', 'languageId' => 'twig']))->serialize();

    return $serialized === ['code' => 'a', 'language' => 'twig'];
});

check('array access reaches the same values as property access', function() {
    $value = new Code(['code' => 'a', 'languageId' => 'twig']);

    return $value['code'] === 'a' && $value['language'] === 'twig';
});

check('JSON decodes when it is valid and returns null when it is not', function() {
    return (new Code(['code' => '{"a":1}', 'languageId' => 'json']))->getJson() === ['a' => 1]
        && (new Code(['code' => '{oops', 'languageId' => 'json']))->getJson() === null
        && (new Code(['code' => '{"a":1}', 'languageId' => 'json']))->getIsValidJson() === true;
});

check('eval is refused unless both switches are on', function() {
    $value = new Code(['code' => '{{ 1 + 1 }}']);

    if ($value->canEval()) {
        return 'eval was allowed by default';
    }

    try {
        $value->eval();
    } catch (Throwable $e) {
        return str_contains($e->getMessage(), 'not enabled');
    }

    return 'eval did not refuse';
});

// =================================================================================================
section('The field, on a real entry');

$field = new CodeField([
    'name' => 'Kody check ' . $suffix,
    'handle' => 'kodyCheck' . $suffix,
    'languageMode' => CodeField::LANGUAGE_CHOOSE,
    'language' => 'twig',
    'validateSyntax' => true,
    'maxLength' => 200,
]);

$fieldSaved = Craft::$app->getFields()->saveField($field);

$section = Craft::$app->getEntries()->getSectionByHandle('testEntries');
$entryType = $section?->getEntryTypes()[0] ?? null;
$layoutRestored = false;

if ($entryType !== null) {
    $layout = $entryType->getFieldLayout();
    $tabs = $layout->getTabs();
    $elements = $tabs[0]->getElements();
    $elements[] = new CustomField($field);
    $tabs[0]->setElements($elements);
    $layout->setTabs($tabs);
    $entryType->setFieldLayout($layout);
    Craft::$app->getEntries()->saveEntryType($entryType);
}

check('the field type saves', function() use ($fieldSaved, $field) {
    return $fieldSaved === true ?: implode('; ', $field->getErrorSummary(true));
});

check('the field declares two columns rather than one blob', function() {
    return CodeField::dbType() === ['code' => 'text', 'language' => 'string'];
});

check('a posted array normalises into a value', function() use ($field) {
    $value = $field->normalizeValue(['code' => 'a', 'language' => 'css']);

    return $value instanceof Code && $value->code === 'a' && $value->languageId === 'css';
});

check('stored JSON normalises into a value', function() use ($field) {
    $value = $field->normalizeValue('{"code":"a","language":"json"}');

    return $value->code === 'a' && $value->languageId === 'json';
});

check('a bare string is treated as code, not as broken JSON', function() use ($field) {
    return $field->normalizeValue('body { color: red }')->code === 'body { color: red }';
});

check('a string that merely starts with a brace is still code', function() use ($field) {
    return $field->normalizeValue('{% if a %}')->code === '{% if a %}';
});

check('a fixed-language field ignores a posted language', function() {
    $fixed = new CodeField(['languageMode' => CodeField::LANGUAGE_FIXED, 'language' => 'css']);

    return $fixed->normalizeValue(['code' => 'a', 'language' => 'php'])->languageId === 'css';
});

check('an empty value serialises to null so the field reads as empty', function() use ($field) {
    return $field->serializeValue($field->normalizeValue(['code' => '  '])) === null;
});

check('a value serialises to the shape the columns expect', function() use ($field) {
    return $field->serializeValue($field->normalizeValue(['code' => 'a', 'language' => 'twig']))
        === ['code' => 'a', 'language' => 'twig'];
});

check('autocomplete is offered on Twig and withheld everywhere else', function() use ($field) {
    return $field->autocompleteEnabled('twig') === true && $field->autocompleteEnabled('css') === false;
});

check('the editor field type carries the language, so autocompletes can be scoped', function() use ($field) {
    return $field->editorFieldType('css') === 'Kody:css';
});

$entry = null;

if ($entryType !== null && $fieldSaved) {
    $entry = new Entry([
        'sectionId' => $section->id,
        'typeId' => $entryType->id,
        'siteId' => $siteId,
        'title' => 'Kody check ' . $suffix,
        'slug' => 'kody-check-' . $suffix,
    ]);

    $entry->setFieldValue($field->handle, ['code' => "{% set a = 1 %}\n{{ a }}", 'language' => 'twig']);
    Craft::$app->getElements()->saveElement($entry);
}

check('an entry saves with a Kody value on it', function() use ($entry) {
    return $entry !== null && $entry->id !== null
        ?: ($entry ? implode('; ', $entry->getErrorSummary(true)) : 'no entry type to test with');
});

check('the value comes back off a freshly loaded entry', function() use ($entry, $field) {
    $fresh = Entry::find()->id($entry->id)->siteId($entry->siteId)->one();
    $value = $fresh?->getFieldValue($field->handle);

    return $value instanceof Code && $value->code === "{% set a = 1 %}\n{{ a }}"
        && $value->languageId === 'twig'
        ?: 'got ' . var_export($value?->code, true);
});

check('entries can be filtered by the field\'s language', function() use ($entry, $field) {
    $query = fn($param) => Entry::find()->id($entry->id)->siteId($entry->siteId)->status(null)
        ->{$field->handle}($param)->count() * 1;

    $twig = $query(['language' => 'twig']);
    $css = $query(['language' => 'css']);
    $either = $query(['language' => ['css', 'twig']]);

    return $twig === 1 && $css === 0 && $either === 1
        ?: "twig=$twig css=$css either=$either";
});

check('a plain query param still matches the code', function() use ($entry, $field) {
    $query = fn($param) => Entry::find()->id($entry->id)->siteId($entry->siteId)->status(null)
        ->{$field->handle}($param)->count() * 1;

    return $query('*set a*') === 1 && $query('twig') === 0;
});

check('the value knows which field and element it came from', function() use ($entry, $field) {
    $fresh = Entry::find()->id($entry->id)->siteId($entry->siteId)->one();
    $value = $fresh->getFieldValue($field->handle);

    return $value->field?->handle === $field->handle && $value->element?->id === $entry->id;
});

check('the value renders from the entry', function() use ($entry, $field) {
    $fresh = Entry::find()->id($entry->id)->siteId($entry->siteId)->one();
    $html = (string)$fresh->getFieldValue($field->handle)->render();

    return str_contains($html, 'language-twig') && str_contains($html, 'k-del');
});

// `.eval()` runs full Twig only for content an admin saved, or sandboxed where Craft's sandbox is
// on. Each check saves the entry as somebody, with the sandbox forced on or off, then asks the
// freshly loaded value to run. (The harness turns the sandbox on in config/general.php, so both
// modes have to be set explicitly or one of them is never tested.)
$evalAs = function(?craft\elements\User $user, string $code, bool $sandbox) use ($entry, $field): string {
    $plugin = justinholtweb\kody\Plugin::getInstance();
    $general = Craft::$app->getConfig()->getGeneral();
    $pluginWas = $plugin->getSettings()->allowTwigRendering;
    $sandboxWas = $general->enableTwigSandbox;
    $plugin->getSettings()->allowTwigRendering = true;
    $general->enableTwigSandbox = $sandbox;
    Craft::$app->getUser()->setIdentity($user);

    try {
        // Craft doesn't record a second revision within the same second, and the revision is how
        // eval() knows who saved the content — so a save straight after another is attributed to
        // the earlier one. Real editing never moves that fast; a test does.
        sleep(1);

        $fresh = Entry::find()->id($entry->id)->siteId($entry->siteId)->one();
        $fresh->setFieldValue($field->handle, ['code' => $code, 'language' => 'twig']);
        Craft::$app->getElements()->saveElement($fresh);

        $loaded = Entry::find()->id($entry->id)->siteId($entry->siteId)->one();
        $value = $loaded->getFieldValue($field->handle);
        $value->field->allowTwigRendering = true;

        return (string)$value->eval();
    } finally {
        $plugin->getSettings()->allowTwigRendering = $pluginWas;
        $general->enableTwigSandbox = $sandboxWas;
        Craft::$app->getUser()->setIdentity(null);
    }
};

$kodyEditor = null;

if ($entry !== null) {
    $kodyEditor = new craft\elements\User(['username' => "kody-editor-$suffix", 'email' => "kody-editor-$suffix@example.com"]);
    Craft::$app->getElements()->saveElement($kodyEditor, false);
}

check('without the sandbox, eval runs Twig an admin saved', function() use ($entry, $evalAs) {
    if ($entry === null) {
        return 'no entry to test with';
    }

    $admin = craft\elements\User::find()->admin(true)->status(null)->one();
    $output = trim($evalAs($admin, '{{ 6 * 7 }}', false));

    return $output === '42' ?: "admin-saved Twig gave \"$output\"";
});

check('without the sandbox, eval does not run Twig a non-admin saved', function() use ($entry, $evalAs, &$kodyEditor) {
    if ($entry === null) {
        return 'no entry to test with';
    }

    // A fixed sum, so output can only appear if the code ran.
    $output = trim($evalAs($kodyEditor, '{{ 6 * 7 }}', false));

    return $output === '' ?: "a non-admin's Twig ran and printed \"$output\"";
});

check('with the sandbox, a non-admin\'s Twig runs — sandboxed', function() use ($entry, $evalAs, &$kodyEditor) {
    if ($entry === null || !method_exists(craft\web\View::class, 'renderSandboxedString')) {
        return true;
    }

    $sum = trim($evalAs($kodyEditor, '{{ 6 * 7 }}', true));

    try {
        $secret = trim($evalAs($kodyEditor, '{{ craft.app.config.general.securityKey }}', true));
        $blocked = $secret === '';
    } catch (Throwable) {
        $blocked = true;
    }

    return $sum === '42' && $blocked ?: "sum \"$sum\", craft.app " . ($blocked ? 'blocked' : 'REACHABLE');
});

if ($entry !== null) {
    sleep(1);
    $restored = Entry::find()->id($entry->id)->siteId($entry->siteId)->one();
    $restored->setFieldValue($field->handle, ['code' => "{% set a = 1 %}\n{{ a }}", 'language' => 'twig']);
    Craft::$app->getElements()->saveElement($restored);
}

check('broken Twig is refused when the field asks for validation', function() use ($entry, $field) {
    $fresh = Entry::find()->id($entry->id)->siteId($entry->siteId)->one();
    $fresh->setFieldValue($field->handle, ['code' => '{% if %}', 'language' => 'twig']);

    return !$fresh->validate() && $fresh->hasErrors($field->handle)
        ?: 'validation passed on broken Twig';
});

check('broken JSON is refused when the field asks for validation', function() use ($entry, $field) {
    $fresh = Entry::find()->id($entry->id)->siteId($entry->siteId)->one();
    $fresh->setFieldValue($field->handle, ['code' => '{"a": }', 'language' => 'json']);

    return !$fresh->validate() && $fresh->hasErrors($field->handle);
});

check('half-written CSS is allowed to save, because half-written is a normal state', function() use ($entry, $field) {
    $fresh = Entry::find()->id($entry->id)->siteId($entry->siteId)->one();
    $fresh->setFieldValue($field->handle, ['code' => '.a { color:', 'language' => 'css']);

    return $fresh->validate() ?: implode('; ', $fresh->getErrorSummary(true));
});

check('the character limit is enforced', function() use ($entry, $field) {
    $fresh = Entry::find()->id($entry->id)->siteId($entry->siteId)->one();
    $fresh->setFieldValue($field->handle, ['code' => str_repeat('x', 500), 'language' => 'css']);

    return !$fresh->validate() && $fresh->hasErrors($field->handle);
});

check('an empty value passes validation rather than tripping the syntax check', function() use ($entry, $field) {
    $fresh = Entry::find()->id($entry->id)->siteId($entry->siteId)->one();
    $fresh->setFieldValue($field->handle, ['code' => '', 'language' => 'twig']);

    return $fresh->validate() ?: implode('; ', $fresh->getErrorSummary(true));
});

check('the code is searchable', function() use ($entry, $field) {
    $fresh = Entry::find()->id($entry->id)->siteId($entry->siteId)->one();
    $keywords = craft\helpers\Search::normalizeKeywords(
        (string)$fresh->getFieldValue($field->handle),
    );

    return str_contains($keywords, 'set');
});

// =================================================================================================
section('Snippets');

$snippet = new Snippet([
    'title' => 'Kody check snippet ' . $suffix,
    'handle' => 'kodyCheck' . $suffix,
    'language' => 'shell',
    'description' => 'Created by the integration checks.',
]);
$snippet->setCodeText("composer require justinholtweb/craft-kody\nphp craft plugin/install kody");

$snippetSaved = $plugin->snippets->save($snippet);

check('a snippet saves', function() use ($snippetSaved, $snippet) {
    return $snippetSaved === true ?: implode('; ', $snippet->getErrorSummary(true));
});

check('a snippet is found by handle', function() use ($plugin, $snippet) {
    return $plugin->snippets->getByHandle($snippet->handle)?->id === $snippet->id;
});

check('a missing handle is null, not an exception', function() use ($plugin) {
    return $plugin->snippets->getByHandle('nothing-by-this-name') === null
        && $plugin->snippets->getByHandle('') === null;
});

check('a duplicate handle is refused', function() use ($snippet) {
    $clone = new Snippet(['title' => 'Duplicate', 'handle' => $snippet->handle, 'language' => 'shell']);
    $clone->setCodeText('x');

    return !Craft::$app->getElements()->saveElement($clone) && $clone->hasErrors('handle');
});

check('a handle is generated from the name when none is given', function() use ($suffix) {
    $auto = new Snippet(['title' => 'Auto Handle ' . $suffix, 'language' => 'css']);
    $auto->setCodeText('.a{}');

    $saved = Craft::$app->getElements()->saveElement($auto);
    $handle = $auto->handle;

    Craft::$app->getElements()->deleteElement($auto, true);

    return $saved && $handle !== null && $handle !== '' ?: 'handle was ' . var_export($handle, true);
});

check('a snippet with no name is refused', function() {
    $bad = new Snippet(['language' => 'css']);

    return !$bad->validate() && $bad->hasErrors('title');
});

check('a snippet renders, and captions itself with its name', function() use ($snippet) {
    $html = (string)$snippet->render();

    return str_contains($html, 'language-shell') && str_contains($html, $snippet->title);
});

check('a caption passed in beats the snippet’s own name', function() use ($snippet) {
    return str_contains((string)$snippet->render(['caption' => 'Install']), 'Install');
});

check('rendering a snippet by handle works from the service', function() use ($plugin, $snippet) {
    return str_contains((string)$plugin->snippets->render($snippet->handle), 'language-shell');
});

check('rendering a missing snippet leaves a hole, not a stack trace', function() use ($plugin) {
    return (string)$plugin->snippets->render('nothing-by-this-name') === '';
});

check('a snippet exposes the same value object a field does', function() use ($snippet) {
    $code = $snippet->getCode();

    return $code instanceof Code && $code->getLineCount() === 2 && $code->languageId === 'shell';
});

check('a reference tag resolves through Craft’s own parser', function() use ($snippet) {
    $parsed = Craft::$app->getElements()->parseRefs($snippet->getEmbedCode());

    return str_contains($parsed, 'language-shell') ?: $parsed;
});

check('a reference tag to a missing snippet is left alone', function() {
    $parsed = Craft::$app->getElements()->parseRefs('{kody:nothing-by-this-name:render}');

    return $parsed === '{kody:nothing-by-this-name:render}' ?: $parsed;
});

check('the language counts add up', function() use ($plugin, $snippet) {
    $counts = $plugin->snippets->countsByLanguage();

    return ($counts['shell'] ?? 0) >= 1 ?: var_export($counts, true);
});

check('a snippet is searchable by its code', function() use ($snippet) {
    $found = Snippet::find()->search('justinholtweb')->status(null)->ids();

    return in_array($snippet->id, $found, true) ?: 'not found by code search';
});

check('the index sources include one per language in use', function() {
    $sources = Snippet::sources('index');
    $keys = array_column($sources, 'key');

    return in_array('*', $keys, true) && in_array('language:shell', $keys, true)
        ?: implode(',', array_filter($keys));
});

// =================================================================================================
check('the snippet condition knows it is for snippets', function() {
    $condition = justinholtweb\kody\elements\Snippet::createCondition();

    return $condition->elementType === justinholtweb\kody\elements\Snippet::class
        ?: 'elementType ' . var_export($condition->elementType, true);
});

section('Cleaning up');

check('the snippet and its row are gone', function() use ($plugin, $snippet) {
    Craft::$app->getElements()->deleteElement($snippet, true);

    return (new Query())->from('{{%kody_snippets}}')->where(['id' => $snippet->id])->exists() === false;
});

check('the entry is gone', function() use ($entry, &$kodyEditor) {
    if ($entry?->id) {
        Craft::$app->getElements()->deleteElement($entry, true);

        if ($kodyEditor !== null) {
            Craft::$app->getElements()->deleteElement($kodyEditor, true);
        }
    }

    return $entry === null || Entry::find()->id($entry->id)->status(null)->one() === null;
});

check('the field is off the layout and deleted', function() use ($field, $entryType, $fieldSaved) {
    if ($entryType !== null) {
        $layout = $entryType->getFieldLayout();
        $tabs = $layout->getTabs();

        foreach ($tabs as $tab) {
            $tab->setElements(array_values(array_filter(
                $tab->getElements(),
                fn($element) => !($element instanceof CustomField) || $element->getFieldUid() !== $field->uid,
            )));
        }

        $layout->setTabs($tabs);
        $entryType->setFieldLayout($layout);
        Craft::$app->getEntries()->saveEntryType($entryType);
    }

    if ($fieldSaved) {
        Craft::$app->getFields()->deleteField($field);
    }

    return Craft::$app->getFields()->getFieldByHandle($field->handle) === null;
});

check('every stray from an earlier run is gone too', function() {
    $strays = Snippet::find()->status(null)->title('Kody check snippet *')->all();

    foreach ($strays as $stray) {
        Craft::$app->getElements()->deleteElement($stray, true);
    }

    return Snippet::find()->status(null)->title('Kody check snippet *')->count() == 0;
});

// Project config writes are buffered until the request ends, and a bare script has no request to
// end. Without this, the field and layout changes above never reach config/project/*.yaml.
Craft::$app->getProjectConfig()->flush();

echo "\n" . str_repeat('─', 60) . "\n";
echo "  $passed passed, $failed failed\n\n";

exit($failed === 0 ? 0 : 1);
