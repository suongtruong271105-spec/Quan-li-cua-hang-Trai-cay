<?php

namespace OrderService\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OrderService\Models\Expense;

class ExpenseController
{
    public function index(Request $request): JsonResponse
    {
        if ($request->user('api')?->role !== 'admin') {
            return response()->json([
                'message' => 'Bạn không có quyền xem danh sách chi phí.',
            ], 403);
        }

        $query = Expense::query()->orderBy('expense_date', 'desc')->orderBy('id', 'desc');

        if ($request->filled('category')) {
            $query->where('category', (string) $request->query('category'));
        }

        if ($request->filled('from')) {
            $query->whereDate('expense_date', '>=', (string) $request->query('from'));
        }

        if ($request->filled('to')) {
            $query->whereDate('expense_date', '<=', (string) $request->query('to'));
        }

        if ($request->filled('search')) {
            $keyword = '%'.trim((string) $request->query('search')).'%';
            $query->where(function ($sub) use ($keyword): void {
                $sub->where('title', 'LIKE', $keyword)
                    ->orWhere('note', 'LIKE', $keyword);
            });
        }

        $expenses = $query->get();
        $totalAmount = round((float) $expenses->sum('amount'), 2);

        $byCategory = $expenses
            ->groupBy('category')
            ->map(fn ($group, string $category): array => [
                'category' => $category,
                'count' => $group->count(),
                'total_amount' => round((float) $group->sum('amount'), 2),
            ])
            ->values()
            ->all();

        return response()->json([
            'message' => 'Lấy danh sách chi phí thành công.',
            'data' => $expenses,
            'summary' => [
                'total_count' => $expenses->count(),
                'total_amount' => $totalAmount,
                'formatted_total_amount' => number_format($totalAmount, 0, ',', '.').' đ',
                'by_category' => $byCategory,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if ($request->user('api')?->role !== 'admin') {
            return response()->json([
                'message' => 'Bạn không có quyền thêm chi phí.',
            ], 403);
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', 'in:'.implode(',', Expense::CATEGORIES)],
            'amount' => ['required', 'numeric', 'gt:0'],
            'expense_date' => ['required', 'date'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);

        $expense = Expense::create([
            ...$validated,
            'created_by' => (int) $request->user('api')->getAuthIdentifier(),
        ]);

        return response()->json([
            'message' => 'Tạo khoản chi phí thành công.',
            'data' => $expense,
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if ($request->user('api')?->role !== 'admin') {
            return response()->json([
                'message' => 'Bạn không có quyền cập nhật chi phí.',
            ], 403);
        }

        $expense = Expense::find($id);
        if (! $expense) {
            return response()->json(['message' => "Không tìm thấy khoản chi phí #{$id}."], 404);
        }

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'category' => ['sometimes', 'required', 'string', 'in:'.implode(',', Expense::CATEGORIES)],
            'amount' => ['sometimes', 'required', 'numeric', 'gt:0'],
            'expense_date' => ['sometimes', 'required', 'date'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);

        $expense->update($validated);

        return response()->json([
            'message' => 'Cập nhật khoản chi phí thành công.',
            'data' => $expense,
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($request->user('api')?->role !== 'admin') {
            return response()->json([
                'message' => 'Bạn không có quyền xóa chi phí.',
            ], 403);
        }

        $expense = Expense::find($id);
        if (! $expense) {
            return response()->json(['message' => "Không tìm thấy khoản chi phí #{$id}."], 404);
        }

        $expense->delete();

        return response()->json([
            'message' => 'Đã xóa khoản chi phí thành công.',
        ]);
    }
}
