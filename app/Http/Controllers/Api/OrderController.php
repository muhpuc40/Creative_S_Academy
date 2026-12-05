<?php

namespace App\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Student\OrderResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    /**
     * GET /api/v1/student/orders - the authenticated student's own orders, newest first.
     * Expired orders (never paid, seat released) are left out: there is nothing to do with them.
     * The order page itself (show) still opens them, so an old link explains what happened.
     */
    public function index(Request $request): JsonResponse
    {
        $orders = $request->user()->orders()
            ->where('status', '!=', OrderStatus::Expired)
            ->with(['items.course:id,title,thumbnail', 'items.batch:id,name', 'items.installments'])
            ->latest('id')
            ->paginate(15);

        return response()->json([
            'data' => OrderResource::collection($orders)->resolve(),
            'meta' => [
                'page' => $orders->currentPage(),
                'last_page' => $orders->lastPage(),
                'per_page' => $orders->perPage(),
                'total' => $orders->total(),
            ],
        ]);
    }

    /**
     * GET /api/v1/student/orders/{orderNo} - one order by its number (CSA-2611-0001), only this
     * student's own, never anyone else's (another student's number is a 404 too).
     * ($type is the {type} route segment: unused, but it must be named so the order number binds.)
     */
    public function show(Request $request, string $type, string $orderNo): JsonResponse
    {
        $order = $request->user()->orders()
            ->with(['items.course:id,title,thumbnail', 'items.batch:id,name', 'items.installments', 'invoices' => fn ($q) => $q->orderBy('id')])
            ->where('order_no', $orderNo)
            ->first() ?? abort(404, 'Order not found.');

        return response()->json(['data' => (new OrderResource($order))->resolve()]);
    }
}
