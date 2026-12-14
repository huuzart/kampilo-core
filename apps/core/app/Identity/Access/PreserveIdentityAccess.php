<?php

namespace App\Identity\Access;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Release-only preservation operation; never a tenant HTTP or permission-grant operation. */
final class PreserveIdentityAccess
{
    /** @return array{membershipsChanged:int,groupsChanged:int,unclassifiedGroups:int} */
    public function run(): array
    {
        $result = ['membershipsChanged' => 0, 'groupsChanged' => 0, 'unclassifiedGroups' => 0];
        DB::table('organisations')->select('id')->orderBy('id')->chunkById(100, function ($organisations) use (&$result): void {
            foreach ($organisations as $organisation) {
                foreach (['memberships', 'organisation_roles'] as $table) {
                    $cursor = 0;
                    do {
                        $batch = DB::transaction(function () use ($organisation, $table, $cursor): array {
                            // Same lock order as normal Identity & Access mutations; bounded work per commit.
                            DB::table('organisations')->where('id', $organisation->id)->lockForUpdate()->firstOrFail();
                            $rows = DB::table($table)->where('organisation_id', $organisation->id)->where('id', '>', $cursor)
                                ->orderBy('id')->limit(100)->lockForUpdate()->get();
                            $accounts = $table === 'memberships'
                                ? DB::table('users')->whereIn('id', $rows->pluck('user_id'))->get()->keyBy('id')
                                : collect();
                            $changed = 0;
                            $unclassified = 0;
                            foreach ($rows as $row) {
                                $values = [];
                                if ($row->public_id === null) {
                                    $values['public_id'] = (string) Str::uuid7();
                                }
                                if ($table === 'memberships') {
                                    // Contact projection only, copied from this membership's own linked account.
                                    $account = $accounts->get($row->user_id);
                                    if ($account !== null) {
                                        foreach (['first_name' => 'first_name', 'last_name' => 'name', 'email' => 'email'] as $field => $source) {
                                            if ($row->$field === null && is_string($account->$source) && $account->$source !== '') {
                                                $values[$field] = $account->$source;
                                            }
                                        }
                                    }
                                } elseif (! $row->is_protected || $row->type !== 'system' || $row->system_type !== 'administrator') {
                                    // Legacy receipts identify an actor/org, never the original role ID. No inference.
                                    $unclassified++;
                                }
                                if ($values !== []) {
                                    DB::table($table)->where('organisation_id', $organisation->id)->where('id', $row->id)
                                        ->where('version', $row->version)->update([...$values, 'version' => $row->version + 1, 'updated_at' => now()]);
                                    $changed++;
                                }
                            }

                            return ['count' => $rows->count(), 'cursor' => $rows->isEmpty() ? $cursor : (int) $rows->last()->id,
                                'changed' => $changed, 'unclassified' => $unclassified];
                        });
                        $result[$table === 'memberships' ? 'membershipsChanged' : 'groupsChanged'] += $batch['changed'];
                        $result['unclassifiedGroups'] += $batch['unclassified'];
                        $cursor = $batch['cursor'];
                    } while ($batch['count'] === 100);
                }
            }
        }, 'id');

        return $result;
    }
}
