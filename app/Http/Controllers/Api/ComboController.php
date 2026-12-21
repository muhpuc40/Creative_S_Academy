<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Public\ComboCardResource;
use App\Http\Resources\Public\ComboDetailResource;
use App\Models\PaymentCombo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ComboController extends Controller
{
    /**
     * GET /api/v1/combos            every combo a student can buy right now
     * Optional: ?per_page=12 (max 50)  ?page=2
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $combos = $this->visible()
            ->with('courses.currentPrice')
            ->latest('id')
            ->paginate($data['per_page'] ?? 12);

        return response()->json([
            'data' => ComboCardResource::collection($combos)->resolve(),
        ]);
    }

    /** GET /api/v1/combos/{slug} : full details of one combo a student can buy right now. */
    public function show(string $combo): JsonResponse
    {
        $combo = $this->visible()
            ->with(['courses.currentPrice', 'courses.category:id,name,slug', 'courses.openBatch'])
            ->where('slug', $combo)
            ->firstOr(fn() => abort(404, 'Combo not found.'));

        return response()->json(['data' => (new ComboDetailResource($combo))->resolve()]);
    }

    /** A combo a student can buy right now (see PaymentCombo::scopeOnSale). */
    private function visible(): Builder
    {
        return PaymentCombo::query()->onSale();
    }
}
