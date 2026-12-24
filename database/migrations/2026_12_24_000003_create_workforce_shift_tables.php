<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('shift_types',function(Blueprint $t){$t->id();$t->foreignId('company_id')->constrained()->restrictOnDelete();$t->string('name',120);$t->string('code',40)->nullable();$t->string('start_time',5)->nullable();$t->string('end_time',5)->nullable();$t->string('color',20)->nullable();$t->string('status',20)->default('active');$t->timestamps();$t->index(['company_id','status']);$t->unique(['company_id','name']);});
        Schema::create('shift_assignments',function(Blueprint $t){$t->id();$t->foreignId('company_id')->constrained()->restrictOnDelete();$t->foreignId('user_id')->constrained()->restrictOnDelete();$t->foreignId('shift_type_id')->nullable()->constrained('shift_types')->nullOnDelete();$t->date('work_date');$t->text('note')->nullable();$t->unsignedBigInteger('created_by')->nullable();$t->timestamps();$t->index(['company_id','work_date']);$t->index(['company_id','user_id','work_date']);});
    }
    public function down():void { throw new LogicException('Workforce records are irreversible. Use a reviewed forward migration.'); }
};
