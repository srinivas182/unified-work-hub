<?php

declare(strict_types=1);

namespace App\Modules\Hq\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A demo booked on the website (Sprint 30E). Deleted 90 days after the day.
 *
 * @property string $id the cell's id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $company
 * @property Carbon $day
 * @property string $part morning|afternoon
 * @property string|null $note
 * @property string $status new|booked|done|no_show
 * @property string $cell
 * @property Carbon $created_at
 */
final class HqDemoRequest extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'hq_demo_requests';

    protected $fillable = ['id', 'name', 'email', 'phone', 'company', 'day', 'part', 'note', 'status', 'cell'];

    protected function casts(): array
    {
        return ['day' => 'date'];
    }
}
