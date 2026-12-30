<?php

namespace App\Http\Controllers\Materials;

use App\Http\Controllers\Controller;
use App\Models\MaterialType;
use App\Models\MaterialVariant;
use App\Models\ProductReview;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductSearchController extends Controller
{
    private const BIBLE_SOURCE = 'RAVION_BIBLE_20260912';

    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'product_master' => ['nullable', 'boolean'],
            'catalogue_only' => ['nullable', 'boolean'],
            // Category chosen beside the search box (catalogue_only searches).
            'trade_id' => ['nullable', 'integer'],
            'main_category_id' => ['nullable', 'integer'],
            'sub_category_id' => ['nullable', 'integer'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'activity_division_id' => [
                'nullable',
                'integer',
                'exists:activity_divisions,id',
            ],
            'material_product_group_id' => [
                'nullable',
                'integer',
                'exists:material_product_groups,id',
            ],
            'material_product_type_id' => [
                'nullable',
                'integer',
                'exists:material_product_types,id',
            ],
            'inventory_type' => [
                'nullable',
                'string',
                'max:100',
            ],
            'limit' => [
                'nullable',
                'integer',
                'min:1',
                'max:50',
            ],
        ]);

        $search = trim((string) ($validated['q'] ?? ''));
        $limit = (int) ($validated['limit'] ?? 30);
        $productMaster = (bool) ($validated['product_master'] ?? false);
        $catalogueOnly = (bool) ($validated['catalogue_only'] ?? false);
        $paginated = $catalogueOnly || isset($validated['page']) || isset($validated['per_page']);
        $perPage = (int) ($validated['per_page'] ?? $limit);
        $page = (int) ($validated['page'] ?? 1);

        $normalized = $this->normalizeSearch($search);
        $concepts = $this->searchConcepts($normalized);

        // Fast Bible selector: resolve eligible/searchable IDs with independent
        // indexed lookups instead of evaluating correlated OR/EXISTS queries
        // for every material row. Other consumers retain the old search path.
        $fastBibleIds = $catalogueOnly
            ? $this->fastBibleMatchingIds($concepts, array_filter([
                'trade.id' => $validated['trade_id'] ?? null,
                'main.id' => $validated['main_category_id'] ?? null,
                'sub.id' => $validated['sub_category_id'] ?? null,
            ]))
            : null;

        $query = MaterialType::query()
            ->with([
                'productGroup:id,group_code,group_name',
                'productType:id,material_product_group_id,type_code,type_name',
                'unit:id,unit_name,unit_code,symbol',

                'variants' => function ($query) {
                    $query
                        ->where('is_active', true)
                        ->with([
                            'unit:id,unit_name,unit_code,symbol',
                            'specification:id,specification_name',
                            'grade:id,grade_name',
                            'searchAliases' => function ($aliasQuery) {
                                $aliasQuery
                                    ->where('is_active', true)
                                    ->select([
                                        'id',
                                        'material_type_id',
                                        'material_variant_id',
                                        'alias',
                                        'normalized_alias',
                                    ]);
                            },
                        ])
                        ->orderBy('sort_order')
                        ->orderBy('variant_name');
                },
            ])
            ->where('material_types.is_active', true)
            ->where('material_types.is_legacy', false)
            ->when($productMaster && ! $catalogueOnly, function (Builder $q) {
                $q->whereExists(function ($mapping) {
                    $mapping->selectRaw('1')
                        ->from('material_bible_product_mappings as bible_map')
                        ->join('material_bible_sub_categories as bible_sub', 'bible_sub.id', '=', 'bible_map.material_bible_sub_category_id')
                        ->join('material_bible_main_categories as bible_main', 'bible_main.id', '=', 'bible_sub.material_bible_main_category_id')
                        ->join('material_bible_trades as bible_trade', 'bible_trade.id', '=', 'bible_main.material_bible_trade_id')
                        ->whereColumn('bible_map.material_type_id', 'material_types.id')
                        ->whereIn('bible_map.source_code', [self::BIBLE_SOURCE, 'RAVION_ERP_MANUAL'])
                        ->where('bible_map.is_active', 1)
                        ->where('bible_sub.is_active', 1)
                        ->where('bible_main.is_active', 1)
                        ->where('bible_trade.is_active', 1);
                });
            })
            ->whereIn('material_types.master_status', MaterialType::USABLE_STATUSES);

        if ($catalogueOnly) {
            // Empty sets must not fall back to unrestricted browsing.
            $query->whereIn('material_types.id', $fastBibleIds);
        }

        /*
         * Optional contextual filters.
         */
        if (! empty($validated['activity_division_id'])) {
            $activityDivisionId =
                (int) $validated['activity_division_id'];

            $query->whereExists(
                function ($subQuery) use ($activityDivisionId) {
                    $subQuery
                        ->selectRaw('1')
                        ->from('material_product_usage_mappings as usage')
                        ->whereColumn(
                            'usage.material_type_id',
                            'material_types.id'
                        )
                        ->where(
                            'usage.activity_division_id',
                            $activityDivisionId
                        )
                        ->where('usage.is_active', true);
                }
            );
        }

        if (! empty($validated['material_product_group_id'])) {
            $query->where(
                'material_types.material_product_group_id',
                (int) $validated['material_product_group_id']
            );
        }

        if (! empty($validated['material_product_type_id'])) {
            $query->where(
                'material_types.material_product_type_id',
                (int) $validated['material_product_type_id']
            );
        }

        if (! empty($validated['inventory_type'])) {
            $query->where(
                'material_types.inventory_type',
                $validated['inventory_type']
            );
        }

        /*
         * Search.
         *
         * Every meaningful concept must match somewhere in:
         *
         * Product
         * OR Product Alias
         * OR Variant
         * OR Variant Alias
         * OR Classification
         *
         * Example:
         *
         * "20mm jelly"
         *
         * 20mm  -> Variant
         * jelly -> Product alias
         *
         * Both concepts therefore belong to the same Product.
         */
        if ($normalized !== '') {
            if (! $catalogueOnly) {
                foreach ($concepts as $concept) {
                    $this->applyConceptConstraint($query, $concept);
                }
            }

            /*
             * Relevance ranking.
             */
            $compactPhrase = $this->compactSearch($normalized);

            $query->orderByRaw(
                "
                CASE

                    /* Exact Product name */
                    WHEN LOWER(material_types.material_type_name) = ?
                        THEN 0

                    /* Exact Product alias */
                    WHEN EXISTS (
                        SELECT 1
                        FROM material_search_aliases psa
                        WHERE psa.material_type_id = material_types.id
                          AND psa.material_variant_id IS NULL
                          AND psa.is_active = 1
                          AND (
                              LOWER(psa.alias) = ?
                              OR LOWER(psa.normalized_alias) = ?
                          )
                    )
                        THEN 1

                    /* Exact/compact Variant match */
                    WHEN EXISTS (
                        SELECT 1
                        FROM material_variants mv
                        WHERE mv.material_type_id = material_types.id
                          AND mv.is_active = 1
                          AND (
                              REPLACE(
                                  LOWER(COALESCE(mv.variant_name, '')),
                                  ' ',
                                  ''
                              ) = ?
                              OR REPLACE(
                                  LOWER(COALESCE(mv.size_dimension, '')),
                                  ' ',
                                  ''
                              ) = ?
                          )
                    )
                        THEN 2

                    /* Product begins with phrase */
                    WHEN LOWER(material_types.material_type_name) LIKE ?
                        THEN 3

                    ELSE 20
                END
                ",
                [
                    $normalized,
                    $normalized,
                    $normalized,
                    $compactPhrase,
                    $compactPhrase,
                    $normalized.'%',
                ]
            );

            /*
             * Within the same relevance level, prefer the finalized
             * classified catalogue while preserving approved historical
             * products as an operational fallback.
             */
            if ($productMaster) {
                $query->orderByRaw(
                    "CASE WHEN material_types.catalogue_source_code = ? THEN 0 ELSE 1 END",
                    [self::BIBLE_SOURCE]
                );
            }

            $query->orderByRaw(
                "CASE
                    WHEN material_types.material_type_code LIKE 'RV-PROD3-%' THEN 0
                    WHEN material_types.material_product_group_id IS NOT NULL
                     AND material_types.material_product_type_id IS NOT NULL THEN 1
                    ELSE 2
                 END"
            );
        } else {
            /*
             * General browsing:
             * finalized catalogue first, then other classified approved
             * products, then preserved unclassified approved fallback.
             */
            if ($productMaster) {
                $query->orderByRaw(
                    "CASE WHEN material_types.catalogue_source_code = ? THEN 0 ELSE 1 END",
                    [self::BIBLE_SOURCE]
                );
            }

            $query->orderByRaw(
                "CASE
                    WHEN material_types.material_type_code LIKE 'RV-PROD3-%' THEN 0
                    WHEN material_types.material_product_group_id IS NOT NULL
                     AND material_types.material_product_type_id IS NOT NULL THEN 1
                    ELSE 2
                 END"
            );
        }

        $query->orderBy('material_types.material_type_name')
            ->orderBy('material_types.id');

        if ($catalogueOnly) {
            // Fetch one extra row to detect Load More; avoid COUNT(*) and
            // its expensive correlated search/sort work.
            $batch = $query->offset(($page - 1) * $perPage)
                ->limit($perPage + 1)->get();
            $hasMore = $batch->count() > $perPage;
            $products = $batch->take($perPage);
        } elseif ($paginated) {
            $paginator = $query->paginate($perPage, ['material_types.*'], 'page', $page);
            $products = $paginator->getCollection();
        } else {
            $products = $query->limit($limit)->get();
        }

        // Only Product Master requests receive the expanded Bible details.
        // Other ERP consumers retain their existing response contract.
        $masterDetails = $productMaster ? $this->masterDetails($products->pluck('id')->all()) : [];

        return response()->json([
            'data' => $products
                ->map(
                    fn (MaterialType $product) =>
                        $this->formatProduct(
                            $product,
                            $normalized,
                            $concepts,
                            $masterDetails[$product->id] ?? null
                        )
                )
                ->values(),

            'meta' => [
                'query' => $search,
                'normalized_query' => $normalized,
                'concepts' => $concepts,
                'returned' => $products->count(),
                'limit' => $paginated ? $perPage : $limit,
                'page' => $catalogueOnly ? $page : ($paginated ? $paginator->currentPage() : null),
                'per_page' => $catalogueOnly ? $perPage : ($paginated ? $paginator->perPage() : null),
                'total' => $catalogueOnly ? null : ($paginated ? $paginator->total() : null),
                'last_page' => $catalogueOnly ? null : ($paginated ? $paginator->lastPage() : null),
                'has_more' => $catalogueOnly ? $hasMore : ($paginated ? $paginator->hasMorePages() : false),
            ],
        ]);
    }

    /**
     * Build the Bible selector's candidate set with simple independent queries.
     * All concepts must match, but each may match a different product field,
     * alias, variant or classification (same semantics as the original query).
     * No cache: mapping activation/approval changes are visible immediately.
     */
    private function fastBibleMatchingIds(array $concepts, array $category = []): array
    {
        $eligible = DB::table('material_bible_product_mappings as map')
            ->join('material_bible_sub_categories as sub', 'sub.id', '=', 'map.material_bible_sub_category_id')
            ->join('material_bible_main_categories as main', 'main.id', '=', 'sub.material_bible_main_category_id')
            ->join('material_bible_trades as trade', 'trade.id', '=', 'main.material_bible_trade_id')
            ->whereIn('map.source_code', [self::BIBLE_SOURCE, 'RAVION_ERP_MANUAL'])
            ->where('map.is_active', 1)->where('sub.is_active', 1)
            ->where('main.is_active', 1)->where('trade.is_active', 1)
            ->where($category)
            ->distinct()->pluck('map.material_type_id')->map(fn ($id) => (int) $id)->all();

        // Added by engineers and possibly not in a category yet.
        $waiting = $category !== [] ? [] : ProductReview::query()->pending()->where('entry_type', 'product')->pluck('material_type_id')
            ->map(fn ($id) => (int) $id)->all();

        $remaining = array_fill_keys(array_merge($eligible, $waiting), true);
        foreach ($concepts as $concept) {
            if ($remaining === []) break;
            $like = '%'.$concept.'%';
            $compactLike = '%'.$this->compactSearch($concept).'%';
            $matches = [];
            $add = static function ($ids) use (&$matches): void {
                foreach ($ids as $id) $matches[(int) $id] = true;
            };

            $add(DB::table('material_types')
                ->where(function ($q) use ($like) {
                    $q->whereRaw('LOWER(material_type_name) LIKE ?', [$like])
                      ->orWhereRaw('LOWER(COALESCE(material_type_code, "")) LIKE ?', [$like])
                      ->orWhereRaw('LOWER(COALESCE(material_group, "")) LIKE ?', [$like]);
                })->pluck('id'));

            $add(DB::table('material_search_aliases')
                ->where('is_active', 1)
                ->where(function ($q) use ($like) {
                    $q->whereRaw('LOWER(alias) LIKE ?', [$like])
                      ->orWhereRaw('LOWER(normalized_alias) LIKE ?', [$like]);
                })->pluck('material_type_id'));

            $add(DB::table('material_variants')->where('is_active', 1)
                ->where(function ($q) use ($like, $compactLike) {
                    foreach (['variant_name', 'variant_code', 'size_dimension', 'finish', 'colour_shade', 'search_aliases'] as $field) {
                        $q->orWhereRaw('LOWER(COALESCE('.$field.', "")) LIKE ?', [$like]);
                    }
                    foreach (['variant_name', 'size_dimension', 'search_aliases'] as $field) {
                        $q->orWhereRaw('REPLACE(LOWER(COALESCE('.$field.', "")), " ", "") LIKE ?', [$compactLike]);
                    }
                })->pluck('material_type_id'));

            $add(DB::table('material_types as mt')
                ->join('material_product_groups as pg', 'pg.id', '=', 'mt.material_product_group_id')
                ->where(function ($q) use ($like) {
                    $q->whereRaw('LOWER(pg.group_name) LIKE ?', [$like])
                      ->orWhereRaw('LOWER(pg.group_code) LIKE ?', [$like]);
                })->pluck('mt.id'));

            $add(DB::table('material_types as mt')
                ->join('material_product_types as pt', 'pt.id', '=', 'mt.material_product_type_id')
                ->where(function ($q) use ($like) {
                    $q->whereRaw('LOWER(pt.type_name) LIKE ?', [$like])
                      ->orWhereRaw('LOWER(pt.type_code) LIKE ?', [$like]);
                })->pluck('mt.id'));

            $add(DB::table('material_bible_product_mappings as map')
                ->join('material_bible_sub_categories as sub', 'sub.id', '=', 'map.material_bible_sub_category_id')
                ->join('material_bible_main_categories as main', 'main.id', '=', 'sub.material_bible_main_category_id')
                ->join('material_bible_trades as trade', 'trade.id', '=', 'main.material_bible_trade_id')
                ->where('map.is_active', 1)->where('sub.is_active', 1)
                ->where('main.is_active', 1)->where('trade.is_active', 1)
                ->where(function ($q) use ($like) {
                    $q->whereRaw('LOWER(trade.name) LIKE ?', [$like])
                      ->orWhereRaw('LOWER(main.name) LIKE ?', [$like])
                      ->orWhereRaw('LOWER(sub.name) LIKE ?', [$like]);
                })->distinct()->pluck('map.material_type_id'));

            $remaining = array_intersect_key($remaining, $matches);
        }

        return array_map('intval', array_keys($remaining));
    }

    /**
     * Apply one search concept.
     *
     * Each concept must be represented somewhere inside the Product's
     * searchable identity.
     */
    private function applyConceptConstraint(
        Builder $query,
        string $concept
    ): void {
        $like = '%'.$concept.'%';
        $compact = $this->compactSearch($concept);
        $compactLike = '%'.$compact.'%';

        $query->where(
            function (Builder $builder) use (
                $like,
                $compactLike
            ) {
                /*
                 * Product identity.
                 */
                $builder
                    ->whereRaw(
                        'LOWER(material_types.material_type_name) LIKE ?',
                        [$like]
                    )
                    ->orWhereRaw(
                        'LOWER(COALESCE(material_types.material_type_code, "")) LIKE ?',
                        [$like]
                    )
                    ->orWhereRaw(
                        'LOWER(COALESCE(material_types.material_group, "")) LIKE ?',
                        [$like]
                    )

                    /*
                     * Product aliases.
                     */
                    ->orWhereHas(
                        'searchAliases',
                        function (Builder $aliasQuery) use ($like) {
                            $aliasQuery
                                ->where('is_active', true)
                                ->where(function (Builder $q) use ($like) {
                                    $q
                                        ->whereRaw(
                                            'LOWER(alias) LIKE ?',
                                            [$like]
                                        )
                                        ->orWhereRaw(
                                            'LOWER(normalized_alias) LIKE ?',
                                            [$like]
                                        );
                                });
                        }
                    )

                    /*
                     * Variant identity.
                     */
                    ->orWhereHas(
                        'variants',
                        function (Builder $variantQuery) use (
                            $like,
                            $compactLike
                        ) {
                            $variantQuery
                                ->where('is_active', true)
                                ->where(
                                    function (Builder $q) use (
                                        $like,
                                        $compactLike
                                    ) {
                                        $q
                                            ->whereRaw(
                                                'LOWER(COALESCE(variant_name, "")) LIKE ?',
                                                [$like]
                                            )
                                            ->orWhereRaw(
                                                'LOWER(COALESCE(variant_code, "")) LIKE ?',
                                                [$like]
                                            )
                                            ->orWhereRaw(
                                                'LOWER(COALESCE(size_dimension, "")) LIKE ?',
                                                [$like]
                                            )
                                            ->orWhereRaw(
                                                'LOWER(COALESCE(finish, "")) LIKE ?',
                                                [$like]
                                            )
                                            ->orWhereRaw(
                                                'LOWER(COALESCE(colour_shade, "")) LIKE ?',
                                                [$like]
                                            )
                                            ->orWhereRaw(
                                                'LOWER(COALESCE(search_aliases, "")) LIKE ?',
                                                [$like]
                                            )

                                            /*
                                             * Dimensional normalization:
                                             *
                                             * 12 mm == 12mm
                                             * 600 x 600 == 600x600
                                             */
                                            ->orWhereRaw(
                                                'REPLACE(LOWER(COALESCE(variant_name, "")), " ", "") LIKE ?',
                                                [$compactLike]
                                            )
                                            ->orWhereRaw(
                                                'REPLACE(LOWER(COALESCE(size_dimension, "")), " ", "") LIKE ?',
                                                [$compactLike]
                                            )
                                            ->orWhereRaw(
                                                'REPLACE(LOWER(COALESCE(search_aliases, "")), " ", "") LIKE ?',
                                                [$compactLike]
                                            );
                                    }
                                );
                        }
                    )

                    /*
                     * Existing classification.
                     */
                    ->orWhereHas(
                        'productGroup',
                        fn (Builder $q) =>
                            $q
                                ->whereRaw(
                                    'LOWER(group_name) LIKE ?',
                                    [$like]
                                )
                                ->orWhereRaw(
                                    'LOWER(group_code) LIKE ?',
                                    [$like]
                                )
                    )
                    ->orWhereHas(
                        'productType',
                        fn (Builder $q) =>
                            $q
                                ->whereRaw(
                                    'LOWER(type_name) LIKE ?',
                                    [$like]
                                )
                                ->orWhereRaw(
                                    'LOWER(type_code) LIKE ?',
                                    [$like]
                                )
                    )

                    /*
                     * Material Bible classification search.
                     * A concept may match the Trade, Main or Sub Category.
                     * This is read-only and leaves legacy classification intact.
                     */
                    ->orWhereExists(function ($bibleQuery) use ($like) {
                        $bibleQuery->selectRaw('1')
                            ->from('material_bible_product_mappings as search_bible_map')
                            ->join('material_bible_sub_categories as search_bible_sub',
                                'search_bible_sub.id', '=', 'search_bible_map.material_bible_sub_category_id')
                            ->join('material_bible_main_categories as search_bible_main',
                                'search_bible_main.id', '=', 'search_bible_sub.material_bible_main_category_id')
                            ->join('material_bible_trades as search_bible_trade',
                                'search_bible_trade.id', '=', 'search_bible_main.material_bible_trade_id')
                            ->whereColumn('search_bible_map.material_type_id', 'material_types.id')
                            ->where('search_bible_map.is_active', 1)
                            ->where('search_bible_sub.is_active', 1)
                            ->where('search_bible_main.is_active', 1)
                            ->where('search_bible_trade.is_active', 1)
                            ->where(function ($categoryQuery) use ($like) {
                                $categoryQuery
                                    ->whereRaw('LOWER(search_bible_trade.name) LIKE ?', [$like])
                                    ->orWhereRaw('LOWER(search_bible_main.name) LIKE ?', [$like])
                                    ->orWhereRaw('LOWER(search_bible_sub.name) LIKE ?', [$like]);
                            });
                    });
            }
        );
    }

    /**
     * Format one Product for the shared frontend selector.
     */
    private function formatProduct(
        MaterialType $product,
        string $normalized,
        array $concepts,
        ?array $masterDetails = null
    ): array {
        $matchingVariants = collect();

        if ($normalized !== '') {
            $matchingVariants = $product->variants
                ->filter(
                    fn (MaterialVariant $variant) =>
                        $this->variantMatchesAnyConcept(
                            $variant,
                            $concepts
                        )
                )
                ->take(20)
                ->map(
                    fn (MaterialVariant $variant) =>
                        $this->formatVariant($variant)
                )
                ->values();
        }

        $classification =
            $product->productType?->type_name
            ?? $product->productGroup?->group_name
            ?? $product->material_group;

        $result = [
            'id' => $product->id,
            'name' => $product->material_type_name,
            'code' => $product->material_type_code,
            'catalogue_code' => $product->catalogue_source_code,
            'inventory_type' => $product->inventory_type,
            'master_status' => $product->master_status,

            'is_bible' =>
                $product->catalogue_source_code ===
                self::BIBLE_SOURCE,

            /*
             * Useful Bible-friendly classification.
             */
            'classification' => $classification,

            'material_group' => $product->material_group,

            'product_group' => $product->productGroup ? [
                'id' => $product->productGroup->id,
                'code' => $product->productGroup->group_code,
                'name' => $product->productGroup->group_name,
            ] : null,

            'product_type' => $product->productType ? [
                'id' => $product->productType->id,
                'code' => $product->productType->type_code,
                'name' => $product->productType->type_name,
            ] : null,

            /*
             * Default Product Master unit only.
             * Transaction unit remains editable.
             */
            'unit' => $product->unit ? [
                'id' => $product->unit->id,
                'name' => $product->unit->unit_name,
                'code' => $product->unit->unit_code,
                'symbol' => $product->unit->symbol,
            ] : null,

            'matching_variants' => $matchingVariants,

            'matching_variant_count' =>
                $matchingVariants->count(),
        ];

        if ($masterDetails !== null) {
            $result['bible_paths'] = $masterDetails['bible_paths'];
            $result['available_variants'] = $product->variants->map(fn (MaterialVariant $variant) => $this->formatVariant($variant))->values();
            $result['available_specifications'] = $masterDetails['specifications'];
            $result['available_grades'] = $masterDetails['grades'];
            $result['available_brands'] = $masterDetails['brands'];
        }

        return $result;
    }

    /**
     * Fetch classification and related options in batches to avoid N+1 queries.
     * Only invoked for the Product Master search screen.
     */
    private function masterDetails(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $details = [];
        foreach ($ids as $id) {
            $details[$id] = [
                'bible_paths' => [], 'specifications' => [],
                'grades' => [], 'brands' => [],
            ];
        }

        $paths = DB::table('material_bible_product_mappings as map')
            ->join('material_bible_sub_categories as sub', 'sub.id', '=', 'map.material_bible_sub_category_id')
            ->join('material_bible_main_categories as main', 'main.id', '=', 'sub.material_bible_main_category_id')
            ->join('material_bible_trades as trade', 'trade.id', '=', 'main.material_bible_trade_id')
            ->whereIn('map.material_type_id', $ids)
            ->where('map.is_active', 1)
            ->where('sub.is_active', 1)
            ->where('main.is_active', 1)
            ->where('trade.is_active', 1)
            ->select('map.material_type_id', 'map.material_variant_id',
                'trade.id as trade_id', 'trade.name as trade_name',
                'main.id as main_id', 'main.name as main_name',
                'sub.id as sub_id', 'sub.name as sub_name')
            ->distinct()->get();

        foreach ($paths as $path) {
            $details[$path->material_type_id]['bible_paths'][] = [
                'trade_id' => $path->trade_id, 'trade_name' => $path->trade_name,
                'main_id' => $path->main_id, 'main_name' => $path->main_name,
                'sub_id' => $path->sub_id, 'sub_name' => $path->sub_name,
                'variant_id' => $path->material_variant_id,
            ];
        }

        foreach (DB::table('material_specifications')->whereIn('material_type_id', $ids)
            ->where('is_active', 1)->select('id', 'material_type_id', 'specification_name')->get() as $row) {
            $details[$row->material_type_id]['specifications'][] = ['id' => $row->id, 'name' => $row->specification_name];
        }
        foreach (DB::table('material_grades')->whereIn('material_type_id', $ids)
            ->where('is_active', 1)->select('id', 'material_type_id', 'grade_name')->get() as $row) {
            $details[$row->material_type_id]['grades'][] = ['id' => $row->id, 'name' => $row->grade_name];
        }
        $brands = DB::table('material_product_brand as mapping')
            ->join('brand_masters as brand', 'brand.id', '=', 'mapping.brand_master_id')
            ->whereIn('mapping.material_type_id', $ids)
            ->where('mapping.is_active', 1)
            ->where('brand.is_active', 1)
            ->select('mapping.material_type_id', 'brand.id', 'brand.brand_name')->get();
        foreach ($brands as $row) {
            $details[$row->material_type_id]['brands'][] = ['id' => $row->id, 'name' => $row->brand_name];
        }
        return $details;
    }

    /**
     * Format one variant.
     */
    private function formatVariant(
        MaterialVariant $variant
    ): array {
        return [
            'id' => $variant->id,
            'code' => $variant->variant_code,
            'name' => $variant->variant_name,

            'specification' =>
                $variant->specification?->specification_name,

            'grade' =>
                $variant->grade?->grade_name,

            'size_dimension' =>
                $variant->size_dimension,

            'finish' =>
                $variant->finish,

            'colour_shade' =>
                $variant->colour_shade,

            'search_aliases' =>
                $variant->search_aliases,

            'unit' => $variant->unit ? [
                'id' => $variant->unit->id,
                'name' => $variant->unit->unit_name,
                'code' => $variant->unit->unit_code,
                'symbol' => $variant->unit->symbol,
            ] : null,
        ];
    }

    /**
     * Determine whether a loaded variant matches at least one of the
     * user's search concepts.
     *
     * The database query already guarantees the Product satisfies all
     * concepts across Product + Alias + Variant.
     *
     * This method only decides which variants are useful to display.
     */
    private function variantMatchesAnyConcept(
        MaterialVariant $variant,
        array $concepts
    ): bool {
        $parts = [
            $variant->variant_name,
            $variant->variant_code,
            $variant->size_dimension,
            $variant->finish,
            $variant->colour_shade,
            $variant->search_aliases,
            $variant->specification?->specification_name,
            $variant->grade?->grade_name,
        ];

        foreach ($variant->searchAliases as $alias) {
            $parts[] = $alias->alias;
            $parts[] = $alias->normalized_alias;
        }

        $haystack = $this->normalizeSearch(
            implode(
                ' ',
                array_filter(
                    $parts,
                    fn ($value) =>
                        $value !== null &&
                        trim((string) $value) !== ''
                )
            )
        );

        $compactHaystack =
            $this->compactSearch($haystack);

        foreach ($concepts as $concept) {
            if (
                str_contains($haystack, $concept) ||
                str_contains(
                    $compactHaystack,
                    $this->compactSearch($concept)
                )
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Convert a user phrase into meaningful construction-search concepts.
     *
     * Examples:
     *
     * "12 mm TMT"   -> ["12mm", "tmt"]
     * "TMT 12mm"    -> ["tmt", "12mm"]
     * "20 mm jelly" -> ["20mm", "jelly"]
     * "tile adhesive" -> ["tile", "adhesive"]
     */
    private function searchConcepts(
        string $normalized
    ): array {
        if ($normalized === '') {
            return [];
        }

        /*
         * Join number + dimensional unit.
         *
         * 12 mm  -> 12mm
         * 20 MM  -> 20mm
         * 25 cm  -> 25cm
         */
        $prepared = preg_replace(
            '/(\d+(?:\.\d+)?)\s+(mm|cm|mtr|m|ft|inch|in)\b/i',
            '$1$2',
            $normalized
        ) ?? $normalized;

        /*
         * Join common dimension expressions.
         *
         * 600 x 600 -> 600x600
         */
        $prepared = preg_replace(
            '/(\d+(?:\.\d+)?)\s*[x├ù]\s*(\d+(?:\.\d+)?)/iu',
            '$1x$2',
            $prepared
        ) ?? $prepared;

        $tokens = preg_split(
            '/[^a-z0-9.]+/i',
            $prepared,
            -1,
            PREG_SPLIT_NO_EMPTY
        ) ?: [];

        return collect($tokens)
            ->map(fn (string $token) =>
                mb_strtolower(trim($token))
            )
            ->map(fn (string $token) =>
                $this->singularizeSearchToken($token)
            )
            ->filter(
                fn (string $token) =>
                    mb_strlen($token) >= 2
            )
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Small search-only singularisation.
     *
     * Never modifies master data.
     */
    private function singularizeSearchToken(
        string $token
    ): string {
        if (
            mb_strlen($token) > 4 &&
            str_ends_with($token, 'ies')
        ) {
            return mb_substr($token, 0, -3).'y';
        }

        if (
            mb_strlen($token) > 4 &&
            str_ends_with($token, 'es')
        ) {
            $withoutEs =
                mb_substr($token, 0, -2);

            if (
                str_ends_with($withoutEs, 'ch') ||
                str_ends_with($withoutEs, 'sh') ||
                str_ends_with($withoutEs, 'x')
            ) {
                return $withoutEs;
            }
        }

        if (
            mb_strlen($token) > 3 &&
            str_ends_with($token, 's')
        ) {
            return mb_substr($token, 0, -1);
        }

        return $token;
    }

    /**
     * Normalize ordinary search whitespace/case.
     */
    private function normalizeSearch(
        string $search
    ): string {
        $search =
            mb_strtolower(trim($search));

        return preg_replace(
            '/\s+/',
            ' ',
            $search
        ) ?? $search;
    }

    /**
     * Compact dimensional representation.
     *
     * "12 mm"       -> "12mm"
     * "600 x 600"   -> "600x600"
     */
    private function compactSearch(
        string $search
    ): string {
        $search =
            $this->normalizeSearch($search);

        $search = preg_replace(
            '/(\d+(?:\.\d+)?)\s+(mm|cm|mtr|m|ft|inch|in)\b/i',
            '$1$2',
            $search
        ) ?? $search;

        $search = preg_replace(
            '/(\d+(?:\.\d+)?)\s*[x├ù]\s*(\d+(?:\.\d+)?)/iu',
            '$1x$2',
            $search
        ) ?? $search;

        return str_replace(' ', '', $search);
    }
}