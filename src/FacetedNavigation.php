<?php
/**
 * Faceted Navigation plugin for Craft CMS
 *
 * @link      https://helloswish.com
 * @copyright Copyright (c) 2019-2026 Swish Digital
 */

namespace helloswish\facetednavigation;

use Craft;
use craft\base\Model;
use craft\base\Plugin;
use craft\web\twig\variables\CraftVariable;
use helloswish\facetednavigation\models\Settings;
use helloswish\facetednavigation\services\Navigation as NavigationService;
use helloswish\facetednavigation\variables\FacetedNavigationVariable;
use Twig\Error\LoaderError;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;
use yii\base\Event;
use yii\base\Exception;

/**
 * Faceted Navigation plugin
 *
 * @property-read NavigationService $navigation
 * @property-read Settings $settings
 * @method Settings getSettings()
 *
 * @author Swish Digital
 * @since 1.0.0
 */
class FacetedNavigation extends Plugin
{
    // Static Properties
    // =========================================================================

    /**
     * @var FacetedNavigation
     */
    public static FacetedNavigation $plugin;

    // Public Properties
    // =========================================================================

    /**
     * @inheritdoc
     */
    public string $schemaVersion = '1.0.0';

    /**
     * @inheritdoc
     */
    public bool $hasCpSettings = true;

    /**
     * @inheritdoc
     */
    public bool $hasCpSection = false;

    // Public Methods
    // =========================================================================

    /**
     * @inheritdoc
     */
    public static function config(): array
    {
        return [
            'components' => [
                'navigation' => NavigationService::class,
            ],
        ];
    }

    /**
     * @inheritdoc
     */
    public function init(): void
    {
        parent::init();
        self::$plugin = $this;

        Event::on(
            CraftVariable::class,
            CraftVariable::EVENT_INIT,
            function(Event $event) {
                /** @var CraftVariable $variable */
                $variable = $event->sender;
                $variable->set('facetedNavigation', FacetedNavigationVariable::class);
            }
        );

        Craft::info(
            Craft::t(
                'faceted-navigation',
                '{name} plugin loaded',
                ['name' => $this->name]
            ),
            __METHOD__
        );
    }

    // Protected Methods
    // =========================================================================

    /**
     * Creates and returns the model used to store the plugin’s settings.
     *
     * @return Model|null
     *
     * @author Swish Digital
     * @since 1.1.1
     */
    protected function createSettingsModel(): ?Model
    {
        return new Settings();
    }

    /**
     * Returns the rendered settings HTML, which will be inserted into the content
     * block on the settings page.
     *
     * @return string|null The rendered settings HTML
     * @throws LoaderError
     * @throws RuntimeError
     * @throws SyntaxError
     * @throws Exception
     *
     * @author Swish Digital
     * @since 1.1.1
     */
    protected function settingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate(
            'faceted-navigation/settings',
            [
                'settings' => $this->getSettings(),
            ]
        );
    }
}
