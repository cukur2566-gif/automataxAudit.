<?php

namespace Tests\Feature\Audit;

use App\Models\TinApplication;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Throwable;

class SubmissionConsistencyValidationTest extends AuditValidationTestCase
{
    public function test_app_009_controlled_storage_write_failure_leaves_submitted_row(): void
    {
        Storage::fake('public');
        [$user] = $this->taxpayer();
        $fakeDisk = Storage::disk('public');
        $failingDisk = Mockery::mock($fakeDisk)->makePartial();
        $failingDisk->shouldReceive('putFileAs')->once()->andThrow(new RuntimeException('Synthetic disk write failure'));
        app('filesystem')->set('public', $failingDisk);
        $before = TinApplication::where('user_id', $user->id)->count();
        $exception = null;
        $this->withoutExceptionHandling();
        try {
            $this->actingAs($user)->post(route('taxpayer.tin-applications.store'), $this->validApplicationPayload());
        } catch (RuntimeException $thrown) {
            $exception = get_class($thrown).': '.$thrown->getMessage();
        }
        $this->withExceptionHandling();
        $rows = TinApplication::where('user_id', $user->id)->get();
        $after = $rows->count();
        $diskFiles = Storage::disk('public')->allFiles();

        $this->auditRecord('APP-009-storage-failure.json', [
            'finding_id' => 'APP-009', 'test' => __METHOD__,
            'fixture' => 'Synthetic valid upload request with a controlled fake-disk adapter throwing on its first write.',
            'expected' => 'Failed storage persistence should not leave a row advertised as submitted, or should be compensated.',
            'actual' => ['exception' => $exception, 'count_before' => $before, 'count_after' => $after, 'rows' => $rows->map(fn (TinApplication $row) => $row->only(['id', 'status', 'application_number', 'photo_path', 'bank_statement_path', 'utility_bill_path']))->all(), 'fake_disk_files' => $diskFiles],
            'assertions' => ['Controlled write failure occurs before a document path is persisted.', 'Application row remains with submitted status.', 'No files were written to fake storage.'],
            'classification' => 'Runtime failure injection; the controlled adapter represents a storage write exception at the real write boundary.',
        ]);

        $this->assertSame(0, $before);
        $this->assertSame(1, $after);
        $this->assertSame('submitted', $rows->first()->status);
        $this->assertNull($rows->first()->photo_path);
        $this->assertSame([], $diskFiles);
        $this->assertSame(RuntimeException::class.': Synthetic disk write failure', $exception);
    }

    public function test_app_009_controlled_database_failure_after_file_write_leaves_orphan_files(): void
    {
        Storage::fake('public');
        [$user] = $this->taxpayer();
        DB::unprepared("CREATE TRIGGER audit_abort_document_path_update BEFORE UPDATE ON tin_applications WHEN NEW.photo_path IS NOT NULL BEGIN SELECT RAISE(ABORT, 'synthetic database write failure'); END");
        $before = TinApplication::where('user_id', $user->id)->count();
        $exception = null;
        $this->withoutExceptionHandling();
        try {
            $this->actingAs($user)->post(route('taxpayer.tin-applications.store'), $this->validApplicationPayload());
        } catch (Throwable $thrown) {
            $exception = get_class($thrown).': '.$thrown->getMessage();
        }
        $this->withExceptionHandling();
        $rows = TinApplication::where('user_id', $user->id)->get();
        $after = $rows->count();
        $files = Storage::disk('public')->allFiles();

        $this->auditRecord('APP-009-database-failure.json', [
            'finding_id' => 'APP-009', 'test' => __METHOD__,
            'fixture' => 'Synthetic valid uploads; a SQLite trigger in the isolated in-memory test database aborts the UPDATE that persists document paths after file writes.',
            'expected' => 'Database persistence failure after file writes should be compensated or leave no orphan file/incomplete submitted row.',
            'actual' => ['exception' => $exception, 'count_before' => $before, 'count_after' => $after, 'rows' => $rows->map(fn (TinApplication $row) => $row->only(['id', 'status', 'application_number', 'photo_path', 'bank_statement_path', 'utility_bill_path']))->all(), 'fake_disk_files' => $files],
            'assertions' => ['Submitted row persists from prior saves.', 'Document-path update fails.', 'Fake storage contains files without corresponding persisted paths.'],
            'classification' => 'Actual SQLite database write failure from a test-only trigger after successful fake storage writes; not a mocked database failure.',
        ]);

        $this->assertSame(0, $before);
        $this->assertSame(1, $after);
        $this->assertSame('submitted', $rows->first()->status);
        $this->assertNull($rows->first()->photo_path);
        $this->assertCount(3, $files);
        $this->assertNotNull($exception);
        $this->assertStringContainsString('synthetic database write failure', strtolower($exception));
    }

    public function test_app_009_successful_submission_control_persists_paths_and_files(): void
    {
        Storage::fake('public');
        [$user] = $this->taxpayer();
        $response = $this->actingAs($user)->post(route('taxpayer.tin-applications.store'), $this->validApplicationPayload());
        $row = TinApplication::where('user_id', $user->id)->first();
        $files = Storage::disk('public')->allFiles();

        $this->auditRecord('APP-009-success-control.json', [
            'finding_id' => 'APP-009', 'test' => __METHOD__,
            'fixture' => 'Same synthetic valid submission shape, fake storage, no injected failure.',
            'expected' => 'Successful request persists a submitted row and corresponding file paths/files.',
            'actual' => ['response_status' => $response->getStatusCode(), 'application' => $row?->only(['id', 'status', 'photo_path', 'bank_statement_path', 'utility_bill_path']), 'fake_disk_files' => $files],
            'assertions' => ['Request redirects successfully.', 'Three required file paths are persisted and three files exist.'],
            'classification' => 'Successful control.',
        ]);

        $response->assertRedirect(route('taxpayer.tin-applications.index'));
        $this->assertSame('submitted', $row->status);
        $this->assertNotNull($row->photo_path);
        $this->assertNotNull($row->bank_statement_path);
        $this->assertNotNull($row->utility_bill_path);
        $this->assertCount(3, $files);
    }
}
