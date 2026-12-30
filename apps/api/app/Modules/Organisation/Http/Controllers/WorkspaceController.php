<?php

declare(strict_types=1);

namespace App\Modules\Organisation\Http\Controllers;

use App\Modules\Organisation\Contracts\Organisations;
use App\Modules\Organisation\Http\Presenters\CompanyPresenter;
use App\Modules\Organisation\Models\Company;
use App\Modules\Organisation\Services\CompanyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class WorkspaceController
{
    /**
     * Workspace for this web address.
     *
     * Public details for the sign-in page: the workspace name and the branding
     * of the company this address belongs to (the group's first company on
     * the group's own address).
     *
     * @unauthenticated
     */
    public function show(Request $request, Organisations $organisations, CompanyPresenter $presenter): JsonResponse
    {
        $group = $organisations->currentGroup() ?? throw new NotFoundHttpException;
        $company = $this->company($request);

        return response()->json(['data' => [
            'name' => $group->name,
            'slug' => $group->slug,
            // Paused by HQ: the sign-in page explains instead of showing the form.
            'suspended' => (bool) $request->attributes->get('uwh.workspace_suspended', false),
            // Quarantined by HQ (Sprint 31C): the app shows a read-only bar.
            'read_only' => (bool) $request->attributes->get('uwh.workspace_read_only', false),
            'company' => $company === null ? null : $presenter->branding($company),
        ]]);
    }

    /**
     * App manifest for this web address.
     *
     * Lets people add the company's own app to their phone's home screen,
     * with its name, colour and icon (ADR-0032).
     *
     * @unauthenticated
     */
    public function manifest(Request $request, Organisations $organisations, CompanyService $companies): Response
    {
        $group = $organisations->currentGroup() ?? throw new NotFoundHttpException;
        $company = $this->company($request);
        $name = $company->name ?? $group->name;
        $colour = $company->brand_color ?? '#0F766E';
        $logo = $company !== null ? $companies->logoUrl($company) : null;
        $icons = $logo !== null ? [['src' => $logo, 'sizes' => '512x512', 'purpose' => 'any']] : [];
        $icons[] = ['src' => url('/api/v1/workspace/icon.svg'.($company !== null ? '?company='.$company->id : '')), 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any maskable'];

        return response((string) json_encode([
            'name' => $name,
            'short_name' => mb_substr($name, 0, 12),
            'start_url' => '/',
            'display' => 'standalone',
            'background_color' => '#F5F7FA',
            'theme_color' => $colour,
            'icons' => $icons,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 200, [
            'Content-Type' => 'application/manifest+json',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * Icon for a company without a logo: its first letter on its colour.
     *
     * @unauthenticated
     */
    public function icon(Request $request, Organisations $organisations): Response
    {
        $organisations->currentGroup() ?? throw new NotFoundHttpException;
        $requested = $request->query('company');
        $company = is_string($requested) && Str::isUuid($requested) ? Company::query()->active()->find($requested) : $this->company($request);
        $colour = $company !== null && is_string($company->brand_color) && preg_match('/^#[0-9A-Fa-f]{6}$/', $company->brand_color) === 1 ? $company->brand_color : '#0F766E';
        $letter = htmlspecialchars(mb_strtoupper(mb_substr(trim((string) ($company->name ?? 'U')), 0, 1)), ENT_QUOTES | ENT_XML1);
        $text = self::luminance($colour) > 0.4 ? '#1B2638' : '#FFFFFF';
        $svg = <<<SVG
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"><rect width="512" height="512" rx="112" fill="{$colour}"/><text x="256" y="256" dy=".35em" text-anchor="middle" font-family="Inter, Arial, sans-serif" font-size="300" font-weight="700" fill="{$text}">{$letter}</text></svg>
        SVG;

        return response($svg, 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'public, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }

    /**
     * The company this address belongs to. On the group's own address: the company named
     * like the group (the holding company), else the group's first company.
     */
    private function company(Request $request): ?Company
    {
        $companyId = $request->attributes->get('uwh.company_id');
        if (is_string($companyId)) {
            return Company::query()->active()->find($companyId);
        }
        $group = app(Organisations::class)->currentGroup();

        return ($group !== null ? Company::query()->active()->where('name', $group->name)->oldest()->first() : null)
            ?? Company::query()->active()->oldest()->first();
    }

    private static function luminance(string $hex): float
    {
        $c = array_map(fn (int $i): float => hexdec(substr($hex, $i, 2)) / 255, [1, 3, 5]);
        $c = array_map(fn (float $v): float => $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, $c);

        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    }
}
