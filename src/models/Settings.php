<?php

namespace justinholtweb\kody\models;

use craft\base\Model;

/**
 * Plugin settings.
 *
 * Nothing here is `required`. A required plugin setting makes a fresh install unable to save *any*
 * setting until that one is filled in, because Craft validates the whole model on every save.
 */
class Settings extends Model
{
    // The editor
    // =========================================================================

    /** @var string The language a newly added Kody field starts on. */
    public string $defaultLanguage = 'twig';

    /** @var string Control-panel editor theme: `auto`, `vs` or `vs-dark`. */
    public string $editorTheme = 'auto';

    public int $editorFontSize = 14;

    /** @var int How many lines tall a field is before it grows to fit its content. */
    public int $editorMinRows = 10;

    /**
     * @var int The tallest a field grows before it starts scrolling. 0 means never scroll.
     *
     * A field that grows without limit turns a thousand-line stylesheet into a thousand-line page,
     * and the Save button ends up a very long way from the top of it.
     */
    public int $editorMaxRows = 40;

    public bool $editorLineNumbers = true;

    public bool $editorMinimap = false;

    public bool $editorWordWrap = true;

    /**
     * @var bool Whether Twig fields get Craft API and Twig autocomplete.
     *
     * The autocomplete endpoint reflects over Craft's own classes to build its list, so it is only
     * offered where it makes sense — a CSS field asking for `craft.entries` completions would be
     * noise, and generating them is not free.
     */
    public bool $autocomplete = true;

    // Front-end rendering
    // =========================================================================

    /** @var bool Whether `.render()` registers Kody's stylesheet. Turn off to ship your own. */
    public bool $registerFrontendAssets = true;

    public bool $cacheHighlighting = true;

    /** @var int Seconds. 0 uses Craft's default cache duration. */
    public int $highlightCacheDuration = 0;

    // Default render options
    // =========================================================================

    public bool $renderLineNumbers = false;

    public bool $renderCopyButton = true;

    public bool $renderShowLanguage = true;

    public bool $renderWrap = false;

    public string $renderTheme = RenderOptions::THEME_AUTO;

    public int $renderTabSize = 4;

    public ?string $renderMaxHeight = null;

    public bool $renderDedent = true;

    public bool $renderTrim = true;

    // Safety
    // =========================================================================

    /**
     * @var bool Whether `.eval()` may execute a Kody field's contents as a Twig template.
     *
     * Off, and it stays off unless somebody deliberately turns it on. Code in a content field is
     * written by whoever can edit that entry; running it as Twig hands them everything Twig can
     * reach. There are sites where that is exactly the point, and this is how they say so.
     */
    public bool $allowTwigRendering = false;

    /**
     * The plugin-wide render defaults, as a {@see RenderOptions}.
     *
     * Every render starts from this and layers the field's and the template's overrides on top.
     */
    public function renderOptions(): RenderOptions
    {
        return new RenderOptions([
            'lineNumbers' => $this->renderLineNumbers,
            'copyButton' => $this->renderCopyButton,
            'showLanguage' => $this->renderShowLanguage,
            'wrap' => $this->renderWrap,
            'theme' => $this->renderTheme,
            'tabSize' => $this->renderTabSize,
            'maxHeight' => $this->renderMaxHeight,
            'dedent' => $this->renderDedent,
            'trim' => $this->renderTrim,
        ]);
    }

    protected function defineRules(): array
    {
        return [
            [['defaultLanguage', 'editorTheme', 'renderTheme'], 'string'],
            [['editorFontSize'], 'integer', 'min' => 8, 'max' => 32],
            [['editorMinRows'], 'integer', 'min' => 1, 'max' => 200],
            [['editorMaxRows', 'highlightCacheDuration', 'renderTabSize'], 'integer', 'min' => 0],
            [['renderTabSize'], 'integer', 'max' => 16],
            [
                ['editorLineNumbers', 'editorMinimap', 'editorWordWrap', 'autocomplete',
                    'registerFrontendAssets', 'cacheHighlighting', 'renderLineNumbers',
                    'renderCopyButton', 'renderShowLanguage', 'renderWrap', 'renderDedent',
                    'renderTrim', 'allowTwigRendering', ],
                'boolean',
            ],
            [['editorTheme'], 'in', 'range' => ['auto', 'vs', 'vs-dark']],
            [
                ['renderTheme'],
                'in',
                'range' => [RenderOptions::THEME_AUTO, RenderOptions::THEME_LIGHT, RenderOptions::THEME_DARK],
            ],
            [['renderMaxHeight'], 'string', 'max' => 32],
            [['renderMaxHeight'], 'default', 'value' => null],
        ];
    }
}
