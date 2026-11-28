<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Models\Invoice;

/**
 * Answers whether a student's school fees for a session meet a requirement, for other modules
 * (course registration) that must not read Finance tables themselves.
 */
class FeeClearance
{
    /** @return array{met: bool, detail: string} */
    public function check(int $studentId, int $sessionId, string $requirement): array
    {
        if ($requirement === 'none') {
            return ['met' => true, 'detail' => 'No fee condition applies.'];
        }
        $invoices = Invoice::where('student_id', $studentId)->where('academic_session_id', $sessionId)
            ->where('purpose', 'school_fees')->where('status', '!=', 'cancelled')->get();
        if ($invoices->isEmpty()) {
            return ['met' => false, 'detail' => 'No school fees invoice for this session yet. Generate it from My fees and payments.'];
        }
        foreach ($invoices as $invoice) {
            $needed = $requirement === 'full' ? (float) $invoice->total : $this->firstInstalment($invoice);
            if ((float) $invoice->amount_paid + 0.004 < $needed) {
                $label = $requirement === 'full' ? 'the full amount' : 'the first instalment';

                return ['met' => false, 'detail' => sprintf('Invoice %s: %s (%s) is not yet paid; %s paid so far.',
                    $invoice->invoice_no, $label, number_format($needed, 2), number_format((float) $invoice->amount_paid, 2))];
            }
        }

        return ['met' => true, 'detail' => $requirement === 'full' ? 'School fees paid in full.' : 'At least the first instalment of school fees is paid.'];
    }

    /** Unpaid balance across every invoice that is not cancelled, for graduation clearance. */
    public function outstanding(int $studentId): float
    {
        return round((float) Invoice::where('student_id', $studentId)->where('status', '!=', 'cancelled')->get()->sum(fn (Invoice $i) => max($i->balance(), 0)), 2);
    }

    private function firstInstalment(Invoice $invoice): float
    {
        $plan = $invoice->snapshot['schedule']['installments'] ?? null;
        if (! $plan) {
            return (float) $invoice->total;
        }

        return round((float) $invoice->total * min((float) $plan[0]['percent'], 100) / 100, 2);
    }
}
