<?php

declare(strict_types=1);

/** Adds a staff record through the API and links it to a user (Sprint 26 leave tests). */
function leaveRecord(object $t, string $userId, string $name, string $start, ?string $manager): string
{
    $id = api('POST', 'staff', ['company_id' => $t->ekasi, 'full_name' => $name, 'job_title' => 'Technician', 'start_date' => $start, 'manager_id' => $manager])->assertCreated()->json('data.record.id');
    $t->ws->within(fn () => DB::table('staff_records')->where('id', $id)->update(['user_id' => $userId]));

    return $id;
}
