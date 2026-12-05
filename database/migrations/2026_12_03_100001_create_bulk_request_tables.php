<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| F2: bulk requests. A buyer posts what they need (bulk_requests), farmers answer with one offer each
| (bids), and the buyer selects one offer (bulk_request_awards). Spec: docs/features/F2-crop-search-and-bulk-requests.md §12.
|
| - Money and quantities are DECIMAL (exact), never FLOAT. Units and delivery codes are the F1 codes.
| - status is stored as open, closed or awarded. "Expired" is not stored: an open request whose needed_by
|   date has passed (Bangladesh calendar) is expired, so no scheduled job is needed.
| - version goes up on every change to a request (new offer, close, select), so a decision taken on an
|   out-of-date page is refused (409).
| - submission_token makes a double-clicked "Post request" or "Send offer" create only one row.
| - The award copies the agreed terms on purpose: F5 (orders) reads exactly what the buyer accepted,
|   even if the farmer edits or removes the crop listing later.
| - Nothing is ever hard-deleted, so every foreign key restricts deletion.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bulk_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('buyer_id')->constrained('users')->restrictOnDelete();
            $table->string('crop_name', 100);
            $table->decimal('quantity', 12, 3);           // the whole amount wanted, in unit_code
            $table->string('unit_code', 10);              // kg | tonne | piece (F1 units)
            $table->string('wanted_grade', 16)->nullable(); // sorted | mixed; null = any quality
            $table->decimal('target_price', 10, 2)->nullable(); // taka per unit; a guide, offers may be higher
            $table->string('public_area', 120);           // approximate delivery area, never a street address
            $table->string('delivery_method', 24);        // one F1 delivery code
            $table->date('needed_by');                    // Bangladesh calendar date; also the last day for offers
            $table->string('notes', 500)->nullable();
            $table->string('status', 12)->default('open'); // open | closed | awarded
            $table->timestamp('closed_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->char('submission_token', 36);
            $table->timestamps();

            $table->unique(['buyer_id', 'submission_token']);
            $table->index(['buyer_id', 'created_at', 'id'], 'bulk_requests_buyer_list_index');   // My requests
            $table->index(['status', 'needed_by', 'id'], 'bulk_requests_open_board_index');      // Open requests board
        });

        Schema::create('bids', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bulk_request_id')->constrained('bulk_requests')->restrictOnDelete();
            $table->foreignId('farmer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('crop_listing_id')->constrained('crop_listings')->restrictOnDelete();
            $table->unsignedInteger('listing_version');   // the listing's version when the offer was sent
            $table->string('offered_crop_name', 100);     // the listing's crop name at that moment
            $table->decimal('unit_price', 10, 2);         // taka per requested unit, for the whole quantity
            $table->date('available_on');                 // earliest supply date (Bangladesh calendar)
            $table->string('note', 500)->nullable();
            $table->char('submission_token', 36);
            $table->timestamps();

            $table->unique(['bulk_request_id', 'farmer_id']);   // one offer per farmer per request
            $table->unique(['farmer_id', 'submission_token']);
            $table->unique(['bulk_request_id', 'id']);          // target of the award's composite foreign key
            $table->index(['farmer_id', 'created_at', 'id'], 'bids_farmer_list_index'); // My offers
            $table->index(['bulk_request_id', 'unit_price', 'id'], 'bids_compare_index'); // buyer's comparison
        });

        Schema::create('bulk_request_awards', function (Blueprint $table) {
            // One award per request: the request id is the primary key, so a second award cannot exist.
            $table->foreignId('bulk_request_id')->primary()->constrained('bulk_requests')->restrictOnDelete();
            $table->unsignedBigInteger('bid_id')->unique();
            $table->string('crop_name', 100);             // from the offered lot
            $table->decimal('quantity', 12, 3);
            $table->string('unit_code', 10);
            $table->decimal('agreed_unit_price', 10, 2);
            $table->string('delivery_method', 24);
            $table->string('delivery_area', 120);
            $table->date('available_on');
            $table->timestamp('selected_at');

            // The selected bid must belong to the same request (not just any bid).
            $table->foreign(['bulk_request_id', 'bid_id'], 'bulk_request_awards_bid_fk')
                ->references(['bulk_request_id', 'id'])->on('bids')->restrictOnDelete();
        });

        // The same rules as the Form Requests, so a bug or a manual SQL edit cannot store impossible values.
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE bulk_requests
                ADD CONSTRAINT bulk_requests_unit_check CHECK (unit_code IN ('kg', 'tonne', 'piece')),
                ADD CONSTRAINT bulk_requests_quantity_check CHECK (quantity > 0 AND quantity <= 1000000),
                ADD CONSTRAINT bulk_requests_piece_check CHECK (unit_code <> 'piece' OR quantity = FLOOR(quantity)),
                ADD CONSTRAINT bulk_requests_grade_check CHECK (wanted_grade IS NULL OR wanted_grade IN ('sorted', 'mixed')),
                ADD CONSTRAINT bulk_requests_target_check CHECK (target_price IS NULL OR (target_price > 0 AND target_price <= 1000000)),
                ADD CONSTRAINT bulk_requests_delivery_check
                    CHECK (delivery_method IN ('pickup', 'buyer_arranged', 'farmer_arranged', 'third_party')),
                ADD CONSTRAINT bulk_requests_status_check CHECK (status IN ('open', 'closed', 'awarded')),
                ADD CONSTRAINT bulk_requests_closed_check CHECK (status <> 'closed' OR closed_at IS NOT NULL),
                ADD CONSTRAINT bulk_requests_version_check CHECK (version >= 1)");
            DB::statement('ALTER TABLE bids
                ADD CONSTRAINT bids_price_check CHECK (unit_price > 0 AND unit_price <= 1000000),
                ADD CONSTRAINT bids_listing_version_check CHECK (listing_version >= 1)');
            DB::statement("ALTER TABLE bulk_request_awards
                ADD CONSTRAINT bulk_request_awards_quantity_check CHECK (quantity > 0 AND quantity <= 1000000),
                ADD CONSTRAINT bulk_request_awards_unit_check CHECK (unit_code IN ('kg', 'tonne', 'piece')),
                ADD CONSTRAINT bulk_request_awards_price_check CHECK (agreed_unit_price > 0 AND agreed_unit_price <= 1000000),
                ADD CONSTRAINT bulk_request_awards_delivery_check
                    CHECK (delivery_method IN ('pickup', 'buyer_arranged', 'farmer_arranged', 'third_party'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bulk_request_awards');
        Schema::dropIfExists('bids');
        Schema::dropIfExists('bulk_requests');
    }
};
