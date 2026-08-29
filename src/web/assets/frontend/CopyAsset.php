<?php

namespace justinholtweb\kody\web\assets\frontend;

use craft\web\AssetBundle;

/**
 * The copy button's script — the only JavaScript Kody puts on the front end.
 *
 * Kept out of {@see FrontendAsset} on purpose, and with no dependency on it, for two reasons: a
 * page whose blocks have no copy button downloads no JavaScript at all, and a site that has turned
 * off Kody's stylesheet to write its own still gets a working button.
 */
class CopyAsset extends AssetBundle
{
    public $sourcePath = '@justinholtweb/kody/web/assets/frontend/dist';

    public $js = ['kody.js'];

    public $jsOptions = ['defer' => true];
}
