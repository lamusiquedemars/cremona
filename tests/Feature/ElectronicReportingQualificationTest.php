<?php

namespace Tests\Feature;

use App\Models\ElectronicReport;
use App\Models\Organization;
use App\Models\User;
use App\Services\ElectronicReportingQualificationRecorder;
use App\Tenancy\OrganizationContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ElectronicReportingQualificationTest extends TestCase
{
    public function test_qualifications_are_append_only_scoped_and_do_not_change_evidence(): void
    {
        config(['database.default' => 'qualification_memory', 'database.connections.qualification_memory' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false,
        ]]);
        DB::purge('qualification_memory');
        Schema::create('organization_modules', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->string('module');
            $table->boolean('enabled');
        });
        Schema::create('organization_user', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('user_id');
            $table->string('role');
            $table->json('permissions')->nullable();
        });
        (require database_path('migrations/2026_10_31_180000_create_electronic_reports_table.php'))->up();
        (require database_path('migrations/2027_01_02_120000_create_electronic_reporting_qualifications_table.php'))->up();
        DB::table('organization_modules')->insert([['organization_id' => 1, 'module' => 'invoicing', 'enabled' => true], ['organization_id' => 2, 'module' => 'invoicing', 'enabled' => true]]);
        DB::table('organization_user')->insert([
            ['organization_id' => 1, 'user_id' => 9, 'role' => 'collaborator'],
            ['organization_id' => 1, 'user_id' => 10, 'role' => 'viewer'],
        ]);

        $organization = new Organization;
        $organization->forceFill(['id' => 1]);
        $other = new Organization;
        $other->forceFill(['id' => 2]);
        $actor = new User;
        $actor->forceFill(['id' => 9, 'email' => 'test@example.test', 'status' => 'active', 'is_platform_admin' => false]);
        $reader = new User;
        $reader->forceFill(['id' => 10, 'email' => 'reader@example.test', 'status' => 'active', 'is_platform_admin' => false]);

        app(OrganizationContext::class)->run($organization, function () use ($actor, $reader, $other): void {
            $report = ElectronicReport::query()->create(['invoice_id' => 1, 'source_type' => 'invoice', 'source_id' => 1, 'kind' => 'transaction', 'scope' => 'b2c', 'status' => 'needs_completion', 'occurred_on' => '2027-01-02', 'amount' => 100, 'currency' => 'EUR', 'payload' => ['proof' => 'keep']]);
            $before = $report->fresh()->getAttributes();
            $recorder = app(ElectronicReportingQualificationRecorder::class);
            $data = ['operation_nature' => 'goods', 'recipient_tax_status' => 'non_taxable', 'vat_exigibility' => 'unknown'];
            $first = $recorder->record($report, $actor, $data);
            $second = $recorder->record($report, $actor, array_merge($data, ['operation_nature' => 'mixed']));

            $this->assertSame(9, $first->recorded_by_user_id);
            $this->assertNotSame($first->id, $second->id);
            $this->assertSame(['mixed', 'goods'], $report->qualifications()->pluck('operation_nature')->all());
            $this->assertSame($before, $report->fresh()->getAttributes());

            try {
                (require database_path('migrations/2027_01_02_120000_create_electronic_reporting_qualifications_table.php'))->down();
                $this->fail('A populated qualification history must not be dropped.');
            } catch (\LogicException $exception) {
                $this->assertStringContainsString('sauvegardées', $exception->getMessage());
            }

            try {
                $first->update(['operation_nature' => 'services']);
                $this->fail('Existing declarations must be immutable.');
            } catch (\LogicException $exception) {
                $this->assertStringContainsString('modifiée', $exception->getMessage());
            }
            try {
                $first->delete();
                $this->fail('Existing declarations must not be deleted.');
            } catch (\LogicException $exception) {
                $this->assertStringContainsString('supprimée', $exception->getMessage());
            }
            try {
                $recorder->record($report, $actor, array_merge($data, ['operation_nature' => 'invalid']));
                $this->fail('Unrecognised answers must be rejected.');
            } catch (ValidationException) {
                $this->assertSame(2, $report->qualifications()->count());
            }
            try {
                $recorder->record($report, $reader, $data);
                $this->fail('A user without management access must be denied.');
            } catch (AuthorizationException) {
                $this->assertSame(2, $report->qualifications()->count());
            }
            app(OrganizationContext::class)->run($other, function () use ($recorder, $report, $actor, $data): void {
                try {
                    $recorder->record($report, $actor, $data);
                    $this->fail('A different organization must not write to this report.');
                } catch (AuthorizationException) {
                    $this->assertSame(0, $report->qualifications()->count());
                }
            });
        });
    }
}
