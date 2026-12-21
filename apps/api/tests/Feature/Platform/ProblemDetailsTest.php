<?php

declare(strict_types=1);

use App\Support\Http\ProblemDetails;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    Route::prefix('api/v1/test')->middleware('api')->group(function (): void {
        Route::post('validate', fn (Request $request) => $request->validate(['name' => ['required', 'string']]));
        Route::get('boom', fn () => throw new RuntimeException('secret internal detail'));
    });
});

it('renders unknown API routes as problem details', function (): void {
    $this->getJson('/api/v1/does-not-exist')
        ->assertNotFound()
        ->assertHeader('Content-Type', ProblemDetails::CONTENT_TYPE)
        ->assertJson([
            'type' => 'https://docs.unifiedworkhub.app/problems/not-found',
            'title' => 'Not found',
            'status' => 404,
            'instance' => '/api/v1/does-not-exist',
        ]);
});

it('renders validation errors with field messages', function (): void {
    $this->postJson('/api/v1/test/validate', [])
        ->assertUnprocessable()
        ->assertHeader('Content-Type', ProblemDetails::CONTENT_TYPE)
        ->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/validation')
        ->assertJsonPath('status', 422)
        ->assertJsonStructure(['errors' => ['name']]);
});

it('hides internal error details when debug is off', function (): void {
    config(['app.debug' => false]);

    $this->getJson('/api/v1/test/boom')
        ->assertStatus(500)
        ->assertJsonPath('title', 'Something went wrong')
        ->assertJsonMissingPath('debug')
        ->assertDontSee('secret internal detail');
});

it('renders method not allowed', function (): void {
    $this->deleteJson('/api/v1/health')
        ->assertStatus(405)
        ->assertJsonPath('type', 'https://docs.unifiedworkhub.app/problems/method-not-allowed');
});
