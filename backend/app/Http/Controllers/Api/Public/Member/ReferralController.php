<?php

namespace App\Http\Controllers\Api\Public\Member;

use App\Http\Controllers\Controller;
use App\Models\People\Member;
use App\Services\Mitra\Sharer;
use Illuminate\Http\Request;

class ReferralController extends Controller
{
    public function index(Request $request)
    {
        /** @var Member $member */
        $member = $request->user();

        $referredCount = Member::where('referred_by_code', $member->referral_code)->count();

        return response()->json([
            'referral_code' => $member->referral_code,
            'referred_count' => $referredCount,
            // Dhyana Mitra teachings this member passed on, and how many opens those links (and the links made from them) got.
            'mitra' => Sharer::memberStats($member),
        ]);
    }
}
