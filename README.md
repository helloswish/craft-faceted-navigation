# Faceted Navigation plugin for Craft CMS 4.x / 5.x / 6.x

Provides faceted navigation of entries, using categories, which allows site users to narrow the list of entries they see by applying multiple facets (think Amazon or eBay left sidebar).

Adapted with permission from its original author, the incomparable Iain Urquhart (http://iain.co.nz).

## Requirements

- Craft CMS 4.0+, 5.0+, or 6.0+
- PHP 8.0.2+
- Craft 6 projects require [`craftcms/yii2-adapter`](https://craftcms.com/docs/6.x/extend/adapter.html) and Categories support enabled. Upgraded Craft 5 → 6 sites with existing categories already have both; on a fresh Craft 6 install, require the adapter and enable Categories support:

```bash
composer require craftcms/yii2-adapter
php artisan craft:add-categories-support
```

## Installation

To install the plugin, follow these instructions.

### Craft Plugin Store

Locate **Faceted Navigation** in the Plugin Store and click **Install**.

### Manual Installation

1. Open your terminal and go to your Craft project:

```bash
cd /path/to/project
```

2. Tell Composer to load the plugin:

```bash
composer require helloswish/craft-faceted-navigation
```

3. In the Control Panel, go to **Settings → Plugins** and click **Install** for Faceted Navigation (or run `php craft plugin/install faceted-navigation`).

### Settings

In **Settings → Plugins → Faceted Navigation → Settings**, the **Allow Multiple Filters** lightswitch lets you choose whether users can select multiple filters per category group. By default, users can select only one filter at a time per filter group.

## Faceted Navigation Overview

This plugin provides the functionality necessary to implement faceted navigation on a site built with Craft CMS 4, 5, or 6. To read more about faceted navigation, check out this [2010 A List Apart article](https://alistapart.com/article/design-patterns-faceted-navigation/).

**Version 6 is a complete rewrite focused on performance.** Under the hood, shared-scope category groups are loaded in a single batched query, eager `$category->attributes` reflection is replaced with a lazy attribute proxy, and facet entry counts across all groups are computed in a single `GROUP BY` SQL query instead of N+1 `.count()` loops. Combined with prebuilt, field-scoped `navItems.relatedTo` params and optional query-string mode (`mode: 'query'`), v6 dramatically reduces database queries and page load times on large, multi-facet entry listings while remaining backwards-compatible with existing templates.

You can see an example of this plugin in action, and try it out, on:

- [The Lotus Collection](https://ktaylor-lotus.com/inventory)

The plugin provides the following functionality:

- Ability to use a single category group, or multiple category groups for filtering
- Ability to add as many categories as the user likes to filter the list of entries
- Add and Remove links for each category to add or remove the category from the list of categories being provided to the entries query to filter on
- A list of currently added categories, with remove links, that can be shown independently of the full categories list
- Built-in indexed `relatedTo` param generation (`navItems.relatedTo`) using raw category IDs and optional field mapping
- Optional scoped categories (`sourceElements` / `groupSourceElements`), batched entry counts (`counts: true`) in a single `GROUP BY` SQL query, and empty-facet filtering (`hideEmpty: true`)
- Supports both path-segment URLs (default) and query-string URLs (`mode: 'query'`)

*Note: this plugin will only work with category groups that use 1 level of categories.*

## Screenshots

![Example faceted navigation interface](resources/img/1.jpg)
![List of categories with add and remove links](resources/img/2.jpg)
![List of currently added categories with remove links](resources/img/3.jpg)

## Implementing Faceted Navigation

### 1. Add Route (for Path-Segment Mode)

If you are using the default path-segment URL mode (`/inventory/productType/rugs`), add this route to your `config/routes.php` file (or `config/craft/routes.php` on Craft 6):

```php
'inventory/<path:.*?>' => ['template' => 'inventory/index'],
```

*(If you use `mode: 'query'`, no wildcard route is needed.)*

### 2. Setup Channel, Categories, Fields, and Entries

*Note: this plugin will only work with category groups that use 1 level of categories.*

Create a channel for your entries in the Craft Control Panel (for example, *Inventory*).

Create one or more category groups in the Craft Control Panel (for example, `productType`, `productOrigin`, and `textileType`).

![Category groups](resources/img/4.gif)

Add your categories to each group, create category fields for each group, assign them to your channel, and relate categories to your entries.

![Category fields](resources/img/5.jpg)
![Categories assigned to an entry](resources/img/6.jpg)

### 3. Template Code

#### Classic Path-Segment Example

```twig
{% set navItems = craft.facetedNavigation.buildFacets(['productType', 'productOrigin', 'textileType'], {
    fields: {
        productType: 'productType',
        productOrigin: 'productOrigin',
        textileType: 'textileType',
    },
}) %}

{# Output category facets #}
{% for categoryGroup in navItems.categoryGroups %}
    <h3>{{ categoryGroup.name }}</h3>
    <ul>
        {% for category in attribute(navItems.categories, categoryGroup.handle) %}
            <li{% if category.active %} class="active"{% endif %}>
                <a href="{{ url('inventory' ~ category.url.add) }}" class="add">{{ category.title }}</a>
                {% if category.active %}
                    <a href="{{ url('inventory' ~ category.url.remove) }}" class="remove" title="Remove this filter">Remove</a>
                {% endif %}
            </li>
        {% endfor %}
    </ul>
{% endfor %}

{# Output currently active categories #}
{% if navItems.activeCategories|length %}
    <nav>
        <h4>Viewing items in these categories:</h4>
        <ul>
            {% for category in navItems.activeCategories %}
                <li>{{ category.title }} <a href="{{ url('inventory' ~ category.url.remove) }}">Remove</a></li>
            {% endfor %}
        </ul>
    </nav>
{% endif %}

{# Run the entries query using the prebuilt indexed relatedTo param #}
{% set inventory = craft.entries({
    section: 'inventory',
    relatedTo: navItems.relatedTo,
    with: ['productType', 'productOrigin', 'textileType'],
}).all() %}
```

#### High-Performance Scoped & Query-String Example (Counts + No N+1 Queries)

Instead of running `.count()` inside your category loop (which triggers one SQL query per category), pass `sourceElements` and `counts: true`. The plugin fetches all categories in a single batched query, computes all counts in **one** `GROUP BY` query against the `relations` table, and builds an indexed `relatedTo` param:

```twig
{% set baseEntryIds = craft.entries().section('inventory').ids() %}

{% set navItems = craft.facetedNavigation.buildFacets(
    ['productType', 'productOrigin', 'textileType'],
    {
        mode: 'query',
        paramKey: 'id',
        fields: {
            productType: 'productType',
            productOrigin: 'productOrigin',
            textileType: 'textileType',
        },
        sourceElements: baseEntryIds,
        counts: true,
        hideEmpty: true,
        preserveParams: ['q', 'sort'],
    }
) %}

{% for categoryGroup in navItems.categoryGroups %}
    <h3>{{ categoryGroup.name }}</h3>
    <ul>
        {% for category in attribute(navItems.categories, categoryGroup.handle) %}
            <li{% if category.active %} class="active"{% endif %}>
                <a href="{{ url('inventory') ~ (category.active ? category.url.remove : category.url.add) }}">
                    {{ category.title }} ({{ category.meta.count }})
                </a>
            </li>
        {% endfor %}
    </ul>
{% endfor %}

{% set entries = craft.entries({
    section: 'inventory',
    id: baseEntryIds,
    search: craft.app.request.getParam('q'),
    relatedTo: navItems.relatedTo,
    with: ['productType', 'productOrigin', 'textileType'],
    limit: 15,
}).all() %}
```

## `buildFacets(categoryHandles, options)` Reference

### Options

| Option | Type | Default | Description |
|--------|------|---------|-------------|
| `mode` | `'segments' \| 'query'` | `'segments'` | Read and generate path-segment URLs (`/group/slug`) or query-string URLs (`?group=slug`). |
| `paramKey` | `'slug' \| 'id'` | `'slug'` | Use category slugs or numeric IDs in URLs and active filter matching. |
| `fields` | `object` | `{}` | Map of `categoryGroupHandle: 'relationFieldHandle'`. Enables indexed `(fieldId, targetId)` lookups in `navItems.relatedTo`, scoped queries, and counts. |
| `sourceElements` | `int[] \| Element \| ElementQuery \| null` | `null` | Restricts categories and counts to elements related to these source IDs (e.g. a section's `.ids()` or user-accessible entry IDs). |
| `groupSourceElements` | `object` | `{}` | Per-group `sourceElements` override (e.g. `{ resourceRoom: currentUser }`). |
| `counts` | `bool` | `false` | Computes entry counts for all returned categories in a single `GROUP BY` SQL query (`category.meta.count` and `navItems.counts[id]`). |
| `hideEmpty` | `bool` | `true` if `sourceElements` is set, else `false` | Omits categories with zero matching source elements. |
| `logic` | `'and' \| 'or'` | `'and'` | How `navItems.relatedTo` combines active category groups. |
| `groupLogic` | `'or' \| 'and'` | `'or'` | How `navItems.relatedTo` combines multiple active categories within the same group. |
| `preserveParams` | `string[] \| bool` | `[]` | In `mode: 'query'`, query params to carry forward in `url.add` / `url.remove` (or `true` for all non-facet params). |
| `allowMultipleFilters` | `bool \| null` | `null` | Optional per-call override for the Control Panel **Allow Multiple Filters** setting. |

### Return Value

- `navItems.activeFilters` — Active filter tokens grouped by category group handle.
- `navItems.categoryGroups` — Category group attribute arrays keyed by handle.
- `navItems.categories` — Facet items grouped by handle. Each item contains `title`, `active`, `url` (`add` / `remove`), `model` (`Category`), `attributes` (lazy-loaded), and `meta` (`id`, `slug`, `group`, `count`).
- `navItems.activeCategories` — Active facet items keyed by category slug.
- `navItems.activeCategoryIds` — Flat `int[]` of active category canonical IDs.
- `navItems.activeCategoryIdsByGroup` — `array<string, int[]>` of active category IDs per group.
- `navItems.relatedTo` — Prebuilt, indexed `relatedTo` param ready for `craft.entries({ relatedTo: navItems.relatedTo })`, or `null` when no filters are active.
- `navItems.counts` — `array<int, int>` of `categoryId => count` (when `counts: true`).

## Performance Tips

- Pass `fields` so Craft uses the `(fieldId, targetId)` index on the `relations` table instead of scanning every relation field.
- Use `navItems.relatedTo` instead of manually looping `navItems.activeCategories` with `{ targetElement: category }`.
- Never run `craft.entries().relatedTo(category.model).count()` inside a category loop — pass `sourceElements` and `counts: true` instead.
- Eager-load your category fields on the entries query (`with: ['fieldA', 'fieldB']`).

------

*Brought to you by [Swish Digital](https://helloswish.com)*
