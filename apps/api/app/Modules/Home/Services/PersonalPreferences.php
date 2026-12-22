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

    public const VIEWS = ['me', 'team', 'company', 'group'];

    /** Tiles a dashboard can show (Sprint 20B); the web app knows how to draw each. */
    public const TILES = ['open', 'due_today', 'overdue', 'over_target', 'on_time', 'approvals', 'unassigned', 'inbox', 'done_7d', 'created_7d'];

    public function __construct(private AuthFactory $auth) {}

    /** @return array{theme: string, language: string, tours_done: list<string>, languages: list<string>, dashboard_tiles: array<string, list<string>>} */
    public function get(): array
    {
        $p = Preference::query()->find($this->me());

        return [
            'theme' => $p->theme ?? 'system',
            'language' => $p->language ?? 'en-ZA',
            'tours_done' => array_values($p->tours_done ?? []),
            'languages' => self::LANGUAGES,
            'dashboard_tiles' => $p->dashboard_tiles ?? [],
        ];
    }

    /**
     * The tiles to show on one dashboard, in order; an empty list puts back the defaults.
     *
     * @param  list<string>  $tiles
     */
    public function saveTiles(string $view, array $tiles): void
    {
        $current = Preference::query()->find($this->me())->dashboard_tiles ?? [];
        $clean = array_values(array_unique(array_intersect($tiles, self::TILES)));
        if ($clean === []) {
            unset($current[$view]);
        } else {
            $current[$view] = $clean;
        }
        Preference::query()->updateOrCreate(['user_id' => $this->me()], ['dashboard_tiles' => $current]);
    }

    /**
     * @param  list<string>|null  $toursDone
     * @return array{theme: string, language: string, tours_done: list<string>, languages: list<string>, dashboard_tiles: array<string, list<string>>}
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
