<?php

declare(strict_types=1);

namespace App\Modules\Hq\Http\Controllers;

use App\Modules\ControlPlane\Contracts\Customers;
use App\Modules\Hq\Services\Billing\Billing;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A workspace's billing, asked for by its own cell on the owner's behalf
 * (Sprint 29C). Signed by the cell; a cell may only ask about its own
 * workspaces, and only send the owner back to the workspace's address.
 */
final readonly class CellBillingController
{
    public function __construct(private Billing $billing, private Customers $customers) {}

    public function show(Request $request, string $group): JsonResponse
    {
        $this->assertCell($request, $group);

        return response()->json(['data' => $this->billing->summary($group)]);
    }

    public function quote(Request $request, string $group): JsonResponse
    {
        $this->assertCell($request, $group);
        $data = $request->validate(['package' => ['required', 'string', 'max:60'], 'seats' => ['required', 'integer', 'min:1', 'max:10000']]);

        return response()->json(['data' => $this->billing->quote($group, (string) $data['package'], (int) $data['seats'])]);
    }

    public function checkout(Request $request, string $group): JsonResponse
    {
        $host = $this->assertCell($request, $group);
        $data = $request->validate([
            'package' => ['required', 'string', 'max:60'],
            'seats' => ['required', 'integer', 'min:1', 'max:10000'],
            'method' => ['required', 'in:card,debit_order'],
            'email' => ['required', 'email:rfc', 'max:254'],
            'billing_name' => ['required', 'string', 'min:2', 'max:160'],
            'vat_number' => ['nullable', 'regex:/^4\d{9}$/'],
            'address' => ['nullable', 'string', 'max:300'],
            'return_url' => ['required', 'url:https,http', 'max:500'],
        ], ['vat_number.regex' => 'A South African VAT number is 10 digits starting with 4.']);
        $this->assertReturn((string) $data['return_url'], $host);

        return response()->json(['data' => $this->billing->checkout($group, [
            'package' => (string) $data['package'], 'seats' => (int) $data['seats'], 'method' => (string) $data['method'], 'email' => (string) $data['email'],
            'billing_name' => (string) $data['billing_name'], 'vat_number' => isset($data['vat_number']) ? (string) $data['vat_number'] : null,
            'address' => isset($data['address']) ? (string) $data['address'] : null, 'return_url' => (string) $data['return_url'],
        ])]);
    }

    public function confirm(Request $request, string $group): JsonResponse
    {
        $this->assertCell($request, $group);
        $data = $request->validate(['reference' => ['required', 'string', 'max:80']]);

        return response()->json(['data' => $this->billing->confirm($group, (string) $data['reference'])]);
    }

    public function paymentMethod(Request $request, string $group): JsonResponse
    {
        $host = $this->assertCell($request, $group);
        $data = $request->validate(['method' => ['required', 'in:card,debit_order'], 'return_url' => ['required', 'url:https,http', 'max:500']]);
        $this->assertReturn((string) $data['return_url'], $host);

        return response()->json(['data' => ['url' => $this->billing->paymentMethod($group, (string) $data['method'], (string) $data['return_url'])]]);
    }

    /** WhatsApp credit (Sprint 29D). */
    public function topUp(Request $request, string $group): JsonResponse
    {
        $host = $this->assertCell($request, $group);
        $data = $request->validate([
            'split' => ['required', 'array', 'min:1', 'max:100'], 'split.*' => ['integer', 'min:1', 'max:10000000'],
            'automatic' => ['required', 'boolean'], 'return_url' => ['required', 'url:https,http', 'max:500'],
        ]);
        $this->assertReturn((string) $data['return_url'], $host);
        $split = [];
        foreach ((array) $data['split'] as $key => $amount) {
            if (is_string($key) && ($key === 'group' || preg_match('/^[0-9a-f-]{36}$/', $key) === 1)) {
                $split[$key] = (int) $amount;
            }
        }

        return response()->json(['data' => $this->billing->topUp($group, $split, (bool) $data['automatic'], (string) $data['return_url'])]);
    }

    public function cancel(Request $request, string $group): JsonResponse
    {
        $this->assertCell($request, $group);
        $data = $request->validate(['cancel' => ['required', 'boolean']]);
        $this->billing->cancel($group, (bool) $data['cancel']);

        return response()->json(['data' => $this->billing->summary($group)]);
    }

    public function pdf(Request $request, string $group, string $invoice): JsonResponse
    {
        $this->assertCell($request, $group);

        return response()->json(['data' => ['pdf' => base64_encode($this->billing->invoicePdf($group, $invoice))]]);
    }

    /** @return string the workspace's main address */
    /** Sprint 57H: add an add-on (paid for the days left when already paying). */
    public function addAddon(Request $request, string $group): JsonResponse
    {
        $host = $this->assertCell($request, $group);
        $data = $request->validate([
            'key' => ['required', 'string', 'max:40', 'regex:/^[a-z][a-z0-9-]*$/'],
            'quantity' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'return_url' => ['required', 'url:https,http', 'max:500'],
        ]);
        $this->assertReturn((string) $data['return_url'], $host);

        return response()->json(['data' => $this->billing->addAddon($group, (string) $data['key'], (int) ($data['quantity'] ?? 1), (string) $data['return_url'])]);
    }

    /** R2: buy a pack of AI credits. */
    public function buyAiCredits(Request $request, string $group): JsonResponse
    {
        $host = $this->assertCell($request, $group);
        $data = $request->validate(['credits' => ['required', 'integer', 'min:1', 'max:1000000'], 'return_url' => ['required', 'url:https,http', 'max:500']]);
        $this->assertReturn((string) $data['return_url'], $host);

        return response()->json(['data' => $this->billing->buyAiCredits($group, (int) $data['credits'], (string) $data['return_url'])]);
    }

    public function removeAddon(Request $request, string $group): JsonResponse
    {
        $this->assertCell($request, $group);
        $data = $request->validate(['key' => ['required', 'string', 'max:40', 'regex:/^[a-z][a-z0-9-]*$/']]);

        return response()->json(['data' => $this->billing->removeAddon($group, (string) $data['key'])]);
    }

    /** @return list<string> the group's own addresses */
    private function assertCell(Request $request, string $group): array
    {
        $customer = $this->customers->find($group);
        if ($customer === null || $customer->cell !== (string) $request->attributes->get('uwh.key_id')) {
            throw new ProblemException(409, 'wrong-cell', 'Group lives in another cell', 'Only the cell hosting a group can ask about its billing.');
        }

        return array_values(array_filter([(string) $customer->primaryHost, ...$customer->hosts]));
    }

    /**
     * The owner only ever goes back to their own workspace: one of the addresses the group publishes
     * (31 Dec fix: a workspace with no address marked main was refused every time).
     *
     * @param  list<string>  $hosts
     */
    private function assertReturn(string $url, array $hosts): void
    {
        if (! in_array(strtolower((string) parse_url($url, PHP_URL_HOST)), array_map('strtolower', $hosts), true)) {
            throw new ProblemException(422, 'validation', 'Some details need fixing', 'That return address isn’t this workspace.', ['errors' => ['return_url' => ['That return address isn’t this workspace.']]]);
        }
    }
}
