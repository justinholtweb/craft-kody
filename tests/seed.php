<?php
/**
 * Wire Kody into the shared plugin-testing site, the way a real install would be.
 *
 *     docker exec -w /var/www/html ddev-plugin-testing-web php /var/www/craft-kody/tests/seed.php
 *
 * Creates a Code field and a Snippets field on the `testEntries` layout, an entry using both, and
 * a few snippets — so the control panel screens can be looked at by a human. Re-runnable.
 */

require getcwd() . '/bootstrap.php';
$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';

use craft\elements\Entry;
use craft\fieldlayoutelements\CustomField;
use justinholtweb\kody\elements\Snippet;
use justinholtweb\kody\fields\CodeField;
use justinholtweb\kody\fields\SnippetsField;
use justinholtweb\kody\Plugin;

$fields = Craft::$app->getFields();

$code = $fields->getFieldByHandle('kodyCode') ?? new CodeField();
$code->name = 'Kody code';
$code->handle = 'kodyCode';
$code->languageMode = CodeField::LANGUAGE_CHOOSE;
$code->language = 'twig';
$code->validateSyntax = true;
$code->minRows = 8;
$code->maxRows = 30;
$code->renderLineNumbers = true;
$code->placeholder = 'Paste some code…';
echo 'Code field: ', var_export($fields->saveField($code), true), "\n";

$picker = $fields->getFieldByHandle('kodySnippets') ?? new SnippetsField();
$picker->name = 'Kody snippets';
$picker->handle = 'kodySnippets';
$picker->maxRelations = 3;
echo 'Snippets field: ', var_export($fields->saveField($picker), true), "\n";

$section = Craft::$app->getEntries()->getSectionByHandle('testEntries');
$entryType = $section->getEntryTypes()[0];
$layout = $entryType->getFieldLayout();
$tabs = $layout->getTabs();
$existing = [];

foreach ($tabs[0]->getElements() as $element) {
    if ($element instanceof CustomField) {
        $existing[] = $element->getFieldUid();
    }
}

$elements = $tabs[0]->getElements();

foreach ([$code, $picker] as $field) {
    if (!in_array($field->uid, $existing, true)) {
        $elements[] = new CustomField($field);
    }
}

$tabs[0]->setElements($elements);
$layout->setTabs($tabs);
$entryType->setFieldLayout($layout);
Craft::$app->getEntries()->saveEntryType($entryType);
echo "Layout updated.\n";

$library = [
    ['Install Kody', 'install-kody', 'shell', "composer require justinholtweb/craft-kody\nphp craft plugin/install kody"],
    ['Render a field', 'render-a-field', 'twig', "{{ entry.kodyCode.render({\n    lineNumbers: true,\n    filename: 'example.twig',\n}) }}"],
    ['Theme tokens', 'theme-tokens', 'css', ".kody {\n    --kody-bg: #0d1117;\n    --kody-str: #8ddb8c;\n}"],
];

foreach ($library as [$title, $handle, $language, $source]) {
    $snippet = Plugin::getInstance()->snippets->getByHandle($handle) ?? new Snippet();
    $snippet->title = $title;
    $snippet->handle = $handle;
    $snippet->language = $language;
    $snippet->setCodeText($source);
    echo "Snippet $handle: ", var_export(Craft::$app->getElements()->saveElement($snippet), true), "\n";
}

$entry = Entry::find()->section('testEntries')->slug('kody-demo')->status(null)->one() ?? new Entry([
    'sectionId' => $section->id,
    'typeId' => $entryType->id,
    'siteId' => Craft::$app->getSites()->getPrimarySite()->id,
]);
$entry->title = 'Kody demo';
$entry->slug = 'kody-demo';
$entry->setFieldValue('kodyCode', [
    'code' => "{% for entry in craft.entries.section('news').limit(5).all() %}\n    <a href=\"{{ entry.url }}\">{{ entry.title }}</a>\n{% endfor %}",
    'language' => 'twig',
]);
$entry->setFieldValue('kodySnippets', Snippet::find()->handle('install-kody')->ids());
echo 'Demo entry: ', var_export(Craft::$app->getElements()->saveElement($entry), true), ' id=', $entry->id, "\n";

Craft::$app->getProjectConfig()->flush();
echo "Done.\n";
