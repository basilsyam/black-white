<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('username', 40)->nullable()->unique();
            $table->string('phone', 16)->nullable();
            $table->string('account_type', 16)->default('legacy')->index();
            $table->unsignedTinyInteger('owner_slot')->nullable()
                ->virtualAs("CASE WHEN account_type = 'owner' THEN 1 ELSE NULL END")->unique();
            $table->boolean('active')->default(true);
            $table->string('merchant_status', 12)->nullable();
            $table->foreignId('decision_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decision_at')->nullable();
            $table->json('permissions')->nullable();
            $table->unsignedInteger('permission_version')->default(0);
            $table->unsignedInteger('session_version')->default(0);
        });

        Schema::create('account_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('target_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 40);
            $table->json('changes');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        // An automated rollback would erase account and audit history.
        throw new LogicException('Restore an approved backup to reverse the account migration.');
    }
};
