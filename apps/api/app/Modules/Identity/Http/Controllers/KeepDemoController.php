<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\KeepDemo;
use App\Modules\Identity\Services\PasswordPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Keep a demo hub: add your email and a password (Sprint 30A). */
final readonly class KeepDemoController
{
    public function __construct(private KeepDemo $keep) {}

    /**
     * Always answers the same way, whether or not the address has an account.
     *
     * @response 202 array{status: 'check_email'}
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'password' => PasswordPolicy::rules(),
        ]);
        $this->keep->start(self::user($request), trim((string) $data['name']), (string) $data['email'], (string) $data['password']);

        return response()->json(['status' => 'check_email'], 202);
    }

    /** @response array{status: 'kept'} */
    public function confirm(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:100']]);
        $this->keep->confirm(self::user($request), (string) $data['token']);

        return response()->json(['status' => 'kept']);
    }

    private static function user(Request $request): User
    {
        $user = $request->user();

        return $user instanceof User ? $user : throw new \LogicException('Signed in person expected.');
    }
}
