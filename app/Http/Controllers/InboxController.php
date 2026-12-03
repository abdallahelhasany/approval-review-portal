<?php

namespace App\Http\Controllers;

use App\Models\ApprovalRequest;
use App\Services\ApproverResolver;
use Illuminate\Http\Request;

class InboxController extends Controller
{
    public function __invoke(Request $request, ApproverResolver $resolver)
    {
        $user = $request->user();
        $requests = ApprovalRequest::query()
            ->waitingOn($resolver->actingIds($user))
            ->where('submitter_id', '!=', $user->id)
            ->with(['type', 'submitter'])
            ->orderBy('waiting_since')
            ->get()
            ->each(function (ApprovalRequest $r) use ($user) {
                $r->setRelation('stepNow', $r->currentStep()->load('approver'));
            });

        return view('inbox', [
            'requests' => $requests,
            'delegatedAway' => $resolver->activeDelegationFrom($user),
        ]);
    }
}
