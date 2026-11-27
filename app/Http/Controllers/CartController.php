<?php

namespace App\Http\Controllers;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\ProductVariant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class CartController extends Controller
{
    private function getCart(): Cart
    {
        if (auth()->check()) {
            return Cart::firstOrCreate(['user_id' => auth()->id()]);
        }

        $sessionId = session()->getId();

        return Cart::firstOrCreate(['session_id' => $sessionId]);
    }

    public function show(Request $request)
    {
        $cart = $this->getCart();
        $items = $cart->items()->with(['variant.product.images', 'variant.product.category'])->get();

        $data = [
            'cartItems' => $items->map(fn ($item) => [
                'id' => $item->id,
                'quantity' => $item->quantity,
                'selectable_sizes' => $item->needsSizeSelection() ? $item->variant->selectableSizes() : [],
                'variant' => [
                    'id' => $item->variant->id,
                    'color' => $item->variant->color,
                    'color_hex' => $item->variant->color_hex,
                    'size' => $item->size,
                    'final_price' => $item->variant->final_price,
                    'stock' => $item->variant->stock_quantity,
                ],
                'product' => [
                    'name' => $item->variant->product->name,
                    'slug' => $item->variant->product->slug,
                    'image' => $item->variant->product->images->first()
                        ? asset('storage/'.$item->variant->product->images->first()->image_path)
                        : null,
                ],
                'line_total' => $item->variant->final_price * $item->quantity,
            ]),
            'total' => $cart->total,
            'count' => $cart->count,
            'states' => config('store.nigeria_states'),
            'lagosAreas' => config('store.lagos_areas'),
            // Overseas countries for the delivery estimator (Nigeria is the state list).
            'countries' => array_values(array_filter(CheckoutController::countryOptions(), fn ($c) => $c['code'] !== 'NG')),
        ];

        if ($request->has('json')) {
            return response()->json($data);
        }

        return Inertia::render('Store/Cart', $data);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'variant_id' => 'required|exists:product_variants,id',
            'size' => 'nullable|string|max:20',
            'quantity' => 'required|integer|min:1|max:100',
        ]);

        $variant = ProductVariant::with('product')->findOrFail($request->variant_id);

        if (! $variant->is_active || ! $variant->product?->is_active) {
            return response()->json(['error' => 'This item is no longer available'], 422);
        }

        $sizes = $variant->selectableSizes();
        $size = $sizes === [] ? null : $request->input('size');
        if ($sizes !== [] && ! in_array($size, $sizes, true)) {
            return response()->json(['error' => 'Please choose an available size.'], 422);
        }

        $cart = $this->getCart();

        return DB::transaction(function () use ($cart, $variant, $size, $request) {
            Cart::whereKey($cart->id)->lockForUpdate()->firstOrFail();
            $lines = $cart->items()->where('product_variant_id', $variant->id)->get();
            if ($lines->sum('quantity') + $request->quantity > $variant->stock_quantity) {
                return response()->json(['error' => 'Not enough stock'], 422);
            }

            $item = $lines->firstWhere('selected_size', '===', $size);
            if ($item) {
                $item->increment('quantity', $request->quantity);
            } else {
                $cart->items()->create([
                    'product_variant_id' => $variant->id,
                    'selected_size' => $size,
                    'quantity' => $request->quantity,
                ]);
            }

            return response()->json(['count' => $cart->fresh()->count, 'message' => 'Added to cart']);
        });
    }

    public function update(Request $request, CartItem $cartItem): JsonResponse
    {
        $cart = $this->getCart();

        // Prevent IDOR: Ensure item belongs to the caller's active cart
        if ($cartItem->cart_id !== $cart->id) {
            return response()->json(['error' => 'Unauthorized action on cart item.'], 403);
        }

        $request->validate([
            'quantity' => 'required|integer|min:1|max:100',
            'size' => 'nullable|string|max:20',
        ]);

        return DB::transaction(function () use ($cart, $cartItem, $request) {
            Cart::whereKey($cart->id)->lockForUpdate()->firstOrFail();
            $item = $cart->items()->findOrFail($cartItem->id);
            $others = $cart->items()->where('product_variant_id', $item->product_variant_id)->whereKeyNot($item->id);
            if ($request->quantity > $item->quantity && $others->sum('quantity') + $request->quantity > $item->variant->stock_quantity) {
                return response()->json(['error' => 'Not enough stock'], 422);
            }

            if ($request->filled('size')) {
                $size = $request->input('size');
                if (! in_array($size, $item->variant->selectableSizes(), true)) {
                    return response()->json(['error' => 'Please choose an available size.'], 422);
                }

                $matching = $others->where('selected_size', $size)->first();
                if ($matching) {
                    $matching->increment('quantity', $request->quantity);
                    $item->delete();

                    return response()->json(['message' => 'Updated']);
                }

                $item->selected_size = $size;
            }
            $item->quantity = $request->quantity;
            $item->save();

            return response()->json(['message' => 'Updated']);
        });
    }

    public function destroy(CartItem $cartItem): JsonResponse
    {
        $cart = $this->getCart();

        // Prevent IDOR: Ensure item belongs to the caller's active cart
        if ($cartItem->cart_id !== $cart->id) {
            return response()->json(['error' => 'Unauthorized action on cart item.'], 403);
        }

        $cartItem->delete();

        return response()->json(['message' => 'Removed']);
    }

    public function count(): JsonResponse
    {
        // Runs on every page, so it must not create a cart row for each visitor.
        $cart = auth()->check()
            ? Cart::where('user_id', auth()->id())->first()
            : Cart::where('session_id', session()->getId())->first();

        return response()->json(['count' => $cart?->count ?? 0]);
    }
}
