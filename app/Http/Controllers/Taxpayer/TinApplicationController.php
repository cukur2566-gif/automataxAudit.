<?php

namespace App\Http\Controllers\Taxpayer;

use App\Http\Controllers\Controller;
use App\Models\TinApplication;
use App\Models\TaxpayerProfile;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class TinApplicationController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = TinApplication::where('user_id', $request->user()->id);
        $hasSubmitted = (clone $query)->where('status', 'submitted')->exists();
        $applications = $query->select([
            'id', 'user_id', 'taxpayer_profile_id', 'application_number', 'status',
            'created_at', 'submitted_at', 'notes', 'circle', 'zone', 'assessment_year', 'income',
        ])->orderByDesc('created_at')->orderByDesc('id')->paginate(15)->withQueryString();

        return Inertia::render('Dashboard/Taxpayer/TinApplications/Index', [
            'applications' => $applications,
            'hasSubmitted' => $hasSubmitted
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request)
    {
        $profile = TaxpayerProfile::where('user_id', $request->user()->id)->first();

        // Check if profile has NID
        if (!$profile || !$profile->nid) {
            return Inertia::render('Dashboard/Taxpayer/Index', [
                'error' => 'Update your profile first. NID is required for TIN application.'
            ]);
        }

        // Check if user has already submitted an application
        $existingSubmitted = TinApplication::where('user_id', $request->user()->id)
            ->where('status', 'submitted')
            ->exists();

        if ($existingSubmitted) {
            return redirect()->route('taxpayer.tin-applications.index')
                ->with('error', 'You have already submitted a TIN application. You can only apply once.');
        }

        $application = TinApplication::firstOrCreate(
            ['user_id' => $request->user()->id, 'status' => 'draft'],
            [
                'taxpayer_profile_id' => $profile->id,
                'application_number' => 'DRAFT-' . $request->user()->id . '-' . time(),
            ]
        );

        return Inertia::render('Dashboard/Taxpayer/TinApplications/Create', [
            'application' => $application->load('taxpayerProfile'),
            'profile' => $profile->only(['nid', 'date_of_birth', 'occupation']),
            'user' => $request->user()
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $profile = TaxpayerProfile::where('user_id', $request->user()->id)->first();

        if (!$profile || !$profile->nid) {
            throw ValidationException::withMessages([
                'nid' => 'NID is required for TIN application. Please update your profile first.'
            ]);
        }

        $data = $request->validate([
            'circle' => ['required', 'string', 'max:255'],
            'zone' => ['required', 'string', 'max:255'],
            'assessment_year' => ['required', 'string', 'max:10'],
            'income' => ['required', 'numeric', 'min:0'],
            'source_of_income' => ['required', 'string', 'max:255'],
            'has_business' => ['boolean'],
            'business_name' => ['nullable', 'required_if:has_business,true', 'string', 'max:255'],
            'business_address' => ['nullable', 'required_if:has_business,true', 'string', 'max:255'],
            'business_type' => ['nullable', 'required_if:has_business,true', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],

            // File uploads
            'photo' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:2048'],
            'bank_statement' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:4096'],
            'utility_bill' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:4096'],
            'other_documents' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:5120'],
        ]);

        $fileInputs = ['photo', 'bank_statement', 'utility_bill', 'other_documents'];
        $correlationId = (string) Str::uuid();
        $disk = Storage::disk('public');
        $intendedPaths = [];
        $attemptedPaths = [];
        $storedPaths = [];

        foreach ($fileInputs as $input) {
            if (! $request->hasFile($input)) {
                continue;
            }

            $upload = $request->file($input);
            $extension = $upload->guessExtension() ?: 'bin';
            $path = "tin-applications/submissions/{$correlationId}/{$input}-".Str::uuid().".{$extension}";
            $intendedPaths[$input] = $path;
        }

        try {
            foreach ($intendedPaths as $input => $path) {
                // The request UUID and random file name prevent collisions with committed uploads.
                if ($disk->exists($path)) {
                    throw new \RuntimeException('Unique upload path collision.');
                }

                $attemptedPaths[] = $path;
                $storedPath = $request->file($input)->storeAs(
                    dirname($path),
                    basename($path),
                    'public'
                );

                if (! is_string($storedPath) || trim($storedPath) === '' || $storedPath !== $path) {
                    throw new \RuntimeException('Document storage did not confirm the write.');
                }

                $storedPaths[$input] = $storedPath;
            }
        } catch (Throwable $exception) {
            $cleanupSucceeded = $this->cleanupSubmissionUploads($disk, $attemptedPaths, $correlationId, 'storage');
            Log::error('TIN submission document storage failed.', [
                'stage' => 'storage',
                'correlation_id' => $correlationId,
                'exception_class' => $exception::class,
                'cleanup_succeeded' => $cleanupSucceeded,
            ]);

            throw new HttpException(500, 'Your application could not be submitted. Please try again.');
        }

        $connection = DB::connection();
        $transactionLevel = $connection->transactionLevel();
        $pdoWasInTransaction = $connection->getPdo()->inTransaction();
        $transactionCallbackCompleted = false;
        $duplicateSubmission = false;

        try {
            DB::transaction(function () use ($request, $profile, $data, $fileInputs, $storedPaths, &$transactionCallbackCompleted, &$duplicateSubmission): void {
                User::query()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();

                if (TinApplication::query()->where('user_id', $request->user()->id)->where('status', 'submitted')->exists()) {
                    $duplicateSubmission = true;
                    throw new \RuntimeException('A submitted TIN application already exists.');
                }

                foreach ($fileInputs as $input) {
                    unset($data[$input]);
                }

                $application = new TinApplication();
                $application->fill($data);
                $application->user_id = $request->user()->id;
                $application->taxpayer_profile_id = $profile->id;
                $application->status = 'submitted';
                $application->submitted_at = now();

                foreach ($storedPaths as $input => $path) {
                    $application->{$input.'_path'} = $path;
                }

                // Insert all submitted data and paths in the transaction, then set the ID-based number.
                $application->application_number = null;
                if (! $application->save()) {
                    throw new \RuntimeException('Application persistence was not completed.');
                }

                $application->application_number = $application->generateApplicationNumber();
                if (! $application->save()) {
                    throw new \RuntimeException('Application number persistence was not completed.');
                }

                $transactionCallbackCompleted = true;
            }, attempts: 1);
        } catch (Throwable $exception) {
            try {
                $outcome = $this->submissionTransactionOutcome(
                    $connection,
                    $transactionLevel,
                    $pdoWasInTransaction,
                    $transactionCallbackCompleted,
                );
            } catch (Throwable) {
                $outcome = 'unknown';
            }

            if ($outcome === 'rolled_back') {
                $cleanupSucceeded = $this->cleanupSubmissionUploads($disk, $attemptedPaths, $correlationId, 'database');
            } else {
                // The transaction boundary is unresolved; retain files to avoid breaking a possible commit.
                $cleanupSucceeded = null;
            }

            Log::error('TIN submission database persistence did not complete normally.', [
                'stage' => 'database',
                'correlation_id' => $correlationId,
                'exception_class' => $exception::class,
                'outcome' => $outcome,
                'cleanup_succeeded' => $cleanupSucceeded,
            ]);

            if ($duplicateSubmission && $outcome === 'rolled_back') {
                return redirect()->route('taxpayer.tin-applications.index')
                    ->with('error', 'You have already submitted a TIN application. You can only apply once.');
            }

            $message = $outcome === 'rolled_back'
                ? 'Your application could not be submitted. Please try again.'
                : 'We could not confirm whether your application was submitted. Contact support before submitting again.';

            throw new HttpException(500, $message);
        }

        return redirect()->route('taxpayer.tin-applications.index')->with('success', 'TIN application submitted successfully.');
    }

    /**
     * Remove only paths attempted by this request and report failures without document data.
     *
     * @param  array<int, string>  $paths
     */
    private function cleanupSubmissionUploads($disk, array $paths, string $correlationId, string $stage): bool
    {
        $failedPaths = [];

        foreach (array_unique($paths) as $path) {
            try {
                if (! $disk->delete($path)) {
                    $failedPaths[] = ['path' => $path, 'exception_class' => null];
                }
            } catch (Throwable $exception) {
                $failedPaths[] = ['path' => $path, 'exception_class' => $exception::class];
            }
        }

        if ($failedPaths !== []) {
            Log::error('TIN submission upload compensation failed.', [
                'stage' => $stage,
                'correlation_id' => $correlationId,
                'cleanup_failures' => count($failedPaths),
                'cleanup_exception_classes' => array_values(array_filter(array_column($failedPaths, 'exception_class'))),
            ]);

            return false;
        }

        return true;
    }

    /** Determine whether Laravel confirmed rollback or left the outcome ambiguous. */
    private function submissionTransactionOutcome($connection, int $transactionLevel, bool $pdoWasInTransaction, bool $transactionCallbackCompleted): string
    {
        // A completed callback followed by an exception is a commit-stage ambiguity.
        if ($transactionCallbackCompleted
            || $connection->transactionLevel() !== $transactionLevel
            || $connection->getPdo()->inTransaction() !== $pdoWasInTransaction) {
            return 'unknown';
        }

        // Laravel completed the rollback path and restored both transaction
        // boundaries. A row lookup cannot strengthen this evidence.
        return 'rolled_back';
    }

    /**
     * Display the specified resource.
     */
    public function show(TinApplication $tinApplication)
    {
        $this->authorize('view', $tinApplication);

        return Inertia::render('Dashboard/Taxpayer/TinApplications/Show', [
            'application' => $tinApplication->load('taxpayerProfile', 'user')
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(TinApplication $tinApplication)
    {
        $this->authorize('update', $tinApplication);

        if ($tinApplication->status !== 'draft') {
            return redirect()->route('taxpayer.tin-applications.show', $tinApplication)
                ->with('error', 'Only draft applications can be edited.');
        }

        return Inertia::render('Dashboard/Taxpayer/TinApplications/Edit', [
            'application' => $tinApplication->load('taxpayerProfile')
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, TinApplication $tinApplication)
    {
        $this->authorize('update', $tinApplication);

        if ($tinApplication->status !== 'draft') {
            throw ValidationException::withMessages([
                'status' => 'Only draft applications can be updated.'
            ]);
        }

        $data = $request->validate([
            'circle' => ['nullable', 'string', 'max:255'],
            'zone' => ['nullable', 'string', 'max:255'],
            'assessment_year' => ['nullable', 'string', 'max:10'],
            'income' => ['nullable', 'numeric', 'min:0'],
            'source_of_income' => ['nullable', 'string', 'max:255'],
            'has_business' => ['boolean'],
            'business_name' => ['nullable', 'required_if:has_business,true', 'string', 'max:255'],
            'business_address' => ['nullable', 'string', 'max:255'],
            'business_type' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],

            // File uploads
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:2048'],
            'bank_statement' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:4096'],
            'utility_bill' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:4096'],
            'other_documents' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:5120'],
        ]);

        // Handle file uploads
        $files = ['photo', 'bank_statement', 'utility_bill', 'other_documents'];
        foreach ($files as $file) {
            if ($request->hasFile($file)) {
                // Delete old file if exists
                if ($tinApplication->{$file . '_path'}) {
                    Storage::disk('public')->delete($tinApplication->{$file . '_path'});
                }
                $path = $request->file($file)->store("tin-applications/{$tinApplication->id}", 'public');
                $data[$file . '_path'] = $path;
            }
        }

        $tinApplication->update($data);

        return redirect()->route('taxpayer.tin-applications.index')->with('success', 'TIN application updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(TinApplication $tinApplication)
    {
        $this->authorize('delete', $tinApplication);

        if ($tinApplication->status !== 'draft') {
            return redirect()->back()->with('error', 'Only draft applications can be deleted.');
        }

        // Delete associated files
        $files = ['photo_path', 'bank_statement_path', 'utility_bill_path', 'other_documents_path'];
        foreach ($files as $file) {
            if ($tinApplication->$file) {
                Storage::disk('public')->delete($tinApplication->$file);
            }
        }

        $tinApplication->delete();

        return redirect()->route('taxpayer.tin-applications.index')->with('success', 'TIN application deleted successfully.');
    }
}
