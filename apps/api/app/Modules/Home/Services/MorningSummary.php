<?php

declare(strict_types=1);

namespace App\Modules\Home\Services;

/**
 * The morning summary in a few plain lines, from the person's own dashboards:
 * their day, what waits for their approval, and (for owners) the company or group picture.
 */
final readonly class MorningSummary
{
    public function __construct(private Dashboards $dashboards) {}

    /** @return list<string> lines (first is the greeting) */
    public function lines(string $firstName): array
    {
        $views = $this->dashboards->views();
        $lines = ["Good morning {$firstName}. Here’s today:"];
        if (in_array('me', $views, true)) {
            $me = $this->dashboards->build('me', null);
            $jobs = $me['jobs'];
            $lines[] = sprintf('Your jobs: %d due today, %d late, %d open.', $jobs['due_today'], $jobs['overdue'], $jobs['open']);
            $approvals = $me['approvals'];
            if ($approvals['count'] > 0) {
                $first = $approvals['items'][0] ?? null;
                $lines[] = sprintf('Waiting for your approval: %d%s.', $approvals['count'],
                    $first !== null ? ' ('.$first['title'].($first['amount_text'] !== '' ? ' '.$first['amount_text'] : '').')' : '');
            }
        }
        if (in_array('group', $views, true)) {
            $g = $this->dashboards->build('group', null);
            $late = array_filter($g['companies_table'], fn (array $r): bool => $r['late'] > 0);
            $lines[] = sprintf('Group: %d jobs over their time target%s, %d approvals pending.',
                $g['time_targets']['late'],
                $late !== [] ? ' ('.implode(', ', array_map(fn (array $r): string => $r['name'].' '.$r['late'], $late)).')' : '',
                $g['approvals']['pending']);
        } elseif (in_array('company', $views, true)) {
            $c = $this->dashboards->build('company', null);
            $lines[] = sprintf('Company: %d open, %d late, %d over their time target, %d approvals pending.',
                $c['jobs']['open'], $c['jobs']['overdue'], $c['time_targets']['late'], $c['approvals']['pending']);
        } elseif (in_array('team', $views, true)) {
            $t = $this->dashboards->build('team', null);
            $lines[] = sprintf('Team: %d unassigned, %d over their time target, %d messages without an owner.',
                $t['jobs']['unassigned'], $t['time_targets']['late'], $t['inbox']['unassigned']);
        }

        return $lines;
    }
}
