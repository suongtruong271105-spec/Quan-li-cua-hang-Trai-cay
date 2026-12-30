<?php

namespace App\OrderService\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class OrderPricingService
{
    /**
     * Lấy và xác thực thông tin giá (gồm cả giá khuyến mãi nếu có) từ Product Service.
     *
     * @param  array{fruit_id: int, quantity_kg: float|int, is_promotion?: bool, promotion_batch_id?: int|null}  $requestedItem
     * @return array{
     *     fruit_id: int,
     *     product_name: string|null,
     *     category_name: string|null,
     *     quantity_kg: float,
     *     original_unit_price: float,
     *     unit_price: float,
     *     discount_amount: float,
     *     line_total: float,
     *     cost_price_per_kg: float|null,
     *     total_cost_amount: float,
     *     is_promotion: bool,
     *     promotion_id: int|null,
     *     promotion_batch_id: int|null
     * }
     */
    public function resolveItem(array $requestedItem): array
    {
        $fruitId = (int) $requestedItem['fruit_id'];
        $quantityKg = round((float) $requestedItem['quantity_kg'], 2);
        $clientRequestedPromo = (bool) ($requestedItem['is_promotion'] ?? false);
        $clientPromoBatchId = isset($requestedItem['promotion_batch_id']) && $requestedItem['promotion_batch_id'] !== null
            ? (int) $requestedItem['promotion_batch_id']
            : null;

        $product = $this->fetchProduct($fruitId);

        $originalUnitPrice = $product['price_per_kg'] ?? null;
        if (! is_numeric($originalUnitPrice) || (float) $originalUnitPrice <= 0) {
            throw new RuntimeException('Product Service trả về giá sản phẩm không hợp lệ.', 502);
        }
        $originalUnitPrice = (float) $originalUnitPrice;

        $isPromotionActive = $this->isPromotionActive($product);

        if (($clientRequestedPromo || $clientPromoBatchId !== null) && ! $isPromotionActive) {
            throw new RuntimeException(
                "Sản phẩm #{$fruitId} hiện không có chương trình khuyến mãi đang hoạt động.",
                422,
            );
        }

        $productPromoBatchId = isset($product['promotion_batch_id']) && is_numeric($product['promotion_batch_id'])
            ? (int) $product['promotion_batch_id']
            : null;

        if ($clientPromoBatchId !== null && $productPromoBatchId !== null && $clientPromoBatchId !== $productPromoBatchId) {
            throw new RuntimeException(
                "Lô khuyến mãi #{$clientPromoBatchId} không khớp với chương trình khuyến mãi của sản phẩm #{$fruitId}.",
                422,
            );
        }

        $effectivePromoBatchId = $isPromotionActive
            ? ($productPromoBatchId ?? $clientPromoBatchId)
            : null;

        $unitPrice = $originalUnitPrice;
        $promotionId = null;

        if ($isPromotionActive) {
            $promoPrice = $this->extractPromotionPrice($product, $originalUnitPrice);
            if ($promoPrice === null) {
                throw new RuntimeException(
                    "Product Service trả về giá khuyến mãi không hợp lệ cho sản phẩm #{$fruitId}.",
                    502,
                );
            }

            $unitPrice = $promoPrice;
            $promotionId = isset($product['promotion_id']) && is_numeric($product['promotion_id'])
                ? (int) $product['promotion_id']
                : null;
        }

        $discountPerKg = max(0.0, round($originalUnitPrice - $unitPrice, 2));
        $discountAmount = round($discountPerKg * $quantityKg, 2);
        $lineTotal = round($unitPrice * $quantityKg, 2);

        $costPricePerKg = isset($product['cost_price_per_kg']) && is_numeric($product['cost_price_per_kg']) && (float) $product['cost_price_per_kg'] >= 0
            ? (float) $product['cost_price_per_kg']
            : null;

        $totalCostAmount = $costPricePerKg !== null
            ? round($costPricePerKg * $quantityKg, 2)
            : 0.0;

        $categoryName = null;
        if (isset($product['category_name']) && is_string($product['category_name']) && trim($product['category_name']) !== '') {
            $categoryName = trim($product['category_name']);
        } elseif (isset($product['category']) && is_string($product['category']) && trim($product['category']) !== '') {
            $categoryName = trim($product['category']);
        } elseif (isset($product['category']['name']) && is_string($product['category']['name']) && trim($product['category']['name']) !== '') {
            $categoryName = trim($product['category']['name']);
        }

        return [
            'fruit_id' => $fruitId,
            'product_name' => isset($product['name']) && is_string($product['name']) ? $product['name'] : null,
            'category_name' => $categoryName,
            'quantity_kg' => $quantityKg,
            'original_unit_price' => $originalUnitPrice,
            'unit_price' => $unitPrice,
            'discount_amount' => $discountAmount,
            'line_total' => $lineTotal,
            'cost_price_per_kg' => $costPricePerKg,
            'total_cost_amount' => $totalCostAmount,
            'is_promotion' => $isPromotionActive,
            'promotion_id' => $promotionId,
            'promotion_batch_id' => $effectivePromoBatchId,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function fetchProduct(int $fruitId): array
    {
        $serviceUrl = rtrim((string) config('services.product_service.url'), '/');
        $response = Http::timeout((int) config('services.product_service.timeout', 5))
            ->acceptJson()
            ->get("{$serviceUrl}/{$fruitId}");

        if ($response->status() === 404) {
            throw new RuntimeException("Không tìm thấy trái cây #{$fruitId}.", 404);
        }

        if (! $response->successful()) {
            throw new RuntimeException('Product Service không thể cung cấp giá sản phẩm.', 502);
        }

        $data = $response->json('data');
        if (is_array($data)) {
            return $data;
        }

        $root = $response->json();
        if (is_array($root)) {
            return $root;
        }

        throw new RuntimeException('Product Service trả về dữ liệu sản phẩm không hợp lệ.', 502);
    }

    /**
     * @param  array<string, mixed>  $product
     */
    private function isPromotionActive(array $product): bool
    {
        $hasPromoFlag = (bool) ($product['is_promotion'] ?? false);
        $hasPromoPrice = isset($product['promotion_price_per_kg'])
            || isset($product['promotional_price_per_kg'])
            || isset($product['sale_price_per_kg'])
            || (isset($product['discount_percent']) && (float) $product['discount_percent'] > 0)
            || (isset($product['discount_amount']) && (float) $product['discount_amount'] > 0);

        if (! $hasPromoFlag && ! $hasPromoPrice) {
            return false;
        }

        if (array_key_exists('is_promotion', $product) && ! $hasPromoFlag) {
            return false;
        }

        $now = Carbon::now();

        if (! empty($product['promotion_starts_at'])) {
            $startsAt = Carbon::parse((string) $product['promotion_starts_at']);
            if ($now->lt($startsAt)) {
                return false;
            }
        }

        if (! empty($product['promotion_ends_at'])) {
            $endsAt = Carbon::parse((string) $product['promotion_ends_at']);
            if ($now->gt($endsAt)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $product
     */
    private function extractPromotionPrice(array $product, float $originalUnitPrice): ?float
    {
        $rawPromoPrice = $product['promotion_price_per_kg']
            ?? $product['promotional_price_per_kg']
            ?? $product['sale_price_per_kg']
            ?? null;

        if ($rawPromoPrice !== null) {
            if (! is_numeric($rawPromoPrice)) {
                return null;
            }

            $promoPrice = round((float) $rawPromoPrice, 2);
            if ($promoPrice <= 0 || $promoPrice > $originalUnitPrice) {
                return null;
            }

            return $promoPrice;
        }

        if (isset($product['discount_percent']) && is_numeric($product['discount_percent'])) {
            $percent = (float) $product['discount_percent'];
            if ($percent < 0 || $percent >= 100) {
                return null;
            }

            return round($originalUnitPrice * (1 - $percent / 100), 2);
        }

        if (isset($product['discount_amount']) && is_numeric($product['discount_amount'])) {
            $discount = (float) $product['discount_amount'];
            if ($discount < 0 || $discount >= $originalUnitPrice) {
                return null;
            }

            return round($originalUnitPrice - $discount, 2);
        }

        return null;
    }
}
