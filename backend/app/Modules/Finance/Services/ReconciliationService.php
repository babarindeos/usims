<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Models\PaymentTransaction;
use App\Modules\Finance\Models\ReconciliationRun;
use App\Modules\Identity\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Matches a gateway or bank settlement report (CSV) against our transactions. Columns are found by
 * header: a reference (reference, rrr, transaction reference), an amount, and optionally a date.
 */
class ReconciliationService
{
    private const REFERENCE = ['reference', 'rrr', 'transaction reference', 'transaction_reference', 'gateway reference', 'payment reference'];

    private const AMOUNT = ['amount', 'amount paid', 'amount_paid', 'credit'];

    private const DATE = ['date', 'paid on', 'paid_on', 'payment date', 'transaction date', 'value date'];

    public function import(string $gateway, UploadedFile $file, User $by): ReconciliationRun
    {
        $handle = fopen($file->getRealPath(), 'r');
        $header = array_map(fn ($h) => mb_strtolower(trim((string) $h, " \t\n\r\0\x0B\xEF\xBB\xBF")), fgetcsv($handle) ?: []);
        $col = fn (array $names) => collect($header)->search(fn ($h) => in_array($h, $names, true));
        [$refCol, $amountCol, $dateCol] = [$col(self::REFERENCE), $col(self::AMOUNT), $col(self::DATE)];
        if ($refCol === false || $amountCol === false) {
            fclose($handle);
            throw ValidationException::withMessages(['file' => 'The file needs a header row with a reference column and an amount column.']);
        }
        $rows = [];
        while (($row = fgetcsv($handle)) !== false) {
            if (count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            $rows[] = [
                'reference' => trim((string) ($row[$refCol] ?? '')),
                'amount' => (float) str_replace([',', '₦', 'NGN', ' '], '', (string) ($row[$amountCol] ?? '0')),
                'date' => $dateCol !== false ? $this->date($row[$dateCol] ?? null) : null,
            ];
        }
        fclose($handle);

        return DB::transaction(function () use ($gateway, $file, $by, $rows) {
            $run = ReconciliationRun::create(['gateway' => $gateway, 'file_name' => mb_substr($file->getClientOriginalName(), 0, 255), 'uploaded_by' => $by->id]);
            $matched = $discrepancies = 0;
            foreach ($rows as $r) {
                $tx = PaymentTransaction::where('gateway', $gateway)->where(fn ($q) => $q->where('gateway_reference', $r['reference'])->orWhere('reference', $r['reference']))
                    ->orderByRaw("status = 'successful' desc")->first();
                [$outcome, $detail] = match (true) {
                    ! $tx => ['not_found', 'No transaction with this reference'],
                    ! in_array($tx->status, ['successful', 'partially_refunded', 'refunded'], true) => ['not_successful', "Our record is {$tx->status}"],
                    abs((float) $tx->amount_received - $r['amount']) > 0.004 => ['amount_mismatch', sprintf('We recorded %.2f', $tx->amount_received)],
                    default => ['matched', null],
                };
                $run->lines()->create([
                    'gateway_reference' => mb_substr($r['reference'], 0, 100), 'amount' => $r['amount'], 'paid_on' => $r['date'],
                    'payment_transaction_id' => $tx?->id, 'outcome' => $outcome, 'detail' => $detail,
                ]);
                if ($outcome === 'matched') {
                    $matched++;
                    $tx->update(['reconciliation_status' => 'matched', 'reconciled_at' => now()]);
                } else {
                    $discrepancies++;
                    $tx?->update(['reconciliation_status' => 'discrepancy', 'reconciled_at' => now()]);
                }
            }
            $run->update(['rows_total' => count($rows), 'matched' => $matched, 'discrepancies' => $discrepancies]);

            return $run;
        });
    }

    /** Successful transactions for the gateway that no report has matched yet. */
    public function unmatched(string $gateway): int
    {
        return PaymentTransaction::where('gateway', $gateway)->where('status', 'successful')->where('reconciliation_status', 'unreconciled')->count();
    }

    private function date(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        try {
            return Carbon::parse(str_replace('/', '-', $value))->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
