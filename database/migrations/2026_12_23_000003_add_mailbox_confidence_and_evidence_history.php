<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('email_verifications', 'mailbox_confidence')) {
            Schema::table('email_verifications', function (Blueprint $table) {
                $table->string('mailbox_confidence', 20)->default('unconfirmed')->after('smtp_status');
            });
        }

        if (! Schema::hasIndex('verification_evidence', 'verification_evidence_email_verification_id_index')) {
            Schema::table('verification_evidence', function (Blueprint $table) {
                $table->index('email_verification_id', 'verification_evidence_email_verification_id_index');
            });
        }

        if (Schema::hasIndex('verification_evidence', ['email_verification_id', 'layer'], 'unique')) {
            Schema::table('verification_evidence', function (Blueprint $table) {
                $table->dropUnique(['email_verification_id', 'layer']);
            });
        }

        if (! Schema::hasColumn('verification_evidence', 'run_uuid')) {
            Schema::table('verification_evidence', function (Blueprint $table) {
                $table->uuid('run_uuid')->nullable()->after('layer');
            });
        }

        if (! Schema::hasIndex('verification_evidence', ['email_verification_id', 'run_uuid'])) {
            Schema::table('verification_evidence', function (Blueprint $table) {
                $table->index(['email_verification_id', 'run_uuid']);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('email_verifications', 'mailbox_confidence')) {
            Schema::table('email_verifications', function (Blueprint $table) {
                $table->dropColumn('mailbox_confidence');
            });
        }

        if (Schema::hasColumn('verification_evidence', 'run_uuid')) {
            Schema::table('verification_evidence', function (Blueprint $table) {
                $table->dropIndex(['email_verification_id', 'run_uuid']);
                $table->dropColumn('run_uuid');
            });
        }
    }
};