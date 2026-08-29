<?php

namespace justinholtweb\kody\web\assets\frontend;

use craft\web\AssetBundle;

/**
 * Kody's front-end stylesheet.
 *
 * Registered by {@see \justinholtweb\kody\services\Renderer} the first time a page renders a code
 * block, and not at all otherwise. A site that would rather style the output itself turns this off
 * in the plugin settings; the markup and its class names do not change either way.
 */
class FrontendAsset extends AssetBundle
{
    public $sourcePath = '@justinholtweb/kody/web/assets/frontend/dist';

    public $css = ['kody.css'];
}
