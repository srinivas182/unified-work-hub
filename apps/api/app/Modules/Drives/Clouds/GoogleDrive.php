<?php

declare(strict_types=1);

namespace App\Modules\Drives\Clouds;

use App\Modules\Drives\Models\DriveConnection;
use App\Support\OAuth\OAuthTokens;
use Illuminate\Support\Str;

/**
 * Google Drive. `drive.readonly` to browse and attach (a restricted scope:
 * Google's verification is a go-live task, ADR-0129) and `drive.file` to
 * save invoice copies into files we create.
 */
final class GoogleDrive extends Cloud
{
    private const API = 'https://www.googleapis.com/drive/v3/files';

    private const FIELDS = 'id,name,mimeType,size,modifiedTime,webViewLink,trashed';

    private const FOLDER = 'application/vnd.google-apps.folder';

    public function key(): string
    {
        return 'google';
    }

    public function label(): string
    {
        return 'Google Drive';
    }

    public function authorizationUrl(string $state): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => $this->clientId(), 'response_type' => 'code', 'redirect_uri' => $this->redirectUri(),
            'scope' => 'openid email https://www.googleapis.com/auth/drive.readonly https://www.googleapis.com/auth/drive.file',
            'state' => $state, 'access_type' => 'offline', 'prompt' => 'consent select_account', 'include_granted_scopes' => 'true',
        ]);
    }

    public function connect(string $code): array
    {
        $credentials = $this->exchange($code);
        $info = OAuthTokens::http()->withToken((string) $credentials['access_token'])->get('https://openidconnect.googleapis.com/v1/userinfo')->throw();

        return ['address' => strtolower((string) $info->json('email')), 'credentials' => $credentials];
    }

    public function browse(DriveConnection $c, ?string $folderId, ?string $search): array
    {
        $q = $search !== null && $search !== ''
            ? "name contains '".str_replace(['\\', "'"], ['\\\\', "\\'"], $search)."' and trashed = false"
            : "'".str_replace(['\\', "'"], ['\\\\', "\\'"], $folderId ?? 'root')."' in parents and trashed = false";
        $response = $this->check($this->api($c)->get(self::API, ['q' => $q, 'fields' => 'files('.self::FIELDS.')', 'pageSize' => 100,
            'orderBy' => 'folder,name', 'supportsAllDrives' => 'true', 'includeItemsFromAllDrives' => 'true']));

        return array_values(array_map(fn (array $f): array => $this->item_($f), array_filter((array) $response->json('files'), 'is_array')));
    }

    public function item(DriveConnection $c, string $id): ?array
    {
        $response = $this->api($c)->get(self::API.'/'.rawurlencode($id), ['fields' => self::FIELDS, 'supportsAllDrives' => 'true']);
        if ($response->status() === 404) {
            return null;
        }
        $f = (array) $this->check($response)->json();

        return ($f['trashed'] ?? false) === true ? null : $this->item_($f);
    }

    public function upload(DriveConnection $c, string $folderId, ?string $subfolder, string $name, string $bytes, string $mime): string
    {
        $parent = $folderId;
        if ($subfolder !== null) {
            $escaped = str_replace(['\\', "'"], ['\\\\', "\\'"], $subfolder);
            $found = $this->check($this->api($c)->get(self::API, ['q' => "'".str_replace("'", "\\'", $folderId)."' in parents and name = '{$escaped}' and mimeType = '".self::FOLDER."' and trashed = false",
                'fields' => 'files(id)', 'supportsAllDrives' => 'true', 'includeItemsFromAllDrives' => 'true']))->json('files.0.id');
            $parent = is_string($found) ? $found : (string) $this->check($this->api($c)->post(self::API.'?supportsAllDrives=true',
                ['name' => $subfolder, 'mimeType' => self::FOLDER, 'parents' => [$folderId]]))->json('id');
        }
        $boundary = 'uwh'.Str::random(24);
        $body = "--{$boundary}\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n".json_encode(['name' => $name, 'parents' => [$parent]])
            ."\r\n--{$boundary}\r\nContent-Type: {$mime}\r\n\r\n{$bytes}\r\n--{$boundary}--";
        $response = $this->check($this->api($c)->withBody($body, "multipart/related; boundary={$boundary}")
            ->post('https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart&supportsAllDrives=true&fields=id,webViewLink'));

        return (string) $response->json('webViewLink');
    }

    protected function tokenUrl(): string
    {
        return 'https://oauth2.googleapis.com/token';
    }

    protected function clientId(): string
    {
        return (string) config('uwh.inbox.google.client_id');
    }

    protected function clientSecret(): string
    {
        return (string) config('uwh.inbox.google.client_secret');
    }

    /**
     * @param  array<array-key, mixed>  $f
     * @return array{id: string, name: string, folder: bool, mime: string|null, size: int|null, modified_at: string|null, web_url: string}
     */
    private function item_(array $f): array
    {
        $mime = is_string($f['mimeType'] ?? null) ? $f['mimeType'] : null;

        return ['id' => (string) ($f['id'] ?? ''), 'name' => (string) ($f['name'] ?? ''), 'folder' => $mime === self::FOLDER, 'mime' => $mime,
            'size' => is_numeric($f['size'] ?? null) ? (int) $f['size'] : null, 'modified_at' => is_string($f['modifiedTime'] ?? null) ? $f['modifiedTime'] : null,
            'web_url' => is_string($f['webViewLink'] ?? null) ? $f['webViewLink'] : 'https://drive.google.com/open?id='.rawurlencode((string) ($f['id'] ?? ''))];
    }
}
