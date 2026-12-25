<?php

declare(strict_types=1);

namespace App\Modules\Drives\Clouds;

use App\Modules\Drives\Models\DriveConnection;
use App\Support\OAuth\AccessRefused;
use App\Support\OAuth\OAuthTokens;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * OneDrive (Microsoft Graph) or Google Drive, connected by the person
 * themselves with delegated access to their own files (Sprint 45C).
 *
 * Items come back as: id, name, folder or not, type, size, when changed and
 * the address that opens it in Drive.
 *
 * @phpstan-type Item array{id: string, name: string, folder: bool, mime: string|null, size: int|null, modified_at: string|null, web_url: string}
 */
abstract class Cloud
{
    abstract public function key(): string;

    abstract public function label(): string;

    abstract public function authorizationUrl(string $state): string;

    /** @return array{address: string, credentials: array<string, mixed>} */
    abstract public function connect(string $code): array;

    /**
     * A folder's contents, or what matches a search, folders first.
     *
     * @return list<Item>
     *
     * @throws AccessRefused
     */
    abstract public function browse(DriveConnection $c, ?string $folderId, ?string $search): array;

    /**
     * One item, checked the person can open it; null if gone.
     *
     * @return Item|null
     *
     * @throws AccessRefused
     */
    abstract public function item(DriveConnection $c, string $id): ?array;

    /**
     * Saves a file into a folder (and a month folder inside it when given); returns its address.
     *
     * @throws AccessRefused
     */
    abstract public function upload(DriveConnection $c, string $folderId, ?string $subfolder, string $name, string $bytes, string $mime): string;

    abstract protected function tokenUrl(): string;

    abstract protected function clientId(): string;

    abstract protected function clientSecret(): string;

    public function configured(): bool
    {
        return $this->clientId() !== '' && $this->clientSecret() !== '';
    }

    protected function redirectUri(): string
    {
        return (string) config('uwh.drives.oauth_redirect');
    }

    /** @return array<string, mixed> */
    protected function exchange(string $code): array
    {
        return OAuthTokens::exchange($this->tokenUrl(), $this->clientId(), $this->clientSecret(), $this->redirectUri(), $code);
    }

    /** @throws AccessRefused */
    protected function api(DriveConnection $c): PendingRequest
    {
        $token = OAuthTokens::accessToken($c->credentials ?? [], $this->tokenUrl(), $this->clientId(), $this->clientSecret(),
            function (array $tokens) use ($c): void {
                $c->forceFill(['credentials' => $tokens])->save();
            });

        return OAuthTokens::http()->withToken($token);
    }

    /** @throws AccessRefused */
    protected function check(Response $response): Response
    {
        if (in_array($response->status(), [401, 403], true)) {
            throw new AccessRefused('Access refused ('.$response->status().').');
        }

        return $response->throw();
    }
}
