<?php

namespace App\Http\Controllers;

use App\Enums\RequestStatus;
use App\Models\ApprovalRequest;
use App\Services\ApproverResolver;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request, ApproverResolver $resolver)
    {
        $user = $request->user();
        $ids = $resolver->actingIds($user);

        $waiting = ApprovalRequest::query()->waitingOn($ids)->where('submitter_id', '!=', $user->id)->count();
        $mine = ApprovalRequest::query()->where('submitter_id', $user->id);

        return view('dashboard', [
            'waitingCount' => $waiting,
            'sentBack' => (clone $mine)->whereIn('status', [RequestStatus::ChangesRequested->value, RequestStatus::Rejected->value])->count(),
            'inReview' => (clone $mine)->where('status', RequestStatus::Pending->value)->count(),
            'approved' => (clone $mine)->where('status', RequestStatus::Approved->value)->count(),
            'overdueOnMe' => ApprovalRequest::query()->waitingOn($ids)->whereNotNull('overdue_flagged_at')->count(),
            'recent' => (clone $mine)->with(['type', 'submitter'])->latest('updated_at')->limit(6)->get(),
            'notices' => $user->notices()->latest('created_at')->latest('id')->limit(6)->get(),
            'delegatedAway' => $resolver->activeDelegationFrom($user),
            'stalled' => $user->isAdmin()
                ? ApprovalRequest::query()->with(['type', 'submitter'])->whereNotNull('overdue_flagged_at')->orderBy('waiting_since')->limit(6)->get()
                : collect(),
        ]);
    }
}
