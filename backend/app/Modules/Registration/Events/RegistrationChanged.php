<?php

namespace App\Modules\Registration\Events;

use App\Modules\Registration\Models\CourseRegistration;
use Illuminate\Foundation\Events\Dispatchable;

/** An approved add/drop was applied. Item ids are course_registration_items rows. Fired after commit. */
class RegistrationChanged
{
    use Dispatchable;

    /** @param list<int> $addedItemIds @param list<int> $droppedItemIds */
    public function __construct(public CourseRegistration $registration, public array $addedItemIds, public array $droppedItemIds) {}
}
