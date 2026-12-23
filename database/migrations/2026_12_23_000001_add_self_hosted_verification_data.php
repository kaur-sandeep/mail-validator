<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('email_verifications', 'suppression_status')) {
            Schema::table('email_verifications', function (Blueprint $table) {
                $table->string('suppression_status', 20)->default('unknown')->after('spam_trap_status');
            });
        }

        if (! Schema::hasTable('verification_evidence')) {
            Schema::create('verification_evidence', function (Blueprint $table) {
                $table->id();
                $table->foreignId('email_verification_id')->constrained()->cascadeOnDelete();
                $table->string('layer', 32);
                $table->string('source', 120);
                $table->string('status', 32);
                $table->unsignedSmallInteger('response_code')->nullable();
                $table->text('response_message')->nullable();
                $table->timestamp('verified_at')->nullable();
                $table->json('error_details')->nullable();
                $table->boolean('is_conclusive')->default(false);
                $table->json('metadata')->nullable();
                $table->timestamps();
                $table->unique(['email_verification_id', 'layer']);
                $table->index(['layer', 'status', 'verified_at']);
            });
        }

        if (! Schema::hasTable('suppression_entries')) {
            Schema::create('suppression_entries', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
                $table->string('normalized_email', 320)->nullable();
                $table->string('email_hash', 64);
                $table->string('reason', 32);
                $table->string('source', 120)->default('user');
                $table->string('license', 80)->nullable();
                $table->string('dataset_key', 80)->nullable();
                $table->string('entry_key', 64)->unique();
                $table->timestamp('suppressed_at')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'email_hash']);
                $table->index(['reason', 'email_hash']);
                $table->index('dataset_key');
            });
        }

        if (! Schema::hasTable('disposable_email_domains')) {
            Schema::create('disposable_email_domains', function (Blueprint $table) {
                $table->id();
                $table->string('domain', 253)->unique();
                $table->string('dataset_key', 80);
                $table->timestamp('dataset_updated_at')->nullable();
                $table->timestamps();
                $table->index(['dataset_key', 'domain']);
            });
        }

        if (! Schema::hasTable('verification_datasets')) {
            Schema::create('verification_datasets', function (Blueprint $table) {
                $table->id();
                $table->string('dataset_key', 80)->unique();
                $table->string('source_url', 500)->nullable();
                $table->string('license', 80);
                $table->string('checksum', 64)->nullable();
                $table->unsignedBigInteger('record_count')->default(0);
                $table->timestamp('updated_at_source')->nullable();
                $table->timestamp('imported_at')->nullable();
                $table->json('details')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('verification_datasets');
        Schema::dropIfExists('disposable_email_domains');
        Schema::dropIfExists('suppression_entries');
        Schema::dropIfExists('verification_evidence');

        if (Schema::hasColumn('email_verifications', 'suppression_status')) {
            Schema::table('email_verifications', function (Blueprint $table) {
                $table->dropColumn('suppression_status');
            });
        }
    }
};