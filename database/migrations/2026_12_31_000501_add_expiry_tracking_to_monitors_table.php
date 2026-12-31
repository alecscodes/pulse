<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('monitors', function (Blueprint $table) {
            $table->string('domain_name')->nullable()->after('check_interval');
            $table->string('domain_status', 20)->nullable()->after('domain_name');
            $table->string('domain_source', 10)->nullable()->after('domain_status');
            $table->date('domain_manual_expires_at')->nullable()->after('domain_expires_at');
            $table->smallInteger('domain_notified_threshold')->nullable()->after('domain_last_checked_at');

            $table->string('ssl_status', 20)->nullable()->after('domain_notified_threshold');
            $table->string('ssl_issuer')->nullable()->after('ssl_status');
            $table->dateTime('ssl_valid_from')->nullable()->after('ssl_issuer');
            $table->dateTime('ssl_expires_at')->nullable()->after('ssl_valid_from');
            $table->text('ssl_error_message')->nullable()->after('ssl_expires_at');
            $table->timestamp('ssl_last_checked_at')->nullable()->after('ssl_error_message');
            $table->smallInteger('ssl_notified_threshold')->nullable()->after('ssl_last_checked_at');

            $table->index('ssl_expires_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('monitors', function (Blueprint $table) {
            $table->dropIndex(['ssl_expires_at']);
            $table->dropColumn([
                'domain_name',
                'domain_status',
                'domain_source',
                'domain_manual_expires_at',
                'domain_notified_threshold',
                'ssl_status',
                'ssl_issuer',
                'ssl_valid_from',
                'ssl_expires_at',
                'ssl_error_message',
                'ssl_last_checked_at',
                'ssl_notified_threshold',
            ]);
        });
    }
};
