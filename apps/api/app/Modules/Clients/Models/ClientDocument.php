<?php

declare(strict_types=1);

namespace App\Modules\Clients\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A document asked of a client (Sprint 27A, ADR-0067).
 *
 * @property string $id
 * @property string $group_id
 * @property string $client_id
 * @property string $company_id
 * @property string $kind
 * @property string $label
 * @property string $status
 * @property string|null $path
 * @property string|null $file_name
 * @property Carbon|null $received_at
 * @property Carbon|null $decided_at
 * @property string|null $decided_by
 * @property string|null $reason
 * @property Carbon|null $expires_on
 * @property string $requested_by
 * @property Carbon $created_at
 */
final class ClientDocument extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const REQUESTED = 'requested';

    public const RECEIVED = 'received';

    public const ACCEPTED = 'accepted';

    public const REJECTED = 'rejected';

    public const EXPIRED = 'expired';

    /** FICA documents (Financial Intelligence Centre Act 38 of 2001): label, and months an accepted copy stays valid (null: doesn't expire). */
    public const KINDS = [
        'id_document' => ['ID or passport', null],
        'proof_of_address' => ['Proof of address (not older than 3 months)', 12],
        'company_registration' => ['Company registration (CIPC)', null],
        'directors_ids' => ['IDs of the directors or members', null],
        'tax_number' => ['Tax number (SARS)', null],
        'bank_confirmation' => ['Bank confirmation letter', 12],
        'other' => ['Other document', null],
    ];

    protected $table = 'client_documents';

    protected $fillable = ['client_id', 'company_id', 'kind', 'label', 'status', 'path', 'file_name', 'received_at', 'decided_at', 'decided_by', 'reason', 'expires_on', 'requested_by'];

    protected function casts(): array
    {
        return ['received_at' => 'datetime', 'decided_at' => 'datetime', 'expires_on' => 'date'];
    }
}
