<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vote counter ("选举计票"), replaces the old Excel workbook "Election 2026.xlsm".
 * Name lists and saved results are one row each; their content is stored as JSON to keep them small.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('election_namelists', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->json('candidates');                              // [{code, name}, ...]
            $table->unsignedBigInteger('updated_by')->nullable();     // users.id
            $table->timestamps();
        });

        // A saved result is read-only: there is no update route for it.
        Schema::create('election_results', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->date('held_on');
            $table->foreignId('namelist_id')->nullable()->constrained('election_namelists')->nullOnDelete();
            $table->unsignedInteger('ballots');
            $table->unsignedInteger('total_votes');
            $table->json('data');                                     // candidates with votes, settings, vote log
            $table->unsignedBigInteger('created_by')->nullable();     // users.id
            $table->timestamps();

            $table->index('held_on');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('election_results');
        Schema::dropIfExists('election_namelists');
    }
};
