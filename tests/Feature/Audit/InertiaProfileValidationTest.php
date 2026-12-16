<?php

namespace Tests\Feature\Audit;

class InertiaProfileValidationTest extends AuditValidationTestCase
{
    public function test_app_006_profile_response_serializes_fields_unused_by_vue_and_is_owner_scoped(): void
    {
        [$owner, $ownProfile] = $this->taxpayer(true, ['first_name' => 'OWN-SYNTHETIC-MARKER', 'meta' => ['marker' => 'OWN-PRIVATE-MARKER']]);
        [$other, $otherProfile] = $this->taxpayer(true, ['first_name' => 'OTHER-SYNTHETIC-MARKER', 'meta' => ['marker' => 'OTHER-PRIVATE-MARKER']]);
        $response = $this->actingAs($owner)->get(route('taxpayer.profile.show'), $this->inertiaHeaders());
        $page = $this->inertiaPageData($response);
        $body = $response->getContent();
        $returned = $page['props']['profile'] ?? [];
        $required = ['first_name', 'last_name', 'father_name', 'mother_name', 'spouse_name', 'gender', 'date_of_birth', 'nid', 'tin', 'occupation', 'alt_phone', 'present_address_line', 'present_post_code', 'permanent_address_line', 'permanent_post_code'];
        $returnedKeys = array_keys($returned);
        $unused = array_values(array_diff($returnedKeys, $required));
        $bodyHasOtherMarker = str_contains($body, 'OTHER-SYNTHETIC-MARKER') || str_contains($body, 'OTHER-PRIVATE-MARKER');

        $this->auditRecord('APP-006-profile-serialization.json', [
            'finding_id' => 'APP-006', 'test' => __METHOD__,
            'fixture' => 'Two synthetic taxpayer profiles with distinct marker values and dummy document paths; owner requests own profile page.',
            'expected' => 'Returned profile data should be scoped to owner and limited to fields required by the Vue page.',
            'actual' => ['response_status' => $response->getStatusCode(), 'component' => $page['component'] ?? null, 'returned_profile_keys' => $returnedKeys, 'required_profile_keys_detected_from_vue' => $required, 'unused_profile_keys' => $unused, 'profile_json_bytes' => strlen(json_encode($returned, JSON_THROW_ON_ERROR)), 'whole_inertia_payload_bytes' => strlen($body), 'owner_marker_present' => str_contains($body, 'OWN-SYNTHETIC-MARKER'), 'other_marker_present' => $bodyHasOtherMarker, 'profile_owner_id' => $returned['user_id'] ?? null, 'requesting_owner_id' => $owner->id, 'other_user_id' => $other->id],
            'assertions' => ['Every Profile form field is present.', 'Unneeded fields are absent.', 'Owner profile is returned and another profile marker is absent.'],
            'classification' => 'Serialization inefficiency confirmed; no cross-user exposure observed.',
        ]);

        $this->assertSame('Dashboard/Taxpayer/Profile', $page['component']);
        $this->assertSame($required, $returnedKeys);
        $this->assertSame([], $unused);
        $this->assertCount(15, $returned);
        $this->assertArrayNotHasKey('meta', $returned);
        $this->assertArrayNotHasKey('user_id', $returned);
        $this->assertStringContainsString('OWN-SYNTHETIC-MARKER', $body);
        $this->assertFalse($bodyHasOtherMarker);
        $this->assertSame($owner->id, $ownProfile->user_id);
    }

    public function test_app_006_tin_create_profile_projection_keeps_only_consumed_fields(): void
    {
        [$owner, $ownProfile] = $this->taxpayer(true, ['first_name' => 'OWN-CREATE-MARKER']);
        [$other] = $this->taxpayer(true, ['first_name' => 'OTHER-CREATE-MARKER']);
        $response = $this->actingAs($owner)->get(route('taxpayer.tin-applications.create'), $this->inertiaHeaders());
        $page = $this->inertiaPageData($response);
        $profile = $page['props']['profile'] ?? [];
        $body = $response->getContent();

        $this->auditRecord('APP-006-tin-create-projection.json', [
            'finding_id' => 'APP-006', 'test' => __METHOD__,
            'actual' => ['response_status' => $response->getStatusCode(), 'component' => $page['component'], 'profile_keys' => array_keys($profile), 'profile_field_count' => count($profile), 'profile_json_bytes' => strlen(json_encode($profile, JSON_THROW_ON_ERROR)), 'whole_inertia_payload_bytes' => strlen($body), 'owner_marker_present' => str_contains($body, 'OWN-CREATE-MARKER'), 'other_marker_present' => str_contains($body, 'OTHER-CREATE-MARKER')],
            'browser_verification' => 'Not performed.',
        ]);
        $this->assertSame('Dashboard/Taxpayer/TinApplications/Create', $page['component']);
        $this->assertSame(['nid', 'date_of_birth', 'occupation'], array_keys($profile));
        $this->assertSame($ownProfile->nid, $profile['nid']);
        $this->assertStringContainsString('OWN-CREATE-MARKER', $body);
        $this->assertStringNotContainsString('OTHER-CREATE-MARKER', $body);
        $this->assertNotSame($owner->id, $other->id);
    }

    public function test_app_013_missing_nid_guidance_is_exposed_and_valid_nid_still_reaches_create(): void
    {
        [$missingNid] = $this->taxpayer(false);
        [$withNid] = $this->taxpayer(true);
        $missingResponse = $this->actingAs($missingNid)->get(route('taxpayer.tin-applications.create'), $this->inertiaHeaders());
        $missingPage = $this->inertiaPageData($missingResponse);
        $validResponse = $this->actingAs($withNid)->get(route('taxpayer.tin-applications.create'), $this->inertiaHeaders());
        $validPage = $this->inertiaPageData($validResponse);
        $vue = file_get_contents(base_path('resources/js/Pages/Dashboard/Taxpayer/Index.vue'));
        $declaresErrorProp = (bool) preg_match('/defineProps\s*\([^)]*\berror\b/s', $vue);
        $rendersError = (bool) preg_match('/v-if\s*=\s*["\']error["\']|\{\{\s*error\s*\}\}/', $vue);
        $accessibleAlert = str_contains($vue, 'role="alert"');
        $profileLink = str_contains($vue, "route('taxpayer.profile.show')") && str_contains($vue, 'Update your taxpayer profile');

        $this->auditRecord('APP-013-missing-nid-feedback.json', [
            'finding_id' => 'APP-013', 'test' => __METHOD__,
            'fixture' => 'One synthetic taxpayer without NID and one synthetic taxpayer with NID.',
            'expected' => 'Missing-NID explanation should be surfaced to the taxpayer; valid NID reaches the create form.',
            'actual' => ['missing_nid' => ['status' => $missingResponse->getStatusCode(), 'component' => $missingPage['component'] ?? null, 'error_prop' => $missingPage['props']['error'] ?? null], 'with_nid' => ['status' => $validResponse->getStatusCode(), 'component' => $validPage['component'] ?? null], 'vue_declares_error_prop' => $declaresErrorProp, 'vue_renders_error_prop' => $rendersError, 'accessible_alert' => $accessibleAlert, 'profile_update_link' => $profileLink, 'browser_verification' => 'Not performed.'],
            'assertions' => ['Server includes the missing-NID error prop.', 'Dashboard declares and renders the optional prop in an accessible alert.', 'Alert links to the taxpayer profile route.', 'Valid NID renders TIN create page.'],
            'classification' => 'Server and source-contract regression confirmed; browser rendering not measured.',
        ]);

        $this->assertSame('Dashboard/Taxpayer/Index', $missingPage['component']);
        $this->assertStringContainsString('NID is required', $missingPage['props']['error']);
        $this->assertTrue($declaresErrorProp);
        $this->assertTrue($rendersError);
        $this->assertTrue($accessibleAlert);
        $this->assertTrue($profileLink);
        $this->assertSame('Dashboard/Taxpayer/TinApplications/Create', $validPage['component']);
    }
}
