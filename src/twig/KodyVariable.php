<?php

namespace justinholtweb\kody\twig;

use Craft;
use craft\base\Component;
use justinholtweb\kody\elements\db\SnippetQuery;
use justinholtweb\kody\elements\Snippet;
use justinholtweb\kody\models\Code;
use justinholtweb\kody\models\Language;
use justinholtweb\kody\models\RenderOptions;
use justinholtweb\kody\Plugin;
use Twig\Markup;

/**
 * `craft.kody` — the whole plugin, from a template.
 *
 * Everything here works on loose code too, not only on Kody fields. A README pulled off disk, a
 * config file, a string built in the template: if you can get it into a variable, Kody will
 * highlight it.
 */
class KodyVariable extends Component
{
    /**
     * The finished code block.
     *
     * ```twig
     * {{ craft.kody.render(source, 'php', { lineNumbers: true, filename: 'Plugin.php' }) }}
     * ```
     *
     * @param array<string, mixed>|RenderOptions|null $options
     */
    public function render(mixed $code, ?string $language = null, array|RenderOptions|null $options = null): Markup
    {
        if ($code instanceof Code) {
            return $code->render($options);
        }

        if ($code instanceof Snippet) {
            return $code->render($options);
        }

        return Plugin::getInstance()->renderer->render((string)$code, $language, $options);
    }

    /** Just the highlighted source, for sites that want to write their own wrapper. */
    public function highlight(mixed $code, ?string $language = null): Markup
    {
        if ($code instanceof Code) {
            return $code->highlight();
        }

        return new Markup(
            Plugin::getInstance()->highlighter->highlight((string)$code, $language),
            Craft::$app->charset,
        );
    }

    /** An inline `<code>`. */
    public function inline(mixed $code, ?string $language = null): Markup
    {
        if ($code instanceof Code) {
            return $code->inline();
        }

        return Plugin::getInstance()->renderer->renderInline((string)$code, $language);
    }

    /** One snippet by handle, or null. */
    public function snippet(?string $handle): ?Snippet
    {
        return Plugin::getInstance()->snippets->getByHandle($handle);
    }

    /**
     * A snippet query, for listing the library.
     *
     * ```twig
     * {% for snippet in craft.kody.snippets({ language: 'twig' }).all() %}
     * ```
     *
     * @param array<string, mixed> $criteria
     */
    public function snippets(array $criteria = []): SnippetQuery
    {
        $query = Plugin::getInstance()->snippets->find();

        if ($criteria !== []) {
            Craft::configure($query, $criteria);
        }

        return $query;
    }

    /** @return array<string, Language> */
    public function languages(): array
    {
        return Plugin::getInstance()->languages->all();
    }

    /** Resolve a language by id, alias or extension. Never null. */
    public function language(?string $name): Language
    {
        return Plugin::getInstance()->languages->get($name);
    }

    /**
     * The languages Kody can highlight on the front end.
     *
     * @return array<string, Language>
     */
    public function highlightable(): array
    {
        return Plugin::getInstance()->languages->highlightable();
    }

    public function canHighlight(?string $language): bool
    {
        return Plugin::getInstance()->highlighter->canHighlight($language);
    }
}
