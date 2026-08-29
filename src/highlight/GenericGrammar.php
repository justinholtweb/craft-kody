<?php

namespace justinholtweb\kody\highlight;

/**
 * A grammar built from a keyword list rather than written by hand.
 *
 * Most curly-brace languages agree on the parts that carry the colour: comments, strings, numbers,
 * a capitalised type name, a name followed by an open paren. What actually differs between Java
 * and Kotlin and Go, for the purposes of reading a code block on a web page, is the keyword list.
 *
 * So languages that do not earn a hand-written grammar get one of these. It is honestly worse than
 * a real grammar — it does not know that Go has no ternary or that Rust lifetimes are not
 * characters — but it is a great deal better than a wall of one colour, and it costs one line per
 * language instead of forty.
 */
final class GenericGrammar
{
    /**
     * @param string $keywords Space-separated keywords.
     * @param string $constants Space-separated literals and built-in constants.
     * @param string $lineComment Line-comment marker, or '' for none.
     * @param bool $blockComments Whether the language has C-style block comments.
     * @return array<int, array<string, mixed>>
     */
    public static function build(
        string $keywords,
        string $constants = 'true false null',
        string $lineComment = '//',
        bool $blockComments = true,
    ): array {
        $rules = [];

        $commentAlternatives = [];

        if ($blockComments) {
            $commentAlternatives[] = '/\*[\s\S]*?(?:\*/|$)';
        }

        if ($lineComment !== '') {
            $commentAlternatives[] = preg_quote($lineComment, '~') . '[^\r\n]*';
        }

        if ($commentAlternatives !== []) {
            $rules[] = ['t' => 'com', 'p' => '~' . implode('|', $commentAlternatives) . '~u'];
        }

        $rules[] = [
            't' => 'str',
            'p' => '~"""[\s\S]*?"""|"(?:[^"\\\\\r\n]|\\\\.)*"|\'(?:[^\'\\\\\r\n]|\\\\.)*\'|`(?:[^`\\\\]|\\\\.)*`~u',
        ];

        $rules[] = self::wordRule('kwd', $keywords);

        if (trim($constants) !== '') {
            $rules[] = self::wordRule('bln', $constants);
        }

        $rules[] = ['t' => 'mta', 'p' => '~^\s*(?:#|@)[\w.\[]+~um'];
        $rules[] = ['t' => 'cls', 'p' => '~\b[A-Z][\w$]*\b~u'];
        $rules[] = ['t' => 'fun', 'p' => '~\b[a-zA-Z_][\w$]*(?=\s*\()~u'];
        $rules[] = ['t' => 'var', 'p' => '~[\$@][\w$]+~u'];
        $rules[] = [
            't' => 'num',
            'p' => '~\b0[xX][\da-fA-F_]+\b|\b0[bB][01_]+\b|\b\d[\d_]*(?:\.[\d_]+)?(?:[eE][+-]?\d+)?[a-zA-Z]*\b~u',
        ];
        $rules[] = ['t' => 'opr', 'p' => '~=>|->|::|<-|\.\.=?|[+\-*/%=<>!&|^\~?:]+~u'];
        $rules[] = ['t' => 'pun', 'p' => '~[{}\[\]();,.]~u'];

        return $rules;
    }

    /** @return array<string, mixed> */
    private static function wordRule(string $type, string $list): array
    {
        $words = array_filter(preg_split('~\s+~', trim($list)) ?: []);

        return ['t' => $type, 'p' => '~\b(?:' . implode('|', array_map(
            static fn(string $w): string => preg_quote($w, '~'),
            $words,
        )) . ')\b~u'];
    }
}
