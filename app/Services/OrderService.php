<?php

namespace App\Services;

use App\Exceptions\OrderConflictException;
use App\Models\AgriculturalProduct;
use App\Models\CropListing;
use App\Models\Order;
use App\Models\OrderStatusEvent;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What happens to an order after it is placed (F5 spec §7, §13 "Cancel or process"), and the stock rules the
 * catalogs' own edit services must respect while orders hold stock.
 *
 * - Cancel (buyer, only while placed): lock the order's item rows (same global order as checkout: crops, then
 *   products, each by id), then the order; give each line's exact quantity back to its own item, even if the item
 *   is hidden or removed (it stays hidden: cancelling never republishes anything).
 * - Start processing, complete (seller): lock the order row. No stock change: it was taken when the order was placed.
 * - Cancel and start processing both lock the order row, so exactly one of them can win; the other gets a 409.
 * - The same action sent again after it succeeded returns the current order, without a second event or stock change.
 */
class OrderService
{
    public function cancel(User $buyer, Order $order, int $expectedVersion): Order
    {
        return DB::transaction(function () use ($buyer, $order, $expectedVersion) {
            $lines = $order->items()->get(); // immutable: safe to read before the locks
            $items = $this->lockItems($lines);
            $locked = $this->lockOrder($order);

            if (! $locked->isBuyer($buyer)) {
                throw (new ModelNotFoundException)->setModel(Order::class, [$order->id]);
            }
            if ($locked->status === Order::STATUS_CANCELLED) {
                return $locked; // already cancelled (a repeated click): nothing more to give back
            }
            // The status first: the buyer should learn the real reason (processing started), not just "it changed".
            if (! $locked->isPlaced()) {
                throw new OrderConflictException($locked, __('The seller has already started processing this order, so it can no longer be cancelled.'));
            }
            if ($locked->version !== $expectedVersion) {
                throw new OrderConflictException($locked, __('This order changed after you opened the page. Check its current status.'));
            }

            foreach ($lines as $line) {
                $item = $items[$line->crop_listing_id !== null ? 'crop-'.$line->crop_listing_id : 'supply-'.$line->agricultural_product_id];
                self::changeStock($item, BigDecimal::of((string) $line->quantity));
            }

            return $this->transition($locked, Order::STATUS_CANCELLED, $buyer, ['cancelled_at' => now()]);
        });
    }

    /** The seller moves the order one step: placed -> processing -> completed. $catalog is the area (crop or supply). */
    public function advance(User $seller, Order $order, string $catalog, string $target, int $expectedVersion): Order
    {
        return DB::transaction(function () use ($seller, $order, $catalog, $target, $expectedVersion) {
            $locked = $this->lockOrder($order);

            if (! $locked->isSeller($seller) || $locked->catalog !== $catalog) {
                throw (new ModelNotFoundException)->setModel(Order::class, [$order->id]);
            }
            if ($locked->status === $target) {
                return $locked; // the same step sent again
            }
            if ($locked->version !== $expectedVersion) {
                throw new OrderConflictException($locked, $locked->status === Order::STATUS_CANCELLED
                    ? __('The buyer cancelled this order before you started processing it. Its stock is back in your listing.')
                    : __('This order changed after you opened the page. Check its current status.'));
            }
            if ($locked->nextSellerStatus() !== $target) {
                throw new OrderConflictException($locked, __('This step is not possible for an order that is :status.', ['status' => mb_strtolower($locked->statusLabel())]));
            }

            return $this->transition($locked, $target, $seller, [$target === Order::STATUS_PROCESSING ? 'processing_at' : 'completed_at' => now()]);
        });
    }

    /**
     * Called by CropListingService and AgriculturalProductService under THEIR row lock before saving an owner's edit.
     * While placed orders hold some of the item: the unit cannot change (the stock could not be given back in the right
     * unit), and new stock + what cancellations could still give back must stay within the catalog maximum.
     */
    public static function assertOwnerEditKeepsOrders(CropListing|AgriculturalProduct $locked): void
    {
        $column = self::stockColumn($locked);
        if (! $locked->isDirty(['unit_code', $column])) {
            return;
        }

        $releasable = BigDecimal::of(Order::releasableQuantityFor($locked));
        if ($releasable->isZero()) {
            return;
        }
        if ($locked->isDirty('unit_code')) {
            throw ValidationException::withMessages(['unit_code' => __('You cannot change the unit while orders that can still be cancelled hold some of this stock.')]);
        }

        $max = $locked instanceof CropListing ? CropListing::MAX_QUANTITY : AgriculturalProduct::MAX_STOCK;
        if (BigDecimal::of((string) $locked->{$column})->plus($releasable)->isGreaterThan($max)) {
            throw ValidationException::withMessages([$column => __('Placed orders may still give back :quantity :unit, so the stock can be at most :max.', [
                'quantity' => CropListing::localiseDigits(CropListing::trimDecimal((string) $releasable)), 'unit' => $locked->unitLabel(),
                'max' => CropListing::localiseDigits(CropListing::trimDecimal((string) BigDecimal::of($max)->minus($releasable)))])]);
        }
    }

    /**
     * Change an item's available stock by $delta on its LOCKED row, and add 1 to its version (so an owner's form opened
     * before this is refused with the usual "changed elsewhere" page). Never below zero.
     */
    public static function changeStock(CropListing|AgriculturalProduct $locked, BigDecimal $delta): void
    {
        $column = self::stockColumn($locked);
        $new = BigDecimal::of((string) $locked->{$column})->plus($delta);
        if ($new->isNegative()) {
            throw new \LogicException('Stock would go below zero; the order checks must prevent this.');
        }

        $locked->forceFill([$column => (string) $new, 'version' => $locked->version + 1])->save();
    }

    /** The one difference between the catalogs here: F1 calls its stock "quantity", F25 "stock_quantity". */
    public static function stockColumn(CropListing|AgriculturalProduct $item): string
    {
        return $item instanceof CropListing ? 'quantity' : 'stock_quantity';
    }

    /**
     * Lock the item rows of these order lines in the global order (crops, then products, each by id).
     *
     * @return array<string, CropListing|AgriculturalProduct>
     */
    private function lockItems($lines): array
    {
        $locked = [];
        foreach ($lines->pluck('crop_listing_id')->filter()->sort()->values() as $id) {
            $locked['crop-'.$id] = CropListing::withTrashed()->whereKey($id)->lockForUpdate()->firstOrFail();
        }
        foreach ($lines->pluck('agricultural_product_id')->filter()->sort()->values() as $id) {
            $locked['supply-'.$id] = AgriculturalProduct::withTrashed()->whereKey($id)->lockForUpdate()->firstOrFail();
        }

        return $locked;
    }

    private function lockOrder(Order $order): Order
    {
        return Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
    }

    private function transition(Order $order, string $status, User $actor, array $times): Order
    {
        $sequence = $order->version + 1;
        (new OrderStatusEvent)->forceFill(['order_id' => $order->id, 'sequence' => $sequence, 'status' => $status, 'actor_id' => $actor->id])->save();
        $order->forceFill(['status' => $status, 'version' => $sequence] + $times)->save();

        return $order;
    }
}
