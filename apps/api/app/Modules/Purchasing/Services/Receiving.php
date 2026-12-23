<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Services;

use App\Modules\Audit\Contracts\AuditTrail;
use App\Modules\Purchasing\Events\GoodsReceived;
use App\Modules\Purchasing\Models\PurchaseEvent;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseOrderLine;
use App\Modules\Purchasing\Models\PurchaseRequest;
use App\Modules\Purchasing\Models\Receipt;
use App\Modules\Purchasing\Models\ReceiptLine;
use App\Modules\Purchasing\Permissions;
use App\Support\Http\ProblemException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Goods received (Sprint 23A): what arrived against an order, line by line,
 * with anything wrong and a photo of the delivery note. Never more than was
 * ordered; the order shows what's still to come.
 */
final readonly class Receiving
{
    public function __construct(
        private PurchasingAccess $access,
        private PurchasingSettings $settings,
        private PurchaseOrders $orders,
        private PurchaseRequests $requests,
        private Numbering $numbering,
        private Photos $photos,
        private AuditTrail $audit,
    ) {}

    /**
     * @param  list<array{line_id: string, quantity_milli: int, problem?: string|null}>  $lines
     * @param  list<string>  $photoIds
     * @return array<string, mixed>
     */
    public function receive(string $orderId, array $lines, ?string $note, array $photoIds, ?string $receivedOn): array
    {
        $order = $this->orders->find($orderId);
        $this->access->assert(Permissions::RECEIVE, $order->company_id, 'You can’t record deliveries for this company.');
        $settings = $this->settings->for($order->company_id);
        [$receipt, $complete] = DB::transaction(function () use ($order, $lines, $note, $receivedOn, $settings, $photoIds): array {
            $o = PurchaseOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! in_array($o->status, PurchaseOrders::OPEN, true)) {
                throw new ProblemException(409, 'conflict', 'Not waiting for goods', $o->status === PurchaseOrder::DRAFT ? 'Send the order to the supplier first.' : 'Everything on this order has arrived, or it’s closed.');
            }
            $orderLines = PurchaseOrderLine::query()->where('order_id', $o->id)->lockForUpdate()->get()->keyBy('id');
            $value = 0;
            $taken = [];
            foreach ($lines as $i => $in) {
                $line = $orderLines->get($in['line_id']);
                if (! $line instanceof PurchaseOrderLine) {
                    throw new ProblemException(422, 'validation', 'Some details need fixing', 'One of the lines isn’t on this order.', ['errors' => ["lines.{$i}.line_id" => ['Not on this order.']]]);
                }
                $still = $line->quantity_milli - $line->received_milli;
                if ($in['quantity_milli'] > $still) {
                    throw new ProblemException(422, 'validation', 'Some details need fixing', "Only {$this->qty($still)} of “{$line->description}” is still to come.",
                        ['errors' => ["lines.{$i}.quantity_milli" => ['More than is still to come.']]]);
                }
                if ($in['quantity_milli'] > 0 || trim((string) ($in['problem'] ?? '')) !== '') {
                    $taken[] = [$line, $in['quantity_milli'], trim((string) ($in['problem'] ?? '')) ?: null];
                }
            }
            if (array_sum(array_map(fn (array $t): int => $t[1], $taken)) === 0) {
                throw new ProblemException(422, 'validation', 'Some details need fixing', 'Say how much arrived of at least one line.', ['errors' => ['lines' => ['Nothing arrived.']]]);
            }
            $receipt = Receipt::query()->create(['company_id' => $o->company_id, 'order_id' => $o->id, 'number' => $this->numbering->next($o->company_id, 'receipt', $settings->receipt_prefix),
                'received_on' => $receivedOn ?? Carbon::now('Africa/Johannesburg')->toDateString(), 'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
                'value_minor' => 0, 'received_by' => $this->access->userId(), 'created_at' => Carbon::now()]);
            foreach ($taken as [$line, $qty, $problem]) {
                ReceiptLine::query()->create(['company_id' => $o->company_id, 'receipt_id' => $receipt->id, 'order_line_id' => $line->id, 'quantity_milli' => $qty, 'problem' => $problem]);
                $line->received_milli += $qty;
                $line->save();
                $value += $line->quantity_milli > 0 ? intdiv($line->total_minor * $qty * 2 + $line->quantity_milli, $line->quantity_milli * 2) : 0;
            }
            $receipt->forceFill(['value_minor' => $value])->save();
            $complete = $orderLines->every(fn (PurchaseOrderLine $l): bool => $l->received_milli >= $l->quantity_milli);
            $o->forceFill(['status' => $complete ? PurchaseOrder::RECEIVED : PurchaseOrder::PART_RECEIVED, 'received_minor' => $o->received_minor + $value,
                'lock_version' => $o->lock_version + 1])->save();
            $this->photos->attach($photoIds, $o->company_id, 'receipt', $receipt->id);
            PurchaseEvent::log($o->company_id, 'order', $o->id, $complete ? 'received' : 'part_received', ['receipt' => $receipt->number], $this->access->userId());
            $this->audit->record('purchasing.goods.received', 'purchase_order', $o->id, $o->company_id, ['after' => ['receipt' => $receipt->number, 'value_minor' => $value]]);

            return [$receipt, $complete];
        });
        $order->refresh();
        event(new GoodsReceived($order->group_id, $order->company_id, $order->id, $receipt->id, $order->job_id, $receipt->value_minor, $receipt->received_on->toDateString(), $complete));
        $request = $order->request_id !== null ? PurchaseRequest::query()->find($order->request_id) : null;
        if ($request instanceof PurchaseRequest) {
            $this->requests->tell($request, $complete ? 'arrived' : 'part_arrived');
        }

        return $this->orders->present($order);
    }

    private function qty(int $milli): string
    {
        return Lines::quantity($milli);
    }
}
