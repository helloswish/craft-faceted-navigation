# Faceted Navigation Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](http://keepachangelog.com/) and this project adheres to [Semantic Versioning](http://semver.org/).

## 6.0.1 - 2026-12-17
### Changed
- Updated README overview to highlight the v6 performance rewrite and cleaned up example site list

## 6.0.0 - 2026-12-17
### Added
- Craft CMS 6 compatibility (via [`craftcms/yii2-adapter`](https://craftcms.com/docs/6.x/extend/adapter.html))
- High-performance `buildFacets($categoryHandles, $options)` options:
  - `sourceElements` and `groupSourceElements` to scope categories to matching source elements without N+1 queries
  - `counts: true` to compute entry counts for all categories across all groups in a single `GROUP BY` SQL query (`category.meta.count` and `navItems.counts`)
  - `hideEmpty` to omit categories with zero matching source elements
  - `fields` mapping and prebuilt `navItems.relatedTo` (`activeCategoryIds`, `activeCategoryIdsByGroup`) using raw integer IDs and indexed field-scoped joins
  - `mode: 'query'` and `paramKey: 'id'` with `preserveParams` for query-string filtering alongside search/sort params
- Updated orange (`#E25B26`) SVG plugin icon (`src/icon.svg`) and matching flat single-color mask (`src/icon-mask.svg`)

### Changed
- Renamed Composer package from `swishdigital/faceted-navigation` to `helloswish/craft-faceted-navigation` and PHP namespace from `swishdigital\facetednavigation` to `helloswish\facetednavigation` (plugin handle remains `faceted-navigation`; includes Composer `replace` and lazy class aliases in `src/aliases.php` for backwards compatibility)
- Batched all shared-scope category groups into a single `Category::find()` query instead of one query per group
- Replaced eager `$category->attributes` reflection on every category with `LazyElementAttributes` (eliminates thousands of redundant getter/URL/permission calls and Craft 6 `Element::getAttributes()` deprecation warnings while staying backwards-compatible)
- Memoized plugin settings and precomputed active group URI segments outside the category loop
- Requires Craft CMS 4.0+, 5.0+, or 6.0+, and PHP 8.0.2+
- Modernized plugin bootstrap, settings model (`defineRules()`), navigation service, and Twig variable to typed Craft 4/5/6 PHP standards

### Fixed
- Added missing `yii\web\HttpException` import in `FacetedNavigationVariable`
- Reset service facet state between `buildFacets()` calls
- Guarded against missing/unknown category group handles and console requests
- Scoped filter removal in `_buildUri()` to the matching category group

### Removed
- Craft CMS 3 support
- Unused empty generator-scaffolded asset bundle

## 5.0.0 - 2024-04-26
- Added Craft 5 compatibility

## 2.0.0 - 2021-05-31
### Updated
- Completed update for Craft 4 compatibility

## 2.0.0-alpha - 2021-05-31
### Updated
- Pre-release update for Craft 4 compatibility

## 1.1.4 - 2020-04-20
### Fixed
- Updated namespace to comply with psr-4 autoloading standard
- Also updated copyright information

## 1.1.3 - 2020-03-13
### Fixed
- Fixed another issue with setting added in 1.1.1

## 1.1.2 - 2020-03-13
### Fixed
- Fixed issue with setting added in 1.1.1

## 1.1.1 - 2020-03-13
### Added
- Added setting to allow users to choose multiple filters per category group, or not

## 1.1.0 - 2020-03-13
### Added
- Reintroduced ability from the original plugin to have multiple active filters per filter category

## 1.0.0 - 2019-04-21
### Added
- Initial release, ported from [Craft 2 version](https://github.com/iainurquhart/FacetedNav_CraftPlugin) with permission by its author, [Iain Urquhart](https://github.com/iainurquhart)
