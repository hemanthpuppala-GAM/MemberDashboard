<?php

namespace App\Services\Mitra;

use App\Models\Mitra\MitraAnswer;
use App\Models\Mitra\MitraShare;
use App\Models\People\Member;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Word of mouth. Every "Forward" makes a share link; opening it shows "Raman sent you this teaching", and
 * passing it on makes a child link, one hop further. Counts are per link, never per receiver: no one is tracked.
 */
class Sharer
{
    /**
     * @param  ?string  $parentToken  "Pass it on": the link this answer was received through
     * @param  ?string  $fromToken  the link that first brought this person to Mitra (remembered on their phone): any
     *                              answer. Used when there is no $parentToken, so chains build without the button.
     */
    public static function create(MitraAnswer $answer, ?string $parentToken, ?string $name, ?Member $member, string $channel, string $lang, ?string $fromToken = null): MitraShare
    {
        $parent = $parentToken ? MitraShare::where('token', $parentToken)->where('answer_id', $answer->id)->first() : null;
        $auto = false;
        if (! $parent && $fromToken) {
            $parent = MitraShare::where('token', $fromToken)->first();
            $auto = $parent !== null;
        }
        // Never link a member's share to their own earlier link (that is not word of mouth).
        if ($parent && $member && $parent->member_id === $member->id) {
            $parent = null;
            $auto = false;
        }
        $share = MitraShare::create([
            'answer_id' => $answer->id,
            'parent_id' => $parent?->id,
            'auto_parent' => $auto,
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
    public static function open(string $token, ?string $visitor = null): ?MitraShare
    {
        $share = MitraShare::where('token', $token)->with('answer')->first();
        if (! $share || ! $share->answer || $share->answer->status === 'hidden') {
            return null;
        }
        // A new device on this link counts as one more person reached. $visitor is a one-way hash.
        if ($visitor !== null && Schema::hasTable('mitra_share_views')
            && DB::table('mitra_share_views')->insertOrIgnore(['share_id' => $share->id, 'visitor' => $visitor, 'created_at' => now()]) > 0) {
            $share->unique_opens++;
        }
        $share->opens++;
        $share->first_opened_at ??= Carbon::now();
        $share->save();

        return $share;
    }

    /**
     * Someone who came through a share link asked their own question, played Guruji's clip, or tapped Subscribe:
     * counted once per device per link.
     */
    public static function action(string $token, string $visitor, string $action): bool
    {
        $col = ['ask' => 'askers', 'play' => 'plays', 'subscribe' => 'subscribes'][$action] ?? null;
        $share = $col ? MitraShare::where('token', $token)->first() : null;
        if (! $share || ! Schema::hasTable('mitra_share_actions')) {
            return false;
        }
        $new = DB::table('mitra_share_actions')->insertOrIgnore(['share_id' => $share->id, 'visitor' => $visitor, 'action' => $action, 'created_at' => now()]) > 0;
        if ($new) {
            $share->increment($col);
        }

        return $new;
    }

    /** For the member's "Share the light" page: teachings they passed on, and how far those travelled. */
    public static function memberStats(Member $member): array
    {
        // The dashboard must not break if the code is deployed a little before `php artisan migrate` runs.
        if (! Schema::hasTable('mitra_shares')) {
            return ['passed_on' => 0, 'reached' => 0, 'chain' => 0, 'askers' => 0];
        }
        $col = Schema::hasColumn('mitra_shares', 'unique_opens') ? 'unique_opens' : 'opens'; // people, not page loads
        $ask = Schema::hasColumn('mitra_shares', 'askers') ? 'askers' : DB::raw('0 as askers');
        $mine = MitraShare::where('member_id', $member->id)->get(['id', $col.' as reach', 'hops', $ask]);
        $reached = (int) $mine->sum('reach');
        $askers = (int) $mine->sum('askers');
        $maxHops = (int) $mine->max('hops');
        $ids = $mine->pluck('id')->all();
        $seen = array_fill_keys($ids, true);
        for ($depth = 0; $ids !== [] && $depth < 30; $depth++) {
            $children = MitraShare::whereIn('parent_id', $ids)->get(['id', $col.' as reach', 'hops', $ask])->reject(fn ($s) => isset($seen[$s->id]));
            $reached += (int) $children->sum('reach');
            $askers += (int) $children->sum('askers');
            $maxHops = max($maxHops, (int) $children->max('hops'));
            $ids = $children->pluck('id')->all();
            foreach ($ids as $id) {
                $seen[$id] = true;
            }
        }

        return ['passed_on' => $mine->count(), 'reached' => $reached, 'chain' => $maxHops, 'askers' => $askers];
    }
}
