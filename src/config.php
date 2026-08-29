<?php
/**
 * Kody config.php
 *
 * Copy this to `config/kody.php` to set Kody's settings in code rather than in the control panel.
 * Multi-environment aware, like Craft's own `general.php`.
 *
 * Anything set here is locked in the control panel, which is usually the point: it is how a
 * setting such as `allowTwigRendering` becomes something only a deploy can change.
 */

return [
    // '*' => [
    //     'defaultLanguage' => 'twig',
    //     'editorTheme' => 'auto',
    //     'editorMinRows' => 10,
    //     'editorMaxRows' => 40,
    //     'autocomplete' => true,
    //
    //     'registerFrontendAssets' => true,
    //     'renderTheme' => 'auto',
    //     'renderLineNumbers' => false,
    //     'renderCopyButton' => true,
    //     'renderShowLanguage' => true,
    //     'renderTabSize' => 4,
    //
    //     'cacheHighlighting' => true,
    //
    //     // Off everywhere unless an environment below says otherwise.
    //     'allowTwigRendering' => false,
    // ],
    //
    // 'dev' => [
    //     'cacheHighlighting' => false,
    // ],
];
