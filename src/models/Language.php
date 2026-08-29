<?php

namespace justinholtweb\kody\models;

use craft\base\Model;
use justinholtweb\kody\highlight\GenericGrammar;
use justinholtweb\kody\highlight\Grammars;

/**
 * One language Kody knows about.
 *
 * A language has two independent halves and they are allowed to disagree:
 *
 * - **`monaco`** — what the control-panel editor colours it as. Monaco ships grammars for
 *   seventy-odd languages and Kody uses all of them, so the editing experience is good for
 *   everything in this registry.
 * - **`grammar`** — what Kody's own server-side highlighter colours it as, if anything. That list
 *   is shorter, because every entry on it is code somebody has to maintain.
 *
 * A language with no grammar still edits beautifully; it just renders as plain text on the front
 * end, which is the correct thing to do rather than guessing.
 */
class Language extends Model
{
    public const GROUP_TEMPLATING = 'templating';
    public const GROUP_WEB = 'web';
    public const GROUP_DATA = 'data';
    public const GROUP_BACKEND = 'backend';
    public const GROUP_SYSTEMS = 'systems';
    public const GROUP_PROSE = 'prose';

    /** @var string The stable id. This is what gets stored in the field and put in `language-*`. */
    public string $id = 'plaintext';

    public string $label = 'Plain text';

    /** @var string The Monaco language id used by the control-panel editor. */
    public string $monaco = 'plaintext';

    public string $group = self::GROUP_WEB;

    /** @var string[] Other names this language answers to. */
    public array $aliases = [];

    /** @var string[] File extensions, without the dot. Used for downloads and copy filenames. */
    public array $extensions = [];

    /**
     * @var string|null A {@see Grammars} id, when a hand-written grammar exists for this language.
     */
    public ?string $grammar = null;

    /**
     * @var array{0: string, 1?: string, 2?: string, 3?: bool}|null
     *      A {@see GenericGrammar::build()} argument list, for languages highlighted from a keyword
     *      list rather than a hand-written grammar.
     */
    public ?array $generic = null;

    /** Whether Kody can highlight this language server-side. */
    public function isHighlightable(): bool
    {
        return $this->grammar !== null || $this->generic !== null;
    }

    /**
     * The rule list to hand the tokenizer. Empty means "render as plain text".
     *
     * @return array<int, array<string, mixed>>
     */
    public function rules(): array
    {
        if ($this->grammar !== null) {
            return Grammars::get($this->grammar);
        }

        if ($this->generic !== null) {
            return GenericGrammar::build(...$this->generic);
        }

        return [];
    }

    /** The extension a downloaded or copied file should carry. */
    public function extension(): string
    {
        return $this->extensions[0] ?? 'txt';
    }

    public function __toString(): string
    {
        return $this->id;
    }
}
