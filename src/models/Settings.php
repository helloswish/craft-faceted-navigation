<?php
/**
 * Faceted Navigation plugin for Craft CMS
 *
 * @link      https://helloswish.com
 * @copyright Copyright (c) 2019-2026 Swish Digital
 */

namespace helloswish\facetednavigation\models;

use craft\base\Model;

/**
 * Faceted Navigation settings model.
 *
 * @author Swish Digital
 * @since 1.1.1
 */
class Settings extends Model
{
    // Public Properties
    // =========================================================================

    /**
     * Whether users may select multiple filters per category group.
     *
     * @var bool
     */
    public bool $allowMultipleFilters = false;

    // Public Methods
    // =========================================================================

    /**
     * @inheritdoc
     */
    public function defineRules(): array
    {
        $rules = parent::defineRules();
        $rules[] = [['allowMultipleFilters'], 'boolean'];

        return $rules;
    }
}
