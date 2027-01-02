<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('electronic_reporting_qualifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('electronic_report_id')->constrained()->restrictOnDelete();
            $table->foreignId('recorded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('operation_nature', 24);
            $table->string('recipient_tax_status', 24);
            $table->string('vat_exigibility', 24);
            $table->timestamps();
            $table->index(['organization_id', 'electronic_report_id', 'id'], 'report_qualification_history_index');
        });
    }

    public function down(): void
    {
        if (DB::table('electronic_reporting_qualifications')->exists()) {
            throw new LogicException('Les qualifications conservées doivent être sauvegardées et traitées avant toute suppression.');
        }
        Schema::dropIfExists('electronic_reporting_qualifications');
    }
};
