<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('time_entries',function(Blueprint $t){$t->id();$t->foreignId('company_id')->constrained()->restrictOnDelete();$t->foreignId('user_id')->constrained()->restrictOnDelete();$t->date('work_date');$t->string('started_at',5)->nullable();$t->string('ended_at',5)->nullable();$t->unsignedSmallInteger('break_minutes')->default(0);$t->decimal('hours',6,2)->default(0);$t->foreignId('vehicle_id')->nullable()->constrained()->nullOnDelete();$t->unsignedInteger('km')->nullable();$t->string('status',20)->default('draft');$t->text('note')->nullable();$t->unsignedBigInteger('created_by')->nullable();$t->timestamps();$t->index(['company_id','user_id','work_date']);$t->index(['company_id','work_date']);});
    }
    public function down():void { throw new LogicException('Workforce records are irreversible. Use a reviewed forward migration.'); }
};
