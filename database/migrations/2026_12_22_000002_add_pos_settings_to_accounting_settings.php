<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounting_settings', function (Blueprint $t): void {
            // Smart POS can be toggled on/off per company; existing rows default to enabled.
            $t->boolean('pos_enabled')->default(true)->after('invoice_prefix');
            // Null means "fall back to base_currency" for Smart POS display/receipts.
            $t->char('pos_currency', 3)->nullable()->after('pos_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('accounting_settings', function (Blueprint $t): void {
            $t->dropColumn(['pos_enabled', 'pos_currency']);
        });
    }
};
