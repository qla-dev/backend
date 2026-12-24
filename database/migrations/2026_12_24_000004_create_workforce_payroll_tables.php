<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('payroll_runs',function(Blueprint $t){$t->id();$t->foreignId('company_id')->constrained()->restrictOnDelete();$t->string('period',7);$t->string('label',120)->nullable();$t->string('status',20)->default('draft');$t->json('totals')->nullable();$t->unsignedBigInteger('executed_by')->nullable();$t->timestamp('executed_at')->nullable();$t->unsignedBigInteger('created_by')->nullable();$t->timestamps();$t->unique(['company_id','period']);$t->index(['company_id','status']);});
        Schema::create('payroll_items',function(Blueprint $t){$t->id();$t->foreignId('company_id')->constrained()->restrictOnDelete();$t->foreignId('payroll_run_id')->constrained('payroll_runs')->cascadeOnDelete();$t->foreignId('user_id')->constrained()->restrictOnDelete();$t->decimal('gross',12,2)->default(0);$t->decimal('deductions',12,2)->default(0);$t->decimal('net',12,2)->default(0);$t->json('wages')->nullable();$t->text('note')->nullable();$t->timestamps();$t->unique(['payroll_run_id','user_id']);$t->index('company_id');});
    }
    public function down():void { throw new LogicException('Workforce records are irreversible. Use a reviewed forward migration.'); }
};
