<?php

namespace App\Http\Controllers;

use App\Models\MaterialRequirementItem;
use App\Models\MaterialType;
use App\Models\ProductReview;
use App\Models\UnitMaster;
use App\Services\ProductCatalogueService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Admin and PMO check what engineers added to the Product Master.
 */
class ProductReviewController extends Controller
{
    public function __construct(private ProductCatalogueService $catalogue) {}

    public function index(Request $request): View
    {
        $showDone = $request->query('show') === 'done';

        $reviews = ProductReview::query()
            ->with(['product', 'project', 'requester', 'reviewer'])
            ->when($showDone, fn ($query) => $query->where('status', '!=', 'Pending')->latest('reviewed_at'), fn ($query) => $query->pending()->oldest())
            ->paginate(config('rds.pagination.per_page', 25))
            ->withQueryString();

        return view('product-reviews.index', [
            'reviews' => $reviews,
            'showDone' => $showDone,
            'pendingCount' => ProductReview::query()->pending()->count(),
        ]);
    }

    public function show(ProductReview $productReview): View
    {
        $productReview->load(['product.unit', 'project', 'requester', 'reviewer']);
        $product = $productReview->product;

        $column = [
            'product' => 'material_type_id',
            'variant' => 'material_variant_id',
            'grade' => 'material_grade_id',
            'brand' => 'brand_master_id',
            'specification' => 'material_specification_id',
        ][$productReview->entry_type];

        // A brand review points at the product's brand row; items store the brand itself.
        $usedId = $productReview->entry_type === 'brand'
            ? $product->productBrandMappings()->whereKey($productReview->entry_id)->value('brand_master_id')
            : $productReview->entry_id;

        $options = $this->catalogue->options($product);

        return view('product-reviews.show', [
            'review' => $productReview,
            'product' => $product,
            'paths' => $this->catalogue->categoryPaths($product->id),
            'options' => $options,
            'entry' => $productReview->entry_type === 'product'
                ? null
                : collect($options[$productReview->entry_type])->firstWhere('id', $productReview->entry_id),
            'units' => UnitMaster::query()->where('is_active', true)->orderBy('unit_name')->get(),
            'usedIn' => MaterialRequirementItem::query()
                ->with(['materialRequirement.project', 'unit'])
                ->where('material_type_id', $product->id)
                ->where($column, $usedId)
                ->latest('id')
                ->limit(10)
                ->get(),
            'similar' => $productReview->isPending() && $productReview->entry_type === 'product'
                ? $this->similarProducts($product)
                : collect(),
        ]);
    }

    public function approve(Request $request, ProductReview $productReview): RedirectResponse
    {
        $rules = match ($productReview->entry_type) {
            'product' => [
                'name' => ['required', 'string', 'max:255'],
                'unit_master_id' => ['required', 'integer', 'exists:unit_masters,id'],
                'sub_category_id' => ['nullable', 'integer', Rule::exists('material_bible_sub_categories', 'id')->where('is_active', true)],
            ],
            'variant' => [
                'sub_item' => ['nullable', 'string', 'max:100'],
                'size' => ['nullable', 'required_without:sub_item', 'string', 'max:150'],
            ],
            default => ['name' => ['required', 'string', 'max:255']],
        };

        $this->catalogue->approve($productReview, $request->validate($rules), $request->user());

        return $this->next('Approved.');
    }

    public function join(Request $request, ProductReview $productReview): RedirectResponse
    {
        $data = $request->validate([
            'target_id' => ['required', 'integer', 'exists:material_types,id'],
            'sub_item' => ['nullable', 'string', 'max:100'],
            'size' => ['nullable', 'string', 'max:150'],
        ], ['target_id.required' => 'Search and select the existing product.']);

        $target = MaterialType::query()->findOrFail($data['target_id']);
        $this->catalogue->join($productReview, $target, $data, $request->user());

        return $this->next("Joined with {$target->material_type_name}. The requirement now uses that product.");
    }

    public function reject(Request $request, ProductReview $productReview): RedirectResponse
    {
        $this->catalogue->reject($productReview, $request->user());

        return $this->next('Rejected. The engineer has been told.');
    }

    private function next(string $message): RedirectResponse
    {
        return redirect()->route('product-reviews.index')->with('success', $message);
    }

    /** Products that share a word with the engineer's product, best matches first. */
    private function similarProducts(MaterialType $product)
    {
        $words = collect(preg_split('/[^\pL\pN]+/u', mb_strtolower($product->material_type_name)))
            ->filter(fn (string $word): bool => mb_strlen($word) >= 3)
            ->unique()
            ->take(5)
            ->values();

        if ($words->isEmpty()) {
            return collect();
        }

        $score = $words->map(fn (): string => '(CASE WHEN LOWER(material_type_name) LIKE ? THEN 1 ELSE 0 END)')->implode(' + ');
        $likes = $words->map(fn (string $word): string => "%{$word}%")->all();

        return MaterialType::query()
            ->usable()
            ->whereKeyNot($product->id)
            ->select('id', 'material_type_name')
            ->selectRaw("({$score}) as matched", $likes)
            ->whereRaw("({$score}) > 0", $likes)
            ->orderByDesc('matched')
            ->orderBy(DB::raw('LENGTH(material_type_name)'))
            ->limit(6)
            ->get();
    }
}
