<?php

namespace App\Http\Controllers\Materials;

use App\Http\Controllers\Controller;
use App\Models\BrandMaster;
use App\Models\MaterialType;
use App\Services\ProductCatalogueService;
use App\Support\ProjectAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Adds products and their options without leaving the page: from the Material Required
 * form, the Product Master edit page and the approval page.
 */
class ProductQuickAddController extends Controller
{
    public function __construct(private ProductCatalogueService $catalogue) {}

    public function storeProduct(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'unit_master_id' => ['required', 'integer', Rule::exists('unit_masters', 'id')->where('is_active', true)],
            'sub_category_id' => ['nullable', 'integer', Rule::exists('material_bible_sub_categories', 'id')->where('is_active', true)],
            'sub_item' => ['nullable', 'string', 'max:100'],
            'size' => ['nullable', 'string', 'max:150'],
            'grade' => ['nullable', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:255'],
            'specification' => ['nullable', 'string', 'max:255'],
            'project_id' => ['nullable', 'integer'],
        ], [
            'name.required' => 'Enter the product name.',
            'unit_master_id.required' => 'Select the unit.',
        ]);

        $result = $this->catalogue->addProduct($this->withAllowedProject($data), $request->user());

        return response()->json([
            'product' => [
                'id' => $result['product']->id,
                'name' => $result['product']->material_type_name,
            ],
            'selected' => $result['selected'],
            'waiting' => $result['waiting'],
            'message' => match (true) {
                ! $result['created'] => 'This product was already in the list, so it has been selected.',
                $result['waiting'] => 'Product added. You can use it now; Admin and PMO have been told to check it.',
                default => 'Product added.',
            },
        ], $result['created'] ? 201 : 200);
    }

    public function storeOption(Request $request, MaterialType $materialType): JsonResponse
    {
        $data = $this->validateOption($request, $request->input('type'));

        abort_unless(
            $materialType->isUsable() || $this->catalogue->addsDirectly($request->user()),
            422,
            'This product cannot be used now.'
        );

        $option = $this->catalogue->addOption(
            $materialType,
            $data['type'],
            $this->withAllowedProject($data),
            $request->user()
        );

        return response()->json([
            'option' => ['type' => $data['type']] + $option,
            'options' => $this->catalogue->options($materialType),
            'message' => match (true) {
                ! $option['created'] => "{$option['name']} was already there.",
                $option['waiting'] => "{$option['name']} added. You can use it now; Admin and PMO have been told to check it.",
                default => "{$option['name']} added.",
            },
        ], $option['created'] ? 201 : 200);
    }

    public function updateOption(Request $request, MaterialType $materialType, string $type, int $option): JsonResponse
    {
        $this->catalogue->renameOption($materialType, $type, $option, $this->validateOption($request, $type));

        return response()->json([
            'options' => $this->catalogue->options($materialType),
            'message' => 'Changed.',
        ]);
    }

    public function destroyOption(MaterialType $materialType, string $type, int $option): JsonResponse
    {
        $this->catalogue->removeOption($materialType, $type, $option);

        return response()->json([
            'options' => $this->catalogue->options($materialType),
            'message' => 'Removed. Entries already saved keep it.',
        ]);
    }

    /** Brand names already in the master, so the same brand is not typed twice in two ways. */
    public function brandNames(Request $request): JsonResponse
    {
        $search = mb_strtolower(trim((string) $request->query('q', '')));

        return response()->json([
            'data' => $search === '' ? [] : BrandMaster::query()
                ->where('is_active', true)
                ->whereRaw('LOWER(brand_name) LIKE ?', ['%'.addcslashes($search, '%_\\').'%'])
                ->distinct()
                ->orderBy('brand_name')
                ->limit(15)
                ->pluck('brand_name'),
        ]);
    }

    private function validateOption(Request $request, mixed $type): array
    {
        $isVariant = $type === 'variant';

        return $request->validate([
            'type' => [$request->isMethod('POST') ? 'required' : 'sometimes', Rule::in(ProductCatalogueService::OPTION_TYPES)],
            'name' => [$isVariant ? 'nullable' : 'required', 'string', 'max:255'],
            'sub_item' => ['nullable', 'string', 'max:100'],
            'size' => [$isVariant ? 'required_without:sub_item' : 'nullable', 'nullable', 'string', 'max:150'],
            'material_variant_id' => ['nullable', 'integer'],
            'project_id' => ['nullable', 'integer'],
        ], [
            'name.required' => 'Enter a name.',
            'size.required_without' => 'Enter a size or a sub item.',
        ]);
    }

    /** The project is only shown in the alert, so one the user cannot open is dropped. */
    private function withAllowedProject(array $data): array
    {
        if (! empty($data['project_id']) && ! ProjectAccess::canAccess((int) $data['project_id'])) {
            $data['project_id'] = null;
        }

        return $data;
    }
}
