<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Orders\CreateOrderAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreOrderRequest;
use App\Http\Resources\Api\V1\OrderResource;
use App\Models\Address;
use App\Models\Order;
use App\Models\User;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class OrderController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = min(50, max(1, (int) $request->integer('per_page', 15)));

        $orders = Order::query()
            ->where('user_id', $request->user()->id)
            ->with(['subOrders.seller', 'subOrders.items'])
            ->latest('id')
            ->paginate($perPage);

        return OrderResource::collection($orders)->additional([
            'success' => true,
        ]);
    }

    public function show(Order $order): JsonResponse
    {
        Gate::authorize('view', $order);

        $order->load(['subOrders.seller', 'subOrders.items']);

        return response()->json([
            'success' => true,
            'data' => new OrderResource($order),
        ]);
    }

    public function store(StoreOrderRequest $request, CreateOrderAction $action): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $addressId = isset($validated['address_id']) ? (int) $validated['address_id'] : null;

        /** @var Address|null $address */
        $address = $addressId !== null
            ? Address::query()->find($addressId)
            : $user->addresses()->orderByDesc('is_default')->orderBy('id')->first();

        if ($address === null) {
            throw new DomainException('Sipariş verebilmek için kayıtlı bir teslimat adresiniz olmalıdır.');
        }

        $idempotencyKey = trim((string) ($validated['idempotency_key'] ?? ''));
        if ($idempotencyKey === '') {
            $idempotencyKey = 'api-'.Str::uuid();
        }

        $order = $action->execute(
            user: $user,
            address: $address,
            idempotencyKey: $idempotencyKey,
            paymentData: [
                'provider' => 'iyzico-api',
                'transaction_id' => 'API-'.strtoupper(Str::random(12)),
                'raw_response' => ['channel' => 'rest-api-v1', 'mode' => 'sandbox'],
            ],
            couponCode: isset($validated['coupon_code']) ? (string) $validated['coupon_code'] : null,
        );

        return response()->json([
            'success' => true,
            'message' => 'Siparişiniz başarıyla oluşturuldu.',
            'data' => new OrderResource($order),
        ], 201);
    }
}
