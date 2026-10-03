<?php

namespace justinholtweb\kody\elements;

use Craft;
use craft\base\Element;
use craft\elements\conditions\ElementConditionInterface;
use craft\elements\db\ElementQueryInterface;
use craft\elements\User;
use craft\helpers\Cp;
use craft\helpers\Html;
use craft\helpers\StringHelper;
use craft\helpers\UrlHelper;
use craft\validators\UniqueValidator;
use justinholtweb\kody\elements\db\SnippetQuery;
use justinholtweb\kody\models\Code;
use justinholtweb\kody\models\Language;
use justinholtweb\kody\models\RenderOptions;
use justinholtweb\kody\Plugin;
use justinholtweb\kody\records\SnippetRecord;
use Twig\Markup;

/**
 * A named, reusable piece of code.
 *
 * The difference between a snippet and a Kody field is ownership. A field's code belongs to the
 * entry it is on; a snippet's code belongs to the site, and the entries that show it are
 * *referring* to it. Change a snippet and every page showing it changes, which is the entire
 * reason to reach for one.
 *
 * Snippets are deliberately not localised. Code is code — an install-command block does not have
 * a French version, and pretending it might would mean every snippet needed maintaining once per
 * site.
 *
 * @property-read Code $code
 */
class Snippet extends Element
{
    public ?string $handle = null;

    public string $language = 'plaintext';

    public ?string $description = null;

    private ?string $codeText = null;

    public static function displayName(): string
    {
        return Craft::t('kody', 'Snippet');
    }

    public static function lowerDisplayName(): string
    {
        return Craft::t('kody', 'snippet');
    }

    public static function pluralDisplayName(): string
    {
        return Craft::t('kody', 'Snippets');
    }

    public static function pluralLowerDisplayName(): string
    {
        return Craft::t('kody', 'snippets');
    }

    public static function refHandle(): ?string
    {
        return 'kody';
    }

    public static function hasTitles(): bool
    {
        return true;
    }

    public static function hasUris(): bool
    {
        return false;
    }

    public static function hasStatuses(): bool
    {
        return true;
    }

    public static function isLocalized(): bool
    {
        return false;
    }

    public static function trackChanges(): bool
    {
        return true;
    }

    public static function find(): ElementQueryInterface
    {
        return new SnippetQuery(static::class);
    }

    public static function createCondition(): ElementConditionInterface
    {
        // The element type goes to the constructor, as Craft's own elements do it. Passed as a
        // second argument to Conditions::createCondition() it was ignored, and the condition
        // didn't know which element type its rules were for.
        return Craft::createObject(\craft\elements\conditions\ElementCondition::class, [static::class]);
    }

    // The code itself
    // =========================================================================

    public function setCodeText(?string $value): void
    {
        $this->codeText = $value === null ? null : str_replace(["\r\n", "\r"], "\n", $value);
    }

    public function getCodeText(): string
    {
        return $this->codeText ?? '';
    }

    /** The snippet's code as the same value object a Kody field hands out. */
    public function getCode(): Code
    {
        return new Code([
            'code' => $this->getCodeText(),
            'languageId' => $this->language,
            'element' => $this,
        ]);
    }

    public function getLanguageModel(): Language
    {
        return Plugin::getInstance()->languages->get($this->language);
    }

    /** @param array<string, mixed>|RenderOptions|null $options */
    public function render(array|RenderOptions|null $options = null): Markup
    {
        $options = Plugin::getInstance()->getSettings()->renderOptions()->merged($options);

        // A snippet has a name, so it may as well offer it as the caption unless told otherwise.
        if ($options->filename === null && $options->caption === null && $this->title) {
            $options->caption = $this->title;
        }

        return Plugin::getInstance()->renderer->render($this->getCodeText(), $this->language, $options);
    }

    /**
     * What Craft indexes a reference tag on.
     *
     * Paired with `SnippetQuery::$ref`, this is what makes `{kody:site-footer:render}` resolve.
     */
    public function getRef(): ?string
    {
        return $this->handle;
    }

    /**
     * The rendered block, reachable as a property.
     *
     * This is the half of the reference tag that does the work. Craft resolves `{kody:handle:x}`
     * by reading `$element->x`, and falls back to the element's *URL* when no property is named —
     * which for a snippet is nothing at all. So the tag that belongs in a rich-text field is
     * `{kody:handle:render}`, and this is the property it reaches.
     */
    public function getRender(): Markup
    {
        return $this->render();
    }

    /** The reference tag that embeds this snippet, for showing an author what to paste. */
    public function getEmbedCode(): string
    {
        return '{kody:' . $this->handle . ':render}';
    }

    public function __toString(): string
    {
        return (string)($this->title ?: $this->handle ?: static::displayName());
    }

    public function getUiLabel(): string
    {
        return (string)($this->title ?: $this->handle);
    }

    public function getChipLabelHtml(): string
    {
        return Html::tag('span', Html::encode($this->getUiLabel()), ['class' => 'label']);
    }

    protected function cpEditUrl(): ?string
    {
        return UrlHelper::cpUrl('kody/snippets/' . $this->id);
    }

    public function getPostEditUrl(): ?string
    {
        return UrlHelper::cpUrl('kody/snippets');
    }

    public function getLineCount(): int
    {
        return $this->getCode()->getLineCount();
    }

    // Saving
    // =========================================================================

    protected function defineRules(): array
    {
        $rules = parent::defineRules();

        $rules[] = [['handle'], 'required'];
        $rules[] = [['handle'], 'string', 'max' => 255];
        $rules[] = [
            ['handle'],
            'match',
            'pattern' => '/^[a-zA-Z][a-zA-Z0-9_\-]*$/',
            'message' => Craft::t('kody', 'Handles must start with a letter and use only letters, numbers, hyphens and underscores.'),
        ];
        $rules[] = [
            ['handle'],
            UniqueValidator::class,
            'targetClass' => SnippetRecord::class,
            'targetAttribute' => 'handle',
            'caseInsensitive' => true,
            'message' => Craft::t('kody', 'Another snippet already uses that handle.'),
        ];
        $rules[] = [['language'], 'string'];
        $rules[] = [['description'], 'string'];
        $rules[] = [['title'], 'required'];

        return $rules;
    }

    public function attributeLabels(): array
    {
        return array_merge(parent::attributeLabels(), [
            'handle' => Craft::t('kody', 'Handle'),
            'language' => Craft::t('kody', 'Language'),
            'codeText' => Craft::t('kody', 'Code'),
            'description' => Craft::t('kody', 'Description'),
        ]);
    }

    public function beforeSave(bool $isNew): bool
    {
        if (!$this->handle && $this->title) {
            $this->handle = StringHelper::toHandle($this->title);
        }

        $this->language = Plugin::getInstance()->languages->get($this->language)->id;

        return parent::beforeSave($isNew);
    }

    public function afterSave(bool $isNew): void
    {
        if (!$this->propagating) {
            $record = $isNew
                ? new SnippetRecord(['id' => $this->id])
                : SnippetRecord::findOne($this->id) ?? new SnippetRecord(['id' => $this->id]);

            $record->id = $this->id;
            $record->handle = (string)$this->handle;
            $record->language = $this->language;
            $record->code = $this->getCodeText();
            $record->description = $this->description;
            $record->save(false);
        }

        parent::afterSave($isNew);
    }

    // Index
    // =========================================================================

    /** @return array<int, array<string, mixed>> */
    protected static function defineSources(string $context): array
    {
        $sources = [
            [
                'key' => '*',
                'label' => Craft::t('kody', 'All snippets'),
                'criteria' => [],
                'defaultSort' => ['title', 'asc'],
            ],
        ];

        $languages = Plugin::getInstance()->languages;
        $counts = Plugin::getInstance()->snippets->countsByLanguage();

        if ($counts !== []) {
            $sources[] = ['heading' => Craft::t('kody', 'Language')];

            foreach ($counts as $languageId => $count) {
                $sources[] = [
                    'key' => 'language:' . $languageId,
                    'label' => $languages->get($languageId)->label,
                    'badgeCount' => $count,
                    'criteria' => ['language' => $languageId],
                ];
            }
        }

        return $sources;
    }

    /** @return string[] */
    protected static function defineSearchableAttributes(): array
    {
        return ['title', 'handle', 'description', 'codeText'];
    }

    protected function searchKeywords(string $attribute): string
    {
        return $attribute === 'codeText'
            ? $this->getCodeText()
            : parent::searchKeywords($attribute);
    }

    /** @return array<string, mixed> */
    protected static function defineTableAttributes(): array
    {
        return [
            'title' => ['label' => Craft::t('app', 'Title')],
            'handle' => ['label' => Craft::t('kody', 'Handle')],
            'language' => ['label' => Craft::t('kody', 'Language')],
            'lineCount' => ['label' => Craft::t('kody', 'Lines')],
            'description' => ['label' => Craft::t('kody', 'Description')],
            'dateUpdated' => ['label' => Craft::t('app', 'Date Updated')],
            'dateCreated' => ['label' => Craft::t('app', 'Date Created')],
        ];
    }

    /** @return string[] */
    protected static function defineDefaultTableAttributes(string $source): array
    {
        return ['handle', 'language', 'lineCount', 'dateUpdated'];
    }

    /** @return array<string, string> */
    protected static function defineSortOptions(): array
    {
        return [
            'title' => Craft::t('app', 'Title'),
            'kody_snippets.handle' => Craft::t('kody', 'Handle'),
            'kody_snippets.language' => Craft::t('kody', 'Language'),
            'dateUpdated' => Craft::t('app', 'Date Updated'),
            'dateCreated' => Craft::t('app', 'Date Created'),
        ];
    }

    protected function attributeHtml(string $attribute): string
    {
        return match ($attribute) {
            'handle' => Html::tag('code', Html::encode((string)$this->handle)),
            'language' => Html::encode($this->getLanguageModel()->label),
            'lineCount' => (string)$this->getLineCount(),
            'description' => Html::encode(StringHelper::safeTruncate((string)$this->description, 90)),
            default => parent::attributeHtml($attribute),
        };
    }

    public function getSidebarHtml(bool $static): string
    {
        return Cp::fieldHtml('<code>' . Html::encode($this->getEmbedCode()) . '</code>', [
            'label' => Craft::t('kody', 'Reference tag'),
            'instructions' => Craft::t('kody', 'Paste this into any rich-text field to embed the snippet.'),
        ]) . parent::getSidebarHtml($static);
    }

    // Permissions
    // =========================================================================

    public function canView(User $user): bool
    {
        return $user->can(Plugin::PERMISSION_VIEW) || $user->admin;
    }

    public function canSave(User $user): bool
    {
        return $user->can(Plugin::PERMISSION_MANAGE) || $user->admin;
    }

    public function canDuplicate(User $user): bool
    {
        return $this->canSave($user);
    }

    public function canDelete(User $user): bool
    {
        return $user->can(Plugin::PERMISSION_DELETE) || $user->admin;
    }

    public function canCreateDrafts(User $user): bool
    {
        return false;
    }
}
