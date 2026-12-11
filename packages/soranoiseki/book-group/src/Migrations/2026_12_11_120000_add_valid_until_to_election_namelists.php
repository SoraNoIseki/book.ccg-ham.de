<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A name list can only be changed up to and including this day. Null (lists created before this
 * column existed) means no end has been set yet; editing such a list requires setting one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('election_namelists', function (Blueprint $table) {
            $table->date('valid_until')->nullable()->after('candidates');
        });
    }

    public function down(): void
    {
        Schema::table('election_namelists', function (Blueprint $table) {
            $table->dropColumn('valid_until');
        });
    }
};
