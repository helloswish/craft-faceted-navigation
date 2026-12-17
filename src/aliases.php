<?php

/**
 * Legacy class aliases for installs or custom code that still reference
 * `swishdigital\facetednavigation\*` namespaces.
 *
 * Registered lazily so Composer/Artisan autoload dump does not load Craft
 * classes before the CMS is bootstrapped (Craft 6 / yii2-adapter).
 */

spl_autoload_register(static function(string $class): void {
    static $map = [
        'swishdigital\\facetednavigation\\FacetedNavigation' => 'helloswish\\facetednavigation\\FacetedNavigation',
        'swishdigital\\facetednavigation\\models\\LazyElementAttributes' => 'helloswish\\facetednavigation\\models\\LazyElementAttributes',
        'swishdigital\\facetednavigation\\models\\Settings' => 'helloswish\\facetednavigation\\models\\Settings',
        'swishdigital\\facetednavigation\\services\\Navigation' => 'helloswish\\facetednavigation\\services\\Navigation',
        'swishdigital\\facetednavigation\\variables\\FacetedNavigationVariable' => 'helloswish\\facetednavigation\\variables\\FacetedNavigationVariable',
    ];

    if (!isset($map[$class]) || class_exists($class, false)) {
        return;
    }

    $target = $map[$class];

    if (!class_exists($target, true)) {
        return;
    }

    class_alias($target, $class);
}, true, true);
