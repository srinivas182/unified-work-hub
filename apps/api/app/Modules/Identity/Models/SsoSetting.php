<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Support\Security\TenantEncrypted;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The workspace's own identity provider (Sprint 45C, ADR-0129).
 *
 * @property string $id
 * @property string $group_id
 * @property string $kind
 * @property string $label
 * @property string $issuer
 * @property string $client_id
 * @property string $client_secret
 * @property list<string> $domains
 * @property bool $enabled
 * @property bool $required
 * @property bool $trust_two_step
 * @property string|null $join_role
 * @property string|null $join_company_id
 * @property Carbon|null $tested_at
 */
final class SsoSetting extends Model
{
    use BelongsToTenant;
    use HasUuids;

    /** @var array<string, mixed> */
    protected $attributes = ['domains' => '[]', 'enabled' => false, 'required' => false, 'trust_two_step' => true];

    protected $fillable = ['kind', 'label', 'issuer', 'client_id', 'client_secret', 'domains', 'enabled', 'required', 'trust_two_step', 'join_role', 'join_company_id', 'tested_at'];

    protected $hidden = ['client_secret'];

    protected function casts(): array
    {
        return ['client_secret' => TenantEncrypted::class, 'domains' => 'array', 'enabled' => 'boolean', 'required' => 'boolean', 'trust_two_step' => 'boolean', 'tested_at' => 'datetime'];
    }

    public function covers(string $email): bool
    {
        $domain = mb_strtolower((string) substr((string) strrchr($email, '@'), 1));

        return $domain !== '' && in_array($domain, $this->domains, true);
    }
}
