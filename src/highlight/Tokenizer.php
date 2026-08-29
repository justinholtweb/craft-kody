<?php

namespace justinholtweb\kody\highlight;

/**
 * A small ordered-rule tokenizer.
 *
 * A grammar is an ordered list of rules. Each rule is applied across the whole stream, but **only
 * to the parts of it that are still plain text** — once a run has been claimed by a token, no
 * later rule can reach inside it. That single property is what makes grammars readable: put
 * comments and strings first and nothing that follows has to defend itself against the possibility
 * of being inside one. A `#` in `url("#fff")` is not a comment, because the string rule already
 * took it.
 *
 * Rule shape:
 *
 * ```php
 * [
 *     't' => 'com',            // token type -> `k-com`
 *     'p' => '~//[^\r\n]*~',   // pattern; must not be anchored with a bare ^ unless /m
 *     'lb' => true,            // optional: capture group 1 is *lead-in*, not part of the token
 *     'in' => [ ...rules ],    // optional: sub-grammar applied to the matched text
 * ]
 * ```
 */
final class Tokenizer
{
    /**
     * Every token type the bundled grammars emit. Themes style these and nothing else, so adding a
     * type here without adding it to the stylesheet gets you unstyled output, not a crash.
     */
    public const TYPES = [
        'com' => 'Comment',
        'str' => 'String',
        'num' => 'Number',
        'kwd' => 'Keyword',
        'bln' => 'Boolean or constant',
        'fun' => 'Function name',
        'cls' => 'Class or type name',
        'var' => 'Variable',
        'opr' => 'Operator',
        'pun' => 'Punctuation',
        'tag' => 'Tag name',
        'atn' => 'Attribute or key name',
        'atv' => 'Attribute value',
        'sel' => 'Selector',
        'prp' => 'Property',
        'del' => 'Template delimiter',
        'flt' => 'Filter',
        'mta' => 'Meta, directive or preprocessor',
        'esc' => 'Escape or entity',
        'url' => 'Link',
        'hdr' => 'Heading',
        'bld' => 'Bold',
        'ita' => 'Italic',
        'cod' => 'Inline code',
        'dfa' => 'Diff addition',
        'dfr' => 'Diff removal',
    ];

    /**
     * Inputs longer than this are handed back as plain text rather than tokenized.
     *
     * Highlighting is regex work over a stream that gets split up rule by rule, so its cost climbs
     * with both the size of the input and the number of rules. A quarter of a megabyte of source
     * in one field is already past the point where a human reads it on a web page.
     */
    public const MAX_LENGTH = 262144;

    /** Guard against a pathological grammar recursing forever through `in`. */
    private const MAX_DEPTH = 12;

    /**
     * @param array<int, array<string, mixed>> $grammar
     * @return array<int, string|Token>
     */
    public static function tokenize(string $text, array $grammar, int $depth = 0): array
    {
        if ($text === '' || $grammar === [] || $depth > self::MAX_DEPTH) {
            return $text === '' ? [] : [$text];
        }

        $stream = [$text];

        foreach ($grammar as $rule) {
            if (!isset($rule['t'], $rule['p'])) {
                continue;
            }

            $stream = self::applyRule($stream, $rule, $depth);

            // A backtrack or recursion limit means the rest of this pass saw a truncated view of
            // the subject, so the stream can no longer be trusted. Plain text is the honest answer.
            if (preg_last_error() !== PREG_NO_ERROR) {
                return [$text];
            }
        }

        return $stream;
    }

    /**
     * @param array<int, string|Token> $stream
     * @param array<string, mixed> $rule
     * @return array<int, string|Token>
     */
    private static function applyRule(array $stream, array $rule, int $depth): array
    {
        $out = [];

        foreach ($stream as $node) {
            if (!is_string($node)) {
                $out[] = $node;
                continue;
            }

            if ($node === '') {
                continue;
            }

            $length = strlen($node);
            $offset = 0;

            while ($offset < $length && preg_match($rule['p'], $node, $m, PREG_OFFSET_CAPTURE, $offset)) {
                [$matched, $start] = $m[0];

                // A rule that can match the empty string would otherwise spin here forever.
                if ($matched === '') {
                    $offset = $start + 1;
                    continue;
                }

                // Lead-in: group 1 established the context but is not part of the token, so it goes
                // back into the stream as plain text and the token starts after it.
                if (!empty($rule['lb']) && isset($m[1]) && $m[1][0] !== '') {
                    $lead = strlen($m[1][0]);
                    $start += $lead;
                    $matched = substr($matched, $lead);

                    if ($matched === '') {
                        $offset = $start;
                        continue;
                    }
                }

                if ($start > $offset) {
                    $out[] = substr($node, $offset, $start - $offset);
                }

                $out[] = new Token($rule['t'], isset($rule['in'])
                    ? self::tokenize($matched, $rule['in'], $depth + 1)
                    : $matched);

                $offset = $start + strlen($matched);
            }

            if ($offset < $length) {
                $out[] = substr($node, $offset);
            }
        }

        return $out;
    }

    /**
     * Render a token stream to HTML.
     *
     * @param array<int, string|Token>|string|Token $node
     */
    public static function stringify(array|string|Token $node, string $prefix = 'k-'): string
    {
        if (is_string($node)) {
            return self::escape($node);
        }

        if (is_array($node)) {
            $out = '';

            foreach ($node as $child) {
                $out .= self::stringify($child, $prefix);
            }

            return $out;
        }

        return '<span class="' . $prefix . $node->type . '">'
            . self::stringify(is_string($node->content) ? $node->content : $node->content, $prefix)
            . '</span>';
    }

    public static function escape(string $text): string
    {
        // Double-encoding stays on. Source that literally reads `&amp;` has to display as
        // `&amp;` — decoding it once on the way out would show the reader `&` and quietly
        // change the code they are being shown.
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
