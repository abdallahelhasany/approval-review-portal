<?php

namespace App\Http\Controllers;

use App\Enums\Decision;
use App\Http\Requests\DecisionRequest;
use App\Models\ApprovalRequest;
use App\Services\RequestWorkflow;
use App\Services\WorkflowException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class DecisionController extends Controller
{
    public function store(DecisionRequest $request, ApprovalRequest $approvalRequest, int $position, RequestWorkflow $workflow): RedirectResponse
    {
        Gate::authorize('view', $approvalRequest);

        try {
            $workflow->decide(
                $approvalRequest,
                $request->user(),
                $position,
                Decision::from($request->validated('decision')),
                $request->validated('comment'),
            );
        } catch (WorkflowException $e) {
            return back()->withErrors(['decision' => $e->getMessage()]);
        }

        return redirect()->route('requests.show', $approvalRequest)->with('status', 'Your decision was recorded.');
    }
}
