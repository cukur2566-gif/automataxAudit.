<?php

namespace Tests\Feature\Audit;

use App\Enums\Role;
use App\Models\User;
use Throwable;

class AuthorizationInfrastructureValidationTest extends AuditValidationTestCase
{
    public function test_app_004_resource_actions_fail_closed_for_owner_and_non_owner(): void
    {
        [$owner, $profile] = $this->taxpayer();
        [$nonOwner] = $this->taxpayer();
        $resource = $this->newApplication($owner, $profile);
        $before = $resource->fresh()->only(['id', 'user_id', 'status', 'notes']);
        $this->withoutExceptionHandling();
        $results = [];

        foreach (['owner' => $owner, 'non-owner taxpayer' => $nonOwner] as $actorName => $actor) {
            foreach ([
                'show' => fn () => $this->actingAs($actor)->get(route('taxpayer.tin-applications.show', $resource)),
                'edit' => fn () => $this->actingAs($actor)->get(route('taxpayer.tin-applications.edit', $resource)),
                'update' => fn () => $this->actingAs($actor)->put(route('taxpayer.tin-applications.update', $resource), ['notes' => 'Synthetic attempted update']),
                'delete' => fn () => $this->actingAs($actor)->delete(route('taxpayer.tin-applications.destroy', $resource)),
            ] as $action => $request) {
                try {
                    $response = $request();
                    $results[$actorName][$action] = ['status' => $response->getStatusCode(), 'exception' => null];
                } catch (Throwable $exception) {
                    $results[$actorName][$action] = ['status' => null, 'exception' => get_class($exception).': '.$exception->getMessage()];
                }
            }
        }

        $this->withExceptionHandling();
        auth()->guard()->logout();
        $guestResults = [];
        foreach ([
            'show' => fn () => $this->get(route('taxpayer.tin-applications.show', $resource)),
            'edit' => fn () => $this->get(route('taxpayer.tin-applications.edit', $resource)),
            'update' => fn () => $this->put(route('taxpayer.tin-applications.update', $resource), ['notes' => 'Guest write']),
            'delete' => fn () => $this->delete(route('taxpayer.tin-applications.destroy', $resource)),
        ] as $action => $request) {
            $response = $request();
            $guestResults[$action] = $response->getStatusCode();
        }
        $wrongRole = User::factory()->create(['role' => Role::ADMIN->value]);
        $wrongRoleResults = [];
        foreach ([
            'show' => fn () => $this->actingAs($wrongRole)->get(route('taxpayer.tin-applications.show', $resource)),
            'edit' => fn () => $this->actingAs($wrongRole)->get(route('taxpayer.tin-applications.edit', $resource)),
            'update' => fn () => $this->actingAs($wrongRole)->put(route('taxpayer.tin-applications.update', $resource), ['notes' => 'Wrong-role write']),
            'delete' => fn () => $this->actingAs($wrongRole)->delete(route('taxpayer.tin-applications.destroy', $resource)),
        ] as $action => $request) {
            $wrongRoleResults[$action] = $request()->getStatusCode();
        }
        $after = $resource->fresh()->only(['id', 'user_id', 'status', 'notes']);
        $authorizeAvailable = method_exists(new \App\Http\Controllers\Taxpayer\TinApplicationController(), 'authorize');

        $this->auditRecord('APP-004-authorization-infrastructure.json', [
            'finding_id' => 'APP-004', 'test' => __METHOD__,
            'fixture' => 'Synthetic draft owned by one taxpayer; separate taxpayer, guest, and admin-role user.',
            'expected' => 'Owner may reach permitted draft actions; non-owner and wrong-role actors are denied; guest is redirected.',
            'actual' => ['owner_and_non_owner_actions' => $results, 'guest_statuses' => $guestResults, 'wrong_role_statuses' => $wrongRoleResults, 'state_before' => $before, 'state_after' => $after, 'authorize_method_available' => $authorizeAvailable],
            'assertions' => ['Owner and non-owner resource actions throw the same undefined authorize() Error before access-control decisions.', 'Guest requests redirect to login.', 'Wrong-role request is forbidden.', 'No database state changed.'],
            'classification' => 'Authorization infrastructure failure confirmed; no unauthorized access demonstrated; fail-closed behavior observed.',
        ]);

        foreach (['owner', 'non-owner taxpayer'] as $actor) {
            foreach (['show', 'edit', 'update', 'delete'] as $action) {
                $this->assertStringContainsString('Call to undefined method App\\Http\\Controllers\\Taxpayer\\TinApplicationController::authorize()', $results[$actor][$action]['exception']);
            }
        }
        $this->assertSame(['show' => 302, 'edit' => 302, 'update' => 302, 'delete' => 302], $guestResults);
        $this->assertSame(['show' => 403, 'edit' => 403, 'update' => 403, 'delete' => 403], $wrongRoleResults);
        $this->assertFalse($authorizeAvailable);
        $this->assertSame($before, $after);
    }
}
