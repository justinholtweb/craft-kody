<?php

namespace justinholtweb\kody\services;

use Craft;
use craft\base\Component;
use craft\helpers\Html;
use craft\helpers\Template;
use craft\web\Application as WebApplication;
use justinholtweb\kody\models\RenderOptions;
use justinholtweb\kody\Plugin;
use justinholtweb\kody\web\assets\frontend\CopyAsset;
use justinholtweb\kody\web\assets\frontend\FrontendAsset;
use Twig\Markup;

/**
 * Turns highlighted code into a block on the page.
 *
 * Everything here is static HTML and CSS. Line numbers are CSS counters rather than text, which
 * keeps them out of what gets copied; the theme is a `prefers-color-scheme` media query rather
 * than a class a script has to set; and the only JavaScript in the whole plugin's front end is the
 * copy button, which is loaded only on pages that actually render one.
 */
class Renderer extends Component
{
    /** Rendered blocks per request, for the copy button's asset registration. */
    private bool $assetsRegistered = false;

    private bool $copyRegistered = false;

    /**
     * @param array<string, mixed>|RenderOptions|null $options
     */
    public function render(?string $code, ?string $language = null, array|RenderOptions|null $options = null): Markup
    {
        $plugin = Plugin::getInstance();
        $resolved = $plugin->getSettings()->renderOptions()->merged($options);

        if ($resolved->language !== null && $resolved->language !== '') {
            $language = $resolved->language;
        }

        $lang = $plugin->languages->get($language);
        $code = $plugin->highlighter->normalize((string)$code);

        if ($resolved->trim) {
            $code = $this->trimBlankLines($code);
        }

        if ($resolved->dedent) {
            $code = $this->dedent($code);
        }

        if ($code === '') {
            return Template::raw('');
        }

        $this->registerAssets($resolved->copyButton);

        $needsLines = $resolved->lineNumbers || $resolved->highlightLines !== [];

        if ($needsLines) {
            $lines = $plugin->highlighter->highlightLines($code, $lang->id);
            $marked = array_flip($resolved->highlightLines);
            $body = '';

            foreach ($lines as $i => $line) {
                $classes = isset($marked[$i + 1]) ? 'k-l k-l-on' : 'k-l';
                $body .= '<span class="' . $classes . '">' . $line . '</span>';

                if ($i < count($lines) - 1) {
                    $body .= "\n";
                }
            }
        } else {
            $body = $plugin->highlighter->highlight($code, $lang->id);
        }

        $codeStyles = ['tab-size' => (string)max(1, $resolved->tabSize)];

        if ($resolved->lineNumbers && $resolved->startLine !== 1) {
            // The counter is incremented before it is printed, so reset it to one below the first
            // line number the author asked for.
            $codeStyles['counter-reset'] = 'kody-line ' . ($resolved->startLine - 1);
        }

        $codeHtml = Html::tag('code', $body, [
            'class' => array_filter(['kody-code', 'language-' . $lang->id]),
            'style' => $codeStyles,
        ]);

        $scrollStyles = [];

        if ($resolved->maxHeight !== null && $resolved->maxHeight !== '') {
            $scrollStyles['max-height'] = $resolved->maxHeight;
        }

        $pre = Html::tag('pre', $codeHtml, [
            'class' => 'kody-pre',
            'style' => $scrollStyles,
            // A scrollable region has to be reachable by keyboard, and a <pre> is not focusable
            // on its own.
            'tabindex' => '0',
        ]);

        $parts = [];

        if ($caption = $this->captionHtml($resolved, $lang->label)) {
            $parts[] = $caption;
        }

        $parts[] = $pre;

        if ($resolved->copyButton) {
            $parts[] = Html::tag('button', Html::tag('span', Craft::t('kody', 'Copy'), [
                'class' => 'kody-copy-label',
            ]), [
                'type' => 'button',
                'class' => 'kody-copy',
                'data-kody-copy' => true,
                'data-copied-label' => Craft::t('kody', 'Copied'),
                'aria-label' => Craft::t('kody', 'Copy code to clipboard'),
                // Without JavaScript the button cannot do anything, so it is not offered.
                'hidden' => true,
            ]);
        }

        $figure = Html::tag('figure', implode('', $parts), array_filter([
            'id' => $resolved->id,
            'class' => array_values(array_filter([
                'kody',
                'kody--' . $resolved->theme,
                $resolved->lineNumbers ? 'kody--numbered' : null,
                $resolved->wrap ? 'kody--wrap' : null,
                $resolved->copyButton ? 'kody--copyable' : null,
                $resolved->class !== '' ? $resolved->class : null,
            ])),
            'data-kody' => true,
            'data-language' => $lang->id,
            'data-filename' => $resolved->filename,
        ], static fn($v): bool => $v !== null && $v !== ''));

        return Template::raw($figure);
    }

    /** An inline `<code>` for code that belongs in a sentence rather than in a block. */
    public function renderInline(?string $code, ?string $language = null): Markup
    {
        $plugin = Plugin::getInstance();
        $lang = $plugin->languages->get($language);
        $code = trim($plugin->highlighter->normalize((string)$code));

        if ($code === '') {
            return Template::raw('');
        }

        $this->registerAssets(false);

        return Template::raw(Html::tag(
            'code',
            $plugin->highlighter->highlight($code, $lang->id),
            ['class' => ['kody-inline', 'language-' . $lang->id]],
        ));
    }

    private function captionHtml(RenderOptions $options, string $languageLabel): ?string
    {
        $bits = [];

        if ($options->filename !== null && $options->filename !== '') {
            $bits[] = Html::tag('span', Html::encode($options->filename), ['class' => 'kody-name']);
        }

        if ($options->caption !== null && $options->caption !== '') {
            $bits[] = Html::tag('span', Html::encode($options->caption), ['class' => 'kody-note']);
        }

        if ($options->showLanguage) {
            $bits[] = Html::tag('span', Html::encode($languageLabel), ['class' => 'kody-lang']);
        }

        if ($bits === []) {
            return null;
        }

        return Html::tag('figcaption', implode('', $bits), ['class' => 'kody-head']);
    }

    /**
     * Drop leading and trailing blank lines.
     *
     * Code written in a CMS field almost always arrives with one of each, because the author
     * pressed return before they started typing.
     */
    public function trimBlankLines(string $code): string
    {
        $lines = explode("\n", $code);

        while ($lines !== [] && trim($lines[0]) === '') {
            array_shift($lines);
        }

        while ($lines !== [] && trim(end($lines)) === '') {
            array_pop($lines);
        }

        return implode("\n", $lines);
    }

    /**
     * Remove the indentation every non-blank line shares.
     *
     * Code pasted out of a file carries the indentation it had in that file. Nobody wants the whole
     * block pushed twelve columns right because it happened to live inside a method.
     */
    public function dedent(string $code): string
    {
        $lines = explode("\n", $code);
        $common = null;

        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }

            preg_match('~^[ \t]*~', $line, $m);
            $indent = $m[0];

            if ($common === null) {
                $common = $indent;
                continue;
            }

            // Shrink the common prefix to whatever these two lines actually agree on. Comparing
            // characters rather than counting them keeps tab-indented and space-indented lines
            // from cancelling each other out into a wrong answer.
            $max = min(strlen($common), strlen($indent));
            $shared = 0;

            while ($shared < $max && $common[$shared] === $indent[$shared]) {
                $shared++;
            }

            $common = substr($common, 0, $shared);

            if ($common === '') {
                return $code;
            }
        }

        if ($common === null || $common === '') {
            return $code;
        }

        $width = strlen($common);

        return implode("\n", array_map(
            static fn(string $line): string => trim($line) === '' ? '' : substr($line, $width),
            $lines,
        ));
    }

    /**
     * The stylesheet is opt-out; the copy script is not tied to it.
     *
     * A site that turns off Kody's CSS to write its own has not said it wants a dead button, so
     * the script is registered on its own terms whenever a button is actually rendered.
     */
    private function registerAssets(bool $withCopy): void
    {
        if (!Craft::$app instanceof WebApplication) {
            return;
        }

        $view = Craft::$app->getView();

        if (Plugin::getInstance()->getSettings()->registerFrontendAssets && !$this->assetsRegistered) {
            $this->assetsRegistered = true;
            $view->registerAssetBundle(FrontendAsset::class);
        }

        if ($withCopy && !$this->copyRegistered) {
            $this->copyRegistered = true;
            $view->registerAssetBundle(CopyAsset::class);
        }
    }
}
