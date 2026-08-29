<?php

namespace justinholtweb\kody\highlight;

/**
 * One highlighted run of source text.
 *
 * `$content` is either a plain string or a list of nested strings and Tokens — nesting is how a
 * `<script>` block keeps its tag highlighted as markup while its body is highlighted as
 * JavaScript, and how a Twig tag keeps its `{%` punctuation distinct from the expression inside.
 */
final class Token
{
    /**
     * @param string $type Short token class, rendered as `k-<type>`. See {@see Tokenizer::TYPES}.
     * @param string|array<int, string|Token> $content
     */
    public function __construct(
        public readonly string $type,
        public readonly string|array $content,
    ) {
    }

    /** The raw source text this token covers, with nesting flattened away. */
    public function text(): string
    {
        if (is_string($this->content)) {
            return $this->content;
        }

        $out = '';

        foreach ($this->content as $node) {
            $out .= is_string($node) ? $node : $node->text();
        }

        return $out;
    }
}
