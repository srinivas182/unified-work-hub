<?php

declare(strict_types=1);

use App\Modules\Inbox\Http\Controllers\InboundController;
use Illuminate\Support\Facades\Route;

// From the edge's email worker (key id `edge`): raw MIME for a forwarding address.
Route::post('inbox/inbound', [InboundController::class, 'store'])->defaults('edge', true)->name('inbox.inbound');
