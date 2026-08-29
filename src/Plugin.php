<?php

namespace justinholtweb\kody;

use Craft;
use craft\base\Model;
use craft\base\Plugin as BasePlugin;
use craft\events\RegisterComponentTypesEvent;
use craft\events\RegisterUrlRulesEvent;
use craft\events\RegisterUserPermissionsEvent;
use craft\services\Elements;
use craft\services\Fields;
use craft\services\UserPermissions;
use craft\web\twig\variables\CraftVariable;
use craft\web\UrlManager;
use justinholtweb\kody\elements\Snippet;
use justinholtweb\kody\fields\CodeField;
use justinholtweb\kody\fields\SnippetsField;
use justinholtweb\kody\models\Settings;
use justinholtweb\kody\services\Gql;
use justinholtweb\kody\services\Highlighter;
use justinholtweb\kody\services\Languages;
use justinholtweb\kody\services\Renderer;
use justinholtweb\kody\services\Snippets;
use justinholtweb\kody\twig\Extension;
use justinholtweb\kody\twig\KodyVariable;
use nystudio107\codeeditor\events\RegisterCodeEditorAutocompletesEvent;
use nystudio107\codeeditor\services\AutocompleteService;
use yii\base\Event;

/**
 * Kody — a code editor field for Craft CMS.
 *
 * Free: no editions, no licence key, and no licensing code in the plugin.
 *
 * @property-read Languages $languages
 * @property-read Highlighter $highlighter
 * @property-read Renderer $renderer
 * @property-read Snippets $snippets
 * @property-read Gql $gql
 * @property-read Settings $settings
 *
 * @method Settings getSettings()
 */
class Plugin extends BasePlugin
{
    public const PERMISSION_VIEW = 'kody:viewSnippets';
    public const PERMISSION_MANAGE = 'kody:manageSnippets';
    public const PERMISSION_DELETE = 'kody:deleteSnippets';

    /** Log category used by everything in the plugin. */
    public const LOG_CATEGORY = 'kody';

    public string $schemaVersion = '1.0.0';

    public bool $hasCpSection = true;

    public bool $hasCpSettings = true;

    public static function config(): array
    {
        return [
            'components' => [
                'languages' => Languages::class,
                'highlighter' => Highlighter::class,
                'renderer' => Renderer::class,
                'snippets' => Snippets::class,
                'gql' => Gql::class,
            ],
        ];
    }

    public function init(): void
    {
        parent::init();

        Craft::setAlias('@justinholtweb/kody', $this->getBasePath());

        $this->registerFieldTypes();
        $this->registerElementTypes();
        $this->registerCpRoutes();
        $this->registerPermissions();
        $this->registerAutocompleteScoping();
        $this->registerTwig();
    }

    public function getCpNavItem(): ?array
    {
        $item = parent::getCpNavItem();
        $item['label'] = Craft::t('kody', 'Kody');

        $item['subnav'] = [
            'snippets' => [
                'label' => Craft::t('kody', 'Snippets'),
                'url' => 'kody/snippets',
            ],
        ];

        if (Craft::$app->getUser()->getIsAdmin()) {
            $item['subnav']['settings'] = [
                'label' => Craft::t('kody', 'Settings'),
                'url' => 'settings/plugins/kody',
            ];
        }

        return $item;
    }

    protected function createSettingsModel(): ?Model
    {
        return new Settings();
    }

    protected function settingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate('kody/settings', [
            'settings' => $this->getSettings(),
            'plugin' => $this,
            'languageOptions' => $this->languages->options(),
            'highlightable' => $this->languages->highlightable(),
        ]);
    }

    // Wiring
    // =========================================================================

    private function registerFieldTypes(): void
    {
        Event::on(Fields::class, Fields::EVENT_REGISTER_FIELD_TYPES, static function(RegisterComponentTypesEvent $e) {
            $e->types[] = CodeField::class;
            $e->types[] = SnippetsField::class;
        });
    }

    private function registerElementTypes(): void
    {
        Event::on(Elements::class, Elements::EVENT_REGISTER_ELEMENT_TYPES, static function(RegisterComponentTypesEvent $e) {
            $e->types[] = Snippet::class;
        });
    }

    private function registerCpRoutes(): void
    {
        Event::on(UrlManager::class, UrlManager::EVENT_REGISTER_CP_URL_RULES, static function(RegisterUrlRulesEvent $e) {
            $e->rules['kody'] = 'kody/snippets/index';
            $e->rules['kody/snippets'] = 'kody/snippets/index';
            $e->rules['kody/snippets/new'] = 'kody/snippets/edit';
            $e->rules['kody/snippets/<snippetId:\d+>'] = 'kody/snippets/edit';
        });
    }

    private function registerPermissions(): void
    {
        Event::on(
            UserPermissions::class,
            UserPermissions::EVENT_REGISTER_PERMISSIONS,
            static function(RegisterUserPermissionsEvent $e) {
                $e->permissions[] = [
                    'heading' => Craft::t('kody', 'Kody'),
                    'permissions' => [
                        self::PERMISSION_VIEW => [
                            'label' => Craft::t('kody', 'View snippets'),
                            'nested' => [
                                self::PERMISSION_MANAGE => [
                                    'label' => Craft::t('kody', 'Create and edit snippets'),
                                    'nested' => [
                                        self::PERMISSION_DELETE => [
                                            'label' => Craft::t('kody', 'Delete snippets'),
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ];
            },
        );
    }

    /**
     * Scope the editor's autocompletes to the language of the field asking for them.
     *
     * The CodeEditor library hands every field the same default autocomplete set, which is right
     * for a library whose only consumer is a Twig field. Kody's fields are not all Twig fields, and
     * offering `craft.entries.section()` inside a CSS field is worse than offering nothing: it
     * costs a request, fills the suggestion list with things that cannot go there, and pushes the
     * CSS property names Monaco *does* know further down.
     */
    private function registerAutocompleteScoping(): void
    {
        if (!class_exists(AutocompleteService::class)) {
            return;
        }

        Event::on(
            AutocompleteService::class,
            AutocompleteService::EVENT_REGISTER_CODEEDITOR_AUTOCOMPLETES,
            static function(RegisterCodeEditorAutocompletesEvent $e) {
                if (!str_starts_with((string)$e->fieldType, 'Kody:')) {
                    return;
                }

                if (substr((string)$e->fieldType, 5) !== 'twig') {
                    $e->types = [];
                }
            },
        );
    }

    private function registerTwig(): void
    {
        Craft::$app->getView()->registerTwigExtension(new Extension());

        Event::on(CraftVariable::class, CraftVariable::EVENT_INIT, static function(Event $e) {
            /** @var CraftVariable $variable */
            $variable = $e->sender;
            $variable->set('kody', KodyVariable::class);
        });
    }
}
