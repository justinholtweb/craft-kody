<?php

namespace justinholtweb\kody\twig;

use justinholtweb\kody\models\RenderOptions;
use justinholtweb\kody\Plugin;
use Twig\Extension\AbstractExtension;
use Twig\Markup;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Filters and functions, for when `craft.kody.render(…)` is more ceremony than the line deserves.
 *
 * ```twig
 * {{ entry.body|kody('twig') }}
 * {{ kodySnippet('install-command') }}
 * ```
 */
class Extension extends AbstractExtension
{
    public function getName(): string
    {
        return 'Kody';
    }

    /** @return TwigFilter[] */
    public function getFilters(): array
    {
        return [
            new TwigFilter('kody', [$this, 'render'], ['is_safe' => ['html']]),
            new TwigFilter('kodyHighlight', [$this, 'highlight'], ['is_safe' => ['html']]),
            new TwigFilter('kodyInline', [$this, 'inline'], ['is_safe' => ['html']]),
        ];
    }

    /** @return TwigFunction[] */
    public function getFunctions(): array
    {
        return [
            new TwigFunction('kody', [$this, 'render'], ['is_safe' => ['html']]),
            new TwigFunction('kodySnippet', [$this, 'snippet'], ['is_safe' => ['html']]),
        ];
    }

    /** @param array<string, mixed>|RenderOptions|null $options */
    public function render(mixed $code, ?string $language = null, array|RenderOptions|null $options = null): Markup
    {
        return (new KodyVariable())->render($code, $language, $options);
    }

    public function highlight(mixed $code, ?string $language = null): Markup
    {
        return (new KodyVariable())->highlight($code, $language);
    }

    public function inline(mixed $code, ?string $language = null): Markup
    {
        return (new KodyVariable())->inline($code, $language);
    }

    /** @param array<string, mixed>|RenderOptions|null $options */
    public function snippet(?string $handle, array|RenderOptions|null $options = null): Markup
    {
        return Plugin::getInstance()->snippets->render($handle, $options);
    }
}
