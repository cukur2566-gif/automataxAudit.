<?php

namespace Tests\Feature\Audit;

use App\Models\TinApplication;
use Illuminate\Support\Facades\DB;

class ApplicationListingValidationTest extends AuditValidationTestCase
{
    public function test_app_007_unbounded_listing_returns_10_100_and_500_owned_rows(): void
    {
        [$owner, $profile] = $this->taxpayer();
        [$other, $otherProfile] = $this->taxpayer();
        $this->insertFixtures($owner->id, $profile->id, 1, 10);
        $this->insertFixtures($other->id, $otherProfile->id, 1, 1);
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = ['sql' => $query->sql, 'time_ms' => $query->time];
        });

        $measurements = [];
        foreach ([10, 100, 500] as $targetCount) {
            $currentCount = TinApplication::where('user_id', $owner->id)->count();
            if ($currentCount < $targetCount) {
                $this->insertFixtures($owner->id, $profile->id, $currentCount + 1, $targetCount - $currentCount);
            }
            $queries = [];
            $start = hrtime(true);
            $response = $this->actingAs($owner)->get(route('taxpayer.tin-applications.index'), $this->inertiaHeaders());
            $durationNs = hrtime(true) - $start;
            $body = $response->getContent();
            $page = $this->inertiaPageData($response);
            $records = $page['props']['applications'] ?? [];
            $measurements[] = [
                'available_owned_records' => $targetCount,
                'records_returned' => count($records),
                'records_for_other_taxpayer_returned' => count(array_filter($records, fn (array $record) => ($record['user_id'] ?? null) === $other->id)),
                'select_query_count' => count(array_filter($queries, fn (array $query) => str_starts_with(strtolower(ltrim($query['sql'])), 'select'))),
                'queries' => $queries,
                'taxpayer_profile_relation_serialized' => isset($records[0]['taxpayer_profile']),
                'response_payload_bytes' => strlen($body),
                'request_duration_ms' => round($durationNs / 1_000_000, 3),
            ];
        }

        $this->auditRecord('APP-007-listing-measurements.json', [
            'finding_id' => 'APP-007', 'test' => __METHOD__,
            'fixture' => 'Deterministic synthetic draft rows for one taxpayer at 10, 100, 500; one additional row for a different taxpayer. Fixture inserts occur before each measured request. Request SQL listener is cleared immediately before each request.',
            'expected' => 'The list should be bounded/paginated for growing data; another taxpayer’s rows must remain excluded.',
            'actual' => ['measurements' => $measurements, 'other_taxpayer_available_records' => 1],
            'assertions' => ['Every owned row is returned at each size.', 'Other taxpayer row is excluded.', 'Profile relation is serialized although Vue index does not consume it.'],
            'limitations' => ['Request duration is a single in-process observation and is noisy; use as a before/after comparison only in the same runtime.', 'Memory not measured.', 'Constant query count does not demonstrate N+1.'],
        ]);

        foreach ($measurements as $measurement) {
            $this->assertSame($measurement['available_owned_records'], $measurement['records_returned']);
            $this->assertSame(0, $measurement['records_for_other_taxpayer_returned']);
            $this->assertTrue($measurement['taxpayer_profile_relation_serialized']);
            $this->assertGreaterThan(0, $measurement['response_payload_bytes']);
        }
        $this->assertSame(1, TinApplication::where('user_id', $other->id)->count());
    }

    private function insertFixtures(int $userId, int $profileId, int $start, int $count): void
    {
        $timestamp = now();
        for ($offset = 0; $offset < $count; $offset += 100) {
            $batch = [];
            $limit = min(100, $count - $offset);
            for ($index = 0; $index < $limit; $index++) {
                $number = $start + $offset + $index;
                $batch[] = [
                    'user_id' => $userId,
                    'taxpayer_profile_id' => $profileId,
                    'application_number' => 'AUDIT-LIST-'.$userId.'-'.$number,
                    'status' => 'draft',
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ];
            }
            DB::table('tin_applications')->insert($batch);
        }
    }
}
