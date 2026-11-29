<?php

namespace App\Modules\Registry\Services;

use App\Modules\Admissions\Models\AdmissionCategory;
use App\Modules\Admissions\Models\AdmissionOffer;
use App\Modules\Identity\Services\IdentifierService;
use App\Modules\Institution\Models\AcademicSession;
use App\Modules\Programmes\Models\Programme;
use App\Modules\Registry\Models\MatricFormat;
use Illuminate\Validation\ValidationException;

/**
 * Builds matriculation numbers from the institution's format (PRD 6.5). Tokens:
 *   {YEAR} entry year · {YY} two-digit year · {DEPT} department code · {FAC} faculty or college code
 *   {PROG} programme code · {CAT} admission category code · {LEVEL} entry level · {SEQ:n} sequence padded to n
 * The sequence counts within everything before it, so {YEAR}/{DEPT}/{SEQ:4} numbers each department from 0001 every year.
 */
class MatricNumberService
{
    public const DEFAULT_FORMAT = '{YEAR}/{DEPT}/{SEQ:4}';

    public function __construct(private IdentifierService $identifiers) {}

    public function formatFor(AdmissionOffer $offer): string
    {
        $offer->loadMissing(['programme', 'application.exercise.category']);

        return $this->formatForProgramme($offer->programme, $offer->application->exercise->category);
    }

    /** Must run inside the caller's transaction: the sequence row stays locked until it commits. */
    public function next(AdmissionOffer $offer): string
    {
        $format = $this->formatFor($offer);
        if (! preg_match('/\{SEQ:(\d)\}/', $format, $m)) {
            throw ValidationException::withMessages(['format' => 'The matric number format needs a {SEQ:n} token.']);
        }
        $tokens = $this->tokens($offer);
        $prefix = strtr(substr($format, 0, strpos($format, $m[0])), $tokens);
        $sequence = $this->identifiers->next('matric:'.$prefix);

        return strtr(str_replace($m[0], str_pad((string) $sequence, (int) $m[1], '0', STR_PAD_LEFT), $format), $tokens);
    }

    public function preview(string $format, AdmissionOffer $offer): string
    {
        return $this->sample($format, $this->tokens($offer))['number'];
    }

    /**
     * What the next number would be for a programme, category, session and entry level, without reserving it.
     *
     * @return array{format: string, number: string, sequence: int}
     */
    public function sample(string $format, array $tokens): array
    {
        if (! preg_match('/\{SEQ:(\d)\}/', $format, $m)) {
            throw ValidationException::withMessages(['format' => 'The format needs a sequence token such as {SEQ:4}.']);
        }
        $prefix = strtr(substr($format, 0, strpos($format, $m[0])), $tokens);
        $sequence = $this->identifiers->peek('matric:'.$prefix);

        return ['format' => $format, 'sequence' => $sequence, 'number' => strtr(str_replace($m[0], str_pad((string) $sequence, (int) $m[1], '0', STR_PAD_LEFT), $format), $tokens)];
    }

    public function tokensFor(Programme $programme, AdmissionCategory $category, AcademicSession $session, int $entryLevel): array
    {
        $programme->loadMissing('orgUnit.parent');
        $year = substr($session->name, 0, 4);

        return [
            '{YEAR}' => $year, '{YY}' => substr($year, 2), '{DEPT}' => $programme->orgUnit?->code ?? '',
            '{FAC}' => $programme->orgUnit?->parent?->code ?? '', '{PROG}' => $programme->code,
            '{CAT}' => $category->code, '{LEVEL}' => (string) $entryLevel,
        ];
    }

    /** The active format that would apply to a programme and admission category. */
    public function formatForProgramme(Programme $programme, AdmissionCategory $category): string
    {
        return MatricFormat::where('active', true)
            ->where(fn ($q) => $q->whereNull('admission_category_id')->orWhere('admission_category_id', $category->id))
            ->where(fn ($q) => $q->whereNull('programme_category_id')->orWhere('programme_category_id', $programme->programme_category_id))
            ->get()
            ->sortByDesc(fn ($f) => ($f->admission_category_id ? 2 : 0) + ($f->programme_category_id ? 1 : 0))
            ->first()?->format ?? self::DEFAULT_FORMAT;
    }

    private function tokens(AdmissionOffer $offer): array
    {
        $offer->loadMissing(['programme.orgUnit.parent', 'application.exercise.session', 'application.exercise.category']);

        return $this->tokensFor($offer->programme, $offer->application->exercise->category, $offer->application->exercise->session, (int) $offer->entry_level);
    }
}
