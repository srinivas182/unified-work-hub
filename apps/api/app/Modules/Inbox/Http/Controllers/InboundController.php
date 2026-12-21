<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Http\Controllers;

use App\Modules\Inbox\Services\InboundRouter;
use App\Support\Http\ProblemException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Email for forwarding addresses, sent by the edge (signed internal request). Body: raw MIME. */
final readonly class InboundController
{
    public function store(Request $request, InboundRouter $router): Response
    {
        $raw = (string) $request->getContent();
        if ($raw === '') {
            throw new ProblemException(422, 'empty', 'Empty email', 'There was no email in the request.');
        }
        if (strlen($raw) > (int) config('uwh.inbox.max_message_mb') * 1024 * 1024) {
            throw new ProblemException(413, 'too-large', 'Email too large', 'Emails can be up to 25 MB.');
        }
        $router->deliver((string) $request->header('X-UWH-Mail-To', ''), $raw);

        return response()->noContent(202);
    }
}
