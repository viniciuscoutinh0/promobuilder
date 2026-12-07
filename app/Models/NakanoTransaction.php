<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\NakanoTransactionKind;
use Database\Factories\NakanoTransactionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * One movement of a person's nakanos: positive adds, negative spends (ADR 0010).
 */
final class NakanoTransaction extends Model
{
    /** @use HasFactory<NakanoTransactionFactory> */
    use HasFactory;

    /**
     * Fixed: changing it changes what every balance already given is worth.
     */
    public const int TOKENS_PER_NAKANO = 1000;

    /** The most an admin may grant or set at once, well inside the int columns. */
    public const int MAX_AMOUNT = 1_000_000_000;

    /**
     * Nakanos each answer charged, as message_id and nakanos: positive, while charges are kept negative.
     */
    public static function chargedPerAnswer(): QueryBuilder
    {
        return DB::table('nakano_transactions')
            ->where('kind', NakanoTransactionKind::Answer->value)
            ->groupBy('message_id')
            ->selectRaw('message_id, -sum(amount) as nakanos');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The answer that spent them.
     *
     * @return BelongsTo<Message, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    /**
     * The admin who adjusted the balance.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'int',
            'kind' => NakanoTransactionKind::class,
        ];
    }
}
