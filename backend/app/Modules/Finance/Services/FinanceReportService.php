<?php

namespace App\Modules\Finance\Services;

use Illuminate\Support\Facades\DB;

/** Bursary dashboard figures (PRD 10.7), computed from invoices and transactions; nothing is estimated. */
class FinanceReportService
{
    public function dashboard(?int $sessionId): array
    {
        $invoices = DB::table('invoices')->where('status', '!=', 'cancelled')->when($sessionId, fn ($q) => $q->where('academic_session_id', $sessionId));
        $tx = DB::table('payment_transactions')->join('invoices', 'invoices.id', '=', 'payment_transactions.invoice_id')
            ->when($sessionId, fn ($q) => $q->where('invoices.academic_session_id', $sessionId));
        $collected = fn () => (clone $tx)->whereIn('payment_transactions.status', ['successful', 'partially_refunded', 'refunded']);
        $net = 'sum(payment_transactions.amount_received - payment_transactions.refunded_amount)';

        return [
            'invoices' => ['count' => (clone $invoices)->count(), 'amount' => (float) (clone $invoices)->sum('total')],
            'outstanding' => [
                'count' => (clone $invoices)->whereIn('status', ['unpaid', 'part_paid'])->count(),
                'amount' => (float) (clone $invoices)->whereIn('status', ['unpaid', 'part_paid'])->sum(DB::raw('total - amount_paid')),
            ],
            'collections' => ['count' => $collected()->count(), 'amount' => (float) $collected()->sum(DB::raw('payment_transactions.amount_received - payment_transactions.refunded_amount'))],
            'pending' => ['count' => (clone $tx)->where('payment_transactions.status', 'pending')->count(), 'amount' => (float) (clone $tx)->where('payment_transactions.status', 'pending')->sum('payment_transactions.amount')],
            'failed' => ['count' => (clone $tx)->where('payment_transactions.status', 'failed')->count()],
            'refunds' => ['count' => (clone $tx)->where('payment_transactions.refunded_amount', '>', 0)->count(), 'amount' => (float) (clone $tx)->sum('payment_transactions.refunded_amount')],
            'by_purpose' => $collected()->groupBy('invoices.purpose')->selectRaw("invoices.purpose as label, {$net} as amount, count(*) as count")->orderBy('label')->get(),
            'by_gateway' => $collected()->groupBy('payment_transactions.gateway')->selectRaw("payment_transactions.gateway as label, {$net} as amount, count(*) as count")->orderBy('label')->get(),
            'by_session' => DB::table('payment_transactions')->join('invoices', 'invoices.id', '=', 'payment_transactions.invoice_id')
                ->leftJoin('academic_sessions', 'academic_sessions.id', '=', 'invoices.academic_session_id')
                ->whereIn('payment_transactions.status', ['successful', 'partially_refunded', 'refunded'])
                ->groupBy('academic_sessions.name')->selectRaw("coalesce(academic_sessions.name, 'No session') as label, {$net} as amount, count(*) as count")->orderBy('label')->get(),
            'by_programme' => $collected()->join('students', 'students.id', '=', 'invoices.student_id')->join('programmes', 'programmes.id', '=', 'students.programme_id')
                ->groupBy('programmes.code')->selectRaw("programmes.code as label, {$net} as amount, count(*) as count")->orderBy('label')->get(),
            'by_faculty' => $collected()->join('students', 'students.id', '=', 'invoices.student_id')->join('programmes', 'programmes.id', '=', 'students.programme_id')
                ->join('org_units as dept', 'dept.id', '=', 'programmes.org_unit_id')->leftJoin('org_units as fac', 'fac.id', '=', 'dept.parent_id')
                ->groupBy('fac.name')->selectRaw("coalesce(fac.name, 'Unassigned') as label, {$net} as amount, count(*) as count")->orderBy('label')->get(),
            'by_category' => DB::table('invoice_lines')->join('invoices', 'invoices.id', '=', 'invoice_lines.invoice_id')
                ->join('fee_items', 'fee_items.id', '=', 'invoice_lines.fee_item_id')->join('fee_categories', 'fee_categories.id', '=', 'fee_items.fee_category_id')
                ->where('invoices.status', '!=', 'cancelled')->when($sessionId, fn ($q) => $q->where('invoices.academic_session_id', $sessionId))
                ->groupBy('fee_categories.name')->selectRaw('fee_categories.name as label, sum(invoice_lines.amount) as invoiced')->orderBy('label')->get(),
        ];
    }
}
