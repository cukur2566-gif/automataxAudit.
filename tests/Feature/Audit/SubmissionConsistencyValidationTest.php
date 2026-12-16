<?php

namespace Tests\Feature\Audit;

use App\Models\TinApplication;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;

class SubmissionConsistencyValidationTest extends AuditValidationTestCase
{
    public function test_successful_submission_persists_all_paths_and_files(): void
    {
        $disk = Storage::fake('public');
        [$user] = $this->taxpayer();

        $response = $this->actingAs($user)->post(
            route('taxpayer.tin-applications.store'),
            $this->validApplicationPayload()
        );

        $application = TinApplication::where('user_id', $user->id)->sole();
        $paths = [$application->photo_path, $application->bank_statement_path, $application->utility_bill_path];

        $this->recordScenario('successful-submission', [
            'submitted_rows' => TinApplication::where('user_id', $user->id)->count(),
            'persisted_required_paths' => count(array_filter($paths)),
            'stored_files' => count($disk->allFiles()),
        ]);

        $response->assertRedirect(route('taxpayer.tin-applications.index'));
        $this->assertSame('submitted', $application->status);
        $this->assertNotNull($application->application_number);
        $this->assertCount(3, array_filter($paths));
        $this->assertCount(3, $disk->allFiles());
        $this->assertCount(1, array_unique(array_map('dirname', $paths)));

        foreach ($paths as $path) {
            $this->assertStringStartsWith('tin-applications/submissions/', $path);
            $this->assertStringNotContainsString('synthetic-', basename($path));
            $disk->assertExists($path);
        }
    }

    public function test_duplicate_submission_is_rejected_and_new_uploads_are_compensated(): void
    {
        $disk = Storage::fake('public');
        [$user, $profile] = $this->taxpayer();
        $existing = TinApplication::create([
            'user_id' => $user->id,
            'taxpayer_profile_id' => $profile->id,
            'application_number' => 'AUDIT-EXISTING-'.$user->id,
            'status' => 'submitted',
        ]);

        $response = $this->actingAs($user)->post(route('taxpayer.tin-applications.store'), $this->validApplicationPayload());

        $response->assertRedirect(route('taxpayer.tin-applications.index'))
            ->assertSessionHas('error', 'You have already submitted a TIN application. You can only apply once.');
        $this->assertSame(1, TinApplication::where('user_id', $user->id)->where('status', 'submitted')->count());
        $this->assertSame($existing->id, TinApplication::where('user_id', $user->id)->sole()->id);
        $this->assertSame([], $disk->allFiles());
        $this->recordScenario('duplicate-submission-rejected', [
            'submitted_rows' => 1,
            'response_status' => $response->getStatusCode(),
            'new_uploads_after_compensation' => count($disk->allFiles()),
        ]);
    }

    public function test_different_taxpayers_can_submit_independently(): void
    {
        Storage::fake('public');
        [$first] = $this->taxpayer();
        [$second] = $this->taxpayer();

        $firstResponse = $this->actingAs($first)->post(route('taxpayer.tin-applications.store'), $this->validApplicationPayload());
        $secondResponse = $this->actingAs($second)->post(route('taxpayer.tin-applications.store'), $this->validApplicationPayload());

        $firstResponse->assertRedirect(route('taxpayer.tin-applications.index'));
        $secondResponse->assertRedirect(route('taxpayer.tin-applications.index'));
        $this->assertSame(1, TinApplication::where('user_id', $first->id)->where('status', 'submitted')->count());
        $this->assertSame(1, TinApplication::where('user_id', $second->id)->where('status', 'submitted')->count());
        $this->recordScenario('different-taxpayers-submit', [
            'first_taxpayer_submitted_rows' => 1,
            'second_taxpayer_submitted_rows' => 1,
            'response_statuses' => [$firstResponse->getStatusCode(), $secondResponse->getStatusCode()],
        ]);
    }

    public function test_storage_exception_before_first_upload_leaves_no_row_or_file(): void
    {
        [$user] = $this->taxpayer();
        $disk = $this->withControlledWrites(function (): never {
            throw new RuntimeException('synthetic storage exception');
        });

        $response = $this->actingAs($user)->post(
            route('taxpayer.tin-applications.store'),
            $this->validApplicationPayload()
        );

        $response->assertStatus(500)->assertDontSee('synthetic storage exception');
        $this->recordScenario('storage-failure-before-first-write', [
            'submitted_rows' => TinApplication::where('user_id', $user->id)->count(),
            'persisted_paths' => TinApplication::where('user_id', $user->id)->whereNotNull('photo_path')->count(),
            'stored_files' => count($disk->allFiles()),
        ]);
        $this->assertSame(0, TinApplication::where('user_id', $user->id)->count());
        $this->assertSame([], $disk->allFiles());
    }

    public function test_storage_exception_after_partial_upload_cleans_all_attempted_paths(): void
    {
        [$user] = $this->taxpayer();
        $writes = 0;
        $disk = $this->withControlledWrites(function (FilesystemAdapter $backing, string $directory, $file, string $name, array $options) use (&$writes): string {
            $writes++;
            $path = $backing->putFileAs($directory, $file, $name, $options);

            if ($writes === 2) {
                throw new RuntimeException('synthetic storage exception after partial write');
            }

            return $path;
        });

        $response = $this->actingAs($user)->post(
            route('taxpayer.tin-applications.store'),
            $this->validApplicationPayload()
        );

        $response->assertStatus(500)->assertDontSee('synthetic storage exception');
        $this->recordScenario('partial-upload-cleanup', [
            'write_attempts' => $writes,
            'submitted_rows' => TinApplication::where('user_id', $user->id)->count(),
            'stored_files_after_compensation' => count($disk->allFiles()),
        ]);
        $this->assertSame(2, $writes);
        $this->assertSame(0, TinApplication::where('user_id', $user->id)->count());
        $this->assertSame([], $disk->allFiles());
    }

    public function test_false_storage_return_is_a_failure_and_partial_object_is_removed(): void
    {
        [$user] = $this->taxpayer();
        $disk = $this->withControlledWrites(function (FilesystemAdapter $backing, string $directory, $file, string $name, array $options): false {
            $backing->putFileAs($directory, $file, $name, $options);

            return false;
        });

        $response = $this->actingAs($user)->post(
            route('taxpayer.tin-applications.store'),
            $this->validApplicationPayload()
        );

        $response->assertStatus(500);
        $this->recordScenario('storage-false-return', [
            'submitted_rows' => TinApplication::where('user_id', $user->id)->count(),
            'stored_files_after_compensation' => count($disk->allFiles()),
        ]);
        $this->assertSame(0, TinApplication::where('user_id', $user->id)->count());
        $this->assertSame([], $disk->allFiles());
    }

    public function test_sqlite_write_failure_rolls_back_row_cleans_uploads_and_preserves_unrelated_files(): void
    {
        $disk = Storage::fake('public');
        $disk->put('tin-applications/pre-existing/keep.pdf', 'synthetic unrelated file');
        [$user] = $this->taxpayer();
        DB::unprepared("CREATE TRIGGER audit_abort_document_path_insert BEFORE INSERT ON tin_applications WHEN NEW.photo_path IS NOT NULL BEGIN SELECT RAISE(ABORT, 'synthetic database write failure'); END");

        $response = $this->actingAs($user)->post(
            route('taxpayer.tin-applications.store'),
            $this->validApplicationPayload()
        );

        $response->assertStatus(500)->assertDontSee('synthetic database write failure');
        $remainingFiles = $disk->allFiles();
        $this->recordScenario('sqlite-write-failure', [
            'submitted_rows' => TinApplication::where('user_id', $user->id)->count(),
            'persisted_paths' => TinApplication::where('user_id', $user->id)->whereNotNull('photo_path')->count(),
            'stored_files_after_compensation' => count($remainingFiles),
            'unrelated_file_preserved' => in_array('tin-applications/pre-existing/keep.pdf', $remainingFiles, true),
        ]);
        $this->assertSame(0, TinApplication::where('user_id', $user->id)->count());
        $this->assertSame(['tin-applications/pre-existing/keep.pdf'], $remainingFiles);
        $disk->assertExists('tin-applications/pre-existing/keep.pdf');
    }

    public function test_sqlite_failure_after_insert_rolls_back_row_and_uploaded_paths(): void
    {
        $disk = Storage::fake('public');
        [$user] = $this->taxpayer();
        DB::unprepared("CREATE TRIGGER audit_abort_application_number BEFORE UPDATE OF application_number ON tin_applications WHEN NEW.application_number IS NOT NULL BEGIN SELECT RAISE(ABORT, 'synthetic application number failure'); END");

        $response = $this->actingAs($user)->post(
            route('taxpayer.tin-applications.store'),
            $this->validApplicationPayload()
        );

        $response->assertStatus(500)->assertDontSee('synthetic application number failure');
        $this->recordScenario('sqlite-number-write-failure', [
            'submitted_rows_after_rollback' => TinApplication::where('user_id', $user->id)->count(),
            'stored_files_after_compensation' => count($disk->allFiles()),
        ]);
        $this->assertSame(0, TinApplication::where('user_id', $user->id)->count());
        $this->assertSame([], $disk->allFiles());
    }

    public function test_exception_after_nested_transaction_release_is_unknown_and_retains_uploads(): void
    {
        [$user] = $this->taxpayer();
        $disk = Storage::fake('public');
        $connectionName = DB::connection()->getName();
        Event::listen(TransactionCommitted::class, function (TransactionCommitted $event) use ($connectionName): void {
            if ($event->connectionName === $connectionName) {
                throw new RuntimeException('synthetic post-release observer failure');
            }
        });
        Log::spy();

        $response = $this->actingAs($user)->post(
            route('taxpayer.tin-applications.store'),
            $this->validApplicationPayload()
        );
        Event::forget(TransactionCommitted::class);

        $response->assertStatus(500)
            ->assertDontSee('TIN application submitted successfully.')
            ->assertDontSee('Please try again.');
        $application = TinApplication::where('user_id', $user->id)->sole();
        $this->assertCount(3, $disk->allFiles());
        $this->assertSame('submitted', $application->status);
        $this->recordScenario('commit-outcome-unresolved', [
            'response_status' => $response->getStatusCode(),
            'row_visible_inside_refresh_database_transaction' => true,
            'files_retained' => count($disk->allFiles()),
            'commit_ambiguity' => 'simulated post-savepoint event failure; not a MySQL commit ambiguity reproduction',
        ]);
        Log::shouldHaveReceived('error')->with('TIN submission database persistence did not complete normally.', Mockery::on(
            fn (array $context): bool => $context['outcome'] === 'unknown'
                && $context['cleanup_succeeded'] === null
        ))->once();
    }

    public function test_optional_other_document_remains_optional(): void
    {
        $disk = Storage::fake('public');
        [$user] = $this->taxpayer();
        $payload = $this->validApplicationPayload();
        unset($payload['other_documents']);

        $response = $this->actingAs($user)->post(route('taxpayer.tin-applications.store'), $payload);

        $application = TinApplication::where('user_id', $user->id)->sole();
        $this->recordScenario('optional-upload-omitted', [
            'submitted_rows' => TinApplication::where('user_id', $user->id)->count(),
            'persisted_required_paths' => count(array_filter([
                $application->photo_path,
                $application->bank_statement_path,
                $application->utility_bill_path,
            ])),
            'other_document_path_present' => $application->other_documents_path !== null,
            'stored_files' => count($disk->allFiles()),
        ]);
        $response->assertRedirect(route('taxpayer.tin-applications.index'));
        $this->assertNull($application->other_documents_path);
        $this->assertCount(3, $disk->allFiles());
    }

    public function test_optional_other_document_is_stored_when_supplied(): void
    {
        $disk = Storage::fake('public');
        [$user] = $this->taxpayer();
        $payload = $this->validApplicationPayload();
        $payload['other_documents'] = \Illuminate\Http\UploadedFile::fake()->create('synthetic-additional.pdf', 8, 'application/pdf');

        $response = $this->actingAs($user)->post(route('taxpayer.tin-applications.store'), $payload);

        $application = TinApplication::where('user_id', $user->id)->sole();
        $this->recordScenario('optional-upload-supplied', [
            'submitted_rows' => TinApplication::where('user_id', $user->id)->count(),
            'optional_path_present' => $application->other_documents_path !== null,
            'stored_files' => count($disk->allFiles()),
        ]);
        $response->assertRedirect(route('taxpayer.tin-applications.index'));
        $this->assertNotNull($application->other_documents_path);
        $this->assertCount(4, $disk->allFiles());
        $disk->assertExists($application->other_documents_path);
    }

    public function test_compensation_failure_is_logged_safely_and_never_returns_success(): void
    {
        [$user] = $this->taxpayer();
        $disk = $this->withControlledWrites(
            function (FilesystemAdapter $backing, string $directory, $file, string $name, array $options): never {
                $backing->putFileAs($directory, $file, $name, $options);
                throw new RuntimeException('synthetic storage exception');
            },
            fn (): false => false
        );
        Log::spy();

        $response = $this->actingAs($user)->post(
            route('taxpayer.tin-applications.store'),
            $this->validApplicationPayload()
        );

        $response->assertStatus(500)->assertDontSee('TIN application submitted successfully.');
        $this->recordScenario('compensation-failure', [
            'submitted_rows' => TinApplication::where('user_id', $user->id)->count(),
            'stored_files_after_failed_compensation' => count($disk->allFiles()),
            'response_status' => $response->getStatusCode(),
        ]);
        $this->assertSame(0, TinApplication::where('user_id', $user->id)->count());
        $this->assertCount(1, $disk->allFiles());
        Log::shouldHaveReceived('error')->with('TIN submission upload compensation failed.', Mockery::on(
            fn (array $context): bool => $context['stage'] === 'storage'
                && isset($context['correlation_id'])
                && $context['cleanup_failures'] === 1
                && ! array_key_exists('exception_message', $context)
        ))->once();
    }

    public function test_failed_request_can_be_retried_without_stale_rows_or_files(): void
    {
        [$user] = $this->taxpayer();
        $writes = 0;
        $disk = $this->withControlledWrites(function (FilesystemAdapter $backing, string $directory, $file, string $name, array $options) use (&$writes) {
            $writes++;

            if ($writes === 1) {
                throw new RuntimeException('synthetic first-attempt failure');
            }

            return $backing->putFileAs($directory, $file, $name, $options);
        });

        $first = $this->actingAs($user)->post(
            route('taxpayer.tin-applications.store'),
            $this->validApplicationPayload()
        );
        $rowsAfterFirstFailure = TinApplication::where('user_id', $user->id)->count();
        $filesAfterFirstFailure = count($disk->allFiles());

        $second = $this->actingAs($user)->post(
            route('taxpayer.tin-applications.store'),
            $this->validApplicationPayload()
        );

        $application = TinApplication::where('user_id', $user->id)->first();
        $this->recordScenario('failed-request-retry', [
            'rows_after_first_failure' => $rowsAfterFirstFailure,
            'files_after_first_failure' => $filesAfterFirstFailure,
            'rows_after_retry' => TinApplication::where('user_id', $user->id)->count(),
            'persisted_required_paths_after_retry' => count(array_filter([
                $application?->photo_path,
                $application?->bank_statement_path,
                $application?->utility_bill_path,
            ])),
            'stored_files_after_retry' => count($disk->allFiles()),
        ]);

        $first->assertStatus(500);
        $this->assertSame(0, $rowsAfterFirstFailure);
        $this->assertSame(0, $filesAfterFirstFailure);
        $second->assertRedirect(route('taxpayer.tin-applications.index'));
        $this->assertSame(1, TinApplication::where('user_id', $user->id)->count());
        $this->assertCount(3, $disk->allFiles());
    }

    private function withControlledWrites(callable $write, ?callable $delete = null): FilesystemAdapter
    {
        $backing = Storage::fake('public');
        $disk = Mockery::mock($backing)->makePartial();
        $disk->shouldReceive('putFileAs')->zeroOrMoreTimes()->andReturnUsing(
            fn (string $directory, $file, string $name, array $options = []) => $write($backing, $directory, $file, $name, $options)
        );

        if ($delete !== null) {
            $disk->shouldReceive('delete')->zeroOrMoreTimes()->andReturnUsing($delete);
        }

        app('filesystem')->set('public', $disk);

        return $backing;
    }

    private function recordScenario(string $scenario, array $measurements): void
    {
        $directory = getenv('AUDIT_EVIDENCE_DIR');
        if ($directory === false || $directory === '') {
            return;
        }

        if (! is_string($directory) || ! is_dir($directory) || ! is_writable($directory)) {
            throw new RuntimeException('Configured AUDIT_EVIDENCE_DIR must be an existing writable directory.');
        }

        $path = $directory.DIRECTORY_SEPARATOR.$scenario.'.json';
        if (file_exists($path)) {
            throw new RuntimeException('Refusing to overwrite an existing APP-009 measurement.');
        }

        $json = json_encode([
            'finding_id' => 'APP-009',
            'scenario' => $scenario,
            'measurements' => $measurements,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (file_put_contents($path, $json, LOCK_EX) !== strlen($json)) {
            throw new RuntimeException('Failed to write the configured APP-009 evidence measurement.');
        }
    }
}
