<?php

namespace vaersaagod\chimpmate;

use craft\base\Model;
use craft\base\Plugin;
use craft\web\twig\variables\CraftVariable;
use vaersaagod\chimpmate\models\Settings;
use vaersaagod\chimpmate\services\Audience;
use vaersaagod\chimpmate\variables\ChimpMateVariable;
use yii\base\Event;

/**
 * ChimpMate signs people up for Mailchimp audiences. Configured in `config/chimpmate.php` only: there's
 * no control panel section and no settings page.
 *
 * @method static ChimpMate getInstance()
 * @method Settings getSettings()
 *
 * @author    Værsågod
 * @package   ChimpMate
 * @since     1.0.0
 */
class ChimpMate extends Plugin
{
    // Public Properties
    // =========================================================================

    /**
     * @inheritdoc
     */
    public $schemaVersion = '1.0.0';

    /**
     * @inheritdoc
     */
    public $hasCpSection = false;

    /**
     * @inheritdoc
     */
    public $hasCpSettings = false;

    // Public Methods
    // =========================================================================

    /**
     * @inheritdoc
     */
    public function init(): void
    {
        parent::init();

        $this->setComponents([
            'audience' => Audience::class,
        ]);

        Event::on(
            CraftVariable::class,
            CraftVariable::EVENT_INIT,
            static function(Event $event) {
                /** @var CraftVariable $variable */
                $variable = $event->sender;
                $variable->set('chimpMate', ChimpMateVariable::class);
            }
        );
    }

    /**
     * Returns the audience service.
     *
     * @return Audience
     *
     * @author    Værsågod
     * @since     1.0.0
     */
    public function getAudience(): Audience
    {
        /** @var Audience */
        return $this->get('audience');
    }

    // Protected Methods
    // =========================================================================

    /**
     * @inheritdoc
     */
    protected function createSettingsModel(): ?Model
    {
        return new Settings();
    }
}
