<?php

namespace justinholtweb\kody\models;

use ArrayAccess;
use Countable;
use Craft;
use craft\base\ElementInterface;
use craft\base\Model;
use craft\helpers\Json;
use justinholtweb\kody\fields\CodeField;
use justinholtweb\kody\Plugin;
use Stringable;
use Twig\Markup;
use yii\base\InvalidConfigException;

/**
 * What a Kody field hands to a template.
 *
 * Printing it gives the code, so `<pre>{{ entry.snippet }}</pre>` does the obvious thing and Twig
 * escapes it for you. Everything past that is a method:
 *
 * ```twig
 * {{ entry.snippet.render({ lineNumbers: true, filename: 'footer.twig' }) }}
 * {{ entry.snippet.language.label }}   {# "Twig" #}
 * {% if entry.snippet %}…{% endif %}   {# false when the field is empty #}
 * ```
 *
 * `count()` is the number of lines, which is what makes the emptiness check above read naturally
 * and `|length` mean something useful.
 */
class Code extends Model implements Stringable, Countable, ArrayAccess
{
    /** @var string The code exactly as it was typed, with line endings normalised to `\n`. */
    public string $code = '';

    /** @var string The language id. Always a valid one — unknown names resolve to `plaintext`. */
    public string $languageId = 'plaintext';

    public ?CodeField $field = null;

    public ?ElementInterface $element = null;

    public function __construct($config = [])
    {
        // Accept the stored shape, a bare string, or nothing at all.
        if (isset($config['language']) && !isset($config['languageId'])) {
            $config['languageId'] = (string)$config['language'];
            unset($config['language']);
        }

        parent::__construct($config);
    }

    public function init(): void
    {
        parent::init();

        $this->code = str_replace(["\r\n", "\r"], "\n", $this->code);
        $this->languageId = Plugin::getInstance()->languages->get($this->languageId)->id;
    }

    public function __toString(): string
    {
        return $this->code;
    }

    /** Number of lines. Zero for an empty field, which is what makes `{% if %}` work. */
    public function count(): int
    {
        return $this->getIsEmpty() ? 0 : substr_count($this->code, "\n") + 1;
    }

    public function getIsEmpty(): bool
    {
        return trim($this->code) === '';
    }

    public function getIsNotEmpty(): bool
    {
        return !$this->getIsEmpty();
    }

    public function getLanguage(): Language
    {
        return Plugin::getInstance()->languages->get($this->languageId);
    }

    /** @return string[] */
    public function getLines(): array
    {
        return $this->code === '' ? [] : explode("\n", $this->code);
    }

    public function getLineCount(): int
    {
        return $this->count();
    }

    public function getCharacterCount(): int
    {
        return mb_strlen($this->code);
    }

    /** The filename this code would sensibly be saved as, extension included. */
    public function getFilename(): string
    {
        return 'code.' . $this->getLanguage()->extension();
    }

    /**
     * The finished code block: figure, caption, line numbers, copy button, the lot.
     *
     * @param array<string, mixed>|RenderOptions|null $options
     */
    public function render(array|RenderOptions|null $options = null): Markup
    {
        return Plugin::getInstance()->renderer->render(
            $this->code,
            $this->languageId,
            $this->resolveOptions($options),
        );
    }

    /** Just the highlighted code, with no wrapper. For sites that bring their own markup. */
    public function highlight(): Markup
    {
        return new Markup(
            Plugin::getInstance()->highlighter->highlight($this->code, $this->languageId),
            Craft::$app->charset,
        );
    }

    /** An inline `<code>`, for code that belongs in a sentence. */
    public function inline(): Markup
    {
        return Plugin::getInstance()->renderer->renderInline($this->code, $this->languageId);
    }

    /**
     * Execute the code as a Twig template and return what it produced.
     *
     * Off unless both the plugin setting and the field setting say otherwise, because this runs
     * whatever the last person to edit this entry typed. See {@see Settings::$allowTwigRendering}.
     *
     * @param array<string, mixed> $variables
     * @throws InvalidConfigException if Twig rendering has not been enabled for this field.
     */
    public function eval(array $variables = []): Markup
    {
        if (!$this->canEval()) {
            throw new InvalidConfigException(
                'Twig rendering is not enabled for this Kody field. Turn on “Allow Twig rendering” '
                . 'in the plugin settings and in the field’s settings before calling .eval().',
            );
        }

        $variables += ['element' => $this->element, 'entry' => $this->element];

        return new Markup(
            Craft::$app->getView()->renderString($this->code, $variables),
            Craft::$app->charset,
        );
    }

    public function canEval(): bool
    {
        return Plugin::getInstance()->getSettings()->allowTwigRendering
            && $this->field?->allowTwigRendering === true;
    }

    /**
     * The decoded value, for a field holding JSON or YAML-ish key/value data.
     *
     * Returns null rather than throwing when the code does not parse — a half-typed JSON field is
     * a normal state for a draft to be in, not a reason to 500 the page.
     */
    public function getJson(): mixed
    {
        if ($this->getIsEmpty()) {
            return null;
        }

        try {
            return Json::decode($this->code);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Whether the code parses as JSON. */
    public function getIsValidJson(): bool
    {
        return !$this->getIsEmpty() && json_validate($this->code);
    }

    /** @param array<string, mixed>|RenderOptions|null $options */
    private function resolveOptions(array|RenderOptions|null $options): RenderOptions
    {
        $base = $this->field?->renderOptions() ?? Plugin::getInstance()->getSettings()->renderOptions();

        return $base->merged($options);
    }

    /**
     * The stored shape. Two keys, not one blob, so each can carry its own functional index.
     *
     * @return array<string, string>
     */
    public function serialize(): array
    {
        return ['code' => $this->code, 'language' => $this->languageId];
    }

    // ArrayAccess — so `value.code` and `value['code']` both work, and so a Kody value survives
    // being passed to anything that expects the raw stored array.
    // =========================================================================

    public function offsetExists(mixed $offset): bool
    {
        return in_array($offset, ['code', 'language', 'languageId'], true);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return match ($offset) {
            'code' => $this->code,
            'language', 'languageId' => $this->languageId,
            default => null,
        };
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        match ($offset) {
            'code' => $this->code = (string)$value,
            'language', 'languageId' => $this->languageId = (string)$value,
            default => null,
        };
    }

    public function offsetUnset(mixed $offset): void
    {
        $this->offsetSet($offset, '');
    }

    protected function defineRules(): array
    {
        return [
            [['code', 'languageId'], 'string'],
            [['code'], 'default', 'value' => ''],
        ];
    }
}
