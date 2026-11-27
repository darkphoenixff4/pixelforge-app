<?php

namespace App\Http\Controllers;

use App\Aggregates\CreditAccountAggregate;
use App\Http\Requests\CreditStoreRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CreditController extends Controller
{
    public function index(Request $request): Response
    {
        $creditAccount = $request->user()->creditAccount()->firstOrNew([], [
            'balance' => money(0), 'held' => money(0),
        ]);

        return Inertia::render('credits/Index', [
            'credits' => $creditAccount->toResource(),
            'transactions' => $request->user()->creditTransactions()->latest()->paginate()->toResourceCollection(),
        ]);
    }

    public function store(CreditStoreRequest $request): RedirectResponse
    {
        $dollars = $request->integer('amount');
        CreditAccountAggregate::retrieve($request->user()->uuid)
            ->purchase(money((string) $dollars))
            ->persist();

        Inertia::flash('success', "Added \${$dollars} of credit.");

        return back();
    }
}
