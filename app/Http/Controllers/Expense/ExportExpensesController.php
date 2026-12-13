<?php

declare(strict_types=1);

namespace App\Http\Controllers\Expense;

use App\Actions\Expense\WriteExpensesCsvAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Expense\IndexExpenseRequest;
use App\Models\User;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ExportExpensesController extends Controller
{
    public function __invoke(IndexExpenseRequest $request, WriteExpensesCsvAction $writeCsv): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        $month = $request->month();

        return response()->streamDownload(function () use ($user, $month, $writeCsv): void {
            $stream = fopen('php://output', 'w');

            if ($stream === false) {
                return;
            }

            $writeCsv($user, $month, $stream);

            fclose($stream);
        }, 'gastos-'.$month->format('Y-m').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
