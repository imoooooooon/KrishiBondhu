<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| F8: link a calf to its recorded mother and father in the same herd. Spec: docs/features/F8-parentage-and-family-tree.md §12.
|
| Each parent slot has exactly one current representation (spec §7):
|   linked   -> mother_id / father_id points at another animal of the same farmer, the *_details text is NULL
|   external -> the *_id is NULL, mother_details / father_details hold the farmer's text (a name, a tag, a semen ID)
|   unknown  -> both NULL
| Existing F6 text is kept exactly as it is and becomes an "external reference". Nothing is guessed from names or tags.
|
| Two self-referencing keys are enough: grandparents and calves are found by following these links, so no
| separate tree table is stored. Same herd, sex, birth order and "no loops" span several rows, so
| App\Services\LineageService checks them inside one transaction under a per-herd lock.
| restrictOnDelete: an animal that is somebody's parent cannot be hard-deleted by accident (F6 only archives).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cattle', function (Blueprint $table) {
            $table->foreignId('mother_id')->nullable()->after('mother_details')->constrained('cattle')->restrictOnDelete();
            $table->foreignId('father_id')->nullable()->after('father_details')->constrained('cattle')->restrictOnDelete();
            // The foreign keys create an index on each column, used to find an animal's calves.
        });
    }

    public function down(): void
    {
        Schema::table('cattle', function (Blueprint $table) {
            $table->dropConstrainedForeignId('father_id');
            $table->dropConstrainedForeignId('mother_id');
        });
    }
};
