<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * is_internal and is_visible_to_participant used to be independent toggles, so a
 * field could be shown to the mentee while the mentor saw it labelled «interno».
 * Visibility to the mentee is the real rule (it is what the portal applies), so
 * is_internal becomes its inverse; CustomField keeps them in sync from now on.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('custom_fields')->update([
            'is_internal' => DB::raw('NOT is_visible_to_participant'),
        ]);
    }

    public function down(): void
    {
        // Data fix only; the previous (contradictory) values are not recoverable.
    }
};
