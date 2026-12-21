<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Keep an index for the owner foreign key before releasing the old unique index.
        if (!Schema::hasIndex('companies', 'companies_owner_user_id_index')) {
            Schema::table('companies', fn (Blueprint $table) => $table->index('owner_user_id'));
        }
        if (Schema::hasIndex('companies', 'companies_owner_user_id_unique', 'unique')) {
            Schema::table('companies', fn (Blueprint $table) => $table->dropUnique('companies_owner_user_id_unique'));
        }
    }

    public function down(): void
    {
        if (DB::table('companies')->groupBy('owner_user_id')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Cannot restore the owner constraint while one owner has multiple companies.');
        }
        Schema::table('companies', fn (Blueprint $table) => $table->unique('owner_user_id'));
        Schema::table('companies', fn (Blueprint $table) => $table->dropIndex('companies_owner_user_id_index'));
    }
};
