<?php

namespace App\SocialMedia\Studio;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Social Studio tables are created on first use, so a deploy is just `git pull` + `optimize:clear`
 * (no `php artisan migrate` needed).
 */
class StudioSchema
{
    private static bool $checked = false;

    public static function ensure(): void
    {
        if (self::$checked) {
            return;
        }

        if (! Schema::hasTable('social_studio_posts')) {
            Schema::create('social_studio_posts', function (Blueprint $table) {
                $table->id();
                $table->text('caption')->nullable();
                $table->text('link')->nullable();
                $table->json('media')->nullable();
                $table->json('overrides')->nullable();
                $table->string('status', 24)->default('draft')->index();
                $table->timestamp('scheduled_at')->nullable()->index();
                $table->timestamp('published_at')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->string('created_by_name', 120)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('social_studio_post_targets')) {
            Schema::create('social_studio_post_targets', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('post_id')->index();
                $table->unsignedBigInteger('account_id')->index();
                $table->string('platform', 32);
                $table->string('status', 24)->default('pending');
                $table->string('external_id')->nullable();
                $table->text('permalink')->nullable();
                $table->text('error')->nullable();
                $table->timestamp('published_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('social_studio_comments')) {
            Schema::create('social_studio_comments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('account_id');
                $table->string('platform', 32);
                $table->string('external_id', 191);
                $table->string('external_post_id', 191)->nullable();
                $table->string('parent_external_id', 191)->nullable();
                $table->string('author_name')->nullable();
                $table->string('author_id', 191)->nullable();
                $table->text('author_avatar')->nullable();
                $table->text('body')->nullable();
                $table->unsignedInteger('like_count')->default(0);
                $table->text('post_excerpt')->nullable();
                $table->text('post_url')->nullable();
                $table->boolean('is_mine')->default(false);
                $table->boolean('is_hidden')->default(false);
                $table->string('status', 24)->default('open')->index();
                $table->text('reply_text')->nullable();
                $table->timestamp('replied_at')->nullable();
                $table->string('replied_by', 120)->nullable();
                $table->timestamp('commented_at')->nullable()->index();
                $table->timestamps();
                $table->unique(['account_id', 'external_id'], 'ss_comments_account_external_unique');
            });
        }

        self::$checked = true;
    }
}
