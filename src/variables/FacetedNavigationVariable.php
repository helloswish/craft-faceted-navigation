<?php
/**
 * Faceted Navigation plugin for Craft CMS
 *
 * @link      https://helloswish.com
 * @copyright Copyright (c) 2019-2026 Swish Digital
 */

namespace helloswish\facetednavigation\variables;

use helloswish\facetednavigation\FacetedNavigation;
use yii\web\HttpException;

/**
 * Faceted Navigation Twig variable (`craft.facetedNavigation`).
 *
 * @author Swish Digital
 * @since 1.0.0
 */
class FacetedNavigationVariable
{
    // Public Methods
    // =========================================================================

    /**
     * Builds faceted navigation data for the given category group handle(s).
     *
     * @param array|string $categoryHandles
     * @param array<string, mixed> $options Optional performance & URL configuration
     * @return array<string, mixed>
     * @throws HttpException if no category group handles are supplied
     *
     * @author Swish Digital
     * @since 1.0.0
     */
    public function buildFacets(array|string $categoryHandles = [], array $options = []): array
    {
        if (empty($categoryHandles)) {
            throw new HttpException(
                501,
                'No category group handles supplied in buildFacets, e.g.: craft.facetedNavigation.buildFacets(["plants", "sun", "soil"])'
            );
        }

        return FacetedNavigation::$plugin->navigation->buildFacets($categoryHandles, $options);
    }
}
