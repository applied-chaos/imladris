<?php

declare(strict_types=1);

use App\Records\RecordColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per decision; the claim's own review_state is the current answer, this keeps who decided and why.
        Schema::create('claim_reviews', function (Blueprint $table): void {
            RecordColumns::add($table, markings: false);
            $table->foreignUuid('incident_id')->constrained('incidents');
            $table->string('claim_type');
            $table->uuid('claim_id');
            $table->string('state');
            $table->text('reason')->default('');

            $table->index(['claim_type', 'claim_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('claim_reviews');
    }
};
