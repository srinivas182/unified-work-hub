<?php

declare(strict_types=1);

namespace App\Modules\Hq\Console;

use App\Modules\Hq\Models\HqStaff;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * Adds an HQ staff member. There is no public sign-up for HQ: the first owner
 * is created on the server, then owners add others. They set up two-step
 * sign-in the first time they sign in.
 */
final class CreateHqStaff extends Command
{
    protected $signature = 'hq:create-staff {email} {name} {--role=owner}';

    protected $description = 'Add an HQ staff member (asks for the password)';

    public function handle(): int
    {
        $data = ['email' => self::text($this->argument('email')), 'name' => self::text($this->argument('name')), 'role' => self::text($this->option('role'))];
        $password = self::text($this->secret('Password (at least 16 characters)'));

        $validator = Validator::make([...$data, 'password' => $password], [
            'email' => ['required', 'email'],
            'name' => ['required', 'max:120'],
            'role' => ['required', 'in:'.implode(',', HqStaff::ROLES)],
            'password' => ['required', 'min:16'],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }
        if (HqStaff::query()->whereRaw('lower(email) = ?', [mb_strtolower($data['email'])])->exists()) {
            $this->error('That email address is already HQ staff.');

            return self::FAILURE;
        }

        HqStaff::create([...$data, 'password' => $password]);
        $this->info("Added {$data['name']} as {$data['role']}. They set up two-step sign-in when they first sign in.");

        return self::SUCCESS;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}
