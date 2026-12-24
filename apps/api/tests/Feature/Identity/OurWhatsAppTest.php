<?php

declare(strict_types=1);

use Tests\Support\Workspace;

/* Sprint 30B: our own WhatsApp numbers, set in HQ, on the website and in the in-app help. */
it('shows the sales number on the website and the support number in the app, only when set', function (): void {
    $this->getJson(sharedUrl('sign-up/options'))->assertJsonPath('data.whatsapp', null);
    config(['uwh.website.whatsapp_support' => '+27825550100', 'uwh.website.support_hours' => 'Weekdays 8:00 to 17:00']);
    // No sales number yet: questions go to support.
    $this->getJson(sharedUrl('sign-up/options'))->assertJsonPath('data.whatsapp', ['number' => '+27825550100', 'hours' => 'Weekdays 8:00 to 17:00']);
    config(['uwh.website.whatsapp_sales' => '+27825550199']);
    $this->getJson(sharedUrl('sign-up/options'))->assertJsonPath('data.whatsapp.number', '+27825550199');

    $this->ws = Workspace::create('Gatsheni Holdings');
    $this->origin = 'http://'.$this->ws->host();
    actAs($this->ws, $this->ws->owner);
    api('GET', 'me')->assertJsonPath('data.help.whatsapp.number', '+27825550100');

    config(['uwh.website.whatsapp_support' => 'not a number', 'uwh.website.whatsapp_sales' => '']);
    api('GET', 'me')->assertJsonPath('data.help.whatsapp', null);
});
