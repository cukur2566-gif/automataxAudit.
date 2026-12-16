<?php

namespace Tests\Feature\Audit;

use App\Models\TinApplication;
use Illuminate\Support\Facades\DB;

class ApplicationListingValidationTest extends AuditValidationTestCase
{
    public function test_app_007_listing_is_paginated_owner_scoped_and_deterministic_at_10_100_and_500_rows(): void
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
            TinApplication::where('user_id', $owner->id)->orderBy('id')->first()->update(['status' => 'submitted']);
            $queries = [];
            $start = hrtime(true);
            $response = $this->actingAs($owner)->get(route('taxpayer.tin-applications.index'), $this->inertiaHeaders());
            $durationNs = hrtime(true) - $start;
            $body = $response->getContent();
            $page = $this->inertiaPageData($response);
            $pageOneSelectQueryCount = count(array_filter($queries, fn (array $query) => str_starts_with(strtolower(ltrim($query['sql'])), 'select')));
            $paginator = $page['props']['applications'] ?? [];
            $records = $paginator['data'] ?? [];
            $pageTwo = null;
            if ($targetCount > 15) {
                $pageTwoUrl = collect($paginator['links'])->first(fn (array $link) => $link['label'] === '2')['url'] ?? null;
                $this->assertNotNull($pageTwoUrl);
                $pageTwo = $this->inertiaPageData($this->actingAs($owner)->get($pageTwoUrl, $this->inertiaHeaders()))['props']['applications'];
            }
            $measurements[] = [
                'available_owned_records' => $targetCount,
                'records_returned' => count($records),
                'page_two_records_returned' => count($pageTwo['data'] ?? []),
                'total_records' => $paginator['total'] ?? null,
                'last_page' => $paginator['last_page'] ?? null,
                'records_for_other_taxpayer_returned' => count(array_filter($records, fn (array $record) => ($record['user_id'] ?? null) === $other->id)),
                'page_one_select_query_count' => $pageOneSelectQueryCount,
                'queries' => $queries,
                'taxpayer_profile_relation_serialized' => isset($records[0]['taxpayer_profile']),
                'has_submitted' => $page['props']['hasSubmitted'] ?? null,
                'first_page_ids' => array_column($records, 'id'),
                'response_payload_bytes' => strlen($body),
                'request_duration_ms' => round($durationNs / 1_000_000, 3),
            ];
        }

        $this->auditRecord('APP-007-listing-measurements.json', [
            'finding_id' => 'APP-007', 'test' => __METHOD__,
            'fixture' => 'Deterministic synthetic draft rows for one taxpayer at 10, 100, 500; one additional row for a different taxpayer. Fixture inserts occur before each measured request. Request SQL listener is cleared immediately before each request.',
            'expected' => 'The list should be bounded/paginated for growing data; another taxpayer’s rows must remain excluded.',
            'actual' => ['measurements' => $measurements, 'other_taxpayer_available_records' => 1],
            'assertions' => ['At most 15 records per page.', 'Correct pagination totals and reachable links.', 'Other taxpayer is excluded.', 'Stable created_at/id descending order.', 'Owner-wide hasSubmitted remains correct.', 'Unused profile relation is absent.'],
            'limitations' => ['Request duration is a single in-process observation and is noisy; use as a before/after comparison only in the same runtime.', 'Memory not measured.', 'Constant query count does not demonstrate N+1.'],
        ]);

        foreach ($measurements as $measurement) {
            $this->assertSame(min(15, $measurement['available_owned_records']), $measurement['records_returned']);
            $this->assertSame($measurement['available_owned_records'], $measurement['total_records']);
            $this->assertSame((int) ceil($measurement['available_owned_records'] / 15), $measurement['last_page']);
            $this->assertSame(min(15, max(0, $measurement['available_owned_records'] - 15)), $measurement['page_two_records_returned']);
            $this->assertSame(0, $measurement['records_for_other_taxpayer_returned']);
            $this->assertFalse($measurement['taxpayer_profile_relation_serialized']);
            $this->assertTrue($measurement['has_submitted']);
            $this->assertSame($measurement['first_page_ids'], collect($measurement['first_page_ids'])->sortDesc()->values()->all());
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
