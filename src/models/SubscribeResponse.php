<?php

namespace vaersaagod\chimpmate\models;

use craft\base\Model;

/**
 * The outcome of a subscribe or unsubscribe.
 *
 * @author    Værsågod
 * @package   ChimpMate
 * @since     1.0.0
 */
class SubscribeResponse extends Model
{
    // Const Properties
    // =========================================================================

    /**
     * @var string The email address is invalid
     */
    public const ERROR_INVALID_EMAIL = '1000';

    /**
     * @var string The API key or audience ID is missing or invalid
     */
    public const ERROR_INVALID_CONFIG = '2000';

    /**
     * @var string Mailchimp couldn't be reached, or its response made no sense
     */
    public const ERROR_UNKNOWN = '9999';

    // Public Properties
    // =========================================================================

    /**
     * @var string `subscribe` or `unsubscribe`
     */
    public string $action = 'subscribe';

    /**
     * @var bool Whether it went through
     */
    public bool $success = false;

    /**
     * @var int|string 200, one of the `ERROR_*` constants, or the HTTP status Mailchimp answered with
     */
    public int|string $errorCode = '';

    /**
     * @var string A message for the visitor
     */
    public string $message = '';

    /**
     * @var array The submitted values: `email`, and the options passed to `subscribe()`
     */
    public array $values = [];

    /**
     * @var object|null Mailchimp's response: the member, or the error. Only for PHP and Twig, see [[fields()]]
     */
    public ?object $response = null;

    // Public Methods
    // =========================================================================

    /**
     * Leaves Mailchimp's response out when the model is turned into an array or JSON. It's the full member record,
     * which isn't for whoever submitted the form.
     *
     * @inheritdoc
     */
    public function fields(): array
    {
        $fields = parent::fields();
        unset($fields['response']);

        return $fields;
    }
}
