<?php

namespace App\Services\Mitra;

use App\Models\Mitra\MitraAnswer;
use App\Models\Mitra\MitraShare;
use App\Models\People\Member;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Word of mouth. Every "Forward" makes a share link; opening it shows "Raman sent you this teaching", and
 * passing it on makes a child link, one hop further. Counts are per link, never per receiver: no one is tracked.
 */
class Sharer
{
    public static function create(MitraAnswer $answer, ?string $parentToken, ?string $name, ?Member $member, string $channel, string $lang): MitraShare
    {
        $parent = $parentToken ? MitraShare::where('token', $parentToken)->where('answer_id', $answer->id)->first() : null;
        $share = MitraShare::create([
            'answer_id' => $answer->id,
            'parent_id' => $parent?->id,
            'member_id' => $member?->id,
            'sharer_name' => MitraShare::cleanName($name),
            'hops' => $parent ? min(999, $parent->hops + 1) : 1,
            'channel' => in_array($channel, MitraShare::CHANNELS, true) ? $channel : 'other',
            'lang' => $lang,
        ]);
        $parent?->increment('passes');

        return $share;
    }

    /** A share link was opened. */
    public static function open(string $token): ?MitraShare
    {
        $share = MitraShare::where('token', $token)->with('answer')->first();
        if (! $share || ! $share->answer || $share->answer->status === 'hidden') {
            return null;
        }
        $share->opens++;
        $share->first_opened_at ??= Carbon::now();
        $share->save();

        return $share;
    }

    /** For the member's "Share the light" page: teachings they passed on, and how far those travelled. */
    public static function memberStats(Member $member): array
    {
        // The dashboard must not break if the code is deployed a little before `php artisan migrate` runs.
        if (! Schema::hasTable('mitra_shares')) {
            return ['passed_on' => 0, 'reached' => 0, 'chain' => 0];
        }
        $mine = MitraShare::where('member_id', $member->id)->get(['id', 'opens', 'hops']);
        $reached = (int) $mine->sum('opens');
        $maxHops = (int) $mine->max('hops');
        $ids = $mine->pluck('id')->all();
        $seen = array_fill_keys($ids, true);
        for ($depth = 0; $ids !== [] && $depth < 30; $depth++) {
            $children = MitraShare::whereIn('parent_id', $ids)->get(['id', 'opens', 'hops'])->reject(fn ($s) => isset($seen[$s->id]));
            $reached += (int) $children->sum('opens');
            $maxHops = max($maxHops, (int) $children->max('hops'));
            $ids = $children->pluck('id')->all();
            foreach ($ids as $id) {
                $seen[$id] = true;
            }
        }

        return ['passed_on' => $mine->count(), 'reached' => $reached, 'chain' => $maxHops];
    }
}
