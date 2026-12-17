<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backup_records', function (Blueprint $table) {
            $table->id();
            $table->string('backup_uuid', 36)->unique();
            $table->string('backup_type', 16)->index(); // manual | scheduled | pre_restore
            $table->string('status', 32)->default('pending')->index(); // pending | processing | completed_verified | failed | verification_failed
            $table->string('filename', 255)->nullable();
            $table->string('disk_path', 500)->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->string('db_driver', 32)->nullable();
            $table->string('db_version', 64)->nullable();
            $table->string('archive_checksum', 64)->nullable();
            $table->json('manifest')->nullable();
            $table->string('verification_status', 32)->default('pending');
            $table->timestamp('verified_at')->nullable();
            $table->text('error_message')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('restore_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('backup_record_id')->nullable()->constrained('backup_records')->nullOnDelete();
            $table->foreignId('pre_restore_backup_id')->nullable()->constrained('backup_records')->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 32)->index(); // started | validated | completed | failed
            $table->json('verification_report')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        throw new LogicException('Restore an approved backup to reverse the backup migration.');
    }
};
