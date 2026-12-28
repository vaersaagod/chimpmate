<?php

namespace vaersaagod\chimpmate\controllers;

use Craft;
use craft\web\Controller;
use craft\web\UrlManager;
use vaersaagod\chimpmate\ChimpMate;
use yii\web\BadRequestHttpException;
use yii\web\MethodNotAllowedHttpException;
use yii\web\Response;

/**
 * The newsletter form's action.
 *
 * @author    Værsågod
 * @package   ChimpMate
 * @since     1.0.0
 */
class AudienceController extends Controller
{
    // Protected Properties
    // =========================================================================

    /**
     * @inheritdoc
     */
    protected array|bool|int $allowAnonymous = ['subscribe'];

    // Public Methods
    // =========================================================================

    /**
     * Subscribes an email address to an audience. Responds with JSON if the request accepts it. Otherwise the page
     * renders again, with the outcome in a `chimpMate` variable.
     *
     * @return Response|null
     * @throws BadRequestHttpException
     * @throws MethodNotAllowedHttpException
     *
     * @author    Værsågod
     * @since     1.0.0
     */
    public function actionSubscribe(): ?Response
    {
        $this->requirePostRequest();

        $result = ChimpMate::getInstance()->getAudience()->subscribe(
            $this->_getStringParam('email') ?? '',
            $this->_getStringParam('audienceId'),
            [
                'language' => $this->_getStringParam('language'),
                'merge_fields' => $this->_getArrayParam('merge_fields'),
                'tags' => $this->_getArrayParam('tags'),
            ],
        );

        if ($this->request->getAcceptsJson()) {
            return $this->asJson($result);
        }

        /** @var UrlManager $urlManager */
        $urlManager = Craft::$app->getUrlManager();
        $urlManager->setRouteParams([
            'variables' => ['chimpMate' => $result],
        ]);

        return null;
    }

    // Private Methods
    // =========================================================================

    /**
     * Returns a body param if it's a string with something in it.
     *
     * @param string $name
     * @return string|null
     */
    private function _getStringParam(string $name): ?string
    {
        $value = $this->request->getBodyParam($name);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * Returns a body param's string values, if it's an array.
     *
     * @param string $name
     * @return string[]|null
     */
    private function _getArrayParam(string $name): ?array
    {
        $value = $this->request->getBodyParam($name);

        return is_array($value) ? array_filter($value, 'is_string') : null;
    }
}
