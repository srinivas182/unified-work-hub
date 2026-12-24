<?php

declare(strict_types=1);

namespace App\Modules\Hq\Services;

use App\Modules\ControlPlane\Contracts\Cells;
use App\Modules\Hq\Models\HqCellCheck;
use App\Modules\Hq\Models\HqIncident;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * The public status page (Sprint 31B, ADR-0083): each cell is checked every
 * minute from HQ, HQ writes incidents in plain words, and the page is
 * published as static files to separate storage so it stays up when we're down.
 */
final readonly class StatusPage
{
    /** Failed checks in a row before a region shows as down (one blip shows as slow). */
    public const DOWN_AFTER = 3;

    public function __construct(private Cells $cells) {}

    /** Checks every cell's health endpoint once; returns how many answered. */
    public function check(): int
    {
        $ok = 0;
        foreach ($this->cells->serving() as $cell) {
            $started = microtime(true);
            try {
                $up = Http::timeout(5)->acceptJson()->get(rtrim($cell['origin_url'], '/').'/api/v1/health')->successful();
            } catch (\Throwable) {
                $up = false;
            }
            $ms = (int) round((microtime(true) - $started) * 1000);
            $last = HqCellCheck::query()->find($cell['key']);
            $failures = $up ? 0 : ($last->failures ?? 0) + 1;
            HqCellCheck::query()->updateOrCreate(['cell' => $cell['key']], [
                'ok' => $up, 'failures' => $failures, 'response_ms' => $up ? $ms : null, 'checked_at' => now(),
                'down_since' => $up ? null : ($last->down_since ?? now()),
            ]);
            $ok += $up ? 1 : 0;
        }

        return $ok;
    }

    /**
     * What the page shows: each region's state and recent incidents.
     *
     * @return array{state: string, regions: list<array{name: string, state: string}>, incidents: list<array<string, mixed>>, updated_at: string}
     */
    public function snapshot(): array
    {
        $open = HqIncident::query()->whereNull('resolved_at')->get();
        $regions = [];
        foreach ($this->cells->serving() as $cell) {
            $check = HqCellCheck::query()->find($cell['key']);
            $state = match (true) {
                $check !== null && $check->failures >= self::DOWN_AFTER => 'down',
                $check !== null && $check->failures > 0 => 'slow',
                default => 'ok',
            };
            foreach ($open as $incident) {
                if ($incident->cells === [] || in_array($cell['key'], $incident->cells, true)) {
                    $state = self::worse($state, $incident->impact === 'major' ? 'down' : 'slow');
                }
            }
            $regions[] = ['name' => self::regionName($cell['region']), 'state' => $state];
        }
        $states = array_column($regions, 'state');

        return [
            'state' => in_array('down', $states, true) ? 'down' : (in_array('slow', $states, true) ? 'slow' : 'ok'),
            'regions' => $regions,
            'incidents' => array_values(HqIncident::query()->where(fn ($q) => $q->whereNull('resolved_at')->orWhere('resolved_at', '>', now()->subDays(14)))
                ->orderByDesc('started_at')->limit(20)->get()
                ->map(fn (HqIncident $i): array => ['id' => $i->id, 'title' => $i->title, 'status' => $i->status, 'impact' => $i->impact,
                    'started_at' => $i->started_at->toIso8601String(), 'resolved_at' => $i->resolved_at?->toIso8601String(), 'updates' => array_reverse($i->updates)])->all()),
            'updated_at' => Carbon::now()->toIso8601String(),
        ];
    }

    /** Writes status.json and a self-contained page to the status storage, if one is set up. */
    public function publish(): bool
    {
        $disk = (string) config('uwh.status.disk', '');
        if ($disk === '') {
            return false;
        }
        $snapshot = $this->snapshot();
        Storage::disk($disk)->put('status.json', (string) json_encode($snapshot, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), ['visibility' => 'public', 'CacheControl' => 'max-age=30']);
        Storage::disk($disk)->put('index.html', self::html($snapshot), ['visibility' => 'public', 'CacheControl' => 'max-age=30', 'ContentType' => 'text/html; charset=utf-8']);

        return true;
    }

    /** @param  array{state: string, regions: list<array{name: string, state: string}>, incidents: list<array<string, mixed>>, updated_at: string}  $s */
    public static function html(array $s): string
    {
        $e = fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $words = ['ok' => 'Working normally', 'slow' => 'Some problems', 'down' => 'Not working'];
        $colour = ['ok' => '#047857', 'slow' => '#b45309', 'down' => '#b91c1c'];
        $regions = implode('', array_map(fn (array $r): string => "<li><span>{$e($r['name'])}</span><b style=\"color:{$colour[$r['state']]}\">{$words[$r['state']]}</b></li>", $s['regions']));
        $incidents = implode('', array_map(function (array $i) use ($e): string {
            $updates = implode('', array_map(fn (array $u): string => '<p><b>'.$e(ucfirst((string) $u['status'])).'</b> · '.$e(substr((string) $u['at'], 0, 16)).' — '.$e((string) $u['message']).'</p>', (array) $i['updates']));

            return '<article><h3>'.$e((string) $i['title']).'</h3>'.$updates.'</article>';
        }, $s['incidents'])) ?: '<p>No incidents in the last 14 days.</p>';

        return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Unified Work Hub status</title>'
            .'<style>body{font-family:system-ui,sans-serif;max-width:720px;margin:2rem auto;padding:0 1rem;color:#0f172a}header{padding:1rem;border-radius:12px;color:#fff;background:'.$colour[$s['state']].'}ul{list-style:none;padding:0}li{display:flex;justify-content:space-between;padding:.75rem 0;border-bottom:1px solid #e2e8f0}article{border-top:1px solid #e2e8f0;padding:.5rem 0}small{color:#64748b}</style></head><body>'
            .'<header><h1>'.$words[$s['state']].'</h1></header><h2>Regions</h2><ul>'.$regions.'</ul><h2>Incidents</h2>'.$incidents
            .'<p><small>Checked every minute. Updated '.$e(substr($s['updated_at'], 0, 16)).' UTC.</small></p></body></html>';
    }

    private static function worse(string $a, string $b): string
    {
        $rank = ['ok' => 0, 'slow' => 1, 'down' => 2];

        return $rank[$b] > $rank[$a] ? $b : $a;
    }

    private static function regionName(string $region): string
    {
        return match ($region) {
            'jnb', 'za', 'johannesburg', 'Johannesburg' => 'South Africa (Johannesburg)',
            'cpt', 'Cape Town' => 'South Africa (Cape Town)',
            default => 'Workspaces ('.$region.')',
        };
    }
}
