<?php

namespace Tests\Feature\Audit;

use App\Models\TinApplication;
use Illuminate\Support\Facades\Storage;

class TinLifecycleValidationTest extends AuditValidationTestCase
{
    public function test_app_001_rejects_duplicate_sequential_submission_and_allows_another_taxpayer(): void
    {
        Storage::fake('public');
        [$owner] = $this->taxpayer();
        [$other] = $this->taxpayer();
        $before = TinApplication::count();

        $first = $this->actingAs($owner)->post(route('taxpayer.tin-applications.store'), $this->validApplicationPayload());
        $afterFirst = TinApplication::count();
        $filesAfterFirst = Storage::disk('public')->allFiles();
        $second = $this->actingAs($owner)->post(route('taxpayer.tin-applications.store'), $this->validApplicationPayload());
        $second->assertRedirect(route('taxpayer.tin-applications.index'))
            ->assertSessionHas('error', 'You have already submitted a TIN application. You can only apply once.');
        $afterSecond = TinApplication::count();
        $this->assertSame($filesAfterFirst, Storage::disk('public')->allFiles());
        $differentTaxpayer = $this->actingAs($other)->post(route('taxpayer.tin-applications.store'), $this->validApplicationPayload());
        $rows = TinApplication::where('user_id', $owner->id)->orderBy('id')->get(['id', 'user_id', 'status', 'application_number']);

        $this->auditRecord('APP-001-duplicate-submission.json', [
            'finding_id' => 'APP-001',
            'test' => __METHOD__,
            'fixture' => 'Two synthetic taxpayers with valid NIDs; two sequential valid POST submissions by owner, then one by a different taxpayer.',
            'expected' => 'At most one submitted application for each taxpayer.',
            'actual' => ['first_status' => $first->getStatusCode(), 'second_status' => $second->getStatusCode(), 'other_taxpayer_status' => $differentTaxpayer->getStatusCode(), 'count_before' => $before, 'count_after_first' => $afterFirst, 'count_after_second' => $afterSecond, 'owner_rows' => $rows->toArray(), 'other_rows' => TinApplication::where('user_id', $other->id)->count()],
            'assertions' => ['First owner submission succeeds.', 'Duplicate owner submission is rejected and compensated.', 'Different taxpayer can submit independently.'],
            'classification' => 'Corrected behavior regression for the one-submitted-application invariant.',
        ]);

        $first->assertRedirect(route('taxpayer.tin-applications.index'));
        $differentTaxpayer->assertRedirect(route('taxpayer.tin-applications.index'));
        $this->assertSame(0, $before);
        $this->assertSame(1, $afterFirst);
        $this->assertSame($afterFirst, $afterSecond);
        $this->assertSame(1, $rows->where('status', 'submitted')->count());
        $this->assertSame(1, TinApplication::where('user_id', $other->id)->where('status', 'submitted')->count());
    }

    public function test_app_010_get_create_persists_one_draft_and_repeated_get_is_idempotent_in_count(): void
    {
        [$user] = $this->taxpayer();
        $before = TinApplication::where('user_id', $user->id)->count();
        $first = $this->actingAs($user)->get(route('taxpayer.tin-applications.create'), $this->inertiaHeaders());
        $afterFirst = TinApplication::where('user_id', $user->id)->count();
        $draft = TinApplication::where('user_id', $user->id)->first();
        $second = $this->actingAs($user)->get(route('taxpayer.tin-applications.create'), $this->inertiaHeaders());
        $afterSecond = TinApplication::where('user_id', $user->id)->count();

        $this->auditRecord('APP-010-get-creates-draft.json', [
            'finding_id' => 'APP-010', 'test' => __METHOD__,
            'fixture' => 'Synthetic taxpayer with NID and no applications.',
            'expected' => 'GET create should not mutate persistent state unless draft creation is an intentional product decision.',
            'actual' => ['first_status' => $first->getStatusCode(), 'first_component' => json_decode($first->getContent(), true)['component'] ?? null, 'second_status' => $second->getStatusCode(), 'count_before' => $before, 'count_after_first_get' => $afterFirst, 'count_after_second_get' => $afterSecond, 'row' => $draft?->only(['id', 'user_id', 'status', 'application_number'])],
            'assertions' => ['First GET creates a draft.', 'Repeated GET does not create a second draft.'],
            'classification' => 'Runtime behavior confirmed; product intent for explicit draft creation remains a decision.',
        ]);

        $this->assertSame(0, $before);
        $this->assertSame(1, $afterFirst);
        $this->assertSame(1, $afterSecond);
        $this->assertSame('draft', $draft->status);
        $this->assertNotNull($draft->application_number);
        $this->assertSame(200, $first->getStatusCode());
        $this->assertSame(200, $second->getStatusCode());
    }

    public function test_app_015_submission_leaves_a_separate_existing_draft(): void
    {
        Storage::fake('public');
        [$user, $profile] = $this->taxpayer();
        $draft = $this->newApplication($user, $profile);
        $before = TinApplication::where('user_id', $user->id)->count();
        $response = $this->actingAs($user)->post(route('taxpayer.tin-applications.store'), $this->validApplicationPayload());
        $submitted = TinApplication::where('user_id', $user->id)->where('status', 'submitted')->first();
        $after = TinApplication::where('user_id', $user->id)->count();
        $originalDraft = $draft->fresh();

        $this->auditRecord('APP-015-stale-draft-after-submit.json', [
            'finding_id' => 'APP-015', 'test' => __METHOD__,
            'fixture' => 'One synthetic taxpayer with an existing draft; valid application submitted through the normal POST route.',
            'expected' => 'Submission consumes or updates its draft if the existing draft represents this submission.',
            'actual' => ['draft_id_before' => $draft->id, 'draft_status_before' => 'draft', 'count_before' => $before, 'response_status' => $response->getStatusCode(), 'submitted_id' => $submitted?->id, 'count_after' => $after, 'original_draft_id_after' => $originalDraft?->id, 'original_draft_status_after' => $originalDraft?->status],
            'assertions' => ['POST redirects successfully.', 'A distinct submitted row is created.', 'Original draft remains with status draft.'],
            'classification' => 'Runtime behavior confirmed; lifecycle decision is distinct from duplicate submitted-request control.',
        ]);

        $response->assertRedirect(route('taxpayer.tin-applications.index'));
        $this->assertSame(1, $before);
        $this->assertSame(2, $after);
        $this->assertNotNull($submitted);
        $this->assertNotSame($draft->id, $submitted->id);
        $this->assertSame('draft', $originalDraft->status);
    }
}
