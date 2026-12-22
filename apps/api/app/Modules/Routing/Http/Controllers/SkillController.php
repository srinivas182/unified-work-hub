<?php

declare(strict_types=1);

namespace App\Modules\Routing\Http\Controllers;

use App\Modules\Routing\Services\RoutingSetup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** People's skills per company, for giving work by skill. */
final readonly class SkillController
{
    public function __construct(private RoutingSetup $setup) {}

    /** @response array{data: list<array{id: string, name: string, skills: list<string>}>} */
    public function index(string $company): JsonResponse
    {
        return response()->json(['data' => $this->setup->skills($company)]);
    }

    public function update(Request $request, string $company, string $user): Response
    {
        $data = $request->validate(['skills' => ['present', 'array', 'max:20'], 'skills.*' => ['string', 'max:40']]);
        $this->setup->setSkills($company, $user, array_values(array_map(strval(...), (array) $data['skills'])));

        return response()->noContent();
    }
}
