<?php

namespace justinholtweb\kody\controllers;

use Craft;
use craft\helpers\UrlHelper;
use craft\web\Controller;
use justinholtweb\kody\elements\Snippet;
use justinholtweb\kody\Plugin;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * The snippet library's control-panel screens.
 */
class SnippetsController extends Controller
{
    public function beforeAction($action): bool
    {
        if (!parent::beforeAction($action)) {
            return false;
        }

        $this->requirePermission(Plugin::PERMISSION_VIEW);

        return true;
    }

    public function actionIndex(): Response
    {
        return $this->renderTemplate('kody/snippets/index', [
            'title' => Craft::t('kody', 'Snippets'),
            'canManage' => Craft::$app->getUser()->checkPermission(Plugin::PERMISSION_MANAGE),
        ]);
    }

    public function actionEdit(?int $snippetId = null, ?Snippet $snippet = null): Response
    {
        $this->requirePermission(Plugin::PERMISSION_MANAGE);

        if ($snippet === null) {
            if ($snippetId !== null) {
                $snippet = Plugin::getInstance()->snippets->getById($snippetId);

                if ($snippet === null) {
                    throw new NotFoundHttpException('Snippet not found.');
                }
            } else {
                $snippet = new Snippet([
                    'language' => Plugin::getInstance()->getSettings()->defaultLanguage,
                ]);
            }
        }

        return $this->renderTemplate('kody/snippets/_edit', [
            'snippet' => $snippet,
            'isNew' => !$snippet->id,
            'title' => $snippet->id
                ? (string)$snippet->title
                : Craft::t('kody', 'New snippet'),
            'languageOptions' => Plugin::getInstance()->languages->options(),
            'canDelete' => Craft::$app->getUser()->checkPermission(Plugin::PERMISSION_DELETE),
            'monacoMap' => $this->monacoMap(),
        ]);
    }

    /**
     * Language id to Monaco language id, so the editor's colours follow the language select.
     *
     * @return array<string, string>
     */
    private function monacoMap(): array
    {
        $map = [];

        foreach (Plugin::getInstance()->languages->all() as $id => $language) {
            $map[$id] = $language->monaco;
        }

        return $map;
    }

    public function actionSave(): ?Response
    {
        $this->requirePostRequest();
        $this->requirePermission(Plugin::PERMISSION_MANAGE);

        $request = Craft::$app->getRequest();
        $snippetId = $request->getBodyParam('snippetId');

        if ($snippetId) {
            $snippet = Plugin::getInstance()->snippets->getById((int)$snippetId);

            if ($snippet === null) {
                throw new NotFoundHttpException('Snippet not found.');
            }
        } else {
            $snippet = new Snippet();
        }

        $snippet->title = $request->getBodyParam('title');
        $snippet->handle = $request->getBodyParam('handle') ?: null;
        $snippet->language = (string)$request->getBodyParam('language', 'plaintext');
        $snippet->description = $request->getBodyParam('description') ?: null;
        $snippet->enabled = (bool)$request->getBodyParam('enabled', true);
        $snippet->setCodeText((string)$request->getBodyParam('code', ''));

        if (!Plugin::getInstance()->snippets->save($snippet)) {
            Craft::$app->getSession()->setError(Craft::t('kody', 'Couldn’t save snippet.'));

            // Hand the populated model back to the edit action so the author does not lose what
            // they typed while reading the error.
            Craft::$app->getUrlManager()->setRouteParams(['snippet' => $snippet]);

            return null;
        }

        Craft::$app->getSession()->setNotice(Craft::t('kody', 'Snippet saved.'));

        return $this->redirectToPostedUrl($snippet, UrlHelper::cpUrl('kody/snippets'));
    }

    public function actionDelete(): Response
    {
        $this->requirePostRequest();
        $this->requirePermission(Plugin::PERMISSION_DELETE);

        $snippetId = (int)Craft::$app->getRequest()->getRequiredBodyParam('snippetId');
        $snippet = Plugin::getInstance()->snippets->getById($snippetId);

        if ($snippet === null) {
            throw new NotFoundHttpException('Snippet not found.');
        }

        Plugin::getInstance()->snippets->delete($snippet);

        if ($this->request->getAcceptsJson()) {
            return $this->asSuccess(Craft::t('kody', 'Snippet deleted.'));
        }

        Craft::$app->getSession()->setNotice(Craft::t('kody', 'Snippet deleted.'));

        return $this->redirect('kody/snippets');
    }
}
