<?php

namespace App\Http\Controllers;

use App\Http\Requests\TransactionRequest;
use App\Models\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class TransactionController extends Controller
{
    public function index(): JsonResponse
    {
        $perPage = min(
            max((int) config('api.per_page', 50), 1),
            max((int) config('api.max_per_page', 100), 1)
        );

        $transactions = Transaction::query()
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->paginate($perPage);

        $summaryRow = Transaction::query()
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) AS total_income")
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) AS total_expense")
            ->selectRaw('COUNT(*) AS total_count')
            ->first();

        $totalIncome = (int) ($summaryRow->total_income ?? 0);
        $totalExpense = (int) ($summaryRow->total_expense ?? 0);

        return response()->json([
            'data' => $transactions->items(),
            'meta' => [
                'current_page' => $transactions->currentPage(),
                'last_page' => $transactions->lastPage(),
                'per_page' => $transactions->perPage(),
                'total' => $transactions->total(),
                'from' => $transactions->firstItem(),
                'to' => $transactions->lastItem(),
            ],
            'links' => [
                'prev' => $transactions->previousPageUrl(),
                'next' => $transactions->nextPageUrl(),
            ],
            'summary' => [
                'total_income' => $totalIncome,
                'total_expense' => $totalExpense,
                'balance' => $totalIncome - $totalExpense,
                'count' => (int) ($summaryRow->total_count ?? 0),
            ],
        ]);
    }

    public function store(TransactionRequest $request): JsonResponse
    {
        $transaction = Transaction::create($request->validated());

        return response()->json([
            'data' => $transaction,
        ], 201);
    }

    public function show(Transaction $transaction): JsonResponse
    {
        return response()->json([
            'data' => $transaction,
        ]);
    }

    public function update(TransactionRequest $request, Transaction $transaction): JsonResponse
    {
        $transaction->update($request->validated());

        return response()->json([
            'data' => $transaction->fresh(),
        ]);
    }

    public function destroy(Transaction $transaction): Response
    {
        $transaction->delete();

        return response()->noContent();
    }
}
