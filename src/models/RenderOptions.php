<?php

namespace justinholtweb\kody\models;

use craft\base\Model;
use craft\helpers\StringHelper;

/**
 * How a block of code should look on the page.
 *
 * The same option set is used three times over — plugin defaults, per-field defaults, and the
 * overrides a template passes to `.render()` — so a site can set `lineNumbers` once and never
 * think about it again, and still turn it off for the one block where it reads badly.
 */
class RenderOptions extends Model
{
    public const THEME_AUTO = 'auto';
    public const THEME_LIGHT = 'light';
    public const THEME_DARK = 'dark';

    /** @var string|null Overrides the language the code was stored with. */
    public ?string $language = null;

    public bool $lineNumbers = false;

    /** @var int The number the first line is labelled with. */
    public int $startLine = 1;

    /** @var int[] Lines to call out, 1-indexed and relative to the code, not to `startLine`. */
    public array $highlightLines = [];

    /** @var bool Whether long lines soft-wrap instead of scrolling. */
    public bool $wrap = false;

    /** @var string|null A CSS length. Taller blocks scroll inside the figure. */
    public ?string $maxHeight = null;

    public bool $copyButton = false;

    /** @var string|null Shown in the caption, and used as the filename when the code is copied. */
    public ?string $filename = null;

    /** @var string|null Free text shown in the caption. */
    public ?string $caption = null;

    /** @var bool Whether to show the language name in the corner. */
    public bool $showLanguage = false;

    /** @var string One of the THEME_* constants. `auto` follows the visitor's colour scheme. */
    public string $theme = self::THEME_AUTO;

    public int $tabSize = 4;

    /** @var bool Strip the indentation every line shares. Templates indent code; pages should not. */
    public bool $dedent = true;

    /** @var bool Drop blank leading and trailing lines. */
    public bool $trim = true;

    /** @var string Extra classes for the wrapping figure. */
    public string $class = '';

    /** @var string|null An id for the wrapping figure. */
    public ?string $id = null;

    /**
     * Accepts `[3, 7]`, `'3,7'`, `'3, 7-9'` or `'3..5'`.
     *
     * @param mixed $value
     */
    public function setHighlightLines(mixed $value): void
    {
        $this->highlightLines = self::parseLineList($value);
    }

    /** @return int[] */
    public function getHighlightLines(): array
    {
        return $this->highlightLines;
    }

    /** @return int[] */
    public static function parseLineList(mixed $value): array
    {
        if ($value === null || $value === '' || $value === []) {
            return [];
        }

        if (is_int($value)) {
            return [$value];
        }

        $parts = is_array($value)
            ? $value
            : (preg_split('~\s*,\s*~', trim((string)$value), -1, PREG_SPLIT_NO_EMPTY) ?: []);

        $lines = [];

        foreach ($parts as $part) {
            $part = trim((string)$part);

            if ($part === '') {
                continue;
            }

            if (preg_match('~^(\d+)\s*(?:-|\.\.|…)\s*(\d+)$~', $part, $m)) {
                $from = (int)$m[1];
                $to = (int)$m[2];

                if ($from > $to) {
                    [$from, $to] = [$to, $from];
                }

                // A range is a convenience, not an invitation to allocate a million integers.
                $to = min($to, $from + 9999);

                for ($i = $from; $i <= $to; $i++) {
                    $lines[] = $i;
                }

                continue;
            }

            if (ctype_digit($part)) {
                $lines[] = (int)$part;
            }
        }

        $lines = array_values(array_unique(array_filter($lines, static fn(int $n): bool => $n > 0)));
        sort($lines);

        return $lines;
    }

    /**
     * A copy with overrides applied. Unknown keys are ignored rather than fatal, so a template that
     * passes a misspelt option gets the default instead of a 500.
     *
     * @param array<string, mixed>|RenderOptions|null $overrides
     */
    public function merged(array|self|null $overrides): self
    {
        if ($overrides === null) {
            return clone $this;
        }

        if ($overrides instanceof self) {
            $overrides = $overrides->toArray();
        }

        $clone = clone $this;

        foreach ($overrides as $key => $value) {
            if ($value === null && $key !== 'maxHeight' && $key !== 'filename' && $key !== 'caption' && $key !== 'language' && $key !== 'id') {
                continue;
            }

            $key = StringHelper::toCamelCase((string)$key);

            if ($key === 'highlightLines') {
                $clone->setHighlightLines($value);
                continue;
            }

            if (!property_exists($clone, $key)) {
                continue;
            }

            // Written into a `style` attribute, where HTML escaping stops nothing: one CSS length,
            // no declarations.
            if ($key === 'maxHeight' && $value !== null && !preg_match('/^[\w\s.%(),+*\/-]+$/', (string)$value)) {
                continue;
            }

            $clone->$key = self::coerce($clone->$key, $value);
        }

        return $clone;
    }

    /**
     * Coerce a loosely typed template value to whatever the property already holds.
     *
     * Twig hands over the string `'0'` for a checkbox and the string `'4'` for a number, and typed
     * properties do not accept either.
     */
    private static function coerce(mixed $current, mixed $value): mixed
    {
        if (is_bool($current)) {
            return is_string($value)
                ? !in_array(strtolower($value), ['', '0', 'false', 'no', 'off'], true)
                : (bool)$value;
        }

        if (is_int($current)) {
            return (int)$value;
        }

        if (is_array($current)) {
            return is_array($value) ? $value : self::parseLineList($value);
        }

        if ($value === null) {
            return null;
        }

        return is_scalar($value) ? (string)$value : $current;
    }

    /** @return array<string, mixed> */
    public function toOptionArray(): array
    {
        return [
            'language' => $this->language,
            'lineNumbers' => $this->lineNumbers,
            'startLine' => $this->startLine,
            'highlightLines' => $this->highlightLines,
            'wrap' => $this->wrap,
            'maxHeight' => $this->maxHeight,
            'copyButton' => $this->copyButton,
            'filename' => $this->filename,
            'caption' => $this->caption,
            'showLanguage' => $this->showLanguage,
            'theme' => $this->theme,
            'tabSize' => $this->tabSize,
            'dedent' => $this->dedent,
            'trim' => $this->trim,
            'class' => $this->class,
            'id' => $this->id,
        ];
    }

    protected function defineRules(): array
    {
        return [
            [['startLine', 'tabSize'], 'integer', 'min' => 0],
            [['theme'], 'in', 'range' => [self::THEME_AUTO, self::THEME_LIGHT, self::THEME_DARK]],
        ];
    }
}
