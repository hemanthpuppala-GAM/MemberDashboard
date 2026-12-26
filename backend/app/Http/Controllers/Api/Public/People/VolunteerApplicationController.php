<?php

namespace App\Http\Controllers\Api\Public\People;

use App\Http\Controllers\Controller;
use App\Http\Requests\Public\People\VolunteerApplicationStoreRequest;
use App\Jobs\SendVolunteerAck;
use App\Jobs\SendVolunteerAlert;
use App\Models\Content\VolunteerCategory;
use App\Models\People\VolunteerApplication;
use App\Models\Settings\Setting;
use App\Services\People\MemberLinker;
use App\Services\People\MemberNumbers;
use Illuminate\Support\Facades\Log;

class VolunteerApplicationController extends Controller
{
    public function store(VolunteerApplicationStoreRequest $request)
    {
        $data = $request->validated();

        // Keep `teams` and the single `category_id` (used by admin filters) in step.
        if (empty($data['teams']) && ! empty($data['category_id'])) {
            $data['teams'] = array_values(array_filter([VolunteerCategory::find($data['category_id'])?->slug]));
        }
        if (empty($data['category_id']) && ! empty($data['teams'])) {
            $data['category_id'] = VolunteerCategory::where('slug', $data['teams'][0])->value('id');
        }
        $data['lang'] = strtoupper($data['lang'] ?? 'EN');
        unset($data['consent']);
        $data['consented_at'] = now();
        foreach (['occupation', 'city', 'availability'] as $key) {
            $data[$key] = $data[$key] ?? ''; // NOT NULL columns
        }

        // Like the live site's gaw_volunteer_apply: every volunteer is a member with a GAW number.
        if (MemberNumbers::ready()) {
            [$member] = MemberLinker::findOrCreate($data, 'volunteer');
            $data['member_id'] = $member->id;
            $data['member_num'] = $member->member_num;
        }

        $application = VolunteerApplication::create($data);

        return response()->json($application->toArray() + ['ack_queued' => $this->queueMails($application)], 201);
    }

    /**
     * Acknowledgement to the volunteer, alert to the admin. Always on the database queue, whatever the
     * default is: sending here would hold the form until the mail server answers.
     */
    private function queueMails(VolunteerApplication $application): bool
    {
        try {
            SendVolunteerAck::dispatch($application)->onConnection('database');
            if (Setting::notifyOnSubmission()) {
                SendVolunteerAlert::dispatch($application)->onConnection('database');
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('Could not queue volunteer emails: '.$e->getMessage(), ['application_id' => $application->id]);

            return false;
        }
    }
}
