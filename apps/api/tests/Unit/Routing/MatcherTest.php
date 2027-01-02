<?php

declare(strict_types=1);

use App\Modules\Routing\Models\RoutingRule;
use App\Modules\Routing\Services\Matcher;

function rule(string $name, array $words): RoutingRule
{
    return (new RoutingRule)->forceFill(['name' => $name, 'active' => true, 'channels' => [], 'mailbox_ids' => [], 'words' => $words, 'targets' => []]);
}

function matched(string $text): array
{
    $rules = [rule('Ekasi', ['network', 'server']), rule('Julocode', ['app', 'website'])];

    return array_map(fn (array $m): string => $m['rule']->name, (new Matcher)->matches($rules, ['channel' => 'email', 'mailbox_id' => null, 'subject' => 'Server room', 'text' => $text]));
}

it('ignores words inside web links, email addresses and bare web addresses', function (): void {
    expect(matched("The switch keeps rebooting.\n\nReport it: https://app.unifiedworkhub.co.za/report-abuse?r=v1"))->toBe(['Ekasi'])
        ->and(matched('Thanks, Sizwe | app.khumalo.co.za | www.website-builders.com'))->toBe(['Ekasi'])
        ->and(matched('Write to app@khumalo.co.za'))->toBe(['Ekasi']);
});

it('still matches words in the text, even with a missed space', function (): void {
    expect(matched('Our staff app crashes.Please help'))->toBe(['Ekasi', 'Julocode'])
        ->and(matched('The app is down.Please call'))->toBe(['Ekasi', 'Julocode']);
});
