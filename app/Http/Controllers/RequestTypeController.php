<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateRequestTypeRequest;
use App\Models\RequestType;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class RequestTypeController extends Controller
{
    public function index()
    {
        Gate::authorize('viewAny', RequestType::class);

        return view('types.index', ['types' => RequestType::query()->with('steps.approver')->orderBy('name')->get()]);
    }

    public function edit(RequestType $requestType)
    {
        Gate::authorize('update', $requestType);

        return view('types.edit', [
            'type' => $requestType->load('steps'),
            'people' => User::query()->orderBy('name')->get(),
        ]);
    }

    public function update(UpdateRequestTypeRequest $request, RequestType $requestType): RedirectResponse
    {
        Gate::authorize('update', $requestType);

        DB::transaction(function () use ($request, $requestType) {
            $requestType->update(['sla_hours' => $request->validated('sla_hours')]);
            $requestType->steps()->delete();
            foreach (array_values($request->validated('steps')) as $i => $step) {
                $requestType->steps()->create([
                    'position' => $i + 1,
                    'name' => $step['name'],
                    'approver_id' => $step['approver_id'],
                ]);
            }
        });

        return redirect()->route('types.index')->with('status', $requestType->name.' chain saved. Requests already in review keep the chain they started with.');
    }
}
