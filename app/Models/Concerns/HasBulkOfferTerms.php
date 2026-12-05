<?php

namespace App\Models\Concerns;

use Brick\Math\BigDecimal;

/**
 * F3: what a crop listing (F1) and a farm-supply product (F25) have in common for bulk price negotiation.
 * Spec: docs/features/F3-limited-bulk-price-negotiation.md §9, §11, §13.
 *
 * Both catalogs store the same two settings: bulk_min_quantity (public threshold) and bulk_min_unit_price
 * (the owner's PRIVATE lowest price per unit). Their other column names differ (price_per_unit vs unit_price,
 * quantity vs stock_quantity, farmer_id vs seller_id), so each model answers the small questions below with its
 * own columns, and NegotiationService only ever calls these methods.
 *
 * terms_revision: whenever a term a negotiation depends on changes (the model lists them in BULK_TERM_FIELDS),
 * the revision goes up by one, in the same save as the change. A negotiation opened at an older revision can no
 * longer be accepted. Changing a term and changing it back still needs a new offer, because the number only grows.
 */
trait HasBulkOfferTerms
{
    /** Laravel calls boot{TraitName} automatically for every model that uses this trait. */
    public static function bootHasBulkOfferTerms(): void
    {
        static::saving(function (self $item) {
            if ($item->exists && $item->isDirty(static::BULK_TERM_FIELDS)) {
                $item->terms_revision = (int) $item->getOriginal('terms_revision') + 1;
            }
        });
    }

    /** The owner set both bulk settings (both or neither is enforced by the form and a CHECK constraint). */
    public function acceptsBulkOffers(): bool
    {
        return $this->bulk_min_quantity !== null && $this->bulk_min_unit_price !== null;
    }

    /** Bulk offers are accepted AND there is enough stock right now for the smallest bulk order. Exact decimals. */
    public function bulkAvailableNow(): bool
    {
        return $this->acceptsBulkOffers()
            && BigDecimal::of($this->offerStock())->isGreaterThanOrEqualTo((string) $this->bulk_min_quantity);
    }

    /** Buyers can see the item right now: published and not removed. */
    public function isOpenForOffers(): bool
    {
        return $this->isPublished() && ! $this->trashed();
    }
}
