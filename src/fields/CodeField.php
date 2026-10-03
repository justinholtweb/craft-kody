<?php

namespace justinholtweb\kody\fields;

use Craft;
use craft\base\ElementInterface;
use craft\base\Field;
use craft\base\SortableFieldInterface;
use craft\helpers\Db;
use craft\helpers\Html;
use craft\helpers\Json;
use craft\helpers\StringHelper;
use GraphQL\Type\Definition\Type;
use justinholtweb\kody\models\Code;
use justinholtweb\kody\models\RenderOptions;
use justinholtweb\kody\Plugin;
use justinholtweb\kody\web\assets\editor\EditorAsset;
use Twig\Error\Error as TwigError;
use Twig\Source;
use yii\db\ExpressionInterface;
use yii\db\Schema;

/**
 * The Kody field: a real code editor in the control panel.
 *
 * Monaco — the editor from VS Code — by way of nystudio107's CodeEditor library, which already
 * solves the hard parts (bundling Monaco for a Craft asset bundle, Twig and Craft API
 * autocomplete, a single-line mode) and stops just short of being a field. This is the field.
 */
class CodeField extends Field implements SortableFieldInterface
{
    public const LANGUAGE_FIXED = 'fixed';
    public const LANGUAGE_CHOOSE = 'choose';

    /**
     * @var string Whether the language is set by the field or chosen per entry.
     *
     * A field on a "Code sample" entry type wants `choose`; a field called "Custom CSS" is `fixed`
     * and asking the author what language their CSS is in would be silly.
     */
    public string $languageMode = self::LANGUAGE_FIXED;

    /** @var string The language, when fixed — or the one a new value starts on, when chosen. */
    public string $language = 'twig';

    /** @var string[] Which languages the author may pick from. Empty means all of them. */
    public array $allowedLanguages = [];

    public string $defaultValue = '';

    public string $placeholder = '';

    /** @var int Minimum height, in lines. */
    public int $minRows = 10;

    /** @var int Maximum height in lines before the editor scrolls. 0 grows without limit. */
    public int $maxRows = 40;

    /** @var string `auto`, `vs` or `vs-dark`. `auto` follows the operating system. */
    public string $editorTheme = 'auto';

    public int $fontSize = 14;

    public bool $lineNumbers = true;

    public bool $minimap = false;

    public bool $wordWrap = true;

    /** @var bool Twig and Craft API autocomplete. Only ever offered on Twig fields. */
    public bool $autocomplete = true;

    /** @var bool Refuse to save code that does not parse, for the languages Kody can parse. */
    public bool $validateSyntax = false;

    /** @var int Character limit. 0 for none. */
    public int $maxLength = 0;

    /** @var bool Whether `.eval()` may run this field's contents as a Twig template. */
    public bool $allowTwigRendering = false;

    // Render defaults, layered over the plugin's and under the template's.
    public bool $renderLineNumbers = false;
    public bool $renderCopyButton = true;
    public bool $renderShowLanguage = true;
    public bool $renderWrap = false;
    public int $renderTabSize = 4;
    public ?string $renderMaxHeight = null;

    public static function displayName(): string
    {
        return Craft::t('kody', 'Code');
    }

    public static function icon(): string
    {
        return 'code';
    }

    public static function phpType(): string
    {
        return '\\' . Code::class;
    }

    /**
     * Two columns, not one blob.
     *
     * Craft gives every key of an associative field value its own functional index, so storing the
     * language separately means `.kody.language` can be queried and sorted without a `LIKE` over
     * JSON-escaped text.
     *
     * @return array<string, string>
     */
    public static function dbType(): array
    {
        return [
            'code' => Schema::TYPE_TEXT,
            'language' => Schema::TYPE_STRING,
        ];
    }

    /**
     * `kodyCode(['language' => 'twig'])` filters on the language key; anything else is matched
     * against the code, which is what Craft's default does with the first key of `dbType()`.
     */
    public static function queryCondition(array $instances, mixed $value, array &$params): array|string|ExpressionInterface|false|null
    {
        if (is_array($value) && array_key_exists('language', $value)) {
            $valueSql = static::valueSql($instances, 'language');

            if ($valueSql === null) {
                return false;
            }

            return Db::parseParam($valueSql, $value['language'], columnType: Schema::TYPE_STRING);
        }

        return parent::queryCondition($instances, $value, $params);
    }

    public function useFieldset(): bool
    {
        return true;
    }

    // Settings
    // =========================================================================

    public function getSettingsHtml(): ?string
    {
        $languages = Plugin::getInstance()->languages;

        return Craft::$app->getView()->renderTemplate('kody/_field/settings', [
            'field' => $this,
            'languageOptions' => $languages->options(),
            'allLanguages' => $languages->all(),
            'highlightable' => array_keys($languages->highlightable()),
            'settings' => Plugin::getInstance()->getSettings(),
        ]);
    }

    protected function defineRules(): array
    {
        return array_merge(parent::defineRules(), [
            [['languageMode'], 'in', 'range' => [self::LANGUAGE_FIXED, self::LANGUAGE_CHOOSE]],
            [['language', 'editorTheme', 'defaultValue', 'placeholder'], 'string'],
            [['minRows'], 'integer', 'min' => 1, 'max' => 200],
            [['maxRows', 'maxLength'], 'integer', 'min' => 0],
            [['fontSize'], 'integer', 'min' => 8, 'max' => 32],
            [['renderTabSize'], 'integer', 'min' => 1, 'max' => 16],
            [['allowedLanguages'], 'safe'],
            [['renderMaxHeight'], 'string', 'max' => 32],
        ]);
    }

    /**
     * The languages this field offers, in registry order.
     *
     * @return array<int, array<string, mixed>>
     */
    public function languageOptions(): array
    {
        return Plugin::getInstance()->languages->options($this->allowedLanguages);
    }

    public function isLanguageChoosable(): bool
    {
        return $this->languageMode === self::LANGUAGE_CHOOSE;
    }

    /** The render defaults this field contributes, over the plugin's. */
    public function renderOptions(): RenderOptions
    {
        return Plugin::getInstance()->getSettings()->renderOptions()->merged([
            'lineNumbers' => $this->renderLineNumbers,
            'copyButton' => $this->renderCopyButton,
            'showLanguage' => $this->renderShowLanguage,
            'wrap' => $this->renderWrap,
            'tabSize' => $this->renderTabSize,
            'maxHeight' => $this->renderMaxHeight,
        ]);
    }

    // Values
    // =========================================================================

    public function normalizeValue(mixed $value, ?ElementInterface $element = null): mixed
    {
        if ($value instanceof Code) {
            $value->field = $this;
            $value->element = $element;

            return $value;
        }

        $code = '';
        $language = $this->language;

        if (is_string($value) && $value !== '') {
            // Out of the content column this is JSON; out of a `setFieldValue()` call in somebody's
            // migration it is very likely just the code.
            $decoded = null;

            if (str_starts_with(ltrim($value), '{')) {
                try {
                    $decoded = Json::decode($value);
                } catch (\Throwable) {
                    $decoded = null;
                }
            }

            if (is_array($decoded) && (isset($decoded['code']) || isset($decoded['language']))) {
                $value = $decoded;
            } else {
                $code = $value;
                $value = null;
            }
        }

        if (is_array($value)) {
            $code = (string)($value['code'] ?? '');
            $language = (string)($value['language'] ?? $value['languageId'] ?? $this->language);
        }

        if ($code === '' && $value === null && $element?->id === null && $this->defaultValue !== '') {
            $code = $this->defaultValue;
        }

        if (!$this->isLanguageChoosable()) {
            $language = $this->language;
        }

        return new Code([
            'code' => $code,
            'languageId' => $language,
            'field' => $this,
            'element' => $element,
        ]);
    }

    public function serializeValue(mixed $value, ?ElementInterface $element = null): mixed
    {
        if (!$value instanceof Code) {
            $value = $this->normalizeValue($value, $element);
        }

        return $value->getIsEmpty() ? null : $value->serialize();
    }

    public function isValueEmpty(mixed $value, ElementInterface $element): bool
    {
        if ($value instanceof Code) {
            return $value->getIsEmpty();
        }

        if (is_array($value)) {
            return trim((string)($value['code'] ?? '')) === '';
        }

        return empty($value);
    }

    protected function searchKeywords(mixed $value, ElementInterface $element): string
    {
        return $value instanceof Code ? $value->code : (string)$value;
    }

    public function getPreviewHtml(mixed $value, ElementInterface $element): string
    {
        if (!$value instanceof Code || $value->getIsEmpty()) {
            return '';
        }

        $first = trim($value->getLines()[0] ?? '');

        return Html::tag('code', Html::encode(StringHelper::safeTruncate($first, 60)), [
            'class' => 'kody-preview',
            'title' => Craft::t('kody', '{lines} lines of {language}', [
                'lines' => $value->getLineCount(),
                'language' => $value->getLanguage()->label,
            ]),
        ]);
    }

    // Validation
    // =========================================================================

    /** @return array<int, mixed> */
    public function getElementValidationRules(): array
    {
        $rules = [];

        if ($this->maxLength > 0) {
            $rules[] = ['validateLength'];
        }

        if ($this->validateSyntax) {
            $rules[] = ['validateSyntax'];
        }

        return $rules;
    }

    public function validateLength(ElementInterface $element): void
    {
        $value = $element->getFieldValue($this->handle);

        if (!$value instanceof Code || $value->getCharacterCount() <= $this->maxLength) {
            return;
        }

        $element->addError(
            "field:$this->handle",
            Craft::t('kody', '{attribute} should contain at most {max} characters.', [
                'attribute' => Craft::t('site', $this->name),
                'max' => $this->maxLength,
            ]),
        );
    }

    /**
     * Refuse code that will not parse.
     *
     * Only for languages where "does not parse" is a fact rather than an opinion: Twig, because
     * Craft can compile it, and JSON, because it either decodes or it does not. Everything else
     * saves as typed — a CSS field is allowed to hold half a rule while somebody is thinking.
     */
    public function validateSyntax(ElementInterface $element): void
    {
        $value = $element->getFieldValue($this->handle);

        if (!$value instanceof Code || $value->getIsEmpty()) {
            return;
        }

        $error = match ($value->getLanguage()->id) {
            'twig' => $this->twigError($value->code),
            'json' => json_validate($value->code) ? null : Craft::t('kody', 'Invalid JSON: {message}.', [
                'message' => json_last_error_msg(),
            ]),
            default => null,
        };

        if ($error !== null) {
            $element->addError("field:$this->handle", $error);
        }
    }

    private function twigError(string $code): ?string
    {
        try {
            // Parsing is enough — it finds every syntax error without running anything, which
            // matters when the code being validated is code somebody else wrote.
            $twig = Craft::$app->getView()->getTwig();
            $twig->parse($twig->tokenize(new Source($code, 'kody')));
        } catch (TwigError $e) {
            return Craft::t('kody', 'Twig error on line {line}: {message}', [
                'line' => $e->getTemplateLine(),
                'message' => $e->getRawMessage(),
            ]);
        } catch (\Throwable $e) {
            return Craft::t('kody', 'Twig error: {message}', ['message' => $e->getMessage()]);
        }

        return null;
    }

    // Input
    // =========================================================================

    protected function inputHtml(mixed $value, ?ElementInterface $element, bool $inline): string
    {
        if (!$value instanceof Code) {
            $value = $this->normalizeValue($value, $element);
        }

        $settings = Plugin::getInstance()->getSettings();
        $view = Craft::$app->getView();
        $view->registerAssetBundle(EditorAsset::class);

        return $view->renderTemplate('kody/_field/input', [
            'field' => $this,
            'id' => $this->getInputId(),
            'name' => $this->handle,
            'value' => $value,
            'language' => $value->getLanguage(),
            'languageOptions' => $this->languageOptions(),
            'monacoOptions' => $this->monacoOptions($value->getLanguage()->monaco),
            'codeEditorOptions' => $this->codeEditorOptions(),
            'editorFieldType' => $this->editorFieldType($value->getLanguage()->id),
            'monacoMap' => $this->monacoMap(),
            'autocompleteEnabled' => $this->autocompleteEnabled($value->getLanguage()->id),
            'settings' => $settings,
            'static' => false,
        ]);
    }

    public function getStaticHtml(mixed $value, ElementInterface $element): string
    {
        if (!$value instanceof Code) {
            $value = $this->normalizeValue($value, $element);
        }

        return Html::tag('pre', Html::tag(
            'code',
            Plugin::getInstance()->highlighter->highlight($value->code, $value->languageId),
            ['class' => 'kody-code'],
        ), ['class' => ['kody-static', 'kody', 'kody--auto']]);
    }

    /**
     * The Monaco options for this field.
     *
     * @return array<string, mixed>
     */
    public function monacoOptions(string $monacoLanguage): array
    {
        return [
            'language' => $monacoLanguage,
            'theme' => $this->editorTheme,
            'fontSize' => $this->fontSize,
            'lineNumbers' => $this->lineNumbers ? 'on' : 'off',
            'lineDecorationsWidth' => $this->lineNumbers ? 8 : 0,
            'minimap' => ['enabled' => $this->minimap],
            'wordWrap' => $this->wordWrap ? 'on' : 'off',
            'folding' => $this->lineNumbers,
            'scrollBeyondLastLine' => false,
            'automaticLayout' => true,
            'ariaLabel' => $this->name ?: Craft::t('kody', 'Code'),
        ];
    }

    /**
     * Language id to Monaco language id, for the front-end language switcher.
     *
     * @return array<string, string>
     */
    public function monacoMap(): array
    {
        $map = [];

        foreach (Plugin::getInstance()->languages->all() as $id => $language) {
            if ($this->allowedLanguages === [] || in_array($id, $this->allowedLanguages, true)) {
                $map[$id] = $language->monaco;
            }
        }

        return $map;
    }

    /** @return array<string, mixed> */
    public function codeEditorOptions(): array
    {
        return [
            'singleLineEditor' => false,
            'wrapperClass' => 'kody-editor',
            'placeholderText' => $this->placeholder,
            'displayLanguageIcon' => true,
            'maxEditorRows' => max(0, $this->maxRows),
        ];
    }

    /**
     * The `fieldType` string handed to the editor library.
     *
     * The library caches autocompletes per field type and fires its registration event with this
     * name, so encoding the language in it is what lets Kody hand Twig fields the Craft API
     * completions and hand a CSS field none.
     */
    public function editorFieldType(string $languageId): string
    {
        return 'Kody:' . $languageId;
    }

    public function autocompleteEnabled(string $languageId): bool
    {
        return $this->autocomplete
            && $languageId === 'twig'
            && Plugin::getInstance()->getSettings()->autocomplete;
    }

    // GraphQL
    // =========================================================================

    public function getContentGqlType(): Type|array
    {
        return Plugin::getInstance()->gql->codeType();
    }
}
