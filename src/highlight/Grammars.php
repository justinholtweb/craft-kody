<?php

namespace justinholtweb\kody\highlight;

/**
 * The bundled grammars.
 *
 * Each is an ordered list of {@see Tokenizer} rules. Order is the whole design: comments and
 * strings come first so that every rule after them can be written as if the source contained no
 * comments and no strings, which is why these stay short enough to read.
 *
 * Every pattern carries `u`. Source with invalid UTF-8 in it makes PCRE fail, the tokenizer
 * notices and hands back plain text — which is the right answer for bytes we cannot safely split.
 */
final class Grammars
{
    /** @var array<string, array<int, array<string, mixed>>> */
    private static array $cache = [];

    /** @return array<int, array<string, mixed>> */
    public static function get(string $id): array
    {
        if (isset(self::$cache[$id])) {
            return self::$cache[$id];
        }

        $method = 'grammar' . ucfirst($id);

        return self::$cache[$id] = method_exists(self::class, $method)
            ? self::$method()
            : [];
    }

    public static function has(string $id): bool
    {
        return $id !== '' && method_exists(self::class, 'grammar' . ucfirst($id));
    }

    /** @return string[] */
    public static function ids(): array
    {
        $ids = [];

        foreach (get_class_methods(self::class) as $method) {
            if (str_starts_with($method, 'grammar')) {
                $ids[] = lcfirst(substr($method, 7));
            }
        }

        sort($ids);

        return $ids;
    }

    // Shared fragments
    // =========================================================================

    /**
     * Quoted strings, single and double, with backslash escapes and no newlines.
     *
     * Forbidding the newline matters: an unterminated quote in a half-written field should colour
     * one line oddly, not swallow the rest of the document.
     *
     * @return array<string, mixed>
     */
    private static function quotedStrings(): array
    {
        return ['t' => 'str', 'p' => '~"(?:[^"\\\\\r\n]|\\\\.)*"|\'(?:[^\'\\\\\r\n]|\\\\.)*\'~u'];
    }

    /** @return array<string, mixed> */
    private static function cComments(): array
    {
        return ['t' => 'com', 'p' => '~/\*[\s\S]*?(?:\*/|$)|//[^\r\n]*~u'];
    }

    /** @return array<string, mixed> */
    private static function numbers(): array
    {
        return ['t' => 'num', 'p' => '~\b0[xX][\da-fA-F_]+\b|\b0[bB][01_]+\b|\b\d[\d_]*(?:\.[\d_]+)?(?:[eE][+-]?\d+)?\b~u'];
    }

    /** Build a `\b(?:a|b|c)\b` keyword rule from a space-separated list. */
    private static function words(string $type, string $list, string $flags = 'u'): array
    {
        $words = preg_split('~\s+~', trim($list)) ?: [];

        return ['t' => $type, 'p' => '~\b(?:' . implode('|', array_map(
            static fn(string $w): string => preg_quote($w, '~'),
            $words,
        )) . ')\b~' . $flags];
    }

    // Markup — HTML, XML, and the base Twig builds on
    // =========================================================================

    /**
     * The inside of a single tag: `<a href="x">` split into punctuation, name, attributes, values.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function tagInsides(): array
    {
        return [
            ['t' => 'pun', 'p' => '~^</?~u'],
            ['t' => 'pun', 'p' => '~/?>$~u'],
            ['t' => 'tag', 'p' => '~^[\w:.-]+~u'],
            // The lead-in is `=` plus whitespace, so the value is the token and the `=` stays
            // available for the punctuation rule below.
            ['t' => 'atv', 'p' => '~(=\s*)("[^"]*"|\'[^\']*\'|[^\s"\'=<>`]+)~u', 'lb' => true],
            ['t' => 'pun', 'p' => '~=~u'],
            ['t' => 'atn', 'p' => '~[^\s=<>/]+~u'],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private static function markupRules(): array
    {
        return [
            ['t' => 'com', 'p' => '~<!--[\s\S]*?(?:-->|$)~u'],
            ['t' => 'mta', 'p' => '~<!DOCTYPE[^>]*>|<\?[\s\S]*?\?>|<!\[CDATA\[[\s\S]*?\]\]>~ui'],
            [
                't' => 'tag',
                'p' => '~</?[A-Za-z][\w:.-]*(?:\s(?:[^<>"\']|"[^"]*"|\'[^\']*\')*)?/?>~u',
                'in' => self::tagInsides(),
            ],
            ['t' => 'esc', 'p' => '~&#?[\w]+;~u'],
        ];
    }

    /**
     * `<style>` and `<script>` bodies, highlighted as CSS and JavaScript.
     *
     * The sub-grammar runs the tag rule first, so the opening and closing tags are claimed as
     * markup and only the body is left as plain text for the language rules to pick up.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function embeddedRules(): array
    {
        $tagRule = self::markupRules()[2];

        return [
            [
                't' => 'mta',
                'p' => '~<style\b[^>]*>[\s\S]*?</style\s*>~ui',
                'in' => array_merge([$tagRule], self::grammarCss()),
            ],
            [
                't' => 'mta',
                'p' => '~<script\b(?![^>]*\btype\s*=\s*["\']?(?:text/template|text/x-template))[^>]*>[\s\S]*?</script\s*>~ui',
                'in' => array_merge([$tagRule], self::grammarJavascript()),
            ],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private static function grammarMarkup(): array
    {
        return array_merge(self::embeddedRules(), self::markupRules());
    }

    /** @return array<int, array<string, mixed>> */
    private static function grammarHtml(): array
    {
        return self::grammarMarkup();
    }

    /** @return array<int, array<string, mixed>> */
    private static function grammarXml(): array
    {
        return self::markupRules();
    }

    // Twig
    // =========================================================================

    /** @return array<int, array<string, mixed>> */
    private static function twigExpression(): array
    {
        return [
            ['t' => 'pun', 'p' => '~^\{[\{%]-?|-?[\}%]\}$~u'],
            self::quotedStrings(),
            self::words('kwd', 'if else elseif endif for endfor set endset block endblock extends
                include import from as macro endmacro use embed endembed filter endfilter apply
                endapply autoescape endautoescape verbatim endverbatim do flush with only deprecated
                switch case default endswitch cache endcache nav endnav paginate exit header
                redirect requireLogin requireGuest requirePermission css endcss js endjs html
                endhtml script endscript tag endtag namespace endnamespace dd'),
            self::words('bln', 'true false null none TRUE FALSE NULL'),
            // A filter is the name after a pipe. The pipe is the lead-in so it stays punctuation.
            ['t' => 'flt', 'p' => '~(\|\s*)([a-zA-Z_]\w*)~u', 'lb' => true],
            ['t' => 'fun', 'p' => '~[a-zA-Z_]\w*(?=\s*\()~u'],
            self::numbers(),
            self::words('opr', 'not and or b-and b-or b-xor in is matches starts ends'),
            ['t' => 'opr', 'p' => '~=>|\?\?|[=<>!+\-*/%\~?:]+~u'],
            ['t' => 'pun', 'p' => '~[\[\]{}(),.|]~u'],
            // Bare identifiers are deliberately left as plain text. `var` is reserved for
            // variables that announce themselves with a sigil — `$brand`, `$this`, `$1` — and a
            // Twig expression is nothing *but* identifiers, so colouring them all would turn
            // `{{ entry.author.fullName }}` into one long stripe of accent colour.
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private static function twigRules(): array
    {
        return [
            ['t' => 'com', 'p' => '~\{#[\s\S]*?(?:#\}|$)~u'],
            ['t' => 'del', 'p' => '~\{%-?[\s\S]*?(?:-?%\}|$)~u', 'in' => self::twigExpression()],
            ['t' => 'del', 'p' => '~\{\{-?[\s\S]*?(?:-?\}\}|$)~u', 'in' => self::twigExpression()],
        ];
    }

    /**
     * Twig first, markup second.
     *
     * Twig has to win, because a tag like `<a href="{{ url }}">` is one markup match and the
     * expression lives *inside* an attribute value. Claim the expression first and the tag rule
     * simply matches around it.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function grammarTwig(): array
    {
        return array_merge(self::twigRules(), self::embeddedRules(), self::markupRules());
    }

    /** @return array<int, array<string, mixed>> */
    private static function grammarLiquid(): array
    {
        return array_merge([
            ['t' => 'com', 'p' => '~\{%-?\s*comment\s*-?%\}[\s\S]*?\{%-?\s*endcomment\s*-?%\}~u'],
            ['t' => 'del', 'p' => '~\{%-?[\s\S]*?(?:-?%\}|$)~u', 'in' => self::twigExpression()],
            ['t' => 'del', 'p' => '~\{\{-?[\s\S]*?(?:-?\}\}|$)~u', 'in' => self::twigExpression()],
        ], self::markupRules());
    }

    // Stylesheets
    // =========================================================================

    /** @return array<int, array<string, mixed>> */
    private static function cssRules(): array
    {
        return [
            self::quotedStrings(),
            ['t' => 'mta', 'p' => '~@[\w-]+~u'],
            ['t' => 'sel', 'p' => '~[^{}\s;@][^{};@]*?(?=\s*\{)~u'],
            // A property is a name that reaches a colon, having started a declaration.
            ['t' => 'prp', 'p' => '~([{;]\s*|^\s*)(--[\w-]+|[a-zA-Z-]+)(?=\s*:)~um', 'lb' => true],
            ['t' => 'bln', 'p' => '~!important\b|\bcurrentColor\b|\binherit\b|\binitial\b|\bunset\b~ui'],
            ['t' => 'num', 'p' => '~#[0-9a-fA-F]{3,8}\b|\b\d*\.?\d+(?:px|em|rem|ex|ch|%|vh|vw|vmin|vmax|s|ms|deg|rad|turn|fr|pt|pc|cm|mm|in|dpi|dppx)?\b~u'],
            ['t' => 'fun', 'p' => '~[\w-]+(?=\()~u'],
            ['t' => 'pun', 'p' => '~[{}();:,]~u'],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private static function grammarCss(): array
    {
        return array_merge([
            ['t' => 'com', 'p' => '~/\*[\s\S]*?(?:\*/|$)~u'],
        ], self::cssRules());
    }

    /** @return array<int, array<string, mixed>> */
    private static function grammarScss(): array
    {
        return array_merge([
            self::cComments(),
            ['t' => 'var', 'p' => '~\$[\w-]+~u'],
            ['t' => 'mta', 'p' => '~@(?:use|forward|import|mixin|include|extend|function|return|if|else|each|for|while|content|at-root|debug|warn|error)\b~u'],
            ['t' => 'opr', 'p' => '~&~u'],
        ], self::cssRules());
    }

    /** @return array<int, array<string, mixed>> */
    private static function grammarLess(): array
    {
        return array_merge([
            self::cComments(),
            ['t' => 'var', 'p' => '~@[\w-]+(?=\s*:)|@\{[\w-]+\}~u'],
            ['t' => 'opr', 'p' => '~&~u'],
        ], self::cssRules());
    }

    // JavaScript family
    // =========================================================================

    /** @return array<int, array<string, mixed>> */
    private static function grammarJavascript(): array
    {
        return [
            self::cComments(),
            [
                't' => 'str',
                'p' => '~`(?:[^`\\\\$]|\\\\[\s\S]|\$(?!\{))*`|"(?:[^"\\\\\r\n]|\\\\.)*"|\'(?:[^\'\\\\\r\n]|\\\\.)*\'~u',
            ],
            // Template literals with interpolation: the `${...}` holes are highlighted as code.
            [
                't' => 'str',
                'p' => '~`(?:[^`\\\\]|\\\\[\s\S])*`~u',
                'in' => [
                    ['t' => 'del', 'p' => '~\$\{[^{}]*\}~u'],
                ],
            ],
            self::words('kwd', 'as async await break case catch class const continue debugger
                default delete do else enum export extends finally for from function get if
                implements import in instanceof interface let new of package private protected
                public readonly return satisfies set static super switch this throw try typeof
                var void while with yield abstract declare namespace type keyof infer asserts is
                override accessor using'),
            self::words('bln', 'true false null undefined NaN Infinity globalThis'),
            ['t' => 'cls', 'p' => '~\b[A-Z][\w$]*\b~u'],
            ['t' => 'fun', 'p' => '~#?[a-zA-Z_$][\w$]*(?=\s*\()~u'],
            self::numbers(),
            ['t' => 'opr', 'p' => '~=>|\?\?=?|\.\.\.|[+\-*/%=<>!&|^\~?:]+~u'],
            ['t' => 'pun', 'p' => '~[{}\[\]();,.]~u'],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private static function grammarTypescript(): array
    {
        return self::grammarJavascript();
    }

    /** @return array<int, array<string, mixed>> */
    private static function grammarJson(): array
    {
        return [
            ['t' => 'com', 'p' => '~//[^\r\n]*|/\*[\s\S]*?(?:\*/|$)~u'],
            ['t' => 'atn', 'p' => '~"(?:[^"\\\\]|\\\\.)*"(?=\s*:)~u'],
            ['t' => 'str', 'p' => '~"(?:[^"\\\\]|\\\\.)*"~u'],
            ['t' => 'bln', 'p' => '~\b(?:true|false|null)\b~u'],
            ['t' => 'num', 'p' => '~-?\b\d+(?:\.\d+)?(?:[eE][+-]?\d+)?\b~u'],
            ['t' => 'pun', 'p' => '~[{}\[\],:]~u'],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private static function grammarGraphql(): array
    {
        return [
            ['t' => 'com', 'p' => '~#[^\r\n]*~u'],
            ['t' => 'str', 'p' => '~"""[\s\S]*?"""|"(?:[^"\\\\\r\n]|\\\\.)*"~u'],
            self::words('kwd', 'query mutation subscription fragment on type input enum interface
                union schema scalar directive extend implements repeatable'),
            ['t' => 'var', 'p' => '~\$\w+~u'],
            ['t' => 'mta', 'p' => '~@\w+|\.\.\.~u'],
            ['t' => 'bln', 'p' => '~\b(?:true|false|null)\b~u'],
            ['t' => 'cls', 'p' => '~\b[A-Z]\w*\b~u'],
            ['t' => 'atn', 'p' => '~\b[a-zA-Z_]\w*(?=\s*:)~u'],
            self::numbers(),
            ['t' => 'pun', 'p' => '~[{}\[\]():,=!&|]~u'],
        ];
    }

    // PHP
    // =========================================================================

    /** @return array<int, array<string, mixed>> */
    private static function grammarPhp(): array
    {
        return [
            ['t' => 'mta', 'p' => '~<\?php\b|<\?=|\?>~u'],
            ['t' => 'com', 'p' => '~/\*[\s\S]*?(?:\*/|$)|//[^\r\n]*|#(?!\[)[^\r\n]*~u'],
            ['t' => 'mta', 'p' => '~\#\[[^\]]*\]~u'],
            [
                't' => 'str',
                'p' => '~<<<\'(\w+)\'[\s\S]*?^\s*\1|<<<"?(\w+)"?[\s\S]*?^\s*\2|"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'~um',
            ],
            ['t' => 'var', 'p' => '~\$\w+~u'],
            self::words('kwd', 'abstract and array as break callable case catch class clone const
                continue declare default do echo else elseif empty enddeclare endfor endforeach
                endif endswitch endwhile enum extends final finally fn for foreach function global
                goto if implements include include_once instanceof insteadof interface isset list
                match namespace new or print private protected public readonly require require_once
                return static switch throw trait try unset use var while xor yield'),
            self::words('bln', 'true false null TRUE FALSE NULL self parent this int float string
                bool void never mixed iterable object'),
            ['t' => 'fun', 'p' => '~\b[a-zA-Z_]\w*(?=\s*\()~u'],
            ['t' => 'cls', 'p' => '~\b[A-Z]\w*\b~u'],
            self::numbers(),
            ['t' => 'opr', 'p' => '~=>|->|\?->|::|\?\?=?|<=>|\.\.\.|[+\-*/%.=<>!&|^\~?:]+~u'],
            ['t' => 'pun', 'p' => '~[{}\[\]();,\\\\]~u'],
        ];
    }

    // Data and config
    // =========================================================================

    /** @return array<int, array<string, mixed>> */
    private static function grammarYaml(): array
    {
        return [
            ['t' => 'com', 'p' => '~(^|\s)(\#[^\r\n]*)~um', 'lb' => true],
            ['t' => 'mta', 'p' => '~^(?:---|\.\.\.)\s*$~um'],
            ['t' => 'atn', 'p' => '~^(\s*(?:-\s+)*)([^\s:#][^:#\r\n]*?)(?=\s*:(?:\s|$))~um', 'lb' => true],
            self::quotedStrings(),
            ['t' => 'mta', 'p' => '~[&*]\w+|!!?[\w/]+~u'],
            ['t' => 'bln', 'p' => '~\b(?:true|false|null|yes|no|on|off)\b|\~~ui'],
            self::numbers(),
            ['t' => 'pun', 'p' => '~[:\-\[\]{},]|[|>][+-]?$~um'],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private static function grammarIni(): array
    {
        return [
            ['t' => 'com', 'p' => '~^\s*[;#][^\r\n]*~um'],
            ['t' => 'mta', 'p' => '~^\s*\[[^\]\r\n]*\]~um'],
            ['t' => 'atn', 'p' => '~^(\s*)([\w.$"\'-]+)(?=\s*=)~um', 'lb' => true],
            self::quotedStrings(),
            ['t' => 'bln', 'p' => '~\b(?:true|false|null|yes|no|on|off)\b~ui'],
            self::numbers(),
            ['t' => 'pun', 'p' => '~[=,\[\]{}]~u'],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private static function grammarToml(): array
    {
        return self::grammarIni();
    }

    /** @return array<int, array<string, mixed>> */
    private static function grammarSql(): array
    {
        return [
            ['t' => 'com', 'p' => '~--[^\r\n]*|/\*[\s\S]*?(?:\*/|$)~u'],
            ['t' => 'str', 'p' => '~\'(?:[^\']|\'\')*\'|`[^`]*`|"[^"]*"~u'],
            self::words('kwd', 'select from where insert into values update set delete create alter
                drop table view index on as inner left right full outer join union all distinct
                group by order having limit offset asc desc and or not null is in like between
                exists case when then else end primary key foreign references unique default
                constraint cascade begin commit rollback transaction with recursive returning
                truncate grant revoke database schema procedure function trigger using', 'ui'),
            self::words('bln', 'true false null', 'ui'),
            ['t' => 'fun', 'p' => '~\b\w+(?=\s*\()~u'],
            self::numbers(),
            ['t' => 'opr', 'p' => '~[<>=!]+|\|\||[+\-*/%]~u'],
            ['t' => 'pun', 'p' => '~[();,.]~u'],
        ];
    }

    // Prose and diffs
    // =========================================================================

    /** @return array<int, array<string, mixed>> */
    private static function grammarMarkdown(): array
    {
        return [
            ['t' => 'com', 'p' => '~<!--[\s\S]*?(?:-->|$)~u'],
            ['t' => 'cod', 'p' => '~^```[\s\S]*?(?:^```|\z)|^\~\~\~[\s\S]*?(?:^\~\~\~|\z)~um'],
            ['t' => 'cod', 'p' => '~`[^`\r\n]+`~u'],
            ['t' => 'hdr', 'p' => '~^#{1,6}[ \t][^\r\n]*|^[^\r\n]+\r?\n[=-]{2,}\s*$~um'],
            ['t' => 'del', 'p' => '~^\s*(?:---|\*\*\*|___)\s*$~um'],
            ['t' => 'url', 'p' => '~!?\[[^\]\r\n]*\]\([^)\r\n]*\)|^\s*\[[^\]\r\n]+\]:[^\r\n]*|<https?://[^>\s]+>~um'],
            ['t' => 'bld', 'p' => '~\*\*(?:[^*\r\n]|\*(?!\*))+\*\*|__(?:[^_\r\n]|_(?!_))+__~u'],
            ['t' => 'ita', 'p' => '~\*[^*\r\n]+\*|_[^_\r\n]+_~u'],
            ['t' => 'str', 'p' => '~^\s*>[^\r\n]*~um'],
            ['t' => 'pun', 'p' => '~^\s*(?:[-*+]|\d+\.)(?=\s)~um'],
            ['t' => 'atn', 'p' => '~^\s*\|[^\r\n]*\|\s*$~um'],
        ];
    }

    /**
     * Unified diff.
     *
     * File headers first: `---` and `+++` start with the same characters as removals and
     * additions, and they are neither.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function grammarDiff(): array
    {
        return [
            ['t' => 'mta', 'p' => '~^(?:diff|index|new file|deleted file|old mode|new mode|similarity|rename)[^\r\n]*|^(?:---|\+\+\+)[^\r\n]*|^@@[^\r\n]*~um'],
            ['t' => 'dfa', 'p' => '~^\+[^\r\n]*~um'],
            ['t' => 'dfr', 'p' => '~^-[^\r\n]*~um'],
            ['t' => 'com', 'p' => '~^\\\\[^\r\n]*~um'],
        ];
    }

    // Shells and scripting
    // =========================================================================

    /** @return array<int, array<string, mixed>> */
    private static function grammarShell(): array
    {
        return [
            ['t' => 'mta', 'p' => '~^#![^\r\n]*~u'],
            ['t' => 'com', 'p' => '~(^|\s)(\#[^\r\n]*)~um', 'lb' => true],
            ['t' => 'str', 'p' => '~"(?:[^"\\\\]|\\\\.)*"|\'[^\']*\'~u'],
            ['t' => 'var', 'p' => '~\$\{[^}]*\}|\$[\w@*#?$!-]+~u'],
            self::words('kwd', 'if then elif else fi for while until do done case esac function
                in return exit break continue local export readonly declare unset shift source
                trap eval exec set'),
            self::words('fun', 'echo printf cd ls cp mv rm mkdir rmdir touch cat head tail grep sed
                awk find sort uniq wc chmod chown ln pwd which curl wget tar gzip ssh scp git
                docker composer npm yarn php node make sudo apt yum brew systemctl'),
            self::numbers(),
            ['t' => 'opr', 'p' => '~&&|\|\||[|&;<>]+|=~u'],
            ['t' => 'pun', 'p' => '~[(){}\[\]]~u'],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private static function grammarBash(): array
    {
        return self::grammarShell();
    }

    /** @return array<int, array<string, mixed>> */
    private static function grammarPython(): array
    {
        return [
            ['t' => 'str', 'p' => '~(?:[rbuf]{0,2})(?:"""[\s\S]*?"""|\'\'\'[\s\S]*?\'\'\')~ui'],
            ['t' => 'com', 'p' => '~#[^\r\n]*~u'],
            ['t' => 'str', 'p' => '~(?:[rbuf]{0,2})(?:"(?:[^"\\\\\r\n]|\\\\.)*"|\'(?:[^\'\\\\\r\n]|\\\\.)*\')~ui'],
            ['t' => 'mta', 'p' => '~^\s*@[\w.]+~um'],
            self::words('kwd', 'and as assert async await break class continue def del elif else
                except finally for from global if import in is lambda nonlocal not or pass raise
                return try while with yield match case'),
            self::words('bln', 'True False None self cls NotImplemented Ellipsis'),
            ['t' => 'fun', 'p' => '~\b[a-zA-Z_]\w*(?=\s*\()~u'],
            ['t' => 'cls', 'p' => '~\b[A-Z]\w*\b~u'],
            self::numbers(),
            ['t' => 'opr', 'p' => '~->|:=|\*\*|//|[+\-*/%=<>!&|^\~@]+~u'],
            ['t' => 'pun', 'p' => '~[{}\[\]();,.:]~u'],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private static function grammarDockerfile(): array
    {
        return [
            ['t' => 'com', 'p' => '~^\s*#[^\r\n]*~um'],
            ['t' => 'kwd', 'p' => '~^\s*(?:FROM|RUN|CMD|LABEL|MAINTAINER|EXPOSE|ENV|ADD|COPY|ENTRYPOINT|VOLUME|USER|WORKDIR|ARG|ONBUILD|STOPSIGNAL|HEALTHCHECK|SHELL)\b~umi'],
            ['t' => 'str', 'p' => '~"(?:[^"\\\\]|\\\\.)*"|\'[^\']*\'~u'],
            ['t' => 'var', 'p' => '~\$\{[^}]*\}|\$\w+~u'],
            ['t' => 'opr', 'p' => '~\bAS\b|=|\\\\$~umi'],
            self::numbers(),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private static function grammarPlaintext(): array
    {
        return [];
    }
}
