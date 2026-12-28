<?php

namespace vaersaagod\chimpmate\variables;

use vaersaagod\chimpmate\ChimpMate;

/**
 * `craft.chimpMate` in Twig.
 *
 * @author    Værsågod
 * @package   ChimpMate
 * @since     1.0.0
 */
class ChimpMateVariable
{
    // Public Methods
    // =========================================================================

    /**
     * Returns an audience's interest groups.
     *
     * @param string|null $audienceId The default audience when empty
     * @return array[]|null
     *
     * @author    Værsågod
     * @since     1.0.0
     */
    public function getInterestGroups(?string $audienceId = null): ?array
    {
        return ChimpMate::getInstance()->getAudience()->getInterestGroups($audienceId);
    }

    /**
     * Returns a member of an audience.
     *
     * @param string|null $email
     * @param string|null $audienceId The default audience when empty
     * @return object|null
     *
     * @author    Værsågod
     * @since     1.0.0
     */
    public function getMemberByEmail(?string $email, ?string $audienceId = null): ?object
    {
        return ChimpMate::getInstance()->getAudience()->getMemberByEmail((string)$email, $audienceId);
    }
}
