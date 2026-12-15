<?php

namespace Tests\Feature\Audit;

use App\Enums\Role;
use App\Models\TaxpayerProfile;
use App\Models\TinApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class AuditValidationTestCase extends TestCase
{
    use RefreshDatabase;

    /** @return array{User, TaxpayerProfile} */
    protected function taxpayer(bool $withNid = true, array $attributes = []): array
    {
        $user = User::factory()->create([
            'role' => Role::TAXPAYER->value,
        ]);

        $profile = TaxpayerProfile::create(array_merge([
            'user_id' => $user->id,
            'first_name' => 'Synthetic',
            'last_name' => 'Taxpayer',
            'nid' => $withNid ? 'AUDIT-NID-'.$user->id : null,
            'father_name' => 'Synthetic Father '.$user->id,
            'mother_name' => 'Synthetic Mother '.$user->id,
            'spouse_name' => 'Synthetic Spouse '.$user->id,
            'gender' => 'other',
            'date_of_birth' => '1990-01-02',
            'tin' => 'AUDIT-TIN-'.$user->id,
            'occupation' => 'Synthetic occupation',
            'alt_phone' => '0000000000',
            'present_address_line' => 'Synthetic present address',
            'present_post_code' => '0000',
            'permanent_address_line' => 'Synthetic permanent address',
            'permanent_post_code' => '0000',
            'photo_path' => 'synthetic/photo-'.$user->id.'.jpg',
            'nid_front_path' => 'synthetic/nid-front-'.$user->id.'.jpg',
            'nid_back_path' => 'synthetic/nid-back-'.$user->id.'.jpg',
            'utility_bill_path' => 'synthetic/utility-'.$user->id.'.pdf',
            'kyc_status' => 'unverified',
            'kyc_note' => 'SYNTHETIC-KYC-NOTE-'.$user->id,
            'meta' => ['marker' => 'SYNTHETIC-META-'.$user->id],
        ], $attributes));

        return [$user, $profile];
    }

    protected function validApplicationPayload(): array
    {
        return [
            'circle' => 'Synthetic Circle',
            'zone' => 'Synthetic Zone',
            'assessment_year' => '2025-2026',
            'income' => '12345.67',
            'source_of_income' => 'Synthetic employment',
            'has_business' => '0',
            'notes' => 'Synthetic application for isolated validation.',
            'photo' => \Illuminate\Http\UploadedFile::fake()->create('synthetic-photo.jpg', 8, 'image/jpeg'),
            'bank_statement' => \Illuminate\Http\UploadedFile::fake()->create('synthetic-bank.pdf', 8, 'application/pdf'),
            'utility_bill' => \Illuminate\Http\UploadedFile::fake()->create('synthetic-utility.pdf', 8, 'application/pdf'),
        ];
    }

    protected function auditRecord(string $file, array $data): void
    {
        $directory = getenv('AUDIT_EVIDENCE_DIR');
        if (! is_string($directory) || $directory === '' || ! is_dir($directory)) {
            throw new \RuntimeException('AUDIT_EVIDENCE_DIR must point to a pre-created evidence run directory.');
        }

        $path = $directory.DIRECTORY_SEPARATOR.$file;
        if (file_exists($path)) {
            throw new \RuntimeException('Refusing to overwrite validation evidence: '.$path);
        }

        file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), LOCK_EX);
    }

    protected function inertiaPageData($response): array
    {
        $response->assertOk();
        return json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    protected function inertiaHeaders(): array
    {
        $version = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

        return [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $version ?? '',
        ];
    }

    protected function newApplication(User $user, TaxpayerProfile $profile, array $attributes = []): TinApplication
    {
        return TinApplication::create(array_merge([
            'user_id' => $user->id,
            'taxpayer_profile_id' => $profile->id,
            'application_number' => 'AUDIT-DRAFT-'.$user->id.'-'.uniqid(),
            'status' => 'draft',
        ], $attributes));
    }
}
