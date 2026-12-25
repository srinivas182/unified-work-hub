<?php

declare(strict_types=1);

namespace App\Modules\Drives\Clouds;

use App\Modules\Drives\Models\DriveConnection;
use App\Support\OAuth\OAuthTokens;

/**
 * OneDrive and SharePoint files the person can open, through Microsoft Graph
 * with delegated `Files.ReadWrite.All` (ADR-0129).
 */
final class OneDrive extends Cloud
{
    private const GRAPH = 'https://graph.microsoft.com/v1.0';

    private const SELECT = 'id,name,size,file,folder,webUrl,lastModifiedDateTime,deleted';

    public function key(): string
    {
        return 'microsoft';
    }

    public function label(): string
    {
        return 'OneDrive';
    }

    public function authorizationUrl(string $state): string
    {
        return $this->authority().'/authorize?'.http_build_query([
            'client_id' => $this->clientId(), 'response_type' => 'code', 'redirect_uri' => $this->redirectUri(), 'response_mode' => 'query',
            'scope' => 'offline_access openid email User.Read Files.ReadWrite.All', 'state' => $state, 'prompt' => 'select_account',
        ]);
    }

    public function connect(string $code): array
    {
        $credentials = $this->exchange($code);
        $me = OAuthTokens::http()->withToken((string) $credentials['access_token'])->get(self::GRAPH.'/me', ['$select' => 'mail,userPrincipalName'])->throw();

        return ['address' => strtolower((string) ($me->json('mail') ?? $me->json('userPrincipalName'))), 'credentials' => $credentials];
    }

    public function browse(DriveConnection $c, ?string $folderId, ?string $search): array
    {
        $url = $search !== null && $search !== ''
            ? self::GRAPH."/me/drive/root/search(q='".rawurlencode(str_replace("'", "''", $search))."')"
            : self::GRAPH.'/me/drive/'.($folderId === null || $folderId === 'root' ? 'root' : 'items/'.rawurlencode($folderId)).'/children';
        $items = array_values(array_map(fn (array $f): array => $this->item_($f),
            array_filter((array) $this->check($this->api($c)->get($url, ['$select' => self::SELECT, '$top' => 100]))->json('value'), 'is_array')));
        usort($items, fn (array $a, array $b): int => [$b['folder'], mb_strtolower($a['name'])] <=> [$a['folder'], mb_strtolower($b['name'])]);

        return $items;
    }

    public function item(DriveConnection $c, string $id): ?array
    {
        $response = $this->api($c)->get(self::GRAPH.'/me/drive/items/'.rawurlencode($id), ['$select' => self::SELECT]);
        if ($response->status() === 404) {
            return null;
        }
        $f = (array) $this->check($response)->json();

        return isset($f['deleted']) ? null : $this->item_($f);
    }

    public function upload(DriveConnection $c, string $folderId, ?string $subfolder, string $name, string $bytes, string $mime): string
    {
        // Uploading to a path makes any missing folder on the way.
        $path = implode('/', array_map('rawurlencode', array_filter([$subfolder, $name])));
        $base = $folderId === 'root' ? self::GRAPH.'/me/drive/root' : self::GRAPH.'/me/drive/items/'.rawurlencode($folderId);
        $response = $this->check($this->api($c)->withBody($bytes, $mime)->put("{$base}:/{$path}:/content?@microsoft.graph.conflictBehavior=replace"));

        return (string) $response->json('webUrl');
    }

    protected function tokenUrl(): string
    {
        return $this->authority().'/token';
    }

    protected function clientId(): string
    {
        return (string) config('uwh.inbox.microsoft.client_id');
    }

    protected function clientSecret(): string
    {
        return (string) config('uwh.inbox.microsoft.client_secret');
    }

    private function authority(): string
    {
        return 'https://login.microsoftonline.com/'.rawurlencode((string) config('uwh.inbox.microsoft.tenant', 'common')).'/oauth2/v2.0';
    }

    /**
     * @param  array<array-key, mixed>  $f
     * @return array{id: string, name: string, folder: bool, mime: string|null, size: int|null, modified_at: string|null, web_url: string}
     */
    private function item_(array $f): array
    {
        return ['id' => (string) ($f['id'] ?? ''), 'name' => (string) ($f['name'] ?? ''), 'folder' => isset($f['folder']),
            'mime' => is_string($f['file']['mimeType'] ?? null) ? $f['file']['mimeType'] : null, 'size' => is_numeric($f['size'] ?? null) ? (int) $f['size'] : null,
            'modified_at' => is_string($f['lastModifiedDateTime'] ?? null) ? $f['lastModifiedDateTime'] : null, 'web_url' => (string) ($f['webUrl'] ?? '')];
    }
}
