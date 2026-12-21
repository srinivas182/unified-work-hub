<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\Hq\Models\HqAuditEvent;
use App\Modules\Hq\Models\HqStaff;
use App\Modules\Hq\Models\Template;
use App\Modules\Hq\Services\HqAccess;
use App\Modules\Hq\Services\HqAudit;
use App\Support\Features\FeatureFlags;
use App\Support\Modules\ModuleManifest;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** Module and template registry (skeleton), feature list, and the HQ audit log. */
final readonly class RegistryController
{
    public function __construct(private ModuleRegistry $modules, private HqAudit $audit) {}

    /**
     * Modules.
     *
     * Every module, read from its manifest: what it is, where it runs, and
     * what it declares. Packages choose from these.
     *
     * @response array{data: list<array{key: string, name: string, description: string, version: string, core: bool, roles: list<string>, permissions: int, audit_events: int}>, features: list<array{key: string, description: string}>}
     */
    public function modules(): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::CUSTOMERS_VIEW);

        return response()->json([
            'data' => array_values(array_map(static fn (ModuleManifest $m): array => [
                'key' => $m->key,
                'name' => $m->name,
                'description' => $m->description,
                'version' => $m->version,
                'core' => $m->core,
                'roles' => $m->roles,
                'permissions' => count($m->permissions),
                'audit_events' => count($m->auditEvents),
            ], $this->modules->all())),
            'features' => array_map(static fn (string $f): array => ['key' => $f, 'description' => FeatureFlags::describe($f)], FeatureFlags::ALL),
        ]);
    }

    /**
     * Templates.
     *
     * Industry packs, workflows, forms and reports (registry skeleton; their
     * contents arrive with the industry sprints).
     *
     * @response array{data: list<array<string, mixed>>}
     */
    public function templates(): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::CUSTOMERS_VIEW);

        return response()->json(['data' => Template::query()->orderBy('kind')->orderBy('name')->get()->values()->all()]);
    }

    /** Register a template, or update one by key. */
    public function saveTemplate(Request $request): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::REGISTRY_MANAGE);
        $data = $request->validate([
            'key' => ['required', 'string', 'max:60', 'regex:/^[a-z][a-z0-9-]*$/'],
            'name' => ['required', 'string', 'max:80'],
            'kind' => ['required', Rule::in(Template::KINDS)],
            'industry' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:500'],
            'status' => ['required', 'in:draft,published,retired'],
            'requires_modules' => ['present', 'array'],
            'requires_modules.*' => ['string', Rule::in(array_keys($this->modules->all()))],
        ]);
        $template = Template::query()->updateOrCreate(['key' => $data['key']], $data);
        $this->audit->record('hq.template.saved', 'template', $template->id, ['after' => $data]);

        return response()->json(['data' => $template]);
    }

    /**
     * HQ audit log.
     *
     * What HQ staff did, newest first.
     *
     * @response array{data: list<array<string, mixed>>, next_cursor: string|null}
     */
    public function audit(Request $request): JsonResponse
    {
        HqAccess::authorize(self::staff(), HqAccess::AUDIT_VIEW);
        $request->validate(['subject_id' => ['sometimes', 'string', 'max:64'], 'cursor' => ['sometimes', 'string', 'max:500']]);

        $page = HqAuditEvent::query()
            ->when($request->filled('subject_id'), fn ($q) => $q->where('subject_id', $request->string('subject_id')->value()))
            ->orderByDesc('occurred_at')->orderByDesc('id')->cursorPaginate(50);

        return response()->json(['data' => array_values($page->items()), 'next_cursor' => $page->nextCursor()?->encode()]);
    }

    private static function staff(): HqStaff
    {
        /** @var HqStaff $staff */
        $staff = Auth::guard('hq')->user();

        return $staff;
    }
}
