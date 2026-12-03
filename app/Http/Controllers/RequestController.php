<?php

namespace App\Http\Controllers;

use App\Enums\RequestStatus;
use App\Http\Requests\SaveRequestRequest;
use App\Models\ApprovalRequest;
use App\Models\RequestType;
use App\Services\ApproverResolver;
use App\Services\RequestWorkflow;
use App\Services\WorkflowException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class RequestController extends Controller
{
    public function __construct(private readonly RequestWorkflow $workflow)
    {
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $scope = $request->query('scope', 'mine');
        $query = ApprovalRequest::query()->with(['type', 'submitter']);

        if ($scope === 'all' && $user->isAdmin()) {
            // admins see everything
        } else {
            $scope = 'mine';
            $query->where('submitter_id', $user->id);
        }

        if ($request->filled('status') && RequestStatus::tryFrom($request->query('status'))) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('type')) {
            $query->where('request_type_id', (int) $request->query('type'));
        }
        if ($request->query('flag') === 'overdue') {
            $query->whereNotNull('overdue_flagged_at');
        }

        return view('requests.index', [
            'requests' => $query->latest('updated_at')->latest('id')->paginate(15)->withQueryString(),
            'types' => RequestType::query()->orderBy('name')->get(),
            'scope' => $scope,
            'statuses' => RequestStatus::cases(),
        ]);
    }

    public function create(Request $request)
    {
        $types = RequestType::query()->with('steps.approver')->orderBy('name')->get();
        $selected = $types->firstWhere('id', (int) $request->query('type'));

        return view('requests.create', ['types' => $types, 'type' => $selected]);
    }

    public function store(SaveRequestRequest $request, RequestType $requestType): RedirectResponse
    {
        try {
            $created = $this->workflow->submit($request->user(), $requestType, $request->validated('title'), $request->fieldData());
        } catch (WorkflowException $e) {
            return back()->withInput()->withErrors(['title' => $e->getMessage()]);
        }

        return redirect()->route('requests.show', $created)->with('status', $created->reference.' was submitted.');
    }

    public function show(ApprovalRequest $approvalRequest, ApproverResolver $resolver, Request $http)
    {
        Gate::authorize('view', $approvalRequest);

        $approvalRequest->load(['type', 'submitter']);
        $steps = $approvalRequest->stepsFor()->load(['approver', 'actedBy', 'onBehalfOf']);
        $current = $approvalRequest->currentStep();
        $authority = $current ? $resolver->authority($http->user(), $current) : null;
        $canDecide = $authority !== null
            && $authority['allowed']
            && $approvalRequest->submitter_id !== $http->user()->id;

        return view('requests.show', [
            'req' => $approvalRequest,
            'version' => $approvalRequest->version(),
            'versions' => $approvalRequest->versions()->with('author')->get(),
            'steps' => $steps,
            'current' => $current,
            'canDecide' => $canDecide,
            'onBehalfOf' => $canDecide && $authority['on_behalf_of'] ? $current->approver : null,
            'coveredBy' => $current ? $resolver->activeDelegationFrom($current->approver_id)?->load('delegate') : null,
            'events' => $approvalRequest->events()->with(['actor', 'onBehalfOf'])->get(),
        ]);
    }

    public function edit(ApprovalRequest $approvalRequest)
    {
        Gate::authorize('revise', $approvalRequest);
        $approvalRequest->load('type');
        $lastDecision = $approvalRequest->stepsFor()->first(fn ($s) => in_array($s->status->value, ['rejected', 'changes_requested'], true));

        return view('requests.revise', [
            'req' => $approvalRequest,
            'type' => $approvalRequest->type,
            'version' => $approvalRequest->version(),
            'decision' => $lastDecision?->load('actedBy'),
        ]);
    }

    public function update(SaveRequestRequest $request, ApprovalRequest $approvalRequest): RedirectResponse
    {
        Gate::authorize('revise', $approvalRequest);

        try {
            $updated = $this->workflow->resubmit(
                $approvalRequest,
                $request->user(),
                $request->validated('title'),
                $request->fieldData(),
                $request->validated('note'),
            );
        } catch (WorkflowException $e) {
            return back()->withInput()->withErrors(['title' => $e->getMessage()]);
        }

        return redirect()->route('requests.show', $updated)->with('status', 'Version '.$updated->current_version.' was submitted.');
    }

    public function withdraw(Request $request, ApprovalRequest $approvalRequest): RedirectResponse
    {
        Gate::authorize('withdraw', $approvalRequest);
        $this->workflow->withdraw($approvalRequest, $request->user());

        return redirect()->route('requests.show', $approvalRequest)->with('status', 'The request was withdrawn.');
    }

    public function compare(Request $request, ApprovalRequest $approvalRequest)
    {
        Gate::authorize('view', $approvalRequest);
        $approvalRequest->load('type');

        $numbers = $approvalRequest->versions()->pluck('number');
        $to = (int) $request->query('to', $numbers->max());
        $from = (int) $request->query('from', max($numbers->min(), $to - 1));
        abort_unless($numbers->contains($from) && $numbers->contains($to), 404);

        $a = $approvalRequest->version($from);
        $b = $approvalRequest->version($to);
        $keys = array_values(array_unique(array_merge(
            array_column($approvalRequest->type->fields, 'key'),
            array_keys($a->data),
            array_keys($b->data),
        )));

        return view('requests.compare', [
            'req' => $approvalRequest,
            'numbers' => $numbers,
            'from' => $a,
            'to' => $b,
            'keys' => $keys,
        ]);
    }
}
