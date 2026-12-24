<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('leave_types',function(Blueprint $t){$t->id();$t->foreignId('company_id')->constrained()->restrictOnDelete();$t->string('name',120);$t->string('code',40)->nullable();$t->boolean('paid')->default(true);$t->unsignedSmallInteger('default_days')->default(0);$t->string('color',20)->nullable();$t->string('status',20)->default('active');$t->timestamps();$t->index(['company_id','status']);$t->unique(['company_id','name']);});
        Schema::create('leave_requests',function(Blueprint $t){$t->id();$t->foreignId('company_id')->constrained()->restrictOnDelete();$t->foreignId('user_id')->constrained()->restrictOnDelete();$t->foreignId('leave_type_id')->nullable()->constrained('leave_types')->nullOnDelete();$t->date('start_date');$t->date('end_date');$t->decimal('days',5,1)->default(0);$t->text('reason')->nullable();$t->string('status',20)->default('pending');$t->unsignedBigInteger('reviewed_by')->nullable();$t->timestamp('reviewed_at')->nullable();$t->text('review_note')->nullable();$t->unsignedBigInteger('created_by')->nullable();$t->timestamps();$t->index(['company_id','user_id','status']);$t->index(['company_id','start_date']);});
    }
    public function down():void { throw new LogicException('Workforce records are irreversible. Use a reviewed forward migration.'); }
};
