<?php

namespace justinholtweb\kody\web\assets\editor;

use craft\web\AssetBundle;
use craft\web\assets\cp\CpAsset;
use justinholtweb\kody\web\assets\frontend\FrontendAsset;

/**
 * Control-panel styling for the Kody field.
 *
 * Depends on the front-end stylesheet because the control panel shows highlighted code too — a
 * read-only field on a revision, and the one-line preview in an element index both use the same
 * token classes as a page does.
 */
class EditorAsset extends AssetBundle
{
    public $sourcePath = '@justinholtweb/kody/web/assets/editor/dist';

    public $depends = [CpAsset::class, FrontendAsset::class];

    public $css = ['kody-editor.css'];
}
