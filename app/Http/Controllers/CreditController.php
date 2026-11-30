<?php

namespace App\Http\Controllers;

use App\Aggregates\CreditAccountAggregate;
use App\Casts\MoneyCast;
use App\Enums\LedgerView;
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

        $view = $request->enum('view', LedgerView::class) ?? LedgerView::Balance;

        $transactions = $request
            ->user()
            ->creditTransactions()
            ->whereIn('type', $view->transactionType())
            ->select('*')
            ->selectRaw('SUM(amount) OVER (ORDER BY created_at, id) AS running_total')
            ->withCasts(['running_total' => MoneyCast::class])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate()
            ->withQueryString();

        return Inertia::render('credits/Index', [
            'credits' => $creditAccount->toResource(),
            'transactions' => $transactions->toResourceCollection(),
            'view' => $view->value,
            'views' => LedgerView::createDropdown(),
        ]);
    }

    public function store(CreditStoreRequest $request): RedirectResponse
    {
        $dollars = $request->integer('amount');
        CreditAccountAggregate::retrieve($request->user()->uuid)
            ->purchase(money((string) $dollars))
            ->persist();

        $this->toast("Added \${$dollars} of credit.");

        return back();
    }
}
