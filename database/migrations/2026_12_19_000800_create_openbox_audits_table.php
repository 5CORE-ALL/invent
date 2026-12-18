<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Post-action audit reports for the OB Warehouse page. Append-only: a new audit is always a new row,
     * previous reports are never updated or deleted.
     */
    public function up(): void
    {
        if (Schema::hasTable('openbox_audits')) {
            return;
        }

        Schema::create('openbox_audits', function (Blueprint $table) {
            $table->id();
            $table->string('submission_token', 64)->unique();   // blocks duplicate submissions (double click / retry)
            $table->string('sku')->index();                      // listing the audit is about
            $table->string('source', 20)->nullable();            // openbox | inventory | incoming
            $table->unsignedBigInteger('row_id')->nullable();    // row id inside that source table
            $table->unsignedBigInteger('auditor_id')->nullable();
            $table->string('auditor_name');
            $table->json('items');                               // [{no, question, answer, custom}] snapshot of the full checklist
            $table->unsignedSmallInteger('yes_count')->default(0);
            $table->unsignedSmallInteger('no_count')->default(0);
            $table->text('remarks')->nullable();
            $table->timestamp('audited_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('openbox_audits');
    }
};
