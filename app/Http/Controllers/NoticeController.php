<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NoticeController extends Controller
{
    public function index(Request $request)
    {
        return view('notices', ['notices' => $request->user()->notices()->with('request')->latest('created_at')->latest('id')->paginate(25)]);
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->notices()->whereNull('read_at')->update(['read_at' => now()]);

        return back();
    }
}
