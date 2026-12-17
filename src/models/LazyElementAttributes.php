<?php
/**
 * Faceted Navigation plugin for Craft CMS
 *
 * @link      https://helloswish.com
 * @copyright Copyright (c) 2019-2026 Swish Digital
 */

namespace helloswish\facetednavigation\models;

use ArrayAccess;
use ArrayIterator;
use Countable;
use craft\base\ElementInterface;
use IteratorAggregate;
use JsonSerializable;
use Throwable;
use Traversable;

/**
 * Lazy proxy for an element’s attributes array.
 *
 * Avoids eagerly invoking dozens of getters (`getUrl()`, `getCpEditUrl()`, etc.)
 * on every category element when building facets, while remaining backwards-compatible
 * with templates and PHP code that read `category.attributes.slug` or iterate
 * `category.attributes`.
 *
 * @implements ArrayAccess<string, mixed>
 * @implements IteratorAggregate<string, mixed>
 *
 * @author Swish Digital
 * @since 6.0.0
 */
class LazyElementAttributes implements ArrayAccess, Countable, IteratorAggregate, JsonSerializable
{
    // Private Properties
    // =========================================================================

    /**
     * @var ElementInterface
     */
    private ElementInterface $_element;

    /**
     * @var array<string, mixed>|null
     */
    private ?array $_resolved = null;

    // Public Methods
    // =========================================================================

    /**
     * Constructor.
     *
     * @param ElementInterface $element
     *
     * @author Swish Digital
     * @since 6.0.0
     */
    public function __construct(ElementInterface $element)
    {
        $this->_element = $element;
    }

    /**
     * Magic getter for Twig dot-notation access.
     *
     * @param string $name
     * @return mixed
     *
     * @author Swish Digital
     * @since 6.0.0
     */
    public function __get(string $name): mixed
    {
        return $this->offsetGet($name);
    }

    /**
     * Magic isset check for Twig dot-notation access.
     *
     * @param string $name
     * @return bool
     *
     * @author Swish Digital
     * @since 6.0.0
     */
    public function __isset(string $name): bool
    {
        return $this->offsetExists($name);
    }

    /**
     * @inheritdoc
     */
    public function offsetExists(mixed $offset): bool
    {
        if (!is_string($offset)) {
            return false;
        }

        if ($this->_resolved !== null) {
            return array_key_exists($offset, $this->_resolved);
        }

        if (property_exists($this->_element, $offset)) {
            return true;
        }

        return in_array($offset, $this->_element->attributes(), true);
    }

    /**
     * @inheritdoc
     */
    public function offsetGet(mixed $offset): mixed
    {
        if (!is_string($offset)) {
            return null;
        }

        if ($this->_resolved !== null) {
            return $this->_resolved[$offset] ?? null;
        }

        try {
            return $this->_element->$offset;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @inheritdoc
     */
    public function offsetSet(mixed $offset, mixed $value): void
    {
        $this->_materialize();
        if (is_string($offset)) {
            $this->_resolved[$offset] = $value;
        }
    }

    /**
     * @inheritdoc
     */
    public function offsetUnset(mixed $offset): void
    {
        $this->_materialize();
        if (is_string($offset)) {
            unset($this->_resolved[$offset]);
        }
    }

    /**
     * @inheritdoc
     */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->_materialize());
    }

    /**
     * @inheritdoc
     */
    public function count(): int
    {
        return count($this->_materialize());
    }

    /**
     * @inheritdoc
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->_materialize();
    }

    /**
     * Returns all element attributes as a plain associative array.
     *
     * @return array<string, mixed>
     *
     * @author Swish Digital
     * @since 6.0.0
     */
    public function toArray(): array
    {
        return $this->_materialize();
    }

    // Private Methods
    // =========================================================================

    /**
     * Lazily materializes all attribute values for iteration or serialization.
     *
     * @return array<string, mixed>
     *
     * @author Swish Digital
     * @since 6.0.0
     */
    private function _materialize(): array
    {
        if ($this->_resolved !== null) {
            return $this->_resolved;
        }

        $values = [];
        foreach ($this->_element->attributes() as $name) {
            try {
                $values[$name] = $this->_element->$name;
            } catch (Throwable) {
                // Skip attributes that cannot be read in the current context
            }
        }

        return $this->_resolved = $values;
    }
}
