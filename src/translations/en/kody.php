<?php
/**
 * Kody's source strings.
 *
 * Craft falls through to the source string for anything not listed here, so this file only needs
 * entries that differ. It exists so translators have one place to start from.
 */

return [
    'Kody' => 'Kody',
    'Code' => 'Code',
    'Snippet' => 'Snippet',
    'Snippets' => 'Snippets',
    'snippet' => 'snippet',
    'snippets' => 'snippets',
    'Lets a template call `.eval()` on a Kody field to run its contents as a Twig template. Each field has to opt in as well. With Craft’s Twig sandbox on (`enableTwigSandbox`, Craft 5.9+) the code runs sandboxed; without it, only code last saved by an admin runs.' => 'Lets a template call `.eval()` on a Kody field to run its contents as a Twig template. Each field has to opt in as well. With Craft’s Twig sandbox on (`enableTwigSandbox`, Craft 5.9+) the code runs sandboxed; without it, only code last saved by an admin runs.',
    'Craft’s Twig sandbox is off, so `.eval()` only runs fields last saved by an admin — full Twig reaches everything, database credentials included. Turn on `enableTwigSandbox` to let editors’ code run sandboxed.' => 'Craft’s Twig sandbox is off, so `.eval()` only runs fields last saved by an admin — full Twig reaches everything, database credentials included. Turn on `enableTwigSandbox` to let editors’ code run sandboxed.',
    'Lets templates call `.eval()` to run this field’s contents as Twig. Runs sandboxed when Craft’s `enableTwigSandbox` is on; otherwise only content last saved by an admin runs. Also needs turning on in Kody’s plugin settings.' => 'Lets templates call `.eval()` to run this field’s contents as Twig. Runs sandboxed when Craft’s `enableTwigSandbox` is on; otherwise only content last saved by an admin runs. Also needs turning on in Kody’s plugin settings.',
];
