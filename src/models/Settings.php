<?php

namespace vaersaagod\chimpmate\models;

use craft\base\Model;
use craft\helpers\App;

/**
 * ChimpMate's settings, from `config/chimpmate.php` only. The names are Mailchimp Subscribe's, so a
 * project moves over by renaming its config file. See `src/config.php`.
 *
 * @author    Værsågod
 * @package   ChimpMate
 * @since     1.0.0
 */
class Settings extends Model
{
    // Public Properties
    // =========================================================================

    /**
     * @var string|null The Mailchimp API key, data center suffix included. An environment variable is parsed
     */
    public ?string $apiKey = null;

    /**
     * @var string|null The audience to use when none is given. An environment variable is parsed
     */
    public ?string $audienceId = null;

    /**
     * @var bool|string|null Whether new subscribers have to confirm by email. An environment variable is parsed
     */
    public bool|string|null $doubleOptIn = true;

    // Public Methods
    // =========================================================================

    /**
     * Returns the API key, with an environment variable parsed. Empty when there's none.
     *
     * @return string
     *
     * @author    Værsågod
     * @since     1.0.0
     */
    public function getApiKey(): string
    {
        return trim((string)App::parseEnv($this->apiKey));
    }

    /**
     * Returns the default audience ID, with an environment variable parsed. Empty when there's none.
     *
     * @return string
     *
     * @author    Værsågod
     * @since     1.0.0
     */
    public function getAudienceId(): string
    {
        return trim((string)App::parseEnv($this->audienceId));
    }

    /**
     * Returns whether new subscribers have to confirm by email. They do, unless the setting clearly says otherwise.
     *
     * @return bool
     *
     * @author    Værsågod
     * @since     1.0.0
     */
    public function getDoubleOptIn(): bool
    {
        return App::parseBooleanEnv($this->doubleOptIn) ?? true;
    }
}
