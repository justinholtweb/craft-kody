<?php

namespace justinholtweb\kody\services;

use Craft;
use craft\base\Component;
use justinholtweb\kody\highlight\Token;
use justinholtweb\kody\highlight\Tokenizer;
use justinholtweb\kody\models\Language;
use justinholtweb\kody\Plugin;

/**
 * Server-side syntax highlighting.
 *
 * The point of doing this on the server is what the browser then *doesn't* have to do: no
 * highlighter bundle, no highlighting pass on load, no flash of unhighlighted code, and code blocks
 * that are already coloured in view-source, in an RSS reader, in an email, and with JavaScript off.
 *
 * The cost is that highlighting has to happen once per distinct block of code, so it is cached by
 * content — the same snippet on a thousand pages is tokenized once.
 */
class Highlighter extends Component
{
    /** Bump when the grammars or the emitted markup change, so old cache entries fall away. */
    public const CACHE_VERSION = 3;

    public const CACHE_TAG = 'kody:highlight';

    /** @var array<string, string> Per-request memo, in front of the cache. */
    private array $memo = [];

    /**
     * Highlight code, returning the HTML that belongs inside a `<code>` element.
     *
     * @param string|null $language Id, alias or file extension. Unknown names render as plain text.
     */
    public function highlight(?string $code, ?string $language): string
    {
        $code = $this->normalize((string)$code);

        if ($code === '') {
            return '';
        }

        return $this->cached($code, $language, false);
    }

    /**
     * Highlight code and return it as one HTML string per line, with spans closed at the end of
     * each line and reopened at the start of the next.
     *
     * Line-level markup is what line numbers and line highlighting need, and a token that spans
     * lines — a block comment, a heredoc — cannot simply be split down the middle without leaving
     * unbalanced tags behind.
     *
     * @return string[]
     */
    public function highlightLines(?string $code, ?string $language): array
    {
        $code = $this->normalize((string)$code);

        if ($code === '') {
            return [''];
        }

        return explode("\n", $this->cached($code, $language, true));
    }

    private function cached(string $code, ?string $language, bool $perLine): string
    {
        $resolved = Plugin::getInstance()->languages->get($language);
        $rules = $resolved->rules();

        // Nothing to do for a language with no grammar, and nothing worth caching either.
        if ($rules === []) {
            return $perLine
                ? implode("\n", array_map(
                    static fn(string $line): string => Tokenizer::escape($line),
                    explode("\n", $code),
                ))
                : Tokenizer::escape($code);
        }

        if (strlen($code) > Tokenizer::MAX_LENGTH) {
            return Tokenizer::escape($code);
        }

        $key = 'kody:hl:' . self::CACHE_VERSION . ':' . $resolved->id . ':' . ($perLine ? 'l' : 'f')
            . ':' . md5($code);

        if (isset($this->memo[$key])) {
            return $this->memo[$key];
        }

        $settings = Plugin::getInstance()->getSettings();

        $generate = function() use ($code, $rules, $perLine): string {
            $stream = Tokenizer::tokenize($code, $rules);

            return $perLine
                ? implode("\n", $this->toLines($stream))
                : Tokenizer::stringify($stream);
        };

        if (!$settings->cacheHighlighting) {
            return $this->memo[$key] = $generate();
        }

        return $this->memo[$key] = Craft::$app->getCache()->getOrSet(
            $key,
            $generate,
            $settings->highlightCacheDuration ?: null,
        );
    }

    /**
     * Walk a token stream and produce one HTML string per source line, keeping every span balanced.
     *
     * @param array<int, string|Token> $stream
     * @return string[]
     */
    private function toLines(array $stream): array
    {
        $lines = [''];
        $stack = [];

        $this->emit($stream, $lines, $stack);

        return $lines;
    }

    /**
     * @param array<int, string|Token>|string|Token $node
     * @param string[] $lines
     * @param string[] $stack Open span classes, outermost first.
     */
    private function emit(array|string|Token $node, array &$lines, array &$stack): void
    {
        if (is_array($node)) {
            foreach ($node as $child) {
                $this->emit($child, $lines, $stack);
            }

            return;
        }

        if (is_string($node)) {
            $segments = explode("\n", $node);

            foreach ($segments as $i => $segment) {
                if ($i > 0) {
                    // Close everything that is open, start the next line, open it all again.
                    $lines[count($lines) - 1] .= str_repeat('</span>', count($stack));
                    $lines[] = '';

                    foreach ($stack as $type) {
                        $lines[count($lines) - 1] .= '<span class="k-' . $type . '">';
                    }
                }

                $lines[count($lines) - 1] .= Tokenizer::escape($segment);
            }

            return;
        }

        $lines[count($lines) - 1] .= '<span class="k-' . $node->type . '">';
        $stack[] = $node->type;

        $this->emit($node->content, $lines, $stack);

        array_pop($stack);
        $lines[count($lines) - 1] .= '</span>';
    }

    /** Line endings normalised, and no trailing newline to produce a phantom final line. */
    public function normalize(string $code): string
    {
        $code = str_replace(["\r\n", "\r"], "\n", $code);

        return rtrim($code, "\n");
    }

    /** Whether a language can be highlighted server-side. */
    public function canHighlight(?string $language): bool
    {
        return Plugin::getInstance()->languages->get($language)->isHighlightable();
    }

    /** @return Language[] */
    public function supported(): array
    {
        return array_values(Plugin::getInstance()->languages->highlightable());
    }
}
