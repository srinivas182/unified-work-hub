<?php

declare(strict_types=1);

namespace App\Support\Ai;

use App\Support\Http\ProblemException;
use App\Support\Security\SecurityAlerts;
use App\Support\Tenancy\TenantContextManager;
use Illuminate\Support\Facades\Cache;

/**
 * A daily cap on AI requests (Sprint 54B, ADR-0152), so a bot or an abused
 * free workspace can't run up our AI bill; then the workspace's AI credits
 * (R2, ADR-0168). Each workspace has its own count;
 * work outside a workspace (the public website's assistant, HQ) shares one.
 * The count starts again each day (SAST).
 */
final readonly class MeteredLanguageModel implements LanguageModel
{
    public function __construct(private LanguageModel $inner, private TenantContextManager $tenancy, private ?AiAllowance $allowance = null) {}

    public function available(): bool
    {
        return $this->inner->available();
    }

    public function complete(string $system, array $messages, int $maxTokens = 4000): string
    {
        $this->take();

        return $this->inner->complete($system, $messages, $maxTokens);
    }

    private function take(): void
    {
        $group = $this->tenancy->current()?->groupId;
        $limit = $group !== null ? (int) config('uwh.ai.daily_per_workspace', 1000) : (int) config('uwh.ai.daily_public', 3000);
        $key = 'ai-calls:'.($group ?? 'public').':'.now('Africa/Johannesburg')->toDateString();
        $used = (int) Cache::get($key, 0);
        if ($used >= $limit) {
            SecurityAlerts::raise('ai.limit', 'medium', 'The daily AI request limit was reached', ['limit' => $limit], $group);
            throw new ProblemException(429, 'ai-limit', 'The assistant is resting',
                'The assistant has done a lot today and is resting until tomorrow. Everything else works as normal.');
        }
        Cache::put($key, $used + 1, now('Africa/Johannesburg')->endOfDay()->addHour());
        // R2 (ADR-0168): the workspace's AI credits for the month, then any it bought.
        if ($group !== null) {
            $this->allowance?->spend($group);
        }
    }
}
