<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per marketplace upload template (Macy's, ...): the original .xlsx plus what was read out of it.
        if (! Schema::hasTable('export_templates')) {
            Schema::create('export_templates', function (Blueprint $table) {
                $table->id();
                $table->string('key', 80)->unique();
                $table->string('name', 150);
                $table->string('file_path', 500);
                $table->string('data_sheet', 120)->default('Data');
                $table->unsignedSmallInteger('first_row')->default(3);
                $table->longText('fields');      // [{code,label,col,description,example,axis,req{category:R|O|N},options[]}]
                $table->longText('categories');  // [category path, ...]
                $table->unsignedBigInteger('uploaded_by')->nullable();
                $table->timestamps();
            });
        }

        // Where each template column takes its value from (a master field, a fixed value, the SKU's category).
        if (! Schema::hasTable('export_template_mappings')) {
            Schema::create('export_template_mappings', function (Blueprint $table) {
                $table->id();
                $table->string('template_key', 80);
                $table->string('field_code', 191);
                $table->string('source', 80)->default('');
                $table->text('fixed_value')->nullable();
                $table->timestamps();
                $table->unique(['template_key', 'field_code'], 'export_map_unique');
            });
        }

        // Per SKU and template: the category chosen and the values typed in by hand (these win over the masters).
        if (! Schema::hasTable('export_sku_data')) {
            Schema::create('export_sku_data', function (Blueprint $table) {
                $table->id();
                $table->string('template_key', 80);
                $table->string('sku', 191);
                $table->string('category_code', 500)->nullable();
                $table->string('category_state', 20)->nullable(); // suggested | confirmed
                $table->longText('values')->nullable();            // {field_code: value}
                $table->timestamps();
                $table->unique(['template_key', 'sku'], 'export_sku_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('export_sku_data');
        Schema::dropIfExists('export_template_mappings');
        Schema::dropIfExists('export_templates');
    }
};
