<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('email_list_insights', 'unknown_percentage')) {
            Schema::table('email_list_insights', function (Blueprint $table) {
                $table->decimal('unknown_percentage', 5, 2)->default(0);
            });
        }

        if (! Schema::hasColumn('email_list_insights', 'estimated_list_risk')) {
            Schema::table('email_list_insights', function (Blueprint $table) {
                $table->decimal('estimated_list_risk', 5, 2)->default(0);
            });
        }
    }

    public function down(): void
    {
        $columns = array_filter(
            ['unknown_percentage', 'estimated_list_risk'],
            static fn (string $column): bool => Schema::hasColumn('email_list_insights', $column),
        );
        if ($columns !== []) {
            Schema::table('email_list_insights', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
    }
};