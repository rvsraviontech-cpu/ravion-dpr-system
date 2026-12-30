<?php

namespace App\Services;

use App\Helpers\AuditHelper;
use App\Models\BrandMaster;
use App\Models\MaterialGrade;
use App\Models\MaterialProductBrand;
use App\Models\MaterialRequirementItem;
use App\Models\MaterialSearchAlias;
use App\Models\MaterialSpecification;
use App\Models\MaterialType;
use App\Models\MaterialVariant;
use App\Models\MaterialVariantBrand;
use App\Models\Project;
use App\Models\ProductReview;
use App\Models\User;
use App\Notifications\ProductReviewNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds products and their sizes, grades, brands and specifications from entry forms,
 * and handles the Admin / PMO review of what engineers added.
 */
class ProductCatalogueService
{
    public const OPTION_TYPES = ['variant', 'grade', 'brand', 'specification'];

    private const MANUAL_SOURCE = 'RAVION_ERP_MANUAL';

    /** Requirement item column that points at each kind of option. */
    private const ITEM_COLUMNS = [
        'product' => 'material_type_id',
        'variant' => 'material_variant_id',
        'grade' => 'material_grade_id',
        'brand' => 'brand_master_id',
        'specification' => 'material_specification_id',
    ];

    /** Records after the requirement stage. Entries used here are never moved to another product. */
    private const LATER_TABLES = [
        'rfq_items',
        'purchase_order_items',
        'material_dispatch_items',
        'material_dispatch_receipt_items',
        'material_received_items',
        'material_consumed_items',
        'work_done_reported_materials',
    ];

    /** Admin and PMO entries need no approval. */
    public function addsDirectly(User $user): bool
    {
        return $user->hasPermission('materials.manage') || $user->hasPermission('material_types.approve');
    }

    /*
    |--------------------------------------------------------------------------
    | Adding
    |--------------------------------------------------------------------------
    */

    /**
     * Add a product, or return the one that already has this name.
     *
     * @return array{product: MaterialType, created: bool, waiting: bool, selected: array<string, int|null>}
     */
    public function addProduct(array $data, User $user): array
    {
        return DB::transaction(function () use ($data, $user): array {
            $name = $this->clean($data['name']);
            $categoryId = isset($data['sub_category_id']) ? (int) $data['sub_category_id'] : null;
            $product = $this->findByName($name);
            $created = $product === null;

            if ($product && ! $product->isUsable()) {
                throw ValidationException::withMessages([
                    'name' => "\"{$product->material_type_name}\" is switched off in the Product Master. Add the type or make to the name, or ask Admin to switch it on.",
                ]);
            }

            $hasCategory = $categoryId !== null || ($product && $this->categoryPaths($product->id)->isNotEmpty());
            $waiting = $product
                ? $product->reviews()->pending()->where('entry_type', 'product')->exists()
                : false;
            // A product with no category is listed for review even when Admin or PMO adds it.
            $needsReview = ! $waiting && ($created ? ! $this->addsDirectly($user) || ! $hasCategory : ! $hasCategory);

            if ($created) {
                $product = MaterialType::create([
                    'material_type_name' => $name,
                    'unit_master_id' => (int) $data['unit_master_id'],
                    'inventory_type' => 'Stock Material',
                    'master_status' => $needsReview ? MaterialType::PENDING_APPROVAL : 'Approved',
                    'catalogue_source_code' => self::MANUAL_SOURCE,
                    'is_legacy' => false,
                    'is_active' => true,
                    'sequence' => 0,
                    'created_by' => $user->id,
                ]);

                $this->audit('Created', 'MaterialType', $product->id, 'Product added from an entry form: '.$name, null, $product->toArray());
            }

            if ($categoryId !== null && ($created || ! $this->categoryPaths($product->id)->isNotEmpty())) {
                $this->addCategory($product->id, $categoryId);
            }

            if ($needsReview) {
                $this->requestReview($product, 'product', $product->id, $product->material_type_name, $user, $data['project_id'] ?? null, $created);
            }

            $selected = $this->addOptionsFromProductForm($product, $data, $user);

            return [
                'product' => $product,
                'created' => $created,
                'waiting' => $waiting || $needsReview,
                'selected' => $selected,
            ];
        });
    }

    /** The product form can carry one size, grade, brand and specification. */
    private function addOptionsFromProductForm(MaterialType $product, array $data, User $user): array
    {
        $selected = ['variant' => null, 'grade' => null, 'brand' => null, 'specification' => null];

        if (filled($data['sub_item'] ?? null) || filled($data['size'] ?? null)) {
            $selected['variant'] = $this->addOption($product, 'variant', $data, $user)['id'];
        }

        foreach (['grade', 'specification', 'brand'] as $type) {
            if (filled($data[$type] ?? null)) {
                $selected[$type] = $this->addOption($product, $type, [
                    'name' => $data[$type],
                    'project_id' => $data['project_id'] ?? null,
                ], $user)['id'];
            }
        }

        return $selected;
    }

    /**
     * Add a sub item / size, grade, brand or specification to a product, or return the
     * one that is already there. The id is the one a requirement item stores.
     *
     * @return array{id: int, name: string, created: bool, waiting: bool}
     */
    public function addOption(MaterialType $product, string $type, array $data, User $user): array
    {
        return DB::transaction(function () use ($product, $type, $data, $user): array {
            [$entry, $created] = $type === 'brand'
                ? $this->saveBrand($product, $this->clean($data['name']), $data['material_variant_id'] ?? null)
                : $this->saveOption($product, $type, $this->optionValues($type, $data), $user);

            $name = $this->optionName($type, $entry);

            if ($created) {
                $this->audit('Created', class_basename($entry), $entry->id,
                    ProductReview::TYPE_LABELS[$type]." added to {$product->material_type_name}: {$name}", null, $entry->toArray());
            }

            $productWaiting = $product->reviews()->pending()->where('entry_type', 'product')->exists();
            $needsReview = $created && ! $productWaiting && ! $this->addsDirectly($user);

            if ($needsReview) {
                $this->requestReview($product, $type, $entry->id, $name, $user, $data['project_id'] ?? null);
            }

            return [
                'id' => (int) ($type === 'brand' ? $entry->brand_master_id : $entry->id),
                'name' => $name,
                'created' => $created,
                'waiting' => $needsReview || ($productWaiting && ! $this->addsDirectly($user)),
            ];
        });
    }

    /** @return array{Model, bool} entry and whether it was added or switched on again */
    private function saveOption(MaterialType $product, string $type, array $values, User $user): array
    {
        $entry = $this->findOption($product, $type, $values);

        if ($entry) {
            $switchedOn = ! $entry->is_active;

            if ($switchedOn) {
                $entry->update(['is_active' => true]);
            }

            return [$entry, $switchedOn];
        }

        $values += ['material_type_id' => $product->id, 'is_active' => true];

        if ($type === 'variant') {
            return [MaterialVariant::create($values + ['unit_master_id' => $product->unit_master_id, 'sort_order' => 0]), true];
        }

        $model = $this->optionModel($type);

        return [$model::create($values + ['sequence' => 0, 'created_by' => $user->id]), true];
    }

    /** @return array{MaterialProductBrand, bool} */
    private function saveBrand(MaterialType $product, string $name, mixed $variantId = null): array
    {
        $brand = $this->findBrand($name, $product);

        if (! $brand) {
            $brand = BrandMaster::create(['brand_name' => $name, 'is_active' => true, 'sequence' => 0]);
        } elseif (! $brand->is_active) {
            $brand->update(['is_active' => true]);
        }

        $mapping = MaterialProductBrand::firstOrNew([
            'material_type_id' => $product->id,
            'brand_master_id' => $brand->id,
        ]);
        $created = ! $mapping->exists || ! $mapping->is_active;
        $mapping->fill(['is_active' => true]);
        $mapping->sort_order ??= 0;
        $mapping->save();

        // Some sizes have their own brand list, which replaces the product's list in the form.
        $variant = $variantId ? $product->variants()->find((int) $variantId) : null;

        if ($variant && $variant->activeBrands()->exists()) {
            MaterialVariantBrand::updateOrCreate(
                ['material_variant_id' => $variant->id, 'brand_master_id' => $brand->id],
                ['is_active' => true]
            );
        }

        return [$mapping->setRelation('brand', $brand), $created];
    }

    /*
    |--------------------------------------------------------------------------
    | Correcting options
    |--------------------------------------------------------------------------
    */

    /**
     * Correct the name of an option. If the product already has one with the new name,
     * the two are joined and requirements move to the existing one.
     */
    public function renameOption(MaterialType $product, string $type, int $id, array $data): Model
    {
        return DB::transaction(function () use ($product, $type, $id, $data): Model {
            $entry = $this->option($product, $type, $id);
            $before = $entry->toArray();

            if ($type === 'brand') {
                $renamed = $this->renameBrand($product, $entry, $this->clean($data['name']));
            } else {
                $values = $this->optionValues($type, $data);
                $existing = $this->findOption($product, $type, $values);

                if ($existing && $existing->id !== $entry->id) {
                    $this->moveItems($product, $type, $entry->id, $existing->id);
                    $existing->update(['is_active' => true]);
                    $entry->update(['is_active' => false]);
                    $renamed = $existing;
                } else {
                    $entry->update($values);
                    $renamed = $entry;
                }

                if ($type === 'specification') {
                    // Requirement items keep a typed copy of the specification's name.
                    MaterialRequirementItem::query()
                        ->where('material_specification_id', $renamed->id)
                        ->where('specification_text', $before['specification_name'])
                        ->update(['specification_text' => $renamed->specification_name]);
                }
            }

            $this->audit('Updated', class_basename($entry), $entry->id,
                ProductReview::TYPE_LABELS[$type].' of '.$product->material_type_name.' changed to '.$this->optionName($type, $renamed),
                $before, $renamed->toArray());

            return $renamed;
        });
    }

    private function renameBrand(MaterialType $product, MaterialProductBrand $mapping, string $name): MaterialProductBrand
    {
        $brand = $mapping->brand;
        $existing = $this->findBrand($name, $product);

        if (! $existing || $existing->id === $brand->id) {
            if ($this->isSharedBrand($brand, $product)) {
                throw ValidationException::withMessages([
                    'name' => "\"{$brand->brand_name}\" is also used by other products. Change its name in Material Brands.",
                ]);
            }

            $brand->update(['brand_name' => $name]);

            return $mapping;
        }

        $this->moveItems($product, 'brand', $brand->id, $existing->id);
        [$renamed] = $this->saveBrand($product, $existing->brand_name);
        $mapping->update(['is_active' => false]);

        if (! $this->isSharedBrand($brand, $product)) {
            $brand->update(['is_active' => false]);
        }

        return $renamed;
    }

    private function isSharedBrand(BrandMaster $brand, MaterialType $product): bool
    {
        return $brand->brand_segment_id !== null
            || $brand->productMappings()->where('material_type_id', '!=', $product->id)->exists();
    }

    /** Switch an option off so that it can no longer be chosen. Saved entries keep it. */
    public function removeOption(MaterialType $product, string $type, int $id): void
    {
        DB::transaction(function () use ($product, $type, $id): void {
            $entry = $this->option($product, $type, $id);
            $entry->update(['is_active' => false]);

            ProductReview::query()->pending()
                ->where('entry_type', $type)
                ->where('entry_id', $entry->id)
                ->update(['status' => 'Rejected', 'outcome' => 'Rejected', 'reviewed_by' => auth()->id(), 'reviewed_at' => now()]);

            $this->audit('Deactivated', class_basename($entry), $entry->id,
                ProductReview::TYPE_LABELS[$type].' removed from '.$product->material_type_name.': '.$this->optionName($type, $entry));
        });
    }

    /**
     * Active options of a product, for the panel on the edit and approval pages.
     *
     * @return array<string, list<array{id: int, name: string, sub_item?: string, size?: string}>>
     */
    public function options(MaterialType $product): array
    {
        $list = fn (Collection $rows, string $type): array => $rows
            ->map(fn (Model $row): array => ['id' => $row->id, 'name' => $this->optionName($type, $row)]
                + ($type === 'variant' ? self::splitVariantName($row->variant_name, $row->size_dimension) : []))
            ->values()
            ->all();

        return [
            'variant' => $list($product->variants()->where('is_active', true)->orderBy('sort_order')->orderBy('variant_name')->get(), 'variant'),
            'grade' => $list($product->grades()->where('is_active', true)->orderBy('sequence')->orderBy('grade_name')->get(), 'grade'),
            'brand' => $list($product->productBrandMappings()->with('brand')->where('is_active', true)->whereHas('brand')
                ->get()->sortBy(fn ($row) => mb_strtolower($row->brand->brand_name)), 'brand'),
            'specification' => $list($product->specifications()->where('is_active', true)->orderBy('sequence')->orderBy('specification_name')->get(), 'specification'),
        ];
    }

    /** @return array{sub_item: string, size: string} */
    public static function splitVariantName(?string $name, ?string $size): array
    {
        $name = trim((string) $name);
        $size = trim((string) $size);

        if ($size !== '' && str_ends_with($name, ' - '.$size)) {
            $name = substr($name, 0, -strlen(' - '.$size));
        } elseif ($size !== '' && $name === $size) {
            $name = '';
        }

        return ['sub_item' => $name, 'size' => $size];
    }

    /*
    |--------------------------------------------------------------------------
    | Review by Admin and PMO
    |--------------------------------------------------------------------------
    */

    /** Approve with corrections: the name, and for a product also its unit and category. */
    public function approve(ProductReview $review, array $data, User $user): void
    {
        $this->settle($review, $user, 'Approved', function (ProductReview $review) use ($data): string {
            $product = $review->product;

            if ($review->entry_type !== 'product') {
                $entry = $this->renameOption($product, $review->entry_type, $review->entry_id, $data);

                return 'Approved as '.$this->optionName($review->entry_type, $entry);
            }

            $name = $this->clean($data['name']);
            $categoryId = isset($data['sub_category_id']) ? (int) $data['sub_category_id'] : null;

            if (MaterialType::query()->whereRaw('LOWER(material_type_name) = ?', [mb_strtolower($name)])->whereKeyNot($product->id)->exists()) {
                throw ValidationException::withMessages([
                    'name' => "\"{$name}\" is already in the Product Master. Use \"Same as an existing product\" below to join them.",
                ]);
            }

            if ($categoryId === null && $this->categoryPaths($product->id)->isEmpty()) {
                throw ValidationException::withMessages([
                    'sub_category_id' => 'Select the Trade, Main and Sub Category for this product.',
                ]);
            }

            $before = $product->toArray();
            $product->update([
                'material_type_name' => $name,
                'unit_master_id' => (int) $data['unit_master_id'],
                'master_status' => $product->master_status === MaterialType::PENDING_APPROVAL ? 'Approved' : $product->master_status,
            ]);

            if ($categoryId !== null) {
                $this->replaceCategory($product->id, $categoryId);
            }

            $this->audit('Approved', 'MaterialType', $product->id, 'Product approved: '.$name, $before, $product->toArray());

            return 'Approved as '.$name;
        });
    }

    /**
     * The engineer's product is one the master already has under another name.
     * Its requirements, sizes, grades and brands move to that product.
     */
    public function join(ProductReview $review, MaterialType $target, array $data, User $user): void
    {
        $this->settle($review, $user, 'Joined', function (ProductReview $review) use ($target, $data, $user): string {
            $product = $review->product;

            if ($review->entry_type !== 'product' || ! $review->is_new || $target->id === $product->id || ! $target->isUsable()) {
                throw ValidationException::withMessages(['target_id' => 'Select another active product to join with.']);
            }

            $this->ensureNotUsedLater('product', $product->id, $product->id);

            foreach (['variant' => 'variants', 'grade' => 'grades', 'specification' => 'specifications'] as $type => $relation) {
                foreach ($product->{$relation}()->where('is_active', true)->get() as $entry) {
                    $existing = $this->findOption($target, $type, $this->storedValues($type, $entry));

                    if ($existing) {
                        $this->moveItems($product, $type, $entry->id, $existing->id);
                        $existing->update(['is_active' => true]);
                        $entry->update(['is_active' => false]);
                    } else {
                        $entry->update(['material_type_id' => $target->id]);
                    }
                }
            }

            foreach ($product->productBrandMappings()->with('brand')->where('is_active', true)->get() as $mapping) {
                MaterialProductBrand::updateOrCreate(
                    ['material_type_id' => $target->id, 'brand_master_id' => $mapping->brand_master_id],
                    ['is_active' => true]
                );
            }

            if (filled($data['sub_item'] ?? null) || filled($data['size'] ?? null)) {
                MaterialRequirementItem::query()
                    ->where('material_type_id', $product->id)
                    ->whereNull('material_variant_id')
                    ->update(['material_variant_id' => $this->addOption($target, 'variant', $data, $user)['id']]);
            }

            MaterialRequirementItem::query()
                ->where('material_type_id', $product->id)
                ->update(['material_type_id' => $target->id]);

            // The engineer's wording now finds the right product.
            MaterialSearchAlias::updateOrCreate(
                [
                    'material_type_id' => $target->id,
                    'material_variant_id' => null,
                    'normalized_alias' => MaterialSearchAlias::normalizeAlias($product->material_type_name),
                ],
                ['alias' => $product->material_type_name, 'is_active' => true, 'source' => self::MANUAL_SOURCE]
            );

            $product->update(['is_active' => false, 'master_status' => 'Joined']);

            $this->audit('Joined', 'MaterialType', $product->id,
                "Product {$product->material_type_name} joined with {$target->material_type_name}");

            return 'Joined with '.$target->material_type_name;
        });

        $this->tellRequester($review, "\"{$review->entry_name}\" is already in the product list", "Your requirement now uses {$target->material_type_name}.");
    }

    /** Not a valid product or option: nobody can choose it any more. */
    public function reject(ProductReview $review, User $user): void
    {
        $this->settle($review, $user, 'Rejected', function (ProductReview $review): string {
            if ($review->entry_type !== 'product') {
                $this->removeOption($review->product, $review->entry_type, $review->entry_id);
            } elseif ($review->is_new) {
                $review->product->update(['is_active' => false, 'master_status' => 'Rejected']);
                $this->audit('Rejected', 'MaterialType', $review->material_type_id, 'Product rejected: '.$review->entry_name);
            }

            return 'Rejected';
        });

        $this->tellRequester($review, "\"{$review->entry_name}\"".($review->entry_type === 'product' ? '' : " for {$review->product->material_type_name}").' was not approved', 'Please choose another material in your requirement, or speak to PMO.');
    }

    /** Someone approved the product on its own edit page instead of the approval page. */
    public function closeIfApproved(MaterialType $product, User $user): void
    {
        if ($product->master_status === MaterialType::PENDING_APPROVAL || $this->categoryPaths($product->id)->isEmpty()) {
            return;
        }

        foreach ($product->reviews()->pending()->where('entry_type', 'product')->get() as $review) {
            $this->settle($review, $user, 'Approved', fn (): string => 'Approved as '.$product->material_type_name);
        }
    }

    /** @param callable(ProductReview): string $change returns the outcome text */
    private function settle(ProductReview $review, User $user, string $status, callable $change): void
    {
        DB::transaction(function () use ($review, $user, $status, $change): void {
            $locked = ProductReview::query()->lockForUpdate()->findOrFail($review->id);

            if (! $locked->isPending()) {
                throw ValidationException::withMessages(['review' => 'This entry was already reviewed.']);
            }

            $outcome = $change($locked);

            $locked->update([
                'status' => $status,
                'outcome' => mb_substr($outcome, 0, 500),
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
            ]);

            // One person's decision clears the alert for everyone.
            DB::table('notifications')
                ->where('type', ProductReviewNotification::class)
                ->whereNull('read_at')
                ->where('data', 'like', '%"review_id":'.$locked->id.'}%')
                ->update(['read_at' => now()]);
        });
    }

    private function requestReview(
        MaterialType $product,
        string $type,
        int $entryId,
        string $name,
        User $user,
        mixed $projectId,
        bool $isNew = true
    ): void {
        $project = $projectId ? Project::query()->find((int) $projectId) : null;

        $review = ProductReview::create([
            'material_type_id' => $product->id,
            'entry_type' => $type,
            'entry_id' => $entryId,
            'entry_name' => mb_substr($name, 0, 255),
            'is_new' => $isNew,
            'project_id' => $project?->id,
            'status' => 'Pending',
            'requested_by' => $user->id,
        ]);

        $title = match (true) {
            $type !== 'product' => "{$user->name} added a ".mb_strtolower($review->type_label)." to {$product->material_type_name}: {$name}",
            $isNew => "{$user->name} added a new product: {$name}",
            default => "{$user->name} is using a product that has no category: {$name}",
        };

        $path = $this->categoryPaths($product->id)->first();
        $detail = collect([
            $path ? "{$path->trade_name} > {$path->main_name} > {$path->sub_name}" : 'No category selected',
            $project ? "Project: {$project->project_name}" : null,
        ])->filter()->implode(' · ');

        User::query()
            ->where('account_status', 'Active')
            ->whereKeyNot($user->id)
            ->whereHas('role.permissions', fn ($query) => $query
                ->where('permissions.name', 'material_types.approve')
                ->where('permissions.is_active', true))
            ->get()
            ->each(fn (User $approver) => $approver->notify(new ProductReviewNotification($title, $detail, $review->id)));
    }

    private function tellRequester(ProductReview $review, string $title, string $detail): void
    {
        if ($review->requested_by !== auth()->id()) {
            $review->requester?->notify(new ProductReviewNotification($title, $detail));
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Categories
    |--------------------------------------------------------------------------
    */

    /** Active Trade > Main > Sub Category paths of a product. */
    public function categoryPaths(int $productId): Collection
    {
        return DB::table('material_bible_product_mappings as map')
            ->join('material_bible_sub_categories as sub', 'sub.id', '=', 'map.material_bible_sub_category_id')
            ->join('material_bible_main_categories as main', 'main.id', '=', 'sub.material_bible_main_category_id')
            ->join('material_bible_trades as trade', 'trade.id', '=', 'main.material_bible_trade_id')
            ->where('map.material_type_id', $productId)
            ->where('map.is_active', true)
            ->where('sub.is_active', true)
            ->where('main.is_active', true)
            ->where('trade.is_active', true)
            ->select('trade.id as trade_id', 'trade.name as trade_name', 'main.id as main_id',
                'main.name as main_name', 'sub.id as sub_id', 'sub.name as sub_name')
            ->distinct()
            ->orderBy('trade.name')->orderBy('main.name')->orderBy('sub.name')
            ->get();
    }

    public function addCategory(int $productId, int $subCategoryId): void
    {
        DB::table('material_bible_product_mappings')->updateOrInsert(
            [
                'material_bible_sub_category_id' => $subCategoryId,
                'material_type_id' => $productId,
                'variant_scope_key' => 0,
            ],
            [
                'material_variant_id' => null,
                'source_code' => self::MANUAL_SOURCE,
                'is_active' => true,
                'sort_order' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }

    /** The reviewer's category replaces the engineer's. Imported categories stay. */
    private function replaceCategory(int $productId, int $subCategoryId): void
    {
        DB::table('material_bible_product_mappings')
            ->where('material_type_id', $productId)
            ->where('source_code', self::MANUAL_SOURCE)
            ->where('variant_scope_key', 0)
            ->where('material_bible_sub_category_id', '!=', $subCategoryId)
            ->delete();

        $this->addCategory($productId, $subCategoryId);
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    /** By name, then by search alias, so that a joined name leads to the right product. */
    private function findByName(string $name): ?MaterialType
    {
        $byName = MaterialType::query()->whereRaw('LOWER(material_type_name) = ?', [mb_strtolower($name)])->first();

        if ($byName?->isUsable()) {
            return $byName;
        }

        $byAlias = MaterialType::query()->usable()
            ->whereHas('searchAliases', fn ($query) => $query
                ->where('is_active', true)
                ->whereNull('material_variant_id')
                ->where('source', self::MANUAL_SOURCE)
                ->where('normalized_alias', MaterialSearchAlias::normalizeAlias($name)))
            ->first();

        return $byAlias ?? $byName;
    }

    private function findOption(MaterialType $product, string $type, array $values): ?Model
    {
        $column = $this->nameColumn($type);

        return $this->optionModel($type)::query()
            ->where('material_type_id', $product->id)
            ->whereRaw("LOWER({$column}) = ?", [mb_strtolower($values[$column])])
            ->orderByDesc('is_active')
            ->first();
    }

    /** Several segments can hold the same brand name; prefer the one this product already has. */
    private function findBrand(string $name, MaterialType $product): ?BrandMaster
    {
        return BrandMaster::query()
            ->whereRaw('LOWER(brand_name) = ?', [mb_strtolower($name)])
            ->withCount(['productMappings as on_product' => fn ($query) => $query->where('material_type_id', $product->id)])
            ->orderByDesc('on_product')
            ->orderByDesc('is_active')
            ->orderBy('id')
            ->first();
    }

    /** The option row, making sure that it belongs to this product. */
    private function option(MaterialType $product, string $type, int $id): Model
    {
        return $type === 'brand'
            ? $product->productBrandMappings()->with('brand')->findOrFail($id)
            : $this->optionModel($type)::query()->where('material_type_id', $product->id)->findOrFail($id);
    }

    private function optionName(string $type, Model $entry): string
    {
        return (string) ($type === 'brand' ? $entry->brand?->brand_name : $entry->{$this->nameColumn($type)});
    }

    private function optionValues(string $type, array $data): array
    {
        if ($type !== 'variant') {
            return [$this->nameColumn($type) => $this->clean($data['name'])];
        }

        $subItem = $this->clean($data['sub_item'] ?? '');
        $size = $this->clean($data['size'] ?? '');

        return [
            // The catalogue import uses the same "Sub item - Size" form.
            'variant_name' => implode(' - ', array_filter([$subItem, $size], fn ($part) => $part !== '')),
            'size_dimension' => $size === '' ? null : $size,
        ];
    }

    private function storedValues(string $type, Model $entry): array
    {
        $column = $this->nameColumn($type);

        return [$column => (string) $entry->{$column}];
    }

    /** @return class-string<Model> */
    private function optionModel(string $type): string
    {
        return ['variant' => MaterialVariant::class, 'grade' => MaterialGrade::class, 'specification' => MaterialSpecification::class][$type];
    }

    private function nameColumn(string $type): string
    {
        return ['variant' => 'variant_name', 'grade' => 'grade_name', 'specification' => 'specification_name'][$type];
    }

    private function moveItems(MaterialType $product, string $type, int $fromId, int $toId): void
    {
        $this->ensureNotUsedLater($type, $fromId, $product->id);

        MaterialRequirementItem::query()
            ->where('material_type_id', $product->id)
            ->where(self::ITEM_COLUMNS[$type], $fromId)
            ->update([self::ITEM_COLUMNS[$type] => $toId]);
    }

    private function ensureNotUsedLater(string $type, int $id, int $productId): void
    {
        $column = self::ITEM_COLUMNS[$type];

        foreach (self::LATER_TABLES as $table) {
            $schema = DB::connection()->getSchemaBuilder();

            if (! $schema->hasColumn($table, $column)) {
                continue;
            }

            if (DB::table($table)->where('material_type_id', $productId)->where($column, $id)->exists()) {
                throw ValidationException::withMessages([
                    'review' => 'This is already on a quotation, purchase order, dispatch or site record, so it cannot be moved to another entry. Correct the name and approve it instead.',
                ]);
            }
        }
    }

    private function clean(?string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', (string) $value));
    }

    private function audit(string $action, string $type, int $id, string $description, ?array $old = null, ?array $new = null): void
    {
        AuditHelper::log('Product Master', $action, $type, $id, $description, $old, $new);
    }
}
