<?php

declare(strict_types=1);

namespace App\Modules\Clients\Services;

use App\Modules\Clients\Contracts\ClientDirectory;
use App\Modules\Clients\Contracts\ClientRef;
use App\Modules\Clients\Models\Client;

/** The client list for other modules (routing, later invoicing). */
final readonly class Directory implements ClientDirectory
{
    public function names(array $clientIds): array
    {
        if ($clientIds === []) {
            return [];
        }

        return Client::query()->whereIn('id', $clientIds)->get(['id', 'name'])->mapWithKeys(fn (Client $c): array => [$c->id => $c->name])->all();
    }

    public function exists(string $clientId): bool
    {
        return Client::query()->whereKey($clientId)->exists();
    }

    public function findByContact(?string $email, ?string $phone): ?ClientRef
    {
        $client = $this->lookup(Contacts::email($email), Contacts::phone($phone));

        return $client === null ? null : $this->ref($client);
    }

    public function remember(string $name, ?string $email, ?string $phone, string $companyId): ClientRef
    {
        $email = Contacts::email($email);
        $phone = Contacts::phone($phone);
        $client = $this->lookup($email, $phone);
        if ($client === null) {
            $client = Client::query()->create([
                'name' => mb_substr(trim($name) !== '' ? trim($name) : ($email ?? $phone ?? 'Client'), 0, 120),
                'emails' => array_values(array_filter([$email])),
                'phones' => array_values(array_filter([$phone])),
                'home_company_id' => $companyId,
                'company_ids' => [$companyId],
            ]);
        } elseif (! in_array($companyId, $client->company_ids, true)) {
            $client->forceFill(['company_ids' => [...$client->company_ids, $companyId], 'home_company_id' => $client->home_company_id ?? $companyId])->save();
        }

        return $this->ref($client);
    }

    private function lookup(?string $email, ?string $phone): ?Client
    {
        if ($email !== null && ($found = Client::query()->whereJsonContains('emails', $email)->first()) !== null) {
            return $found;
        }

        return $phone !== null ? Client::query()->whereJsonContains('phones', $phone)->first() : null;
    }

    private function ref(Client $client): ClientRef
    {
        return new ClientRef($client->id, $client->name, $client->home_company_id, $client->company_ids);
    }
}
