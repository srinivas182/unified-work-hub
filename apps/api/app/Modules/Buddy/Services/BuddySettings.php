<?php

declare(strict_types=1);

namespace App\Modules\Buddy\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Buddy\Models\BuddyNickname;
use App\Modules\Buddy\Models\BuddySetting;
use Illuminate\Contracts\Auth\Factory as AuthFactory;

/** Naming the assistant and choosing its picture, tone and language; each person's nickname for it (Sprint 47B). */
final readonly class BuddySettings
{
    public function __construct(private AuditTrail $audit, private AuthFactory $auth) {}

    /**
     * @param  array{name: string, avatar: string, tone: string, language: string, whatsapp?: bool}  $in
     * @return array<string, mixed>
     */
    public function save(?string $companyId, array $in): array
    {
        $row = BuddySetting::query()->where('company_id', $companyId)->first() ?? new BuddySetting(['company_id' => $companyId]);
        $before = $row->only(['name', 'avatar', 'tone', 'language', 'whatsapp']);
        $row->fill(['name' => trim(strip_tags($in['name'])), 'avatar' => $in['avatar'], 'tone' => $in['tone'], 'language' => $in['language'], 'whatsapp' => (bool) ($in['whatsapp'] ?? $row->whatsapp)])->save();
        $this->audit->record('buddy.settings.updated', 'buddy_settings', $row->id, changes: ['before' => $before, 'after' => $row->only(['name', 'avatar', 'tone', 'language', 'whatsapp'])]);

        return $row->only(['company_id', 'name', 'avatar', 'tone', 'language', 'whatsapp']);
    }

    public function nickname(?string $nickname): void
    {
        $me = (string) $this->auth->guard()->id();
        $nickname = $nickname !== null ? trim(strip_tags($nickname)) : '';
        if ($nickname === '') {
            BuddyNickname::query()->where('user_id', $me)->delete();

            return;
        }
        BuddyNickname::query()->updateOrCreate(['user_id' => $me], ['nickname' => mb_substr($nickname, 0, 40)]);
    }
}
