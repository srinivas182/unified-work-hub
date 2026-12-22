<?php

declare(strict_types=1);

namespace App\Modules\Home\Services;

use App\Modules\Home\Models\Preference;
use Illuminate\Contracts\Auth\Factory as AuthFactory;

/** How the app looks for you: light or dark, language, and which guided tours you've finished. */
final readonly class PersonalPreferences
{
    public const THEMES = ['system', 'light', 'dark'];

    /** Languages with screens ready; more are added per country (ADR-0032). */
    public const LANGUAGES = ['en-ZA'];

    public const TOURS = ['owner', 'lead', 'staff'];

    public function __construct(private AuthFactory $auth) {}

    /** @return array{theme: string, language: string, tours_done: list<string>, languages: list<string>} */
    public function get(): array
    {
        $p = Preference::query()->find($this->me());

        return ['theme' => $p->theme ?? 'system', 'language' => $p->language ?? 'en-ZA', 'tours_done' => array_values($p->tours_done ?? []), 'languages' => self::LANGUAGES];
    }

    /**
     * @param  list<string>|null  $toursDone
     * @return array{theme: string, language: string, tours_done: list<string>, languages: list<string>}
     */
    public function save(?string $theme, ?string $language, ?array $toursDone): array
    {
        $values = array_filter([
            'theme' => $theme,
            'language' => $language,
            'tours_done' => $toursDone !== null ? array_values(array_unique(array_intersect($toursDone, self::TOURS))) : null,
        ], fn (mixed $v): bool => $v !== null);
        if ($values !== []) {
            Preference::query()->updateOrCreate(['user_id' => $this->me()], $values);
        }

        return $this->get();
    }

    private function me(): string
    {
        $id = $this->auth->guard()->id();

        return $id === null ? throw new \LogicException('Not signed in.') : (string) $id;
    }
}
