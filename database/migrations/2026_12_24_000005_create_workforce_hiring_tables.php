<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('hiring_workflows',function(Blueprint $t){$t->id();$t->foreignId('company_id')->constrained()->restrictOnDelete();$t->string('reference',20)->nullable();$t->string('candidate_name',160);$t->string('hire_type',40)->default('driver');$t->unsignedTinyInteger('stage')->default(1);$t->string('status',20)->default('in_progress');$t->json('payload')->nullable();$t->unsignedBigInteger('created_by')->nullable();$t->timestamps();$t->unique(['company_id','reference']);$t->index(['company_id','status']);});
        Schema::create('hiring_events',function(Blueprint $t){$t->id();$t->foreignId('company_id')->constrained()->restrictOnDelete();$t->foreignId('hiring_workflow_id')->constrained('hiring_workflows')->cascadeOnDelete();$t->unsignedTinyInteger('stage')->default(1);$t->string('action',40);$t->unsignedBigInteger('actor_id')->nullable();$t->text('message')->nullable();$t->timestamps();$t->index('hiring_workflow_id');});
        Schema::create('offboarding_cases',function(Blueprint $t){$t->id();$t->foreignId('company_id')->constrained()->restrictOnDelete();$t->foreignId('user_id')->constrained()->restrictOnDelete();$t->string('departure_type',40)->default('resignation');$t->text('reason')->nullable();$t->date('notice_date')->nullable();$t->date('last_day')->nullable();$t->unsignedTinyInteger('stage')->default(1);$t->string('status',20)->default('in_progress');$t->json('checklist')->nullable();$t->unsignedBigInteger('created_by')->nullable();$t->timestamps();$t->index(['company_id','status']);$t->index(['company_id','user_id']);});
    }
    public function down():void { throw new LogicException('Workforce records are irreversible. Use a reviewed forward migration.'); }
};
