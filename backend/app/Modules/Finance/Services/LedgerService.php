<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Models\LedgerEntry;
use App\Modules\Finance\Models\PaymentTransaction;
use Illuminate\Support\Facades\Auth;

/** The student's financial account: debits raise what is owed, credits reduce it. Entries are never changed. */
class LedgerService
{
    public function post(Invoice $invoice, string $type, string $description, float $debit, float $credit, ?PaymentTransaction $transaction = null): LedgerEntry
    {
        return LedgerEntry::create([
            'person_id' => $invoice->person_id, 'student_id' => $invoice->student_id, 'invoice_id' => $invoice->id,
            'payment_transaction_id' => $transaction?->id, 'entry_type' => $type, 'description' => $description,
            'debit' => round($debit, 2), 'credit' => round($credit, 2), 'user_id' => Auth::id(),
        ]);
    }

    /** Entries for a person with the running balance after each one. */
    public function statement(int $personId): array
    {
        $balance = 0.0;

        return LedgerEntry::with('invoice')->where('person_id', $personId)->orderBy('id')->get()->map(function ($e) use (&$balance) {
            $balance = round($balance + (float) $e->debit - (float) $e->credit, 2);

            return [
                'id' => $e->id, 'date' => $e->created_at->toIso8601String(), 'type' => $e->entry_type, 'description' => $e->description,
                'invoice_no' => $e->invoice?->invoice_no, 'debit' => (float) $e->debit, 'credit' => (float) $e->credit, 'balance' => $balance,
            ];
        })->all();
    }
}
