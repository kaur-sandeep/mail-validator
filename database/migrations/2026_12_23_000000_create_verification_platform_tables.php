<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'credits')) {
            Schema::table('users', function (Blueprint $table) {
                $table->unsignedBigInteger('credits')->default(0);
            });
        }

        if (! Schema::hasColumn('users', 'is_admin')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('is_admin')->default(false);
            });
        }

        if (! Schema::hasTable('plans')) {
            Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->unsignedBigInteger('monthly_credits');
            $table->unsignedInteger('price_cents')->default(0);
            $table->string('currency', 3)->default('USD');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            });
        }

        if (! Schema::hasTable('subscriptions')) {
            Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->string('status')->default('active')->index();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->string('provider_reference')->nullable()->unique();
            $table->timestamps();
            });
        }

        if (! Schema::hasTable('email_lists')) {
            Schema::create('email_lists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('original_filename');
            $table->string('file_path');
            $table->string('file_type', 10);
            $table->json('original_columns');
            $table->unsignedInteger('email_column_index');
            $table->string('status')->default('pending')->index();
            $table->unsignedBigInteger('total_rows')->default(0);
            $table->unsignedBigInteger('processed_rows')->default(0);
            $table->unsignedBigInteger('duplicate_rows')->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('upload_expires_at')->nullable()->index();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('email_verifications')) {
            Schema::create('email_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('email_list_id')->nullable()->constrained('email_lists')->cascadeOnDelete();
            $table->unsignedBigInteger('source_row_number')->nullable();
            $table->string('email', 320);
            $table->string('syntax_status', 20)->default('not_checked');
            $table->string('domain_status', 20)->default('not_checked');
            $table->string('mx_status', 20)->default('not_checked');
            $table->string('smtp_status', 20)->default('not_checked');
            $table->string('spam_trap_status', 20)->default('unknown');
            $table->string('disposable_status', 20)->default('unknown');
            $table->string('role_status', 20)->default('unknown');
            $table->string('catch_all_status', 20)->default('unknown');
            $table->string('status', 20)->default('Unknown')->index();
            $table->text('remarks')->nullable();
            $table->json('source_data')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status', 'created_at']);
            $table->index(['email_list_id', 'status']);
            $table->index(['email_list_id', 'email']);
            $table->unique(['email_list_id', 'source_row_number']);
            });
        }

        if (! Schema::hasTable('verification_logs')) {
            Schema::create('verification_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_verification_id')->nullable()->constrained('email_verifications')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('stage')->index();
            $table->string('outcome', 40);
            $table->json('details')->nullable();
            $table->timestamps();
            });
        }

        if (! Schema::hasTable('verification_jobs')) {
            Schema::create('verification_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_list_id')->constrained()->cascadeOnDelete();
            $table->uuid('batch_uuid')->index();
            $table->unsignedBigInteger('first_row_number');
            $table->unsignedBigInteger('last_row_number');
            $table->string('status')->default('queued')->index();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('failure_reason')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->unique(['email_list_id', 'first_row_number', 'last_row_number']);
            });
        }

        if (! Schema::hasTable('api_keys')) {
            Schema::create('api_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('key_prefix', 16);
            $table->string('key_hash', 64)->unique();
            $table->json('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable()->index();
            $table->timestamps();
            });
        }

        if (! Schema::hasTable('api_usage_logs')) {
            Schema::create('api_usage_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_key_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('idempotency_key', 80);
            $table->string('endpoint');
            $table->string('http_method', 10);
            $table->unsignedSmallInteger('status_code');
            $table->unsignedInteger('request_count')->default(1);
            $table->unsignedBigInteger('response_id')->nullable();
            $table->json('details')->nullable();
            $table->timestamps();
            $table->unique(['api_key_id', 'idempotency_key']);
            $table->index(['user_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('credit_transactions')) {
            Schema::create('credit_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('email_verification_id')->nullable()->constrained('email_verifications')->nullOnDelete();
            $table->foreignId('email_list_id')->nullable()->constrained('email_lists')->nullOnDelete();
            $table->foreignId('admin_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('idempotency_key')->unique();
            $table->bigInteger('amount');
            $table->unsignedBigInteger('balance_after');
            $table->string('reason');
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('email_list_insights')) {
            Schema::create('email_list_insights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_list_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('total_emails')->default(0);
            $table->decimal('clean_percentage', 5, 2)->default(0);
            $table->decimal('invalid_percentage', 5, 2)->default(0);
            $table->decimal('risk_percentage', 5, 2)->default(0);
            $table->decimal('disposable_percentage', 5, 2)->default(0);
            $table->decimal('role_percentage', 5, 2)->default(0);
            $table->decimal('catch_all_percentage', 5, 2)->default(0);
            $table->decimal('estimated_bounce_exposure', 5, 2)->default(0);
            $table->string('campaign_readiness', 30)->default('insufficient_data');
            $table->json('recommended_actions')->nullable();
            $table->timestamp('computed_at')->nullable();
            $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('email_list_insights');
        Schema::dropIfExists('credit_transactions');
        Schema::dropIfExists('api_usage_logs');
        Schema::dropIfExists('api_keys');
        Schema::dropIfExists('verification_jobs');
        Schema::dropIfExists('verification_logs');
        Schema::dropIfExists('email_verifications');
        Schema::dropIfExists('email_lists');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plans');

        $columns = array_filter(['credits', 'is_admin'], static fn (string $column): bool => Schema::hasColumn('users', $column));
        if ($columns !== []) {
            Schema::table('users', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
    }
};