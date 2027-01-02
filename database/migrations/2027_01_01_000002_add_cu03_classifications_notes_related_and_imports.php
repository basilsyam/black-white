<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('classification_groups')) {
            Schema::create('classification_groups', function (Blueprint $table) {
                $table->id();
                $table->string('code', 64)->unique();
                $table->string('name_ar', 120);
                $table->string('name_en', 120);
                $table->string('name_he', 120);
                $table->json('aliases')->nullable();
                $table->integer('sort_order')->default(0);
                $table->boolean('is_visible')->default(true)->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('classification_values')) {
            Schema::create('classification_values', function (Blueprint $table) {
                $table->id();
                $table->foreignId('group_id')->constrained('classification_groups')->cascadeOnDelete();
                $table->foreignId('parent_id')->nullable()->constrained('classification_values')->nullOnDelete();
                $table->string('code', 80);
                $table->string('name_ar', 120);
                $table->string('name_en', 120);
                $table->string('name_he', 120);
                $table->json('aliases')->nullable();
                $table->integer('sort_order')->default(0);
                $table->boolean('is_visible')->default(true)->index();
                $table->timestamps();

                $table->unique(['group_id', 'code'], 'class_val_group_code_unique');
            });
        }

        if (! Schema::hasTable('product_classification_value')) {
            Schema::create('product_classification_value', function (Blueprint $table) {
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->foreignId('classification_value_id')->constrained('classification_values')->cascadeOnDelete();
                $table->integer('sort_order')->default(0);

                $table->primary(['product_id', 'classification_value_id'], 'prod_class_val_pk');
            });
        }

        if (! Schema::hasTable('product_related_products')) {
            Schema::create('product_related_products', function (Blueprint $table) {
                $table->id();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->foreignId('related_product_id')->constrained('products')->cascadeOnDelete();
                $table->integer('sort_order')->default(0);
                $table->timestamps();

                $table->unique(['product_id', 'related_product_id'], 'prod_related_pair_unique');
            });
        }

        if (! Schema::hasTable('product_import_operations')) {
            Schema::create('product_import_operations', function (Blueprint $table) {
                $table->id();
                $table->uuid('operation_uuid')->unique();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('original_filename', 255);
                $table->string('storage_path', 500)->nullable();
                $table->string('template_version', 32)->default('cu03-v1');
                $table->string('mode', 32)->default('standard');
                $table->string('status', 32)->default('draft')->index();
                $table->unsignedInteger('total_rows')->default(0);
                $table->unsignedInteger('valid_rows')->default(0);
                $table->unsignedInteger('invalid_rows')->default(0);
                $table->unsignedInteger('approved_rows')->default(0);
                $table->json('summary')->nullable();
                $table->boolean('reimport_confirmed')->default(false);
                $table->unsignedInteger('version')->default(1);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('product_import_rows')) {
            Schema::create('product_import_rows', function (Blueprint $table) {
                $table->id();
                $table->foreignId('operation_id')->constrained('product_import_operations')->cascadeOnDelete();
                $table->unsignedInteger('row_number');
                $table->string('group_code', 80)->nullable()->index();
                $table->string('sku', 80)->nullable()->index();
                $table->string('barcode', 100)->nullable()->index();
                $table->string('action', 24)->default('create');
                $table->string('status', 24)->default('invalid')->index();
                $table->json('original_values')->nullable();
                $table->json('database_values')->nullable();
                $table->json('proposed_values')->nullable();
                $table->json('corrected_values')->nullable();
                $table->json('errors')->nullable();
                $table->json('warnings')->nullable();
                $table->boolean('is_corrected')->default(false);
                $table->foreignId('approved_product_id')->nullable()->constrained('products')->nullOnDelete();
                $table->foreignId('approved_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->text('error_message')->nullable();
                $table->timestamps();

                $table->unique(['operation_id', 'row_number'], 'pir_op_row_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_import_rows');
        Schema::dropIfExists('product_import_operations');
        Schema::dropIfExists('product_related_products');
        Schema::dropIfExists('product_classification_value');
        Schema::dropIfExists('classification_values');
        Schema::dropIfExists('classification_groups');
    }
};
