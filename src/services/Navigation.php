<?php
/**
 * Faceted Navigation plugin for Craft CMS
 *
 * @link      https://helloswish.com
 * @copyright Copyright (c) 2019-2026 Swish Digital
 */

namespace helloswish\facetednavigation\services;

use Craft;
use craft\base\Component;
use craft\base\ElementInterface;
use craft\db\Query;
use craft\db\Table;
use craft\elements\Category;
use craft\elements\db\ElementQueryInterface;
use craft\web\Request;
use helloswish\facetednavigation\FacetedNavigation;
use helloswish\facetednavigation\models\LazyElementAttributes;
use yii\db\Expression;

/**
 * Navigation service for building category-based faceted navigation data.
 *
 * @author Swish Digital
 * @since 1.0.0
 */
class Navigation extends Component
{
    // Const Properties
    // =========================================================================

    /**
     * Path-segment URL mode (e.g. `/inventory/color/red|blue/size/large`).
     */
    public const MODE_SEGMENTS = 'segments';

    /**
     * Query-string URL mode (e.g. `?color=12|15&size=44`).
     */
    public const MODE_QUERY = 'query';

    // Public Properties
    // =========================================================================

    /**
     * Active filter tokens (slugs or IDs) grouped by category group handle.
     *
     * @var array<string, string[]>
     */
    public array $activeFilters = [];

    /**
     * Currently active category facet data keyed by category slug.
     *
     * @var array<string, array<string, mixed>>
     */
    public array $activeCategories = [];

    /**
     * Active category canonical IDs across all groups.
     *
     * @var int[]
     */
    public array $activeCategoryIds = [];

    /**
     * Active category canonical IDs grouped by category group handle.
     *
     * @var array<string, int[]>
     */
    public array $activeCategoryIdsByGroup = [];

    /**
     * Prebuilt `relatedTo` criterion array for `craft.entries()`, or `null` when no filters are active.
     *
     * @var array<mixed>|null
     */
    public ?array $relatedTo = null;

    /**
     * Entry counts keyed by category ID (populated when `counts: true`).
     *
     * @var array<int, int>
     */
    public array $counts = [];

    /**
     * Category group attributes keyed by category group handle.
     *
     * @var array<string, array<string, mixed>>
     */
    public array $categoryGroups = [];

    /**
     * Category facet data grouped by category group handle.
     *
     * @var array<string, array<int, array<string, mixed>>>
     */
    public array $categories = [];

    /**
     * Requested category group handles.
     *
     * @var string[]
     */
    public array $categoryHandles = [];

    // Private Properties
    // =========================================================================

    /**
     * @var string
     */
    private string $_mode = self::MODE_SEGMENTS;

    /**
     * @var string
     */
    private string $_paramKey = 'slug';

    /**
     * @var bool
     */
    private bool $_allowMultipleFilters = false;

    /**
     * @var array<string, string>
     */
    private array $_fields = [];

    /**
     * @var array<string, mixed>
     */
    private array $_preservedQueryParams = [];

    /**
     * Precomputed active filter segment strings keyed by group handle.
     *
     * @var array<string, string>
     */
    private array $_activeGroupStrings = [];

    // Public Methods
    // =========================================================================

    /**
     * Builds faceted navigation data for the given category group handle(s).
     *
     * Supported `$options`:
     * - `mode` (`'segments'|'query'`): Read/write filters via URL segments (default) or query string.
     * - `paramKey` (`'slug'|'id'`): Match/emit category slugs (default) or numeric IDs.
     * - `fields` (`array<string, string>`): Map of category group handle => relation field handle for indexed `relatedTo` and counts.
     * - `sourceElements` (`int[]|ElementInterface|ElementQueryInterface|null`): Scope categories and counts to these source elements (eliminates N+1 `.count()` loops).
     * - `groupSourceElements` (`array<string, mixed>`): Per-group `sourceElements` overrides (e.g. `{ resourceRoom: currentUser }`).
     * - `counts` (`bool`): Compute entry counts for all categories in a single `GROUP BY` SQL query (default `false`).
     * - `hideEmpty` (`bool|null`): Hide categories with 0 related source elements (defaults to `true` when `sourceElements` is supplied, `false` otherwise).
     * - `logic` (`'and'|'or'`): How `relatedTo` combines active groups (default `'and'`).
     * - `groupLogic` (`'or'|'and'`): How `relatedTo` combines multiple active categories within the same group (default `'or'`).
     * - `preserveParams` (`string[]|bool`): Query params to preserve in `mode: 'query'` URLs (e.g. `['q', 'sort']` or `true` for all non-facet params).
     * - `allowMultipleFilters` (`bool|null`): Override the CP "Allow Multiple Filters" setting for this call.
     *
     * @param array|string $categoryHandles
     * @param array<string, mixed> $options
     * @return array{
     *     activeFilters: array<string, string[]>,
     *     categoryGroups: array<string, array<string, mixed>>,
     *     categories: array<string, array<int, array<string, mixed>>>,
     *     activeCategories: array<string, array<string, mixed>>,
     *     activeCategoryIds: int[],
     *     activeCategoryIdsByGroup: array<string, int[]>,
     *     relatedTo: array<mixed>|null,
     *     counts: array<int, int>
     * }
     *
     * @author Swish Digital
     * @since 1.0.0
     */
    public function buildFacets(array|string $categoryHandles, array $options = []): array
    {
        $this->activeFilters = [];
        $this->activeCategories = [];
        $this->activeCategoryIds = [];
        $this->activeCategoryIdsByGroup = [];
        $this->relatedTo = null;
        $this->counts = [];
        $this->categoryGroups = [];
        $this->categories = [];
        $this->categoryHandles = is_array($categoryHandles) ? array_values($categoryHandles) : [$categoryHandles];
        $this->_activeGroupStrings = [];
        $this->_preservedQueryParams = [];

        $this->_mode = ($options['mode'] ?? self::MODE_SEGMENTS) === self::MODE_QUERY
            ? self::MODE_QUERY
            : self::MODE_SEGMENTS;
        $this->_paramKey = ($options['paramKey'] ?? 'slug') === 'id' ? 'id' : 'slug';
        $this->_fields = is_array($options['fields'] ?? null) ? $options['fields'] : [];

        if (isset($options['allowMultipleFilters'])) {
            $this->_allowMultipleFilters = (bool)$options['allowMultipleFilters'];
        } else {
            $this->_allowMultipleFilters = FacetedNavigation::$plugin->getSettings()->allowMultipleFilters;
        }

        $includeCounts = (bool)($options['counts'] ?? false);
        $hasGlobalSource = array_key_exists('sourceElements', $options) && $options['sourceElements'] !== null;
        $groupSourcesRaw = is_array($options['groupSourceElements'] ?? null) ? $options['groupSourceElements'] : [];
        $hasAnySource = $hasGlobalSource || !empty($groupSourcesRaw);
        $hideEmpty = array_key_exists('hideEmpty', $options)
            ? (bool)$options['hideEmpty']
            : $hasAnySource;

        $logic = ($options['logic'] ?? 'and') === 'or' ? 'or' : 'and';
        $groupLogic = ($options['groupLogic'] ?? 'or') === 'and' ? 'and' : 'or';

        $this->_setActiveFilters($options['preserveParams'] ?? []);
        $this->_setCategoryGroups();
        $this->_setCategories(
            globalSourceRaw: $hasGlobalSource ? $options['sourceElements'] : null,
            hasGlobalSource: $hasGlobalSource,
            groupSourcesRaw: $groupSourcesRaw,
            includeCounts: $includeCounts,
            hideEmpty: $hideEmpty,
        );
        $this->relatedTo = $this->_buildRelatedTo($logic, $groupLogic);

        return [
            'activeFilters' => $this->activeFilters,
            'categoryGroups' => $this->categoryGroups,
            'categories' => $this->categories,
            'activeCategories' => $this->activeCategories,
            'activeCategoryIds' => $this->activeCategoryIds,
            'activeCategoryIdsByGroup' => $this->activeCategoryIdsByGroup,
            'relatedTo' => $this->relatedTo,
            'counts' => $this->counts,
        ];
    }

    // Private Methods
    // =========================================================================

    /**
     * Builds the add and remove URI (or query string) for a category facet.
     *
     * @param string $token Category slug or ID depending on `$_paramKey`
     * @param string $group Category group handle
     * @return array{add: string, remove: string}
     *
     * @author Swish Digital
     * @since 1.0.0
     */
    private function _buildUri(string $token, string $group): array
    {
        if ($this->_mode === self::MODE_QUERY) {
            return $this->_buildQueryUri($token, $group);
        }

        $add = '';
        $remove = '';
        $groupWasActive = false;

        foreach ($this->categoryHandles as $key) {
            if (!isset($this->activeFilters[$key])) {
                continue;
            }

            if ($key !== $group) {
                $segment = '/' . $key . '/' . $this->_activeGroupStrings[$key];
                $add .= $segment;
                $remove .= $segment;
                continue;
            }

            $groupWasActive = true;
            $filters = $this->activeFilters[$key];
            $isActive = in_array($token, $filters, true);

            if ($this->_allowMultipleFilters) {
                $add .= '/' . $key . '/' . $this->_activeGroupStrings[$key];
                if (!$isActive) {
                    $add .= '|' . $token;
                }
            } else {
                $add .= '/' . $key . '/' . ($isActive ? $this->_activeGroupStrings[$key] : $token);
            }

            $remaining = [];
            foreach ($filters as $filter) {
                if ($token !== $filter) {
                    $remaining[] = $filter;
                }
            }

            if (!empty($remaining)) {
                $remove .= '/' . $key . '/' . implode('|', $remaining);
            }
        }

        if (!$groupWasActive) {
            $add .= '/' . $group . '/' . $token;
        }

        return [
            'add' => $add,
            'remove' => $remove,
        ];
    }

    /**
     * Builds query-string `add` and `remove` URLs when `mode: 'query'`.
     *
     * @param string $token
     * @param string $group
     * @return array{add: string, remove: string}
     *
     * @author Swish Digital
     * @since 6.0.0
     */
    private function _buildQueryUri(string $token, string $group): array
    {
        $addParams = $this->_preservedQueryParams;
        $removeParams = $this->_preservedQueryParams;
        $groupWasActive = false;

        foreach ($this->categoryHandles as $key) {
            if (!isset($this->activeFilters[$key])) {
                continue;
            }

            if ($key !== $group) {
                $addParams[$key] = $this->_activeGroupStrings[$key];
                $removeParams[$key] = $this->_activeGroupStrings[$key];
                continue;
            }

            $groupWasActive = true;
            $filters = $this->activeFilters[$key];
            $isActive = in_array($token, $filters, true);

            if ($this->_allowMultipleFilters) {
                $addParams[$key] = $isActive
                    ? $this->_activeGroupStrings[$key]
                    : $this->_activeGroupStrings[$key] . '|' . $token;
            } else {
                $addParams[$key] = $isActive ? $this->_activeGroupStrings[$key] : $token;
            }

            $remaining = [];
            foreach ($filters as $filter) {
                if ($token !== $filter) {
                    $remaining[] = $filter;
                }
            }

            if (!empty($remaining)) {
                $removeParams[$key] = implode('|', $remaining);
            }
        }

        if (!$groupWasActive) {
            $addParams[$group] = $token;
        }

        return [
            'add' => $this->_formatQueryString($addParams),
            'remove' => $this->_formatQueryString($removeParams),
        ];
    }

    /**
     * Formats query parameters into a `?key=value` string while keeping `|` readable.
     *
     * @param array<string, mixed> $params
     * @return string
     *
     * @author Swish Digital
     * @since 6.0.0
     */
    private function _formatQueryString(array $params): string
    {
        if (empty($params)) {
            return '';
        }

        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        $query = str_replace('%7C', '|', $query);

        return '?' . $query;
    }

    /**
     * Loads and builds category facet items using batched database queries.
     *
     * @param mixed $globalSourceRaw
     * @param bool $hasGlobalSource
     * @param array<string, mixed> $groupSourcesRaw
     * @param bool $includeCounts
     * @param bool $hideEmpty
     * @return void
     *
     * @author Swish Digital
     * @since 1.0.0
     */
    private function _setCategories(
        mixed $globalSourceRaw,
        bool $hasGlobalSource,
        array $groupSourcesRaw,
        bool $includeCounts,
        bool $hideEmpty,
    ): void {
        if (empty($this->categoryGroups)) {
            return;
        }

        $globalSourceIds = $hasGlobalSource ? $this->_resolveSourceIds($globalSourceRaw) : null;
        $categoriesByGroup = $this->_fetchCategoriesByGroup(
            globalSourceIds: $globalSourceIds,
            groupSourcesRaw: $groupSourcesRaw,
            hideEmpty: $hideEmpty,
        );

        // Collect all category IDs for a single batched count query if requested
        $allCategoryIds = [];
        foreach ($categoriesByGroup as $groupCategories) {
            foreach ($groupCategories as $category) {
                $allCategoryIds[] = (int)$category->id;
            }
        }

        if ($includeCounts && !empty($allCategoryIds)) {
            $countSourceIds = $globalSourceIds;
            if ($countSourceIds === null && count($groupSourcesRaw) === 1 && count($this->categoryGroups) === 1) {
                $onlyHandle = array_key_first($this->categoryGroups);
                if (isset($groupSourcesRaw[$onlyHandle])) {
                    $countSourceIds = $this->_resolveSourceIds($groupSourcesRaw[$onlyHandle]);
                }
            }

            $this->counts = $this->_fetchCategoryCounts($allCategoryIds, $countSourceIds);
        }

        foreach ($this->categoryGroups as $handle => $group) {
            $this->categories[$handle] = [];
            $groupCategories = $categoriesByGroup[$handle] ?? [];

            foreach ($groupCategories as $category) {
                $id = (int)$category->id;
                $slug = (string)$category->slug;
                $token = $this->_paramKey === 'id' ? (string)$id : $slug;
                $count = $includeCounts ? ($this->counts[$id] ?? 0) : null;

                if ($hideEmpty && $includeCounts && $count === 0) {
                    continue;
                }

                $active = isset($this->activeFilters[$handle])
                    && in_array($token, $this->activeFilters[$handle], true);

                $data = [
                    'attributes' => new LazyElementAttributes($category),
                    'title' => $category->title,
                    'active' => $active,
                    'url' => $this->_buildUri($token, $handle),
                    'model' => $category,
                    'meta' => [
                        'id' => $id,
                        'slug' => $slug,
                        'group' => $handle,
                        'count' => $count,
                    ],
                ];

                $this->categories[$handle][] = $data;

                if ($active) {
                    $this->activeCategories[$slug] = $data;
                    $canonicalId = (int)$category->getCanonicalId();
                    $this->activeCategoryIds[] = $canonicalId;
                    $this->activeCategoryIdsByGroup[$handle][] = $canonicalId;
                }
            }
        }
    }

    /**
     * Fetches categories for all resolved groups in the minimum number of queries
     * (1 single batched query whenever groups share the same source scope).
     *
     * @param int[]|null $globalSourceIds
     * @param array<string, mixed> $groupSourcesRaw
     * @param bool $hideEmpty
     * @return array<string, Category[]>
     *
     * @author Swish Digital
     * @since 6.0.0
     */
    private function _fetchCategoriesByGroup(
        ?array $globalSourceIds,
        array $groupSourcesRaw,
        bool $hideEmpty,
    ): array {
        $result = [];
        $groupIdToHandle = [];
        $sharedGroupIds = [];
        $overriddenGroups = [];

        foreach ($this->categoryGroups as $handle => $group) {
            $result[$handle] = [];
            $groupId = (int)$group['id'];
            $groupIdToHandle[$groupId] = $handle;

            if (array_key_exists($handle, $groupSourcesRaw)) {
                $overriddenGroups[$handle] = $groupId;
            } else {
                $sharedGroupIds[$handle] = $groupId;
            }
        }

        // Batch 1: All groups sharing the global scope (or unscoped) in ONE query
        if (!empty($sharedGroupIds)) {
            if ($hideEmpty && $globalSourceIds !== null && empty($globalSourceIds)) {
                // Explicit empty source set -> 0 matching categories, skip DB query
            } else {
                $query = Category::find()->groupId(array_values($sharedGroupIds));

                if ($hideEmpty && $globalSourceIds !== null) {
                    $relParam = ['sourceElement' => $globalSourceIds];
                    $batchFields = $this->_fieldsForHandles(array_keys($sharedGroupIds));
                    if ($batchFields !== null) {
                        $relParam['field'] = $batchFields;
                    }
                    $query->relatedTo($relParam);
                }

                foreach ($query->all() as $category) {
                    $handle = $groupIdToHandle[(int)$category->groupId] ?? null;
                    if ($handle !== null) {
                        $result[$handle][] = $category;
                    }
                }
            }
        }

        // Batch 2+: Per-group overridden scopes (e.g. resourceRoom scoped to currentUser)
        foreach ($overriddenGroups as $handle => $groupId) {
            $sourceIds = $this->_resolveSourceIds($groupSourcesRaw[$handle]);
            if ($sourceIds !== null && empty($sourceIds)) {
                continue;
            }

            $query = Category::find()->groupId($groupId);
            if ($sourceIds !== null) {
                $relParam = ['sourceElement' => $sourceIds];
                if (isset($this->_fields[$handle])) {
                    $relParam['field'] = $this->_fields[$handle];
                }
                $query->relatedTo($relParam);
            }

            $result[$handle] = $query->all();
        }

        return $result;
    }

    /**
     * Computes distinct source element counts for all given category IDs in ONE
     * single aggregate SQL query against the `relations` table.
     *
     * @param int[] $categoryIds
     * @param int[]|null $sourceIds
     * @return array<int, int>
     *
     * @author Swish Digital
     * @since 6.0.0
     */
    private function _fetchCategoryCounts(array $categoryIds, ?array $sourceIds): array
    {
        if (empty($categoryIds)) {
            return [];
        }

        if ($sourceIds !== null && empty($sourceIds)) {
            return [];
        }

        $siteId = Craft::$app->getSites()->getCurrentSite()->id;

        $query = (new Query())
            ->select([
                'targetId' => 'r.targetId',
                'entryCount' => new Expression('COUNT(DISTINCT [[r.sourceId]])'),
            ])
            ->from(['r' => Table::RELATIONS])
            ->where(['r.targetId' => $categoryIds])
            ->andWhere([
                'or',
                ['r.sourceSiteId' => null],
                ['r.sourceSiteId' => $siteId],
            ])
            ->groupBy(['r.targetId']);

        if ($sourceIds !== null) {
            $query->andWhere(['r.sourceId' => $sourceIds]);
        } else {
            // Exclude trashed, disabled, draft, and revision source elements when unscoped
            $query->innerJoin(['e' => Table::ELEMENTS], '[[e.id]] = [[r.sourceId]]')
                ->andWhere([
                    'e.enabled' => true,
                    'e.dateDeleted' => null,
                    'e.draftId' => null,
                    'e.revisionId' => null,
                ]);
        }

        $fieldIds = $this->_resolveFieldIds(array_keys($this->categoryGroups));
        if ($fieldIds !== null) {
            $query->andWhere(['r.fieldId' => $fieldIds]);
        }

        $counts = [];
        foreach ($query->all() as $row) {
            $counts[(int)$row['targetId']] = (int)$row['entryCount'];
        }

        return $counts;
    }

    /**
     * Builds an optimized `relatedTo` param array using raw integer IDs and
     * optional field handles (enabling indexed `(fieldId, targetId)` lookups).
     *
     * @param string $logic `'and'` or `'or'` across category groups
     * @param string $groupLogic `'or'` or `'and'` within a category group
     * @return array<mixed>|null
     *
     * @author Swish Digital
     * @since 6.0.0
     */
    private function _buildRelatedTo(string $logic, string $groupLogic): ?array
    {
        if (empty($this->activeCategoryIdsByGroup)) {
            return null;
        }

        if ($logic === 'or' && empty($this->_fields)) {
            return ['targetElement' => $this->activeCategoryIds];
        }

        $criteria = [];

        foreach ($this->activeCategoryIdsByGroup as $handle => $ids) {
            $field = $this->_fields[$handle] ?? null;

            if ($groupLogic === 'and' && count($ids) > 1) {
                foreach ($ids as $id) {
                    $criterion = ['targetElement' => $id];
                    if ($field !== null) {
                        $criterion['field'] = $field;
                    }
                    $criteria[] = $criterion;
                }
                continue;
            }

            $criterion = ['targetElement' => $ids];
            if ($field !== null) {
                $criterion['field'] = $field;
            }
            $criteria[] = $criterion;
        }

        if (count($criteria) === 1) {
            return $criteria[0];
        }

        array_unshift($criteria, $logic);

        return $criteria;
    }

    /**
     * Resolves field handles for a batch of category groups only if every group
     * in the batch has a mapped field handle.
     *
     * @param string[] $handles
     * @return string[]|null
     *
     * @author Swish Digital
     * @since 6.0.0
     */
    private function _fieldsForHandles(array $handles): ?array
    {
        if (empty($this->_fields)) {
            return null;
        }

        $fields = [];
        foreach ($handles as $handle) {
            if (!isset($this->_fields[$handle])) {
                return null;
            }
            $fields[] = $this->_fields[$handle];
        }

        return array_values(array_unique($fields));
    }

    /**
     * Resolves custom field IDs for a batch of category groups when all groups
     * in the batch have mapped field handles.
     *
     * @param string[] $handles
     * @return int[]|null
     *
     * @author Swish Digital
     * @since 6.0.0
     */
    private function _resolveFieldIds(array $handles): ?array
    {
        $fieldHandles = $this->_fieldsForHandles($handles);
        if ($fieldHandles === null) {
            return null;
        }

        $fieldsService = Craft::$app->getFields();
        $fieldIds = [];

        foreach ($fieldHandles as $fieldHandle) {
            $field = $fieldsService->getFieldByHandle($fieldHandle);
            if ($field === null || $field->id === null) {
                return null;
            }
            $fieldIds[] = (int)$field->id;
        }

        return $fieldIds;
    }

    /**
     * Resolves `sourceElements` (IDs, element, element query, or iterable) into a
     * deduplicated list of integer element IDs.
     *
     * @param mixed $source
     * @return int[]|null
     *
     * @author Swish Digital
     * @since 6.0.0
     */
    private function _resolveSourceIds(mixed $source): ?array
    {
        if ($source === null) {
            return null;
        }

        if ($source instanceof ElementQueryInterface) {
            return array_map('intval', $source->ids());
        }

        if ($source instanceof ElementInterface) {
            return $source->id !== null ? [(int)$source->id] : [];
        }

        if (is_numeric($source)) {
            return [(int)$source];
        }

        if (!is_iterable($source)) {
            return [];
        }

        $ids = [];
        foreach ($source as $item) {
            if (is_numeric($item)) {
                $ids[] = (int)$item;
            } elseif ($item instanceof ElementInterface && $item->id !== null) {
                $ids[] = (int)$item->id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Loads the requested category groups by handle.
     *
     * @return void
     *
     * @author Swish Digital
     * @since 1.0.0
     */
    private function _setCategoryGroups(): void
    {
        $categoriesService = Craft::$app->getCategories();

        foreach ($this->categoryHandles as $handle) {
            $catGroup = $categoriesService->getGroupByHandle($handle);

            if ($catGroup === null) {
                Craft::warning(
                    sprintf('Faceted Navigation: category group "%s" not found.', $handle),
                    __METHOD__
                );
                continue;
            }

            $this->categoryGroups[$handle] = $catGroup->getAttributes();
        }
    }

    /**
     * Parses active filter tokens from URL path segments or query parameters.
     *
     * @param array<int, string>|bool $preserveParams
     * @return void
     *
     * @author Swish Digital
     * @since 1.0.0
     */
    private function _setActiveFilters(array|bool $preserveParams = []): void
    {
        $request = Craft::$app->getRequest();
        if (!$request instanceof Request) {
            return;
        }

        if ($this->_mode === self::MODE_QUERY) {
            $queryParams = $request->getQueryParams();

            foreach ($this->categoryHandles as $handle) {
                if (!isset($queryParams[$handle])) {
                    continue;
                }

                $tokens = $this->_parseFilterValue($queryParams[$handle]);
                if (!empty($tokens)) {
                    $this->activeFilters[$handle] = $tokens;
                }
            }

            if ($preserveParams === true) {
                foreach ($queryParams as $key => $value) {
                    if ($key === 'p' || in_array($key, $this->categoryHandles, true)) {
                        continue;
                    }
                    if ($value !== '' && $value !== null && $value !== []) {
                        $this->_preservedQueryParams[$key] = $value;
                    }
                }
            } elseif (is_array($preserveParams)) {
                foreach ($preserveParams as $key) {
                    if (
                        isset($queryParams[$key])
                        && $queryParams[$key] !== ''
                        && $queryParams[$key] !== []
                        && !in_array($key, $this->categoryHandles, true)
                    ) {
                        $this->_preservedQueryParams[$key] = $queryParams[$key];
                    }
                }
            }
        } else {
            $segments = $request->getSegments();

            foreach ($segments as $key => $segment) {
                if (in_array($segment, $this->categoryHandles, true) && isset($segments[$key + 1])) {
                    $tokens = $this->_parseFilterValue($segments[$key + 1]);
                    if (!empty($tokens)) {
                        $this->activeFilters[$segment] = $tokens;
                    }
                }
            }
        }

        asort($this->activeFilters);

        foreach ($this->activeFilters as $handle => $filters) {
            $this->_activeGroupStrings[$handle] = implode('|', $filters);
        }
    }

    /**
     * Splits a pipe-delimited string or array filter value into clean string tokens.
     *
     * @param mixed $value
     * @return string[]
     *
     * @author Swish Digital
     * @since 6.0.0
     */
    private function _parseFilterValue(mixed $value): array
    {
        $raw = is_array($value) ? $value : explode('|', (string)$value);
        $tokens = [];

        foreach ($raw as $item) {
            if (is_array($item)) {
                continue;
            }
            $token = trim((string)$item);
            if ($token !== '') {
                $tokens[] = $token;
            }
        }

        return array_values(array_unique($tokens));
    }
}
