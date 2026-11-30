<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customer Care in-app inbox (/customer-care/inbox).
 *
 *  - cc_inbox_threads: one row per conversation that is waiting for a reply on a
 *    marketplace (eBay accounts + Mirakl channels). Refreshed by the same job that
 *    computes the "Messages Pending" count so the count and the list always agree.
 *  - cc_inbox_replies: audit log of every reply sent from the app.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cc_inbox_threads')) {
            Schema::create('cc_inbox_threads', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('channel_id');
                $table->string('marketplace', 32);          // ebay | ebay2 | ebay3 | bestbuy | macy | purchasingpower
                $table->string('thread_key', 191);          // Mirakl thread id, or "buyer|itemId" for eBay
                $table->string('status', 16)->default('open'); // open | replied | closed
                $table->string('customer_name', 191)->nullable();
                $table->string('customer_ref', 191)->nullable();
                $table->string('subject', 500)->nullable();
                $table->string('entity_ref', 191)->nullable();   // order id / item id
                $table->string('entity_label', 500)->nullable(); // item title / order label
                $table->string('topic', 191)->nullable();
                $table->text('preview')->nullable();
                $table->timestamp('waiting_since')->nullable();
                $table->timestamp('last_message_at')->nullable();
                $table->json('meta')->nullable();            // ids needed to reply (parent message id, item id ...)
                $table->timestamp('last_seen_at')->nullable();
                $table->timestamp('replied_at')->nullable();
                $table->unsignedBigInteger('replied_by_user_id')->nullable();
                $table->string('replied_by_name', 191)->nullable();
                $table->timestamps();

                $table->unique(['channel_id', 'thread_key']);
                $table->index(['status', 'channel_id']);
            });
        }

        if (! Schema::hasTable('cc_inbox_replies')) {
            Schema::create('cc_inbox_replies', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('thread_id');
                $table->unsignedBigInteger('channel_id');
                $table->string('marketplace', 32);
                $table->string('thread_key', 191);
                $table->text('body');
                $table->string('status', 16);               // sent | failed
                $table->text('response_note')->nullable();   // marketplace message id or error
                $table->unsignedBigInteger('sent_by_user_id')->nullable();
                $table->string('sent_by_name', 191)->nullable();
                $table->timestamps();

                $table->index('thread_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cc_inbox_replies');
        Schema::dropIfExists('cc_inbox_threads');
    }
};
