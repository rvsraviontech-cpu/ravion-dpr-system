<?php

namespace Tests\Feature;

use App\Models\BrandMaster;
use App\Models\MaterialRequirementItem;
use App\Models\MaterialType;
use App\Models\Permission;
use App\Models\ProductReview;
use App\Models\Role;
use App\Models\User;
use App\Services\ProductCatalogueService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Engineers add missing products and carry on; Admin and PMO approve, join or reject them.
 * Builds the tables it needs, because the migrations do not run on SQLite.
 */
class ProductQuickAddTest extends TestCase
{
    private ProductCatalogueService $catalogue;

    private User $engineer;

    private User $pmo;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Creates its own tables, so it only runs on the in-memory test database.');
        }

        $this->createTables();
        $this->catalogue = app(ProductCatalogueService::class);

        $approve = Permission::create(['name' => 'material_types.approve', 'is_active' => true]);
        $request = Permission::create(['name' => 'material_required.create', 'is_active' => true]);
        $this->engineer = $this->user('Engineer', $request);
        $this->pmo = $this->user('PMO', $approve);

        DB::table('unit_masters')->insert(['id' => 1, 'unit_name' => 'Kg', 'is_active' => true]);
        DB::table('material_bible_trades')->insert(['id' => 1, 'name' => 'Steel', 'is_active' => true]);
        DB::table('material_bible_main_categories')->insert(['id' => 1, 'material_bible_trade_id' => 1, 'name' => 'Bars', 'is_active' => true]);
        DB::table('material_bible_sub_categories')->insert([
            ['id' => 1, 'material_bible_main_category_id' => 1, 'name' => 'TMT', 'is_active' => true],
            ['id' => 2, 'material_bible_main_category_id' => 1, 'name' => 'Mild', 'is_active' => true],
        ]);
    }

    public function test_an_engineer_can_use_a_new_product_while_pmo_is_alerted(): void
    {
        $this->actingAs($this->engineer)
            ->postJson(route('materials.quick-products.store'), ['name' => ' Binding   wire ', 'unit_master_id' => 1, 'size' => '18 g', 'brand' => 'Tata'])
            ->assertCreated()
            ->assertJsonPath('product.name', 'Binding wire')
            ->assertJsonPath('waiting', true);

        $product = MaterialType::sole();
        $this->assertSame(MaterialType::PENDING_APPROVAL, $product->master_status);
        $this->assertTrue($product->isUsable());
        $this->assertSame(1, ProductReview::pending()->count(), 'The size and brand belong to the product review.');
        $this->assertSame(1, $this->pmo->unreadNotifications()->count());
        $this->assertSame(0, $this->engineer->notifications()->count());

        $this->getJson(route('materials.product-dependencies', $product))->assertOk()->assertJsonPath('data.waiting_for_review', true);
    }

    public function test_the_search_can_be_narrowed_to_a_category(): void
    {
        $this->add('TMT Bar', $this->pmo, 1);
        $this->add('Mild Rod', $this->pmo, 2);
        $this->add('Loose Rod', $this->engineer);
        $names = fn (array $params): array => $this->actingAs($this->engineer)
            ->getJson(route('materials.product-search', ['catalogue_only' => 1] + $params))->assertOk()->json('data.*.name');

        $this->assertSame(['TMT Bar'], $names(['sub_category_id' => 1]));
        $this->assertSame(['Mild Rod', 'TMT Bar'], $names(['trade_id' => 1]));
        $this->assertSame(['Mild Rod'], $names(['main_category_id' => 1, 'q' => 'rod']));
        $this->assertSame(['Loose Rod', 'Mild Rod'], $names(['q' => 'rod']));
        $this->assertSame([], $names(['trade_id' => 99]));
    }

    public function test_the_same_name_is_not_added_twice(): void
    {
        $first = $this->add('TMT Bar', $this->pmo, 1);
        $again = $this->catalogue->addProduct(['name' => 'tmt bar', 'unit_master_id' => 1], $this->engineer);

        $this->assertFalse($again['created']);
        $this->assertSame($first->id, $again['product']->id);
        $this->assertSame(0, ProductReview::count());
    }

    public function test_pmo_entries_need_no_approval(): void
    {
        $product = $this->add('TMT Bar', $this->pmo, 1);
        $this->catalogue->addOption($product, 'grade', ['name' => 'Fe 550'], $this->pmo);

        $this->assertSame('Approved', $product->master_status);
        $this->assertSame(0, ProductReview::count());
    }

    public function test_approval_needs_a_category_and_replaces_the_engineers_choice(): void
    {
        $product = $this->add('Tmt rodd', $this->engineer);
        $review = ProductReview::sole();

        try {
            $this->catalogue->approve($review, ['name' => 'TMT Rod', 'unit_master_id' => 1], $this->pmo);
            $this->fail('Approved without a category.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('sub_category_id', $exception->errors());
        }

        $this->catalogue->addCategory($product->id, 2);
        $this->catalogue->approve($review, ['name' => 'TMT Rod', 'unit_master_id' => 1, 'sub_category_id' => 1], $this->pmo);

        $this->assertSame(['TMT'], $this->catalogue->categoryPaths($product->id)->pluck('sub_name')->all());
        $this->assertSame(['TMT Rod', 'Approved'], [$product->fresh()->material_type_name, $product->fresh()->master_status]);
        $this->assertSame(0, $this->pmo->unreadNotifications()->count());
    }

    public function test_joining_moves_the_requirement_to_the_existing_product(): void
    {
        $target = $this->add('TMT Bar', $this->pmo, 1);
        $size = $this->catalogue->addOption($target, 'variant', ['size' => '12 mm'], $this->pmo);
        $added = $this->catalogue->addProduct(['name' => 'Sariya', 'unit_master_id' => 1, 'size' => '12 MM', 'grade' => 'Fe 500', 'brand' => 'JSW'], $this->engineer);
        $item = $this->item($added['product'], $added['selected']);

        $this->actingAs($this->pmo);
        $this->catalogue->join(ProductReview::sole(), $target, [], $this->pmo);
        $item->refresh();

        $this->assertSame($target->id, (int) $item->material_type_id);
        $this->assertSame($size['id'], (int) $item->material_variant_id);
        $this->assertSame(['Fe 500'], $target->grades()->pluck('grade_name')->all());
        $this->assertSame(['JSW'], collect($this->catalogue->options($target)['brand'])->pluck('name')->all());
        $this->assertFalse($added['product']->fresh()->isUsable());

        $again = $this->catalogue->addProduct(['name' => 'sariya', 'unit_master_id' => 1], $this->engineer);
        $this->assertSame($target->id, $again['product']->id, 'The old name leads to the joined product.');
    }

    public function test_a_product_already_on_a_purchase_order_is_not_joined(): void
    {
        $target = $this->add('TMT Bar', $this->pmo, 1);
        $product = $this->add('Sariya', $this->engineer);
        DB::table('purchase_order_items')->insert(['material_type_id' => $product->id]);

        $this->expectException(ValidationException::class);
        $this->catalogue->join(ProductReview::sole(), $target, [], $this->pmo);
    }

    public function test_correcting_a_brand_to_an_existing_one_moves_the_requirement(): void
    {
        $product = $this->add('TMT Bar', $this->pmo, 1);
        $jsw = $this->catalogue->addOption($product, 'brand', ['name' => 'JSW'], $this->pmo);
        $typo = $this->catalogue->addOption($product, 'brand', ['name' => 'JWS'], $this->engineer);
        $item = $this->item($product, ['brand' => $typo['id']]);

        $this->catalogue->approve(ProductReview::sole(), ['name' => 'jsw'], $this->pmo);

        $this->assertSame($jsw['id'], (int) $item->fresh()->brand_master_id);
        $this->assertFalse(BrandMaster::find($typo['id'])->is_active);
    }

    public function test_a_shared_brand_cannot_be_renamed_from_one_product(): void
    {
        $bar = $this->add('TMT Bar', $this->pmo, 1);
        $wire = $this->add('Wire', $this->pmo, 1);
        $this->catalogue->addOption($bar, 'brand', ['name' => 'Tata'], $this->pmo);
        $this->catalogue->addOption($wire, 'brand', ['name' => 'Tata'], $this->pmo);

        $this->expectException(ValidationException::class);
        $this->catalogue->renameOption($bar, 'brand', $this->catalogue->options($bar)['brand'][0]['id'], ['name' => 'Tata Steel']);
    }

    public function test_a_rejected_product_cannot_be_chosen_and_the_engineer_is_told(): void
    {
        $product = $this->add('Asdf', $this->engineer);
        $this->actingAs($this->pmo)->post(route('product-reviews.reject', ProductReview::sole()))->assertRedirect();

        $this->assertFalse($product->fresh()->isUsable());
        $this->assertSame(1, $this->engineer->notifications()->count());
    }

    public function test_an_engineer_cannot_approve_or_remove(): void
    {
        $product = $this->add('Wire', $this->engineer);

        $this->actingAs($this->engineer)->post(route('product-reviews.approve', ProductReview::sole()))->assertForbidden();
        $this->deleteJson(route('materials.product-options.destroy', [$product, 'grade', 1]))->assertForbidden();
    }

    private function add(string $name, User $user, ?int $categoryId = null): MaterialType
    {
        return $this->catalogue->addProduct(['name' => $name, 'unit_master_id' => 1, 'sub_category_id' => $categoryId], $user)['product'];
    }

    private function item(MaterialType $product, array $selected): MaterialRequirementItem
    {
        return MaterialRequirementItem::create([
            'material_requirement_id' => 1,
            'material_type_id' => $product->id,
            'material_variant_id' => $selected['variant'] ?? null,
            'material_grade_id' => $selected['grade'] ?? null,
            'brand_master_id' => $selected['brand'] ?? null,
            'required_quantity' => 1,
            'unit_master_id' => 1,
        ]);
    }

    private function user(string $roleName, Permission $permission): User
    {
        $role = Role::create(['name' => $roleName]);
        $role->permissions()->attach($permission);

        return User::create([
            'name' => $roleName, 'email' => strtolower($roleName).'@example.test', 'password' => 'secret',
            'role_id' => $role->id, 'account_status' => 'Active',
        ]);
    }

    private function createTables(): void
    {
        $options = ['material_type_id', 'material_variant_id', 'brand_master_id', 'material_specification_id', 'material_grade_id'];
        // Table => [text columns, number columns]
        $tables = [
            'users' => [['name', 'email', 'password', 'account_status', 'remember_token'], ['role_id', 'must_change_password']],
            'roles' => [['name'], []],
            'permissions' => [['name'], []],
            'permission_role' => [[], ['permission_id', 'role_id']],
            'projects' => [['project_name'], []],
            'audit_logs' => [['module', 'action', 'record_type', 'description', 'ip_address', 'user_agent', 'old_values', 'new_values'], ['user_id', 'record_id']],
            'unit_masters' => [['unit_name', 'unit_code', 'symbol'], []],
            'material_types' => [['material_type_name', 'material_type_code', 'catalogue_source_code', 'inventory_type', 'master_status', 'material_group'], ['unit_master_id', 'material_product_group_id', 'material_product_type_id', 'is_legacy', 'sequence', 'created_by']],
            'material_product_groups' => [['group_code', 'group_name'], []],
            'material_product_types' => [['type_code', 'type_name'], ['material_product_group_id']],
            'material_variants' => [['variant_code', 'variant_name', 'size_dimension', 'finish', 'colour_shade', 'search_aliases'], ['material_type_id', 'unit_master_id', 'sort_order']],
            'material_grades' => [['grade_name', 'grade_code'], ['material_type_id', 'sequence', 'created_by']],
            'material_specifications' => [['specification_name', 'specification_code'], ['material_type_id', 'sequence', 'created_by']],
            'brand_masters' => [['brand_name'], ['brand_segment_id', 'sequence']],
            'material_product_brand' => [['remarks'], ['material_type_id', 'brand_master_id', 'is_preferred', 'sort_order']],
            'material_variant_brands' => [['remarks'], ['material_variant_id', 'brand_master_id', 'is_preferred', 'sort_order']],
            'material_search_aliases' => [['alias', 'normalized_alias', 'source'], ['material_type_id', 'material_variant_id']],
            'material_bible_trades' => [['name'], []],
            'material_bible_main_categories' => [['name'], ['material_bible_trade_id']],
            'material_bible_sub_categories' => [['name'], ['material_bible_main_category_id']],
            'material_bible_product_mappings' => [['source_code'], ['material_bible_sub_category_id', 'material_type_id', 'material_variant_id', 'variant_scope_key', 'sort_order']],
            'material_requirement_items' => [['specification_text'], [...$options, 'material_requirement_id', 'required_quantity', 'fulfilled_quantity', 'unit_master_id']],
            'purchase_order_items' => [[], $options],
            'product_reviews' => [['entry_type', 'entry_name', 'status', 'outcome', 'reviewed_at'], ['material_type_id', 'entry_id', 'is_new', 'project_id', 'requested_by', 'reviewed_by']],
        ];

        foreach ($tables as $name => [$texts, $numbers]) {
            Schema::create($name, function (Blueprint $table) use ($texts, $numbers): void {
                $table->id();
                foreach ($texts as $column) {
                    $table->text($column)->nullable();
                }
                foreach ($numbers as $column) {
                    $table->integer($column)->nullable();
                }
                if ($table->getTable() !== 'permission_role') {
                    $table->boolean('is_active')->default(true);
                }
                $table->timestamps();
            });
        }

        Schema::create('notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }
}
