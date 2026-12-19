<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_audit_logs', static function (Blueprint $table): void {
            $table->id();
            $table->string('actor_role', 32);
            $table->string('actor_fingerprint', 24);
            $table->string('action', 64);
            $table->string('target_type', 40);
            $table->string('target_id', 80)->nullable();
            $table->string('request_id', 64)->nullable();
            $table->text('metadata_json')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['action', 'created_at'], 'ix_admin_audit_action_created');
            $table->index(['target_type', 'target_id'], 'ix_admin_audit_target');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_audit_logs');
    }
};
