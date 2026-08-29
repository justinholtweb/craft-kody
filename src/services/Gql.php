<?php

namespace justinholtweb\kody\services;

use craft\base\Component;
use craft\gql\GqlEntityRegistry;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use justinholtweb\kody\elements\Snippet;
use justinholtweb\kody\models\Code;
use justinholtweb\kody\Plugin;

/**
 * GraphQL types for Kody values.
 *
 * A headless front end asking for a code field wants three different things at three different
 * times: the raw source to hand to its own editor, the highlighted HTML so it does not need a
 * highlighter, and the language so it can label the block. All three are here, and which one costs
 * anything is decided by what the query actually selects.
 */
class Gql extends Component
{
    public function codeType(): Type
    {
        return GqlEntityRegistry::getOrCreate(
            GqlEntityRegistry::prefixTypeName('KodyCode'),
            fn(): ObjectType => new ObjectType([
                'name' => GqlEntityRegistry::prefixTypeName('KodyCode'),
                'description' => 'A block of code stored in a Kody field.',
                'fields' => [
                    'code' => [
                        'type' => Type::string(),
                        'description' => 'The source, exactly as it was typed.',
                        'resolve' => static fn(?Code $c): ?string => $c?->code,
                    ],
                    'language' => [
                        'type' => Type::string(),
                        'description' => 'The language id, e.g. `twig`.',
                        'resolve' => static fn(?Code $c): ?string => $c?->languageId,
                    ],
                    'languageLabel' => [
                        'type' => Type::string(),
                        'description' => 'The language’s display name, e.g. `Twig`.',
                        'resolve' => static fn(?Code $c): ?string => $c?->getLanguage()->label,
                    ],
                    'lineCount' => [
                        'type' => Type::int(),
                        'resolve' => static fn(?Code $c): int => $c?->getLineCount() ?? 0,
                    ],
                    'characterCount' => [
                        'type' => Type::int(),
                        'resolve' => static fn(?Code $c): int => $c?->getCharacterCount() ?? 0,
                    ],
                    'highlighted' => [
                        'type' => Type::string(),
                        'description' => 'The code highlighted server-side, ready to drop inside a `<code>` element.',
                        'resolve' => static fn(?Code $c): ?string => $c === null
                            ? null
                            : Plugin::getInstance()->highlighter->highlight($c->code, $c->languageId),
                    ],
                    'html' => [
                        'type' => Type::string(),
                        'description' => 'The complete rendered code block, caption and all.',
                        'resolve' => static fn(?Code $c): ?string => $c === null
                            ? null
                            : (string)$c->render(),
                    ],
                ],
            ]),
        );
    }

    public function snippetType(): Type
    {
        return GqlEntityRegistry::getOrCreate(
            GqlEntityRegistry::prefixTypeName('KodySnippet'),
            fn(): ObjectType => new ObjectType([
                'name' => GqlEntityRegistry::prefixTypeName('KodySnippet'),
                'description' => 'A reusable snippet from the Kody library.',
                'fields' => [
                    'id' => [
                        'type' => Type::int(),
                        'resolve' => static fn(?Snippet $s): ?int => $s?->id,
                    ],
                    'title' => [
                        'type' => Type::string(),
                        'resolve' => static fn(?Snippet $s): ?string => $s?->title,
                    ],
                    'handle' => [
                        'type' => Type::string(),
                        'resolve' => static fn(?Snippet $s): ?string => $s?->handle,
                    ],
                    'description' => [
                        'type' => Type::string(),
                        'resolve' => static fn(?Snippet $s): ?string => $s?->description,
                    ],
                    'language' => [
                        'type' => Type::string(),
                        'resolve' => static fn(?Snippet $s): ?string => $s?->language,
                    ],
                    'code' => [
                        'type' => Type::string(),
                        'resolve' => static fn(?Snippet $s): ?string => $s?->getCodeText(),
                    ],
                    'highlighted' => [
                        'type' => Type::string(),
                        'resolve' => static fn(?Snippet $s): ?string => $s === null
                            ? null
                            : Plugin::getInstance()->highlighter->highlight($s->getCodeText(), $s->language),
                    ],
                    'html' => [
                        'type' => Type::string(),
                        'resolve' => static fn(?Snippet $s): ?string => $s === null ? null : (string)$s->render(),
                    ],
                ],
            ]),
        );
    }
}
