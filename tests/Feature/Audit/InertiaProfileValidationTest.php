<?php

namespace Tests\Feature\Audit;

class InertiaProfileValidationTest extends AuditValidationTestCase
{
    public function test_app_006_profile_response_serializes_fields_unused_by_vue_and_is_owner_scoped(): void
    {
        [$owner, $ownProfile] = $this->taxpayer(true, ['meta' => ['marker' => 'OWN-SYNTHETIC-MARKER']]);
        [$other, $otherProfile] = $this->taxpayer(true, ['meta' => ['marker' => 'OTHER-SYNTHETIC-MARKER']]);
        $response = $this->actingAs($owner)->get(route('taxpayer.profile.show'), $this->inertiaHeaders());
        $page = $this->inertiaPageData($response);
        $body = $response->getContent();
        $returned = $page['props']['profile'] ?? [];
        $vue = file_get_contents(base_path('resources/js/Pages/Dashboard/Taxpayer/Profile.vue'));
        preg_match_all('/props\.profile\?\.([a-z_]+)/', $vue, $matches);
        $required = array_values(array_unique($matches[1]));
        $returnedKeys = array_keys($returned);
        $unused = array_values(array_diff($returnedKeys, $required));
        $bodyHasOtherMarker = str_contains($body, 'OTHER-SYNTHETIC-MARKER') || str_contains($body, 'other-'.$otherProfile->id.'.jpg');

        $this->auditRecord('APP-006-profile-serialization.json', [
            'finding_id' => 'APP-006', 'test' => __METHOD__,
            'fixture' => 'Two synthetic taxpayer profiles with distinct marker values and dummy document paths; owner requests own profile page.',
            'expected' => 'Returned profile data should be scoped to owner and limited to fields required by the Vue page.',
            'actual' => ['response_status' => $response->getStatusCode(), 'component' => $page['component'] ?? null, 'returned_profile_keys' => $returnedKeys, 'required_profile_keys_detected_from_vue' => $required, 'unused_profile_keys' => $unused, 'profile_json_bytes' => strlen(json_encode($returned, JSON_THROW_ON_ERROR)), 'whole_inertia_payload_bytes' => strlen($body), 'owner_marker_present' => str_contains($body, 'OWN-SYNTHETIC-MARKER'), 'other_marker_present' => $bodyHasOtherMarker, 'profile_owner_id' => $returned['user_id'] ?? null, 'requesting_owner_id' => $owner->id, 'other_user_id' => $other->id],
            'assertions' => ['Own marker is serialized.', 'Other profile marker is absent.', 'Response profile belongs to requesting user.', 'Several returned fields are not consumed by Vue page.'],
            'classification' => 'Serialization inefficiency confirmed; no cross-user exposure observed.',
        ]);

        $this->assertSame('Dashboard/Taxpayer/Profile', $page['component']);
        $this->assertContains('first_name', $required);
        $this->assertContains('nid', $required);
        $this->assertNotEmpty($unused);
        $this->assertSame($owner->id, $returned['user_id']);
        $this->assertStringContainsString('OWN-SYNTHETIC-MARKER', $body);
        $this->assertFalse($bodyHasOtherMarker);
        $this->assertSame($owner->id, $ownProfile->user_id);
    }

    public function test_app_013_missing_nid_error_is_present_in_server_props_but_not_declared_or_rendered_in_vue(): void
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

        $this->auditRecord('APP-013-missing-nid-feedback.json', [
            'finding_id' => 'APP-013', 'test' => __METHOD__,
            'fixture' => 'One synthetic taxpayer without NID and one synthetic taxpayer with NID.',
            'expected' => 'Missing-NID explanation should be surfaced to the taxpayer; valid NID reaches the create form.',
            'actual' => ['missing_nid' => ['status' => $missingResponse->getStatusCode(), 'component' => $missingPage['component'] ?? null, 'error_prop' => $missingPage['props']['error'] ?? null], 'with_nid' => ['status' => $validResponse->getStatusCode(), 'component' => $validPage['component'] ?? null], 'vue_declares_error_prop' => $declaresErrorProp, 'vue_renders_error_prop' => $rendersError, 'browser_verification' => 'Not performed; no browser verification was available in this isolated test procedure.'],
            'assertions' => ['Server includes the missing-NID error prop.', 'Missing-NID route renders dashboard page.', 'Dashboard Vue declares/renders no error prop.', 'Valid NID renders TIN create page.'],
            'classification' => 'Server prop behavior confirmed; user-visible browser rendering not directly verified.',
        ]);

        $this->assertSame('Dashboard/Taxpayer/Index', $missingPage['component']);
        $this->assertStringContainsString('NID is required', $missingPage['props']['error']);
        $this->assertFalse($declaresErrorProp);
        $this->assertFalse($rendersError);
        $this->assertSame('Dashboard/Taxpayer/TinApplications/Create', $validPage['component']);
    }
}
